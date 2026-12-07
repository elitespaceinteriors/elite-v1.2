<?php

namespace Tests\Feature;

use App\Models\DataTransferRun;
use App\Models\MboqItem;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\DataTransferWizardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

final class DataTransferWizardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_module_cards_are_permission_scoped_and_hide_sensitive_rate_fields(): void
    {
        $user = $this->userWithPermissions(['mboq.items.view', 'clients.view']);
        $modules = app(DataTransferWizardService::class)->definitions($user);

        $this->assertArrayHasKey('mboq_items', $modules);
        $this->assertArrayHasKey('clients', $modules);
        $this->assertArrayNotHasKey('users', $modules);
        $this->assertArrayNotHasKey('historical_rate', $modules['mboq_items']['fields']);
        $this->assertArrayNotHasKey('saved_quotations', $modules);
    }

    public function test_import_dry_run_maps_rows_and_does_not_write_database_records(): void
    {
        $admin = $this->admin();
        $existing = MboqItem::query()->create(['item_code' => 'SYN-WIZ-1', 'title' => 'Existing item before dry run']);
        $this->actingAs($admin);
        $path = tempnam(sys_get_temp_dir(), 'elite-transfer-');
        file_put_contents($path, "item_code,title,ignored\nSYN-WIZ-1,Wizard item,discard this\nSYN-WIZ-1,Duplicate in file,discard this\nSYN-WIZ-BAD,,discard this\n");

        try {
            $result = app(DataTransferWizardService::class)->validateImport('mboq_items', $path, 1, [0 => 'item_code', 1 => 'title', 2 => 'skip']);
        } finally {
            @unlink($path);
        }

        $this->assertSame(3, $result['total']);
        $this->assertSame(2, $result['valid']);
        $this->assertSame(1, $result['duplicates']);
        $this->assertSame(1, $result['invalid']);
        $this->assertSame(1, $result['eligible']);
        $this->assertSame('Existing item before dry run', $existing->fresh()->title, 'Dry run must not update existing records.');
    }

    public function test_legacy_windows_csv_is_normalized_to_valid_utf8_before_livewire_serialization(): void
    {
        $this->actingAs($this->admin());
        $path = tempnam(sys_get_temp_dir(), 'elite-transfer-');
        file_put_contents($path, "item_code,title\n, Caf\xE9 \x96\x93\n");

        try {
            $result = app(DataTransferWizardService::class)->validateImport('mboq_items', $path, 1, [0 => 'item_code', 1 => 'title']);
        } finally {
            @unlink($path);
        }

        $title = $result['preview'][0]['data']['title'];
        $this->assertSame('Café –“', $title);
        $this->assertTrue(mb_check_encoding($title, 'UTF-8'));
    }

    public function test_xls_and_xlsx_workbooks_are_read_from_the_first_worksheet(): void
    {
        $workbook = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $workbook->getActiveSheet()->fromArray([
            ['item_code', 'title'],
            ['', 'Synthetic résumé – item'],
        ], null, 'A1');

        foreach (['xls' => 'Xls', 'xlsx' => 'Xlsx'] as $extension => $writerType) {
            $path = tempnam(sys_get_temp_dir(), 'elite-transfer-');
            try {
                \PhpOffice\PhpSpreadsheet\IOFactory::createWriter($workbook, $writerType)->save($path);
                $result = app(DataTransferWizardService::class)->readImportFile($path, $extension, 1);

                $this->assertSame(['item_code', 'title'], $result['headers']);
                $this->assertSame('Synthetic résumé – item', $result['rows'][0][1]);
                $this->assertTrue(mb_check_encoding($result['rows'][0][1], 'UTF-8'));
            } finally {
                @unlink($path);
            }
        }

        $workbook->disconnectWorksheets();
    }

    public function test_mboq_import_dry_run_identifies_existing_rows_as_updates_and_repeated_rows_as_duplicates(): void
    {
        $admin = $this->admin();
        $existing = MboqItem::query()->create(['item_code' => 'SYN-WIZ-EXIST', 'title' => 'Before']);
        $this->actingAs($admin);
        $path = tempnam(sys_get_temp_dir(), 'elite-transfer-');
        file_put_contents($path, "item_code,title\nSYN-WIZ-EXIST,After\nsyn-wiz-exist,Repeated\n");

        try {
            $result = app(DataTransferWizardService::class)->validateImport('mboq_items', $path, 1, [0 => 'item_code', 1 => 'title']);
        } finally {
            @unlink($path);
        }

        $this->assertSame(1, $result['updates']);
        $this->assertSame(1, $result['duplicates']);
        $this->assertSame('update', $result['preview'][0]['status']);
        $this->assertSame('duplicate', $result['preview'][1]['status']);
        $this->assertSame('Before', $existing->fresh()->title, 'Dry run must not change database records.');
    }

    public function test_mboq_dry_run_accepts_blank_code_as_new_and_rejects_unmatched_nonblank_code(): void
    {
        $this->actingAs($this->admin());
        $path = tempnam(sys_get_temp_dir(), 'elite-transfer-');
        file_put_contents($path, "item_code,title\n,Generated item\nSYN-MISSING-CODE,Unmatched item\n");

        try {
            $result = app(DataTransferWizardService::class)->validateImport('mboq_items', $path, 1, [0 => 'item_code', 1 => 'title']);
        } finally {
            @unlink($path);
        }

        $this->assertSame(1, $result['valid']);
        $this->assertSame(1, $result['invalid']);
        $this->assertSame(1, $result['eligible']);
        $this->assertSame('valid', $result['preview'][0]['status']);
        $this->assertStringContainsString('Leave the item code blank', $result['preview'][1]['errors'][0]);
    }

    public function test_mboq_dry_run_validates_reference_fields_in_bulk_for_maximum_rows(): void
    {
        $this->actingAs($this->admin());
        $category = \App\Models\MboqCategory::query()->where('is_active', true)->firstOrFail();
        $unit = \App\Models\BillingUnit::query()->where('is_active', true)->firstOrFail();
        $path = tempnam(sys_get_temp_dir(), 'elite-transfer-');
        $stream = fopen($path, 'wb');
        fputcsv($stream, ['title', 'category_slug', 'unit_code']);
        for ($row = 1; $row <= DataTransferWizardService::MAX_ROWS; $row++) {
            fputcsv($stream, ['Synthetic bulk validation item '.$row, $category->slug, $unit->code]);
        }
        fclose($stream);

        $referenceQueries = ['mboq_categories' => 0, 'billing_units' => 0];
        DB::listen(function (QueryExecuted $query) use (&$referenceQueries): void {
            $sql = strtolower($query->sql);
            foreach (array_keys($referenceQueries) as $table) {
                if (str_contains($sql, $table) && str_contains($sql, ' in ')) $referenceQueries[$table]++;
            }
        });

        try {
            $result = app(DataTransferWizardService::class)->validateImport('mboq_items', $path, 1, [0 => 'title', 1 => 'category_slug', 2 => 'unit_code']);
        } finally {
            @unlink($path);
        }

        $this->assertSame(DataTransferWizardService::MAX_ROWS, $result['total']);
        $this->assertSame(DataTransferWizardService::MAX_ROWS, $result['valid']);
        $this->assertSame(1, $referenceQueries['mboq_categories']);
        $this->assertSame(1, $referenceQueries['billing_units']);
    }

    public function test_confirmed_wizard_import_creates_new_pending_rate_item(): void
    {
        $this->actingAs($this->admin());

        $wizard = Livewire::test(\App\Livewire\DataManagement::class)
            ->set('upload', UploadedFile::fake()->createWithContent('items.csv', "item_code,title\n,Wizard confirmed item\n"))
            ->call('continueStep')
            ->call('continueStep')
            ->call('continueStep')
            ->assertSee('no database records have been modified');

        $this->assertDatabaseMissing('mboq_items', ['item_code' => 'SYN-WIZ-CONFIRM']);
        $wizard->call('importValidated')->assertSet('validationResult.import_result.successful', 1);

        $this->assertDatabaseHas('mboq_items', [
            'item_code' => 'UNC-001', 'title' => 'Wizard confirmed item', 'approval_status' => 'pending',
            'historical_rate' => null, 'reviewed_rate' => null,
        ]);
        $this->assertDatabaseHas('data_transfer_runs', [
            'module_key' => 'mboq_items', 'direction' => 'import', 'status' => 'completed',
            'successful_records' => 1,
        ]);
    }

    public function test_quotation_and_purchase_order_exports_are_visible_only_to_authorized_users(): void
    {
        $user = $this->userWithPermissions(['quotations.view_own', 'purchase_orders.view']);
        $modules = app(DataTransferWizardService::class)->definitions($user);

        $this->assertArrayHasKey('saved_quotations', $modules);
        $this->assertArrayHasKey('purchase_orders', $modules);
        $this->assertFalse($modules['saved_quotations']['can_import']);
        $this->assertFalse($modules['purchase_orders']['can_import']);
        $this->assertNotContains('password', array_keys($modules['users']['fields'] ?? []));
    }

    public function test_each_supported_export_module_uses_a_live_permission_scoped_query(): void
    {
        $admin = $this->admin();
        $service = app(DataTransferWizardService::class);
        $modules = $service->definitions($admin);

        $this->assertSame([
            'mboq_items', 'catalog_categories', 'catalog_units', 'clients', 'users', 'saved_quotations', 'purchase_orders',
        ], array_keys($modules));

        foreach (array_keys($modules) as $module) {
            $count = $service->count($module, $admin, ['scope' => 'all', 'status' => 'all']);
            $this->assertIsInt($count, "{$module} must return a live count.");
            $this->assertGreaterThanOrEqual(0, $count);
        }
    }

    public function test_export_mode_renders_real_modules_and_records_have_private_download_permissions(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        Livewire::test(\App\Livewire\DataManagement::class)
            ->call('changeMode', 'export')
            ->assertSee('Choose a data module')
            ->assertSee('Saved Quotations')
            ->assertSee('Purchase Orders')
            ->assertSee('CSV format');

        $run = DataTransferRun::query()->create([
            'run_token' => (string) \Illuminate\Support\Str::uuid(), 'performed_by' => $admin->id,
            'module_key' => 'users', 'direction' => 'export', 'format' => 'csv', 'file_name' => 'private.csv',
            'private_file_path' => 'data-transfers/exports/private.csv', 'status' => 'completed',
        ]);
        Storage::disk('local')->put('data-transfers/exports/private.csv', "email\nowner@example.test\n");

        $otherUser = $this->userWithPermissions(['clients.view']);
        $this->actingAs($otherUser);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(\App\Livewire\DataManagement::class)->downloadExport($run->id);
    }

    public function test_export_wizard_can_continue_from_field_selection_for_every_supported_module(): void
    {
        $this->actingAs($this->admin());
        $wizard = Livewire::test(\App\Livewire\DataManagement::class)
            ->call('changeMode', 'export')
            ->call('continueStep')
            ->assertSet('step', 2);

        foreach (array_keys(app(DataTransferWizardService::class)->definitions(auth()->user())) as $module) {
            $wizard->call('selectModule', $module)
                ->call('continueStep')
                ->assertSet('step', 2)
                ->call('continueStep')
                ->assertSet('step', 3);
        }
    }

    private function admin(): User
    {
        $user = User::factory()->create(['status' => 'active', 'local_admin' => true]);
        $user->roles()->attach(Role::query()->where('is_super_admin', true)->firstOrFail());
        return $user;
    }

    /** @param list<string> $permissionKeys */
    private function userWithPermissions(array $permissionKeys): User
    {
        $user = User::factory()->create(['status' => 'active', 'local_admin' => true]);
        $role = Role::query()->where('slug', 'viewer')->firstOrFail();
        $role->permissions()->sync(Permission::query()->whereIn('key', $permissionKeys)->pluck('id'));
        $user->roles()->attach($role);
        return $user;
    }
}
