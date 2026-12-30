<?php

namespace Tests\Feature;

use App\Models\BillingUnit;
use App\Models\Client;
use App\Models\MboqCategory;
use App\Models\MboqItem;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class CsvTransferTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_application_timezone_is_taken_from_the_environment(): void
    {
        $this->assertSame('Asia/Kolkata', config('app.timezone'));
        $this->assertSame('Asia/Kolkata', date_default_timezone_get());
    }

    public function test_sample_downloads_and_authorized_exports_are_csv(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        foreach ([
            'mboq.items.csv-sample', 'catalog.categories.csv-sample', 'catalog.units.csv-sample',
            'clients.csv-sample', 'admin.users.csv-sample',
        ] as $route) {
            $response = $this->get(route($route));
            $response->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
            $this->assertStringContainsString(',', $response->streamedContent());
        }
        $this->assertStringContainsString('proposed_rate', $this->get(route('mboq.items.csv-sample'))->streamedContent());

        $item = MboqItem::query()->create(['item_code' => 'SYN-EXPORT-1', 'title' => 'Synthetic export row', 'historical_rate' => '42.5000']);
        $itemCsv = $this->get(route('mboq.items.csv-export'))->assertOk()->streamedContent();
        $this->assertStringContainsString('historical_rate', $itemCsv);
        $this->assertStringContainsString('42.5000', $itemCsv);
        $this->assertStringContainsString('contacts_json', $this->get(route('clients.csv-export'))->streamedContent());
        $usersCsv = $this->get(route('admin.users.csv-export'))->streamedContent();
        $this->assertStringContainsString('email,status', $usersCsv);
        $this->assertStringNotContainsString('permission_overrides', $usersCsv);
        $this->assertStringNotContainsString('entra_tenant_id', $usersCsv);
        $this->assertStringNotContainsString('roles', $usersCsv);
        $this->assertNotNull($item->id);
    }

    public function test_every_downloaded_sample_template_can_be_imported(): void
    {
        $this->actingAs($this->admin());
        $templates = [
            ['mboq.items.csv-sample', 'mboq.items.csv-import', 'items.csv', 'mboq.items'],
            ['catalog.categories.csv-sample', 'catalog.categories.csv-import', 'categories.csv', 'mboq.configuration'],
            ['catalog.units.csv-sample', 'catalog.units.csv-import', 'units.csv', 'mboq.configuration'],
            ['clients.csv-sample', 'clients.csv-import', 'clients.csv', 'clients'],
            ['admin.users.csv-sample', 'admin.users.csv-import', 'users.csv', 'admin.users'],
        ];
        foreach ($templates as [$sampleRoute, $importRoute, $filename, $returnRoute]) {
            $sample = $this->get(route($sampleRoute))->assertOk()->streamedContent();
            $this->from(route($returnRoute))->post(route($importRoute), ['file' => UploadedFile::fake()->createWithContent($filename, $sample)])
                ->assertRedirect(route($returnRoute))
                ->assertSessionHas('csv_summary', fn (array $summary): bool => $summary['failed'] === 0 && $summary['imported'] + $summary['skipped'] === 1);
        }
    }

    public function test_item_import_updates_matching_items_and_keeps_rates_pending_review(): void
    {
        $this->actingAs($this->admin());
        $category = MboqCategory::query()->firstOrFail();
        MboqItem::query()->create(['item_code' => 'SYN-DUP-1', 'title' => 'Existing synthetic item']);
        $csv = "item_code,legacy_identifier,title,description,category_slug,unit_code,internal_notes,proposed_rate\n"
            .',,Synthetic new item,Imported description,'.$category->slug.',,Imported note,84.25' . "\n"
            .'SYN-DUP-1,LEGACY-UPDATED,Updated existing item,Changed description,'.$category->slug.',,Changed note,99.50' . "\n"
            .'syn-dup-1,,Repeated update must be ignored,,,,,100.00' . "\n"
            .'SYN-UNKNOWN-1,,Unknown item code must not create a record,,,,,' . "\n"
            ."SYN-BAD-1,,,,,,,\n";
        $response = $this->from(route('mboq.items'))->post(route('mboq.items.csv-import'), ['file' => UploadedFile::fake()->createWithContent('items.csv', $csv)]);
        $response->assertRedirect(route('mboq.items'));
        $response->assertSessionHas('csv_summary', fn (array $summary): bool => $summary['imported'] === 2 && $summary['added'] === 1 && $summary['updated'] === 1 && $summary['failed'] === 2 && $summary['skipped'] === 1);
        $importedItem = MboqItem::query()->where('title', 'Synthetic new item')->firstOrFail();
        $this->assertSame('CW-001', $importedItem->item_code);
        $this->assertSame('pending', $importedItem->approval_status);
        $this->assertNull($importedItem->historical_rate);
        $this->assertNull($importedItem->reviewed_rate);
        $this->assertDatabaseHas('item_rate_history', [
            'mboq_item_id' => $importedItem->id, 'rate_type' => 'reviewed', 'new_rate' => '84.2500', 'review_status' => 'pending',
        ]);
        $this->assertNull($importedItem->reviewed_rate);
        $updatedItem = MboqItem::query()->where('title', 'Updated existing item')->firstOrFail();
        $this->assertSame('CW-002', $updatedItem->item_code);
        $this->assertSame('Updated existing item', $updatedItem->title);
        $this->assertSame('Changed description', $updatedItem->description);
        $this->assertDatabaseHas('item_rate_history', [
            'mboq_item_id' => $updatedItem->id, 'rate_type' => 'reviewed', 'new_rate' => '99.5000', 'review_status' => 'pending',
        ]);
        $this->assertNull($updatedItem->reviewed_rate);
        $this->assertSame(1, $updatedItem->rates()->where('rate_type', 'reviewed')->count(), 'A repeated row with a different case must not add a second proposal.');

        $this->from(route('mboq.items'))->post(route('mboq.items.csv-import'), ['file' => UploadedFile::fake()->createWithContent('bad-header.csv', "item_code,title\nSYN-X,Short file\n")])->assertRedirect(route('mboq.items'))->assertSessionHasErrors('file');
    }

    public function test_item_import_does_not_update_existing_records_without_update_permission(): void
    {
        $item = MboqItem::query()->create(['item_code' => 'SYN-LOCKED-UPDATE', 'title' => 'Keep original title']);
        $this->actingAs($this->userWithPermissions(['mboq.items.create', 'data.import']));
        $csv = "item_code,legacy_identifier,title,description,category_slug,unit_code,internal_notes\nSYN-LOCKED-UPDATE,,Attempted overwrite,,,,\n";

        $this->from(route('mboq.items'))->post(route('mboq.items.csv-import'), ['file' => UploadedFile::fake()->createWithContent('items.csv', $csv)])
            ->assertRedirect(route('mboq.items'))
            ->assertSessionHas('csv_summary', fn (array $summary): bool => $summary['imported'] === 0 && $summary['skipped'] === 1 && $summary['failed'] === 0);

        $this->assertSame('Keep original title', $item->fresh()->title);
        $this->assertSame(0, $item->rates()->count());
    }

    public function test_item_import_without_an_item_code_column_creates_a_generated_item(): void
    {
        $this->actingAs($this->userWithPermissions(['mboq.items.create', 'data.import']));
        $category = MboqCategory::query()->firstOrFail();
        $csv = "legacy_identifier,title,description,category_slug,unit_code,internal_notes\n,Generated without source code,Imported description,{$category->slug},,Imported note\n";

        $this->from(route('mboq.items'))->post(route('mboq.items.csv-import'), ['file' => UploadedFile::fake()->createWithContent('items-without-code.csv', $csv)])
            ->assertRedirect(route('mboq.items'))
            ->assertSessionHas('csv_summary', fn (array $summary): bool => $summary['added'] === 1 && $summary['updated'] === 0 && $summary['failed'] === 0);

        $this->assertDatabaseHas('mboq_items', ['item_code' => 'CW-001', 'title' => 'Generated without source code', 'category_id' => $category->id]);
    }

    public function test_reference_imports_validate_and_skip_existing_keys(): void
    {
        $this->actingAs($this->admin());
        MboqCategory::query()->create(['code' => 'EXISTING', 'name' => 'Existing sample', 'slug' => 'existing-sample']);
        $categoryCsv = "code,name,slug,is_active,sort_order\nNEW-SAMPLE,New sample,new-sample,true,5\nEXISTING,Existing sample,existing-sample,true,6\nBAD,,bad-category,nope,7\n";
        $this->from(route('mboq.configuration'))->post(route('catalog.categories.csv-import'), ['file' => UploadedFile::fake()->createWithContent('categories.csv', $categoryCsv)])
            ->assertRedirect(route('mboq.configuration'))
            ->assertSessionHas('csv_summary', fn (array $summary): bool => $summary['imported'] === 1 && $summary['failed'] === 1 && $summary['skipped'] === 1);
        $this->assertDatabaseHas('mboq_categories', ['code' => 'NEW-SAMPLE', 'slug' => 'new-sample', 'is_active' => true]);

        BillingUnit::query()->create(['code' => 'EA', 'label' => 'Each']);
        $unitCsv = "code,label,is_active\nBOX,Box,true\nEA,Each,true\n\n";
        $this->from(route('mboq.configuration'))->post(route('catalog.units.csv-import'), ['file' => UploadedFile::fake()->createWithContent('units.csv', $unitCsv)])
            ->assertRedirect(route('mboq.configuration'))
            ->assertSessionHas('csv_summary', fn (array $summary): bool => $summary['imported'] === 1 && $summary['skipped'] === 2);
        $this->assertDatabaseHas('billing_units', ['code' => 'BOX', 'label' => 'Box']);
    }

    public function test_client_import_keeps_contacts_and_skips_matching_gstin(): void
    {
        $this->actingAs($this->admin());
        Client::query()->create(['company_name' => 'Existing synthetic client', 'gstin' => '27ABCDE1234F1Z5']);
        $contacts = json_encode([['name' => 'Example Contact', 'email' => 'contact@example.com', 'phone' => '555-0100', 'is_primary' => true, 'notes' => 'Synthetic note']], JSON_THROW_ON_ERROR);
        $csv = "company_name,legacy_identifier,billing_address,site_address,gstin,internal_remarks,contacts_json\n"
            .'New synthetic client,EX-1,Billing,Site,,Note,'.'"'.str_replace('"', '""', $contacts).'"' . "\n"
            ."Duplicate GSTIN,,Billing,Site,27ABCDE1234F1Z5,,[]\n"
            ."Bad contact,,Billing,Site,,,\"not-json\"\n";
        $this->from(route('clients'))->post(route('clients.csv-import'), ['file' => UploadedFile::fake()->createWithContent('clients.csv', $csv)])
            ->assertRedirect(route('clients'))
            ->assertSessionHas('csv_summary', fn (array $summary): bool => $summary['imported'] === 1 && $summary['failed'] === 1 && $summary['skipped'] === 1);
        $client = Client::query()->where('company_name', 'New synthetic client')->firstOrFail();
        $this->assertDatabaseHas('client_contacts', ['client_id' => $client->id, 'name' => 'Example Contact', 'is_primary' => true]);
    }

    public function test_user_import_creates_pending_roleless_accounts_and_requires_manage_permission(): void
    {
        $admin = $this->admin();
        $csv = "name,email\nSynthetic Pending,synthetic.pending@example.com\nSynthetic Pending,synthetic.pending@example.com\nInvalid Email,not-an-email\n";
        $this->actingAs($admin)->from(route('admin.users'))->post(route('admin.users.csv-import'), ['file' => UploadedFile::fake()->createWithContent('users.csv', $csv)])
            ->assertRedirect(route('admin.users'))
            ->assertSessionHas('csv_summary', fn (array $summary): bool => $summary['imported'] === 1 && $summary['failed'] === 1 && $summary['skipped'] === 1);
        $user = User::query()->where('email', 'synthetic.pending@example.com')->firstOrFail();
        $this->assertSame('pending', $user->status);
        $this->assertSame(0, $user->roles()->count());
        $this->assertNull($user->entra_object_id);

        $viewer = User::factory()->create(['status' => 'active', 'entra_tenant_id' => '11111111-1111-4111-8111-111111111111', 'entra_object_id' => '22222222-2222-4222-8222-222222222222']);
        $role = Role::query()->where('slug', 'viewer')->firstOrFail();
        $role->permissions()->sync(Permission::query()->where('key', 'administration.users-or-permissions.manage')->pluck('id'));
        $viewer->roles()->attach($role);
        $this->actingAs($viewer)->post(route('admin.users.csv-import'), ['file' => UploadedFile::fake()->createWithContent('users.csv', "name,email\nNo Permission,no.permission@example.com\n")])->assertForbidden();
    }

    public function test_item_exports_hide_rates_without_rate_permission(): void
    {
        MboqItem::query()->create(['item_code' => 'SYN-PRIVATE-RATE', 'title' => 'Synthetic restricted rate', 'historical_rate' => '987.6500']);
        $user = User::factory()->create(['status' => 'active', 'entra_tenant_id' => '11111111-1111-4111-8111-111111111111', 'entra_object_id' => '33333333-3333-4333-8333-333333333333']);
        $role = Role::query()->where('slug', 'estimator')->firstOrFail();
        $role->permissions()->sync(Permission::query()->whereIn('key', ['mboq.items.view', 'data.export'])->pluck('id'));
        $user->roles()->attach($role);
        $response = $this->actingAs($user)->get(route('mboq.items.csv-export'));
        $content = $response->assertOk()->streamedContent();
        $this->assertStringNotContainsString('historical_rate', $content);
        $this->assertStringNotContainsString('987.6500', $content);
    }

    public function test_csv_routes_enforce_view_and_import_permissions_independently(): void
    {
        $catalogViewer = $this->userWithPermissions(['mboq.items.view', 'data.export', 'data.import']);
        $this->actingAs($catalogViewer)->get(route('mboq.items.csv-export'))->assertOk();
        $this->get(route('mboq.items.csv-sample'))->assertOk();
        $this->post(route('mboq.items.csv-import'), ['file' => UploadedFile::fake()->createWithContent('items.csv', "item_code,legacy_identifier,title,description,category_slug,unit_code,internal_notes\nX,,X,,,,\n")])->assertForbidden();
        $this->get(route('clients.csv-export'))->assertForbidden();

        $clientViewer = $this->userWithPermissions(['clients.view', 'data.export']);
        $this->actingAs($clientViewer)->get(route('clients.csv-export'))->assertOk();
        $this->post(route('clients.csv-import'), ['file' => UploadedFile::fake()->createWithContent('clients.csv', "company_name,legacy_identifier,billing_address,site_address,gstin,internal_remarks,contacts_json\nX,,,,,,\n")])->assertForbidden();

        $permissionManager = $this->userWithPermissions(['administration.permissions.manage', 'data.export']);
        $this->actingAs($permissionManager)->get(route('admin.users.csv-export'))->assertOk();
        $this->post(route('admin.users.csv-import'), ['file' => UploadedFile::fake()->createWithContent('users.csv', "name,email\nX,x@example.com\n")])->assertForbidden();
        $this->get(route('catalog.categories.csv-export'))->assertForbidden();
    }

    public function test_resources_route_is_open_to_permitted_users_only(): void
    {
        $resourceViewer = $this->userWithPermissions(['resources.view']);
        $this->actingAs($resourceViewer)->get(route('resources.library'))->assertOk()->assertSee('Resources');

        $unauthorized = $this->userWithPermissions([]);
        $this->actingAs($unauthorized)->get(route('resources.library'))->assertForbidden();

        $rules = file_get_contents(base_path('.htaccess'));
        $this->assertStringContainsString('RewriteRule ^resources/?$ public/index.php [L,NC]', $rules);
        $this->assertStringContainsString('resources|routes', $rules);
    }

    private function admin(): User
    {
        $user = User::factory()->create(['status' => 'active', 'local_admin' => true, 'entra_tenant_id' => '11111111-1111-4111-8111-111111111111', 'entra_object_id' => fake()->uuid()]);
        $user->roles()->attach(Role::query()->where('is_super_admin', true)->firstOrFail());
        return $user;
    }

    /** @param list<string> $permissionKeys */
    private function userWithPermissions(array $permissionKeys): User
    {
        $user = User::factory()->create(['status' => 'active', 'entra_tenant_id' => '11111111-1111-4111-8111-111111111111', 'entra_object_id' => fake()->uuid()]);
        $role = Role::query()->where('slug', 'viewer')->firstOrFail();
        $role->permissions()->sync(Permission::query()->whereIn('key', $permissionKeys)->pluck('id'));
        $user->roles()->attach($role);
        return $user;
    }
}
