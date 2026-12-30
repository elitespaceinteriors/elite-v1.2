<?php

namespace Tests\Feature;

use App\Models\BillingUnit;
use App\Models\Client;
use App\Models\MboqCategory;
use App\Models\MboqItem;
use App\Models\QuotationDraft;
use App\Models\QuotationFamily;
use App\Models\QuotationRevision;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\Permission;
use App\Models\User;
use App\Services\QuotationAccessService;
use App\Services\QuotationDraftService;
use App\Services\QuotationWorkflowService;
use App\Services\PurchaseOrderService;
use App\Services\QuotationNumberingService;
use App\Services\SettingsService;
use Brick\Math\BigDecimal;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\TestCase;

class QuotationWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $creator;
    private Client $client;
    private MboqItem $item;
    private QuotationDraftService $drafts;
    private QuotationWorkflowService $workflow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $superAdminRole = Role::query()->where('slug', 'super-administrator')->firstOrFail();
        $this->creator = $this->makeUser($superAdminRole);
        $this->actingAs($this->creator);
        $this->client = Client::query()->create(['company_name' => 'Synthetic Client Ltd', 'is_active' => true]);
        $category = MboqCategory::query()->firstOrFail();
        $unit = BillingUnit::query()->firstOrFail();
        $this->item = MboqItem::query()->create([
            'item_code' => 'SYN-001', 'title' => 'Synthetic desk', 'description' => 'Synthetic description',
            'category_id' => $category->id, 'unit_id' => $unit->id, 'historical_rate' => '100.0000',
            'reviewed_rate' => null, 'approval_status' => 'pending', 'rate_locked' => false,
        ]);
        $this->drafts = app(QuotationDraftService::class);
        $this->workflow = app(QuotationWorkflowService::class);
    }

    public function test_it_commits_a_snapshot_and_creates_an_immutable_revision_family(): void
    {
        [$draft, $revision] = $this->commitDraft();
        self::assertNotNull($revision->family->quotation_number);
        self::assertStringEndsWith('-R0', app(\App\Services\QuotationNumberingService::class)->display($revision->family, $revision->revision_number));
        self::assertTrue(BigDecimal::of((string) $revision->lines()->firstOrFail()->selling_rate)->isEqualTo('100'));
        self::assertTrue($revision->has_unapproved_rates);
        self::assertSame('pending', $revision->lines()->firstOrFail()->rate_approval_status);
        self::assertNull($this->item->fresh()->reviewed_rate);
        self::assertSame('pending', $this->item->fresh()->approval_status);
        self::assertSame(0, $this->item->rates()->count());
        $this->get(route('mboq.details', ['itemId' => $this->item->id]))
            ->assertOk();
        self::assertSame('100.00', (string) $revision->subtotal);
        self::assertSame('18.00', (string) $revision->tax_amount);
        self::assertSame('118.00', (string) $revision->grand_total);

        $this->workflow->submitForReview($this->creator, $revision);
        $reviewer = $this->makeUser(Role::query()->where('slug', 'super-administrator')->firstOrFail());
        $revision = $this->workflow->approve($reviewer, $revision, 'Approve the synthetic quotation rates.');
        self::assertSame('approved', $revision->lines()->firstOrFail()->rate_approval_status);
        self::assertFalse($revision->has_unapproved_rates);
        self::assertTrue(BigDecimal::of((string) $this->item->fresh()->reviewed_rate)->isEqualTo('100'));
        self::assertSame('approved', $this->item->fresh()->approval_status);
        $rateHistory = $this->item->rates()->where('review_status', 'approved')->firstOrFail();
        self::assertSame($revision->lines()->firstOrFail()->id, $rateHistory->quotation_line_id);
        self::assertSame($revision->id, $rateHistory->quotationLine->revision->id);
        $this->get(route('mboq.details', ['itemId' => $this->item->id]))
            ->assertOk()
            ->assertSee(route('quotations.show', $revision), false)
            ->assertSee($revision->family->quotation_number.'-R0');

        // Changing the master item later cannot mutate this revision snapshot.
        $this->item->update(['title' => 'Changed master item', 'historical_rate' => '999.0000']);
        self::assertSame('Synthetic desk', $revision->fresh()->lines()->firstOrFail()->title);
        self::assertTrue(BigDecimal::of((string) $revision->fresh()->lines()->firstOrFail()->selling_rate)->isEqualTo('100'));
        self::assertSame($revision->id, $this->workflow->commitDraft($this->creator, $draft, $draft->lock_version)->id);
    }

    public function test_category_description_can_be_edited_in_the_draft_and_kept_in_the_revision_snapshot(): void
    {
        $category = $this->item->category;
        $component = Livewire::actingAs($this->creator)->test(\App\Livewire\QuotationEditor::class)
            ->set('payload.client_id', $this->client->id)
            ->set('payload.subject', 'Synthetic category description edit')
            ->set('payload.lines', [[
                'mboq_item_id' => $this->item->id,
                'category_id' => $category->id,
                'unit_id' => $this->item->unit_id,
                'item_code' => $this->item->item_code,
                'title' => $this->item->title,
                'description' => $this->item->description,
                'category_name' => $category->name,
                'category_description' => $category->description,
                'unit_name' => $this->item->unit->label,
                'rate_approval_status' => 'pending',
                'quantity' => '1.00',
                'selling_rate' => '100.00',
                'custom_values' => [],
                'custom_images' => [],
            ]])
            ->call('updateCategoryDescription', 0, 'Edited quotation category description')
            ->assertHasNoErrors()
            ->assertSet('payload.lines.0.category_description', 'Edited quotation category description');

        $draft = QuotationDraft::query()->findOrFail($component->get('draftId'));
        $revision = $this->workflow->commitDraft($this->creator, $draft, $draft->lock_version);

        self::assertSame('Edited quotation category description', $revision->lines()->firstOrFail()->category_description);
        self::assertSame($category->description, $category->fresh()->description, 'Editing a quotation category description must not change the MBOQ category.');
    }

    public function test_custom_columns_can_be_renamed_and_removed_with_their_values(): void
    {
        $component = Livewire::actingAs($this->creator)->test(\App\Livewire\QuotationEditor::class)
            ->set('payload.custom_columns', [['label' => 'ASD', 'value_type' => 'text'], ['label' => 'Photo', 'value_type' => 'image']])
            ->set('payload.lines', [[
                'mboq_item_id' => $this->item->id,
                'category_id' => $this->item->category_id,
                'unit_id' => $this->item->unit_id,
                'item_code' => $this->item->item_code,
                'title' => $this->item->title,
                'description' => $this->item->description,
                'category_name' => $this->item->category->name,
                'category_description' => $this->item->category->description,
                'unit_name' => $this->item->unit->label,
                'quantity' => '1.00',
                'selling_rate' => '100.00',
                'custom_values' => [0 => 'Keep me', 1 => 'image-path.jpg'],
                'custom_images' => [],
            ]])
            ->call('renameCustomColumn', 0, 'Reference')
            ->assertHasNoErrors()
            ->assertSet('payload.custom_columns.0.label', 'Reference')
            ->call('removeCustomColumn', 0)
            ->assertHasNoErrors()
            ->assertSet('payload.custom_columns.0.label', 'Photo')
            ->assertSet('payload.lines.0.custom_values.0', 'image-path.jpg');
    }

    public function test_pending_save_keeps_a_draft_and_completed_save_submits_for_review(): void
    {
        $component = Livewire::actingAs($this->creator)->test(\App\Livewire\QuotationEditor::class)
            ->set('payload.client_id', $this->client->id)
            ->set('payload.tax_percent', '5')
            ->set('payload.lines', [[
                'mboq_item_id' => $this->item->id,
                'item_code' => $this->item->item_code,
                'title' => $this->item->title,
                'description' => $this->item->description,
                'category_name' => $this->item->category->name,
                'unit_name' => $this->item->unit->name,
                'rate_approval_status' => $this->item->approval_status,
                'quantity' => '1.0000',
                'selling_rate' => '100.0000',
                'custom_values' => [],
                'custom_images' => [],
            ]]);

        $draftId = $component->get('draftId');
        $component->call('saveQuotation')->assertHasNoErrors();
        self::assertNull(QuotationDraft::query()->findOrFail($draftId)->committed_revision_id);

        $component->set('completionMode', 'completed')->call('saveQuotation')
            ->assertSet('showSubmitConfirmation', true)
            ->assertSee('Would you really like to submit for review?');
        self::assertNull(QuotationDraft::query()->findOrFail($draftId)->committed_revision_id);

        $component->call('cancelSubmitConfirmation')->assertSet('showSubmitConfirmation', false);
        self::assertNull(QuotationDraft::query()->findOrFail($draftId)->committed_revision_id);

        $component->call('saveQuotation')->assertSet('showSubmitConfirmation', true)
            ->call('confirmSubmitQuotation')->assertRedirect();
        $revision = QuotationRevision::query()->whereHas('family', fn ($query) => $query->where('client_id', $this->client->id))->firstOrFail();
        $component->assertRedirect(route('quotations.show', $revision));
        self::assertSame($revision->id, QuotationDraft::query()->findOrFail($draftId)->committed_revision_id);
        self::assertSame('submitted', $revision->review_status);
    }

    public function test_quotation_draft_numeric_inputs_are_hydrated_to_two_decimal_places(): void
    {
        $draft = $this->drafts->create($this->creator);
        $payload = $draft->payload;
        $payload['tax_percent'] = '0.0000';
        $payload['lines'] = [[
            'mboq_item_id' => $this->item->id,
            'item_code' => $this->item->item_code,
            'title' => $this->item->title,
            'category_name' => $this->item->category->name,
            'unit_name' => $this->item->unit->label,
            'quantity' => '1.0000',
            'selling_rate' => '6500.0000',
            'custom_values' => [],
            'custom_images' => [],
        ]];
        $draft->forceFill(['payload' => $payload])->save();

        Livewire::actingAs($this->creator)
            ->test(\App\Livewire\QuotationEditor::class, ['draftId' => $draft->id])
            ->assertSet('payload.tax_percent', '0.00')
            ->assertSet('payload.lines.0.quantity', '1.00')
            ->assertSet('payload.lines.0.selling_rate', '6500.00')
            // Autosave must not reformat a value the user may still be typing.
            ->set('payload.lines.0.selling_rate', '1')
            ->call('autosave')
            ->assertSet('payload.lines.0.selling_rate', '1');
    }

    public function test_selected_custom_line_category_is_carried_into_the_committed_catalog_item(): void
    {
        $category = MboqCategory::query()->firstOrFail();
        $component = Livewire::actingAs($this->creator)->test(\App\Livewire\QuotationEditor::class)
            ->set('payload.client_id', $this->client->id)
            ->set('payload.lines', [[
                'mboq_item_id' => null,
                'category_id' => null,
                'category_name' => '',
                'title' => 'Synthetic custom quotation line',
                'description' => 'Synthetic line specification',
                'quantity' => '1.00',
                'selling_rate' => '125.00',
                'custom_values' => [],
                'custom_images' => [],
            ]])
            ->set('payload.lines.0.category_id', (string) $category->id)
            ->assertSet('payload.lines.0.category_name', $category->name)
            ->set('completionMode', 'completed')
            ->call('saveQuotation')
            ->assertSet('showSubmitConfirmation', true)
            ->call('confirmSubmitQuotation')
            ->assertHasNoErrors()
            ->assertRedirect();

        $createdItem = MboqItem::query()->where('title', 'Synthetic custom quotation line')->firstOrFail();
        self::assertSame($category->id, $createdItem->category_id);
    }

    public function test_custom_line_category_name_recovers_a_missing_category_id_when_submitting(): void
    {
        $category = MboqCategory::query()->firstOrFail();
        $draft = $this->drafts->create($this->creator);
        $payload = $this->drafts->emptyPayload();
        $payload['client_id'] = $this->client->id;
        $payload['lines'] = [[
            'mboq_item_id' => null,
            'category_id' => null,
            'category_name' => $category->name,
            'title' => 'Synthetic recovered category line',
            'description' => 'Synthetic line specification',
            'quantity' => '1.00',
            'selling_rate' => '125.00',
        ]];
        $draft = $this->drafts->save($this->creator, $draft, $draft->lock_version, $payload);

        $revision = $this->workflow->commitDraft($this->creator, $draft, $draft->lock_version);

        $createdItem = MboqItem::query()->where('title', 'Synthetic recovered category line')->firstOrFail();
        self::assertSame($category->id, $createdItem->category_id);
        self::assertSame($createdItem->id, $revision->lines()->firstOrFail()->mboq_item_id);
    }

    public function test_submitted_quotation_line_editor_updates_the_current_quotation_in_place(): void
    {
        [, $revision] = $this->commitDraft();
        $revision->forceFill(['review_status' => 'submitted'])->save();
        $category = MboqCategory::query()->firstOrFail();
        $revisionNumber = $revision->revision_number;
        $familyRevisionCount = $revision->family->revisions()->count();

        $component = Livewire::actingAs($this->creator)->test(\App\Livewire\QuotationLineInlineEditor::class, ['revision' => $revision])
            ->assertSet('editing', false)
            ->assertDontSee('wire:click="openCatalogModal"', false)
            ->assertDontSee('wire:click="addLine"', false)
            ->call('startEditing')
            ->assertSee('wire:click="openCatalogModal"', false)
            ->assertSee('wire:click="addLine"', false)
            ->call('openCatalogModal')
            ->call('addCatalogItem', $this->item->id)
            ->assertSet('showCatalogModal', false)
            ->call('addLine')
            ->set('lines.0.title', 'Updated synthetic desk')
            ->set('lines.2.title', 'Synthetic added custom line')
            ->set('lines.2.description', 'Synthetic custom specification')
            ->set('lines.2.category_id', (string) $category->id)
            ->set('lines.2.unit_id', (string) $this->item->unit_id)
            ->set('lines.2.selling_rate', '75.00')
            ->assertSee('Update line items')
            ->assertDontSee('Prepare revision')
            ->assertSee('275.00')
            ->assertSee('49.50')
            ->assertSee('324.50')
            ->set('lines.2.selling_rate', '')
            ->assertSee('236.00')
            ->set('lines.2.selling_rate', '75.00')
            ->call('saveChanges')
            ->assertHasNoErrors()
            ->assertSet('editing', false);

        $revision->refresh()->load('lines');
        self::assertSame($revisionNumber, $revision->revision_number);
        self::assertTrue(BigDecimal::of((string) $revision->grand_total)->isEqualTo('324.50'));
        self::assertSame('submitted', $revision->review_status);
        self::assertSame($familyRevisionCount, $revision->family->revisions()->count());
        self::assertSame('Updated synthetic desk', $revision->lines->firstOrFail()->title);
        self::assertCount(3, $revision->lines);
        self::assertSame(0, QuotationDraft::query()->where('source_revision_id', $revision->id)->whereNull('committed_revision_id')->count());
        $createdItem = MboqItem::query()->where('title', 'Synthetic added custom line')->firstOrFail();
        self::assertSame($category->id, $createdItem->category_id);
        self::assertSame('pending', $createdItem->approval_status);
        self::assertSame($createdItem->id, $revision->lines()->where('title', 'Synthetic added custom line')->value('mboq_item_id'));
    }

    public function test_line_items_are_editable_only_while_submitted(): void
    {
        [, $revision] = $this->commitDraft();
        foreach (['draft', 'returned', 'approved', 'po_received'] as $status) {
            $revision->forceFill(['review_status' => $status])->save();
            Livewire::actingAs($this->creator)->test(\App\Livewire\QuotationLineInlineEditor::class, ['revision' => $revision->fresh()])
                ->assertDontSee('Edit items')
                ->call('startEditing')
                ->assertForbidden();
        }

        $revision->forceFill(['review_status' => 'submitted'])->save();
        $editor = Livewire::actingAs($this->creator)->test(\App\Livewire\QuotationLineInlineEditor::class, ['revision' => $revision->fresh()])
            ->assertSee('Edit items')
            ->call('startEditing')
            ->set('lines.0.quantity', '5');
        $revision->forceFill(['review_status' => 'approved'])->save();
        $editor->call('saveChanges');
        self::assertTrue(BigDecimal::of((string) $revision->fresh()->grand_total)->isEqualTo('118'));
    }

    public function test_purchase_order_list_shows_the_po_total_including_gst(): void
    {
        [, $revision] = $this->commitDraft();
        $revision->forceFill(['review_status' => 'approved'])->save();
        $this->creator->roles()->firstOrFail()->permissions()->syncWithoutDetaching([Permission::query()->where('key', 'add_po_details')->value('id')]);
        app(\App\Auth\PermissionResolver::class)->forget();
        $order = app(PurchaseOrderService::class)->record($this->creator, $revision->fresh(), 'SYN-PO-GST', now()->toDateString(), UploadedFile::fake()->create('customer-po.pdf', 20, 'application/pdf'), '1000.00', '18', false);

        $this->get(route('purchase-orders.index'))->assertOk()
            ->assertSee('PO total (incl. GST)')->assertSee('1,180.00')->assertDontSee('118.00');
        $order->forceFill(['po_total_value' => null])->save();
        $this->get(route('purchase-orders.index'))->assertOk()->assertDontSee('1,180.00');
    }

    public function test_editing_a_draft_po_updates_its_value_and_gst(): void
    {
        [, $revision] = $this->commitDraft();
        $revision->forceFill(['review_status' => 'approved'])->save();
        $this->creator->roles()->firstOrFail()->permissions()->syncWithoutDetaching(Permission::query()->whereIn('key', ['add_po_details', 'edit_po_details', 'view_po_details'])->pluck('id'));
        app(\App\Auth\PermissionResolver::class)->forget();
        $order = app(PurchaseOrderService::class)->record($this->creator, $revision->fresh(), 'SYN-PO-EDIT', '2026-12-01', UploadedFile::fake()->create('customer-po.pdf', 20, 'application/pdf'), '1000.00', '18', false);
        $show = route('purchase-orders.show', $order);
        $update = route('purchase-orders.details.update', $order);
        $form = ['po_number' => 'SYN-PO-EDIT', 'received_date' => '02/12/2026', 'po_value' => '1180.00', 'gst_percentage' => '18', 'gst_included' => '1'];

        $this->get($show)->assertOk()->assertSee('Purchase Order Value')->assertSee('id="po-date-picker-trigger"', false)
            ->assertSee('value="1000.00"', false)->assertSee('Save PO Details')->assertDontSee('Submit PO Details');

        $this->from($show)->put($update, $form)->assertRedirect($show)->assertSessionHasNoErrors();
        $order->refresh();
        self::assertSame(['1180.00', '18.00', true, '1000.00', '180.00', '1180.00'], [$order->po_value, $order->gst_percentage, $order->gst_included, $order->po_subtotal, $order->po_gst_amount, $order->po_total_value]);
        self::assertSame('2026-12-02', $order->received_date->format('Y-m-d'));
        self::assertSame('customer-po.pdf', $order->customer_attachment_name);

        $this->from($show)->put($update, array_replace($form, ['po_value' => '', 'gst_percentage' => '12']))->assertSessionHasErrors(['po_value', 'gst_percentage']);
        $this->followingRedirects()->from($show)->put($update, array_replace($form, ['po_value' => '']))->assertOk()
            ->assertSee('x-init="$el.showModal()"', false)->assertSee('Please correct these fields');
        // A stored non-standard rate stays selectable for that PO.
        $order->forceFill(['gst_percentage' => '12.00'])->save();
        $this->get($show)->assertSee('<option value="12"', false);
        $this->from($show)->put($update, array_replace($form, ['po_value' => '100', 'gst_percentage' => '12', 'gst_included' => '0']))->assertSessionHasNoErrors();
        self::assertSame('112.00', $order->fresh()->po_total_value);

        $order->forceFill(['status' => 'submitted'])->save();
        $this->from($show)->put($update, $form)->assertSessionHasErrors('status');
        self::assertSame('112.00', $order->fresh()->po_total_value);
    }

    public function test_approving_authority_can_edit_submitted_po_lines_only_when_they_match_the_po_value(): void
    {
        [, $revision] = $this->commitDraft();
        $revision->forceFill(['review_status' => 'approved'])->save();
        $adminRole = $this->creator->roles()->firstOrFail();
        $adminRole->permissions()->syncWithoutDetaching(Permission::query()->whereIn('key', ['add_po_details', 'edit_po_details', 'view_po_details', 'submit_po_for_approval', 'approve_po'])->pluck('id'));
        $adminRole->permissions()->detach(Permission::query()->where('key', 'self_approve_po')->value('id'));
        app(\App\Auth\PermissionResolver::class)->forget();
        $service = app(PurchaseOrderService::class);
        $order = $service->record($this->creator, $revision->fresh(), 'SYN-PO-APPROVER', now()->toDateString(), UploadedFile::fake()->create('customer-po.pdf', 20, 'application/pdf'), '1000.00', '18', false);
        $order = $service->saveLineReconciliation($this->creator, $order, [['unit' => 'No.', 'quantity' => '10', 'rate' => '100']]);
        $order = $service->transition($this->creator, $order, 'submit');
        $show = route('purchase-orders.show', $order);
        $edit = route('purchase-orders.show', [$order, 'edit_lines' => 1]);
        $update = route('purchase-orders.reconciliation.update', $order);
        $lines = fn (string $quantity, string $rate): array => ['line_reconciliation' => [['unit' => 'No.', 'quantity' => $quantity, 'rate' => $rate]]];

        // The preparer cannot edit after submission without self-approval permission.
        $this->get($edit)->assertOk()->assertDontSee('Edit line items')->assertDontSee('id="po-reconciliation-form"', false);
        $this->put($update, $lines('20', '50'))->assertForbidden();

        $approver = $this->makeUser($adminRole);
        $this->actingAs($approver);
        $this->get($show)->assertOk()->assertSee('Edit line items')->assertDontSee('id="po-reconciliation-form"', false);
        $this->get($edit)->assertOk()->assertSee('id="po-reconciliation-form"', false)->assertSee('Save line items');

        $this->from($edit)->put($update, $lines('10', '99'))->assertRedirect($edit)->assertSessionHasErrors('line_reconciliation');
        $this->from($edit)->put($update, $lines('10', ''))->assertSessionHasErrors('line_reconciliation');
        self::assertSame('100', $order->fresh()->line_reconciliation[0]['rate']);

        $this->from($edit)->put($update, $lines('20', '50'))->assertRedirect($show)->assertSessionHasNoErrors();
        self::assertSame(['20', '50', 'submitted'], [$order->fresh()->line_reconciliation[0]['quantity'], $order->fresh()->line_reconciliation[0]['rate'], $order->fresh()->status]);

        $service->transition($approver, $order->fresh(), 'approve');
        $this->get($edit)->assertOk()->assertDontSee('Edit line items')->assertDontSee('id="po-reconciliation-form"', false);
        $this->from($show)->put($update, $lines('10', '100'))->assertSessionHasErrors('line_reconciliation');
        self::assertSame('50', $order->fresh()->line_reconciliation[0]['rate']);
    }

    public function test_revision_draft_with_four_decimal_stored_tax_can_be_saved(): void
    {
        [, $revision] = $this->commitDraft();
        $revision->forceFill(['review_status' => 'approved'])->save();
        $draft = $this->drafts->revise($this->creator, $revision, 'Synthetic revision');
        $payload = ['tax_percent' => '18.0000'] + $draft->payload;
        foreach ($payload['lines'] as &$line) {
            $line['quantity'] = '1.00';
            $line['selling_rate'] = '100.00';
        }
        unset($line);
        $saved = $this->drafts->save($this->creator, $draft, $draft->lock_version, $payload);
        self::assertSame('18.00', $saved->payload['tax_percent']);

        $this->expectException(ValidationException::class);
        $this->drafts->save($this->creator, $saved, $saved->lock_version, ['tax_percent' => '18.1250'] + $saved->payload);
    }

    public function test_draft_delete_selection_deletes_only_editable_uncommitted_drafts(): void
    {
        $first = $this->drafts->create($this->creator);
        $second = $this->drafts->create($this->creator);

        $this->post(route('quotations.drafts.delete-selected'), ['draft_ids' => [$first->id, $second->id]])
            ->assertRedirect()
            ->assertSessionHas('status', 'Selected draft quotations deleted.');

        self::assertDatabaseMissing('quotation_drafts', ['id' => $first->id]);
        self::assertDatabaseMissing('quotation_drafts', ['id' => $second->id]);
    }

    public function test_quotation_create_reopens_the_last_accessible_draft_without_creating_another(): void
    {
        $draft = $this->drafts->create($this->creator);
        $this->withSession(['quotation.last_opened_draft_id' => $draft->id]);

        $component = Livewire::actingAs($this->creator)->test(\App\Livewire\QuotationEditor::class);

        self::assertSame($draft->id, $component->get('draftId'));
        self::assertSame(1, QuotationDraft::query()->whereNull('committed_revision_id')->count());
    }

    public function test_new_working_draft_gets_a_visible_reserved_quotation_number(): void
    {
        $draft = $this->drafts->create($this->creator)->load('family');

        self::assertNotNull($draft->family?->quotation_number);
        self::assertSame(1, QuotationFamily::query()->count());
        Livewire::actingAs($this->creator)->test(\App\Livewire\QuotationEditor::class, ['draftId' => $draft->id])
            ->assertSee($draft->family->quotation_number);
    }

    public function test_all_quotations_register_includes_drafts_and_working_drafts_listing_is_removed(): void
    {
        $selectedClientDraft = $this->drafts->create($this->creator);
        $payload = $selectedClientDraft->payload;
        $payload['client_id'] = $this->client->id;
        $payload['subject'] = 'Client linked filter subject';
        $this->drafts->save($this->creator, $selectedClientDraft, $selectedClientDraft->lock_version, $payload);
        $response = $this->get(route('quotations.saved', ['status' => 'draft']));
        $response->assertOk()
            ->assertSee('All Quotations')
            ->assertSee($selectedClientDraft->family()->value('quotation_number'));
        $this->get('/quotations/drafts')->assertNotFound();
    }

    public function test_create_new_saves_the_current_draft_before_opening_a_new_one(): void
    {
        $draft = $this->drafts->create($this->creator);
        $component = Livewire::actingAs($this->creator)->test(\App\Livewire\QuotationEditor::class, ['draftId' => $draft->id])
            ->set('payload.project_name', 'Saved before next draft')
            ->call('createNewDraft')
            ->assertHasNoErrors();
        $newDraft = QuotationDraft::query()->latest('id')->firstOrFail();
        $component->assertRedirect(route('quotations.draft', $newDraft));

        self::assertSame('Saved before next draft', $draft->fresh()->payload['project_name']);
        self::assertSame(2, QuotationDraft::query()->whereNull('committed_revision_id')->count());
        self::assertNotSame($draft->id, $newDraft->id);
    }

    public function test_quotation_editor_uses_a_client_search_and_removes_redundant_scope_fields(): void
    {
        Livewire::actingAs($this->creator)->test(\App\Livewire\QuotationEditor::class)
            ->assertSee('Search or enter a client name')
            ->assertSee('Internal remarks')
            ->assertDontSee('Inclusions / exclusions')
            ->assertDontSee('>Exclusions<')
            ->assertSee('Item / specification')
            ->assertSee('Rate')
            ->assertSee('State')
            ->assertSee('Add');
    }

    public function test_quotation_editor_autocompletes_existing_client_and_creates_unknown_client_from_typed_name(): void
    {
        $component = Livewire::actingAs($this->creator)->test(\App\Livewire\QuotationEditor::class)
            ->set('clientSearch', 'Synthetic Client')
            ->assertSee('Synthetic Client Ltd');

        $component->call('selectExistingClient', $this->client->id)
            ->assertSet('payload.client_id', $this->client->id)
            ->assertSet('clientSearch', $this->client->company_name);

        $component->set('clientSearch', 'Fresh Autocreated Client Ltd')
            ->call('createClientFromSearch')
            ->assertSet('payload.client_id', Client::query()->where('company_name', 'Fresh Autocreated Client Ltd')->value('id'));

        self::assertSame(1, Client::query()->where('company_name', 'Fresh Autocreated Client Ltd')->count());
    }

    public function test_saving_quote_automatically_creates_unmatched_typed_client(): void
    {
        $component = Livewire::actingAs($this->creator)->test(\App\Livewire\QuotationEditor::class)
            ->set('clientSearch', 'Client Created During Quote Save Ltd')
            ->set('payload.lines', [[
                'mboq_item_id' => $this->item->id,
                'item_code' => $this->item->item_code,
                'title' => $this->item->title,
                'description' => $this->item->description,
                'category_name' => $this->item->category->name,
                'unit_name' => $this->item->unit->name,
                'rate_approval_status' => $this->item->approval_status,
                'quantity' => '1.0000',
                'selling_rate' => '100.0000',
                'custom_values' => [],
                'custom_images' => [],
            ]]);

        $component->set('completionMode', 'completed')
            ->call('saveQuotation')
            ->call('confirmSubmitQuotation')
            ->assertRedirect();
        $client = Client::query()->where('company_name', 'Client Created During Quote Save Ltd')->firstOrFail();
        self::assertDatabaseHas('quotation_families', ['client_id' => $client->id]);
    }

    public function test_configured_required_quotation_fields_are_autosaved_and_snapshotted_on_commit(): void
    {
        $fieldId = 'a1b2c3d4e5f6';
        app(\App\Services\ModuleConfigurationService::class)->update('quotations', [
            'label' => 'Quotations',
            'description' => 'Quotation form test.',
            'is_enabled' => true,
            'custom_fields' => [[
                'id' => $fieldId,
                'label' => 'Project code',
                'type' => 'text',
                'required' => true,
                'options' => [],
            ]],
        ]);

        $component = Livewire::actingAs($this->creator)->test(\App\Livewire\QuotationEditor::class)
            ->assertSee('Project code *')
            ->set('clientSearch', $this->client->company_name)
            ->call('selectExistingClient', $this->client->id)
            ->set('customValues.'.$fieldId, 'PRJ-TEST-01')
            ->set('payload.lines', [[
                'mboq_item_id' => $this->item->id,
                'item_code' => $this->item->item_code,
                'title' => $this->item->title,
                'description' => $this->item->description,
                'category_name' => $this->item->category->name,
                'unit_name' => $this->item->unit->name,
                'rate_approval_status' => $this->item->approval_status,
                'quantity' => '1.0000',
                'selling_rate' => '100.0000',
                'custom_values' => [],
                'custom_images' => [],
            ]]);

        $component->set('completionMode', 'completed')
            ->call('saveQuotation')
            ->call('confirmSubmitQuotation')
            ->assertRedirect();
        $revision = QuotationRevision::query()->whereHas('family', fn ($query) => $query->where('client_id', $this->client->id))->firstOrFail();
        self::assertSame('PRJ-TEST-01', $revision->custom_fields[$fieldId]);
        $this->get(route('quotations.show', $revision))->assertOk()->assertSee('Project code')->assertSee('PRJ-TEST-01');
    }

    public function test_quotation_builtin_fields_follow_module_visibility_order_and_required_settings(): void
    {
        app(\App\Services\ModuleConfigurationService::class)->update('quotations', [
            'label' => 'Quotations',
            'description' => 'Quotation form test.',
            'is_enabled' => true,
            'field_settings' => [
                'client' => ['label' => 'Customer', 'visible' => true, 'required' => true, 'order' => 0],
                'subject' => ['label' => 'Scope brief', 'visible' => true, 'required' => true, 'order' => 1],
                'project_name' => ['label' => 'Project title', 'visible' => true, 'required' => false, 'order' => 2],
                'location' => ['label' => 'Location', 'visible' => false, 'required' => false, 'order' => 3],
            ],
            'custom_fields' => [],
        ]);

        $component = Livewire::actingAs($this->creator)->test(\App\Livewire\QuotationEditor::class)
            ->assertSeeInOrder(['Scope brief *', 'Project title'])
            ->assertDontSee('wire:model.live.debounce.700ms="payload.location"');

        $component->set('clientSearch', $this->client->company_name)
            ->call('selectExistingClient', $this->client->id)
            ->set('payload.lines', [[
                'mboq_item_id' => $this->item->id,
                'item_code' => $this->item->item_code,
                'title' => $this->item->title,
                'description' => $this->item->description,
                'category_name' => $this->item->category->name,
                'unit_name' => $this->item->unit->name,
                'rate_approval_status' => $this->item->approval_status,
                'quantity' => '1.0000',
                'selling_rate' => '100.0000',
                'custom_values' => [],
                'custom_images' => [],
            ]])
            ->set('completionMode', 'completed')
            ->call('saveQuotation')
            ->call('confirmSubmitQuotation')
            ->assertHasErrors(['subject']);

        self::assertSame(0, QuotationRevision::query()->count());
    }

    public function test_locked_item_rate_blocks_quote_commit_without_partial_writes(): void
    {
        $this->item->update(['rate_locked' => true]);
        $draft = $this->drafts->create($this->creator);
        $payload = $draft->payload;
        $payload['client_id'] = $this->client->id;
        $payload['lines'] = [[
            'mboq_item_id' => $this->item->id, 'item_code' => $this->item->item_code,
            'title' => $this->item->title, 'quantity' => '1.00', 'selling_rate' => '100.00',
        ]];
        $draft = $this->drafts->save($this->creator, $draft, $draft->lock_version, $payload);

        try {
            $this->workflow->commitDraft($this->creator, $draft, $draft->lock_version);
            self::fail('A manually locked rate must prevent a quote from changing the catalog rate.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('lines.0.mboq_item_id', $exception->errors());
        }

        self::assertDatabaseMissing('quotation_families', ['client_id' => $this->client->id]);
        self::assertNull($draft->fresh()->committed_revision_id);
        self::assertNull($this->item->fresh()->reviewed_rate);
        self::assertSame('pending', $this->item->fresh()->approval_status);
        self::assertSame(0, $this->item->rates()->count());
    }

    public function test_revision_copies_a_committed_snapshot_and_keeps_previous_revision(): void
    {
        [, $original] = $this->commitDraft();
        $this->workflow->submitForReview($this->creator, $original);
        $reviewer = $this->makeUser(Role::query()->where('slug', 'super-administrator')->firstOrFail());
        $original = $this->workflow->approve($reviewer, $original, 'Approve before creating a numbered revision.');
        $this->item->update(['title' => 'Changed master item', 'historical_rate' => '999.0000']);
        $draft = $this->drafts->revise($this->creator, $original, 'Client requested a revision');
        self::assertSame('Synthetic desk', $draft->payload['lines'][0]['title']);
        self::assertTrue(BigDecimal::of((string) $draft->payload['lines'][0]['selling_rate'])->isEqualTo('100'));

        $draft = $this->drafts->save($this->creator, $draft, $draft->lock_version, $draft->payload);
        $revision = $this->workflow->commitDraft($this->creator, $draft, $draft->lock_version);

        self::assertSame(1, $revision->revision_number);
        self::assertSame($original->id, $revision->source_revision_id);
        self::assertTrue(BigDecimal::of((string) $original->fresh()->lines()->firstOrFail()->selling_rate)->isEqualTo('100'));
    }

    public function test_unapproved_quotation_cannot_create_a_new_numbered_revision(): void
    {
        [, $revision] = $this->commitDraft();
        $this->workflow->submitForReview($this->creator, $revision);

        try {
            $this->drafts->revise($this->creator, $revision->fresh(), 'Not approved yet.');
            self::fail('A submitted quotation must not receive a new revision number.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            self::assertSame(409, $exception->getStatusCode());
        }
    }

    public function test_pending_historical_rate_warns_and_policy_controls_issue_not_approval(): void
    {
        // The seeded Super Administrator is granted self-approval. Remove that
        // grant here so this test exercises the default-deny configuration.
        $ownApprovalPermission = \App\Models\Permission::query()->where('key', 'quotations.approve_own')->firstOrFail();
        Role::query()->where('slug', 'super-administrator')->firstOrFail()
            ->permissions()->detach($ownApprovalPermission->id);
        app(\App\Auth\PermissionResolver::class)->forget();

        [, $revision] = $this->commitDraft();
        $this->workflow->submitForReview($this->creator, $revision);

        try {
            $this->workflow->approve($this->creator, $revision, null);
            self::fail('Self-approval must be denied by default.');
        } catch (\Illuminate\Auth\Access\AuthorizationException) {
            self::assertTrue(true);
        }

        $reviewer = $this->makeUser(Role::query()->where('slug', 'super-administrator')->firstOrFail());
        $this->actingAs($reviewer);
        $approved = $this->workflow->approve($reviewer, $revision, 'Rates warned and accepted under the default policy.');
        self::assertSame('approved', $approved->review_status);
        self::assertFalse($approved->has_unapproved_rates);
        self::assertStringNotContainsString('Warning', (string) $approved->history()->latest('id')->value('remark'));

        // The approved catalog rate clears the issue-time rate restriction.
        app(SettingsService::class)->set('commercial.require_approved_rates_for_issue', true);
        $issued = $this->workflow->changeCommercialStatus($reviewer, $approved, 'Submitted', null);
        self::assertSame('Submitted', $issued->commercial_status);
    }

    public function test_returned_quotation_can_be_corrected_resubmitted_and_marked_po_received_after_approval(): void
    {
        [, $revision] = $this->commitDraft();
        $this->workflow->submitForReview($this->creator, $revision);
        $reviewer = $this->makeUser(Role::query()->where('slug', 'super-administrator')->firstOrFail());
        $returned = $this->workflow->returnForCorrection($reviewer, $revision, 'Please correct the subject.');
        self::assertSame('returned', $returned->review_status);

        $correction = $this->drafts->revise($this->creator, $returned, 'Correcting reviewer feedback.');
        $payload = $correction->payload;
        $payload['subject'] = 'Corrected synthetic subject';
        $correction = $this->drafts->save($this->creator, $correction, $correction->lock_version, $payload);
        $resubmitted = $this->workflow->commitDraft($this->creator, $correction, $correction->lock_version);
        self::assertSame('draft', $resubmitted->review_status);
        self::assertSame($revision->id, $resubmitted->id);
        self::assertSame($revision->revision_number, $resubmitted->revision_number);
        self::assertSame(1, $revision->family->revisions()->count());
        self::assertSame('Corrected synthetic subject', $resubmitted->subject);
        $this->workflow->submitForReview($this->creator, $resubmitted);
        self::assertSame('submitted', $resubmitted->fresh()->review_status);

        $this->actingAs($this->creator)->get(route('quotations.show', $resubmitted->fresh()))
            ->assertOk()->assertSee('Submitted');
        $this->actingAs($reviewer)->get(route('quotations.saved'))
            ->assertOk()->assertSee('Waiting for Approval');

        $approved = $this->workflow->approve($reviewer, $resubmitted->fresh(), 'Corrected and approved.');
        app(\App\Services\ModuleConfigurationService::class)->update('purchase_orders', [
            'label' => 'Purchase Orders', 'description' => 'Disabled for legacy workflow assertion.', 'is_enabled' => false,
            'custom_fields' => [], 'field_settings' => [],
        ]);
        $this->actingAs($this->creator);
        $this->workflow->markPoReceived($this->creator, $approved);
        self::assertSame('po_received', $approved->fresh()->review_status);
    }

    public function test_self_approval_can_be_enabled_and_number_series_locks_after_allocation(): void
    {
        app(SettingsService::class)->set('commercial.allow_self_approval', true);
        [, $revision] = $this->commitDraft();
        $this->workflow->submitForReview($this->creator, $revision);
        $approved = $this->workflow->approve($this->creator, $revision, 'Self-approval explicitly enabled for this test.');
        self::assertSame('approved', $approved->review_status);

        $series = $revision->family->numberSeries;
        self::assertNotNull($series->first_allocated_at);
        $this->expectException(ValidationException::class);
        app(\App\Services\QuotationNumberingService::class)->updateSeries($this->creator, $series, 'QT-NEW', 1, true);
    }

    public function test_only_approved_quotations_show_and_allow_document_downloads(): void
    {
        [, $revision] = $this->commitDraft();
        $this->get(route('quotations.saved'))->assertOk()->assertDontSee('Download quotation');
        $this->get(route('quotations.download', [$revision, 'pdf']))->assertForbidden();

        $this->workflow->submitForReview($this->creator, $revision);
        $approved = $this->workflow->approve($this->creator, $revision, 'Approved for the synthetic download test.');

        $this->get(route('quotations.saved'))->assertOk()->assertSee('Download quotation');
        $this->get(route('quotations.download', [$approved, 'pdf']))->assertOk();
    }

    public function test_customer_po_captures_exact_approved_revision_and_amendments_are_audited(): void
    {
        [, $revision] = $this->commitDraft();
        $reviewer = $this->makeUser(Role::query()->where('slug', 'super-administrator')->firstOrFail());
        $this->workflow->submitForReview($this->creator, $revision);
        $revision = $this->workflow->approve($reviewer, $revision, 'Reviewed synthetic quote.');
        $revision = $this->workflow->changeCommercialStatus($reviewer, $revision, 'Submitted', null);
        $reviewer->roles()->firstOrFail()->permissions()->syncWithoutDetaching([Permission::query()->where('key', 'add_po_details')->value('id')]);
        app(\App\Auth\PermissionResolver::class)->forget();
        $service = app(PurchaseOrderService::class);
        $po = $service->record($reviewer, $revision, '  po  2026-01 ', now()->toDateString(), UploadedFile::fake()->create('customer-po.pdf', 20, 'application/pdf'), '100.00');

        self::assertSame($revision->id, $po->quotation_revision_id);
        self::assertSame('PO 2026-01', $po->normalized_po_number);
        self::assertSame($revision->family->quotation_number.'-R0', $po->commercial_snapshot['quotation_number']);
        self::assertTrue(BigDecimal::of((string) $po->commercial_snapshot['grand_total'])->isEqualTo('118'));
        self::assertSame('PO Received', $revision->fresh()->commercial_status);
        self::assertSame('po_received', $revision->fresh()->review_status);
        self::assertSame('draft', $po->status);

        // A stale browser payload cannot reopen the quote after the PO transaction.
        try {
            $this->workflow->changeCommercialStatus($reviewer, $revision, 'Prepared', 'Attempted stale reopen');
            self::fail('Status changes must recheck the locked revision state.');
        } catch (ValidationException) {
            self::assertSame('PO Received', $revision->fresh()->commercial_status);
        }

        $reviewer->roles()->firstOrFail()->permissions()->syncWithoutDetaching([
            Permission::query()->where('key', 'submit_po_for_approval')->value('id'),
            Permission::query()->where('key', 'approve_po')->value('id'),
        ]);
        app(\App\Auth\PermissionResolver::class)->forget();
        $reviewer->roles()->firstOrFail()->permissions()->syncWithoutDetaching([Permission::query()->where('key', 'edit_po_details')->value('id')]);
        app(\App\Auth\PermissionResolver::class)->forget();
        $po = $service->saveLineReconciliation($reviewer, $po, [['unit' => 'No.', 'quantity' => '1', 'rate' => '100']]);
        $po = $service->transition($reviewer, $po, 'submit');
        self::assertSame('submitted', $po->status);
        try {
            $service->transition($reviewer, $po, 'approve');
            self::fail('A PO submitter cannot approve their own PO without explicit self-approval permission.');
        } catch (\Illuminate\Auth\Access\AuthorizationException) {
            self::assertSame('submitted', $po->fresh()->status);
        }
        $approver = $this->makeUser(Role::query()->where('slug', 'super-administrator')->firstOrFail());
        $approver->roles()->firstOrFail()->permissions()->syncWithoutDetaching([Permission::query()->where('key', 'approve_po')->value('id')]);
        app(\App\Auth\PermissionResolver::class)->forget();
        $po = $service->transition($approver, $po, 'approve');
        self::assertSame('approved', $po->status);

        $amendment = $service->amend($reviewer, $po, ['po_number' => 'PO-2026-01-A', 'received_date' => now()->toDateString()], 'Customer provided a corrected PO number.');
        self::assertSame('PO 2026-01', $amendment->before_snapshot['normalized_po_number']);
        self::assertSame('PO-2026-01-A', $amendment->after_snapshot['normalized_po_number']);
        self::assertSame($revision->id, $po->fresh()->quotation_revision_id);
        self::assertTrue(BigDecimal::of((string) $po->fresh()->commercial_snapshot['grand_total'])->isEqualTo('118'));
    }

    public function test_unauthorized_user_cannot_download_quotation_or_customer_po_documents(): void
    {
        [, $revision] = $this->commitDraft();
        $outsider = User::factory()->create(['status' => 'active', 'entra_tenant_id' => '11111111-1111-4111-8111-111111111111', 'entra_object_id' => fake()->uuid()]);
        $this->actingAs($outsider);
        $quotationController = app(\App\Http\Controllers\QuotationController::class);
        try {
            $quotationController->pdf($revision, app(QuotationAccessService::class));
            self::fail('An unauthorized user must not download a quotation PDF.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            self::assertSame(403, $exception->getStatusCode());
        }

        $poController = app(\App\Http\Controllers\PurchaseOrderController::class);
        try {
            $poController->customerAttachment(new PurchaseOrder(['customer_attachment_path' => 'private/synthetic.pdf']));
            self::fail('An unauthorized user must not download a customer PO attachment.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            self::assertSame(403, $exception->getStatusCode());
        }
    }

    /** @return array{QuotationDraft, \App\Models\QuotationRevision} */
    private function commitDraft(): array
    {
        $draft = $this->drafts->create($this->creator);
        $payload = $draft->payload;
        $payload['client_id'] = $this->client->id;
        $payload['subject'] = 'Synthetic quotation test';
        $payload['tax_percent'] = '18.00';
        $payload['lines'] = [[
            'mboq_item_id' => $this->item->id, 'item_code' => $this->item->item_code,
            'title' => $this->item->title, 'description' => $this->item->description,
            'quantity' => '1.00', 'selling_rate' => '100.00',
        ]];
        $draft = $this->drafts->save($this->creator, $draft, $draft->lock_version, $payload);
        return [$draft, $this->workflow->commitDraft($this->creator, $draft, $draft->lock_version)];
    }

    private function makeUser(Role $role): User
    {
        $user = User::factory()->create([
            'status' => 'active', 'entra_tenant_id' => '11111111-1111-4111-8111-111111111111',
            'entra_object_id' => fake()->uuid(),
        ]);
        $user->roles()->attach($role->id);
        return $user;
    }
}
