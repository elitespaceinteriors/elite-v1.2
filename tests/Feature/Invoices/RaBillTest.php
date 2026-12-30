<?php

namespace Tests\Feature\Invoices;

use App\Models\ApplicationModule;
use App\Models\Client;
use App\Models\Permission;
use App\Models\PurchaseOrder;
use App\Models\QuotationFamily;
use App\Models\QuotationLine;
use App\Models\QuotationRevision;
use App\Models\RaBill;
use App\Models\Role;
use App\Models\User;
use App\Services\RaBillService;
use App\Services\RaBillingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RaBillTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_invoices_permissions_are_registered_for_rbac_and_ubac(): void
    {
        // The whole set must exist in the permissions table so both the role UI (RBAC)
        // and the per-user override UI (UBAC) can surface them.
        $keys = ['invoices.view', 'invoices.create', 'invoices.edit', 'invoices.edit_all',
            'invoices.submit', 'invoices.review', 'invoices.approve', 'invoices.self_approve',
            'invoices.certify', 'invoices.invoice_issue', 'invoices.receipt_entry',
            'invoices.download', 'invoices.manage_settings'];

        $this->assertSame(count($keys), Permission::query()->whereIn('key', $keys)->count());
    }

    public function test_index_is_denied_without_the_view_permission(): void
    {
        $this->actingAs($this->userWith(['quotations.view_all']));
        $this->get('/invoices')->assertForbidden();
    }

    public function test_index_is_allowed_with_the_view_permission(): void
    {
        $this->actingAs($this->userWith(['quotations.view_all', 'invoices.view']));
        $this->get('/invoices')->assertOk();
    }

    public function test_index_lists_a_bill_and_search_can_be_cleared(): void
    {
        $user = $this->userWith(['quotations.view_all', 'invoices.view', 'invoices.create']);
        $this->actingAs($user);
        $this->post('/invoices', ['purchase_order_id' => $this->approvedPurchaseOrder($user)->id])->assertSessionHasNoErrors();
        $bill = \App\Models\RaBill::query()->firstOrFail();

        $this->get('/invoices')->assertOk()->assertSee($bill->ra_number)->assertSee('Jetty Works')->assertSee('Draft')
            ->assertSee('1 RA bill')->assertSee(route('invoices.show', $bill), false)->assertDontSee('>Clear<', false);
        $this->get('/invoices?q=no-such-bill')->assertOk()->assertSee('No RA bills match your search.')->assertSee('>Clear<', false);
    }

    public function test_repeating_one_form_submission_drafts_one_bill_but_a_new_form_drafts_another(): void
    {
        $user = $this->userWith(['quotations.view_all', 'invoices.view', 'invoices.create']);
        $this->actingAs($user);
        $data = ['purchase_order_id' => $this->approvedPurchaseOrder($user)->id, 'creation_token' => (string) \Illuminate\Support\Str::uuid()];

        $first = $this->post('/invoices', $data)->assertSessionHasNoErrors();
        $this->post('/invoices', $data)->assertRedirect($first->headers->get('Location'));
        $this->assertSame(1, \App\Models\RaBill::query()->count());

        $this->post('/invoices', ['creation_token' => (string) \Illuminate\Support\Str::uuid()] + $data)->assertSessionHasNoErrors();
        $this->assertSame(2, \App\Models\RaBill::query()->count());
    }

    public function test_navigation_link_follows_the_view_permission_and_module_toggle(): void
    {
        $this->actingAs($this->userWith(['dashboard.view', 'invoices.view']));
        $this->get('/dashboard')->assertOk()->assertSee('RA Bills & Invoices');

        $this->actingAs($this->userWith(['dashboard.view']));
        $this->get('/dashboard')->assertOk()->assertDontSee('RA Bills & Invoices');

        ApplicationModule::query()->create(['module_key' => 'invoices', 'label' => 'Invoices', 'is_enabled' => false]);
        $this->actingAs($this->userWith(['dashboard.view', 'invoices.view']));
        $this->get('/dashboard')->assertOk()->assertDontSee('RA Bills & Invoices');
    }

    public function test_module_gating_404s_when_invoices_module_is_disabled(): void
    {
        ApplicationModule::query()->create(['module_key' => 'invoices', 'label' => 'Invoices', 'is_enabled' => false]);
        $this->actingAs($this->userWith(['quotations.view_all', 'invoices.view']));
        $this->get('/invoices')->assertNotFound();
    }

    public function test_ubac_allow_override_grants_access_without_a_role_grant(): void
    {
        $user = $this->userWith([]);
        $this->grantOverride($user, 'invoices.view', 'allow');
        $this->actingAs($user);
        $this->get('/invoices')->assertOk();
    }

    public function test_ubac_deny_override_blocks_a_role_granted_permission(): void
    {
        $user = $this->userWith(['quotations.view_all', 'invoices.view']);
        $this->grantOverride($user, 'invoices.view', 'deny');
        $this->actingAs($user);
        $this->get('/invoices')->assertForbidden();
    }

    public function test_draft_can_only_be_created_from_an_approved_purchase_order(): void
    {
        $user = $this->userWith(['quotations.view_all', 'invoices.create', 'invoices.view']);
        $po = $this->approvedPurchaseOrder($user);
        $po->update(['status' => 'submitted']); // not yet approved

        $this->actingAs($user)
            ->post('/invoices', ['purchase_order_id' => $po->id])
            ->assertSessionHasErrors('purchase_order');

        $this->assertSame(0, RaBill::query()->count());
    }

    public function test_draft_freezes_the_approved_line_snapshot_immutably(): void
    {
        $user = $this->userWith(['quotations.view_all', 'invoices.create']);
        $po = $this->approvedPurchaseOrder($user);

        $raBill = app(RaBillService::class)->createDraftFromPurchaseOrder($user, $po);

        $this->assertSame('draft', $raBill->status);
        $this->assertCount(2, $raBill->items);
        $first = $raBill->items->firstWhere('display_order', 1);
        $this->assertSame('SYN-1', $first->source_snapshot['item_code']);
        $this->assertSame('2.0000', $first->source_snapshot['approved_qty']);
        $this->assertSame('100.0000', $first->source_snapshot['rate']);
        $this->assertSame('200.00', $first->source_snapshot['amount']);
        // Traceability to the live quotation line is captured without mutating it.
        $this->assertNotNull($first->quotation_line_id);
    }

    public function test_ra_numbering_increments_per_financial_year(): void
    {
        $user = $this->userWith(['quotations.view_all', 'invoices.create']);
        $po = $this->approvedPurchaseOrder($user);
        $service = app(RaBillService::class);

        $first = $service->createDraftFromPurchaseOrder($user, $po);
        $second = $service->createDraftFromPurchaseOrder($user, $po);

        $this->assertStringEndsWith('-0001', $first->ra_number);
        $this->assertStringEndsWith('-0002', $second->ra_number);
        $this->assertSame(1, $first->sequence);
        $this->assertSame(2, $second->sequence);
    }

    public function test_submit_is_permission_gated(): void
    {
        $owner = $this->userWith(['quotations.view_all', 'invoices.view', 'invoices.create', 'invoices.edit']);
        $po = $this->approvedPurchaseOrder($owner);
        $service = app(RaBillService::class);
        $raBill = $service->createDraftFromPurchaseOrder($owner, $po);
        $item = $raBill->items->firstWhere('display_order', 1);
        $billing = app(RaBillingService::class);
        $line = $billing->addMeasurement($owner, $raBill, $item->ra_billing_item_id);
        $billing->updateMeasurement($owner, $raBill, $line->id, 'count', '1');
        $raBill->refresh();

        // Without invoices.submit the route gate blocks it.
        $this->actingAs($owner)
            ->post("/invoices/{$raBill->id}/submit", ['lock_version' => $raBill->lock_version])
            ->assertForbidden();
        $this->assertSame('draft', $raBill->refresh()->status);

        // With invoices.submit the transition proceeds.
        $submitter = $this->userWith(['quotations.view_all', 'invoices.submit']);
        $this->actingAs($submitter)
            ->post("/invoices/{$raBill->id}/submit", ['lock_version' => $raBill->lock_version])
            ->assertRedirect("/invoices/{$raBill->id}");
        $this->assertSame('submitted', $raBill->refresh()->status);
    }

    // --- fixtures -------------------------------------------------------------

    /** @param array<int, string> $permissionKeys */
    private function userWith(array $permissionKeys): User
    {
        $suffix = uniqid();
        $role = Role::query()->create(['name' => 'Test '.$suffix, 'slug' => 'test-'.$suffix, 'is_super_admin' => false]);
        if ($permissionKeys !== []) {
            $role->permissions()->attach(Permission::query()->whereIn('key', $permissionKeys)->pluck('id'));
        }
        $user = User::factory()->create([
            'status' => 'active',
            'entra_tenant_id' => '11111111-1111-4111-8111-111111111111',
            'entra_object_id' => fake()->uuid(),
        ]);
        $user->roles()->attach($role->id);

        return $user;
    }

    private function grantOverride(User $user, string $key, string $decision): void
    {
        $user->permissionOverrides()->create([
            'permission_id' => Permission::query()->where('key', $key)->value('id'),
            'decision' => $decision,
            'changed_by' => $user->id,
        ]);
    }

    private function approvedPurchaseOrder(User $owner): PurchaseOrder
    {
        $client = Client::query()->create(['company_name' => 'Synthetic Client', 'is_active' => true]);
        $family = QuotationFamily::query()->create([
            'quotation_number' => 'Q-'.strtoupper(uniqid()),
            'client_id' => $client->id,
            'created_by' => $owner->id,
        ]);
        $revision = QuotationRevision::query()->create([
            'quotation_family_id' => $family->id,
            'revision_number' => 1,
            'client_id' => $client->id,
            'project_name' => 'Jetty Works',
            'location' => 'Harbour',
            'review_status' => 'approved',
            'commercial_status' => 'Submitted',
            'prepared_by' => $owner->id,
            'subtotal' => '300.00',
            'tax_amount' => '0.00',
            'grand_total' => '300.00',
        ]);
        foreach ([
            ['display_order' => 1, 'item_code' => 'SYN-1', 'title' => 'Pile', 'unit_name' => 'No.', 'quantity' => '2.0000', 'selling_rate' => '100.0000', 'amount' => '200.00'],
            ['display_order' => 2, 'item_code' => 'SYN-2', 'title' => 'Beam', 'unit_name' => 'm', 'quantity' => '1.0000', 'selling_rate' => '100.0000', 'amount' => '100.00'],
        ] as $line) {
            QuotationLine::query()->create(array_merge($line, ['quotation_revision_id' => $revision->id]));
        }

        return PurchaseOrder::query()->create([
            'client_id' => $client->id,
            'quotation_revision_id' => $revision->id,
            'po_number' => 'PO-'.strtoupper(uniqid()),
            'normalized_po_number' => 'PO-'.strtoupper(uniqid()),
            'received_date' => now()->toDateString(),
            'recorded_by' => $owner->id,
            'status' => 'approved',
            'commercial_snapshot' => [
                'quotation_number' => $family->quotation_number.'-R1',
                'project_name' => 'Jetty Works',
                'location' => 'Harbour',
                'grand_total' => '300.00',
                'lines' => [
                    ['item_code' => 'SYN-1', 'title' => 'Pile', 'description' => 'Driven pile', 'unit' => 'No.', 'quantity' => '2.0000', 'selling_rate' => '100.0000', 'amount' => '200.00'],
                    ['item_code' => 'SYN-2', 'title' => 'Beam', 'description' => 'RCC beam', 'unit' => 'm', 'quantity' => '1.0000', 'selling_rate' => '100.0000', 'amount' => '100.00'],
                ],
            ],
        ]);
    }
}
