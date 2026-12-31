<?php

namespace Tests\Feature\Catalog;

use App\Models\BillingUnit;
use App\Models\ApplicationModule;
use App\Models\Client;
use App\Models\MboqCategory;
use App\Models\MboqItem;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Livewire\CatalogManager;
use App\Livewire\CatalogConfiguration;
use App\Services\ClientDirectoryService;
use App\Services\MboqCatalogService;
use App\Services\ModuleConfigurationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class CatalogAndClientTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_historical_and_reviewed_rates_are_separate_and_locked_rates_resist_overwrite(): void
    {
        $user = $this->userWith([
            'mboq.items.create', 'mboq.rates.edit', 'mboq.rates.approve', 'mboq.rates.unlock',
        ]);
        $this->actingAs($user);
        $item = MboqItem::query()->create([
            'item_code' => 'SYN-001', 'title' => 'Synthetic test item',
            'category_id' => MboqCategory::query()->firstOrFail()->id,
            'unit_id' => BillingUnit::query()->firstOrFail()->id,
            'approval_status' => 'pending',
        ]);
        $catalog = app(MboqCatalogService::class);

        $catalog->recordHistoricalRate($item, '17.1250', null, '2026-12-01', 'Synthetic prior quote');
        $item->refresh();
        $this->assertSame('17.1250', $item->historical_rate);
        $this->assertNull($item->reviewed_rate);
        $this->assertDatabaseHas('item_rate_history', [
            'mboq_item_id' => $item->id, 'rate_type' => 'historical', 'new_rate' => '17.1250', 'review_status' => 'recorded',
        ]);

        $proposal = $catalog->proposeReviewedRate($item, '19.5555', null, '2026-12-02', 'Synthetic approved rate candidate');
        $this->assertNull($item->fresh()->reviewed_rate);
        $this->assertSame('pending', $proposal->review_status);
        $catalog->decideReviewedRate($proposal, true, 'Synthetic review passed');
        $this->assertSame('19.5555', $item->fresh()->reviewed_rate);
        $this->assertSame('approved', $item->fresh()->approval_status);

        $catalog->setManualLock($item, true, 'Synthetic lock');
        try {
            $catalog->recordHistoricalRate($item, '99.0000', null, null, 'Should not overwrite');
            $this->fail('A locked historical rate must reject updates.');
        } catch (ValidationException) {
            $this->assertSame('17.1250', $item->fresh()->historical_rate);
        }
    }

    public function test_item_rate_update_requires_all_fields_and_approves_rate_immediately(): void
    {
        $user = $this->userWith(['mboq.items.view', 'mboq.rates.view', 'mboq.rates.edit', 'mboq.rates.approve']);
        $this->actingAs($user);
        $item = MboqItem::query()->create([
            'item_code' => 'SYN-RATE-01',
            'title' => 'Synthetic rate update item',
            'category_id' => MboqCategory::query()->firstOrFail()->id,
            'unit_id' => BillingUnit::query()->firstOrFail()->id,
            'approval_status' => 'pending',
        ]);

        Livewire::actingAs($user)->test(CatalogManager::class, ['itemId' => $item->id])
            ->call('openRateUpdateModal')
            ->set('rateUpdateValue', '')
            ->set('rateEffectiveDate', '')
            ->set('rateReason', '')
            ->call('submitRateUpdate')
            ->assertHasErrors(['rateUpdateValue', 'rateEffectiveDate', 'rateReason'])
            ->set('rateUpdateValue', '23.45')
            ->set('rateEffectiveDate', '2026-12-09')
            ->set('rateReason', 'Synthetic immediate rate approval')
            ->call('submitRateUpdate')
            ->assertHasNoErrors();

        $this->assertSame('23.4500', $item->fresh()->reviewed_rate);
        $this->assertSame('approved', $item->fresh()->approval_status);
        $this->assertDatabaseHas('item_rate_history', [
            'mboq_item_id' => $item->id,
            'new_rate' => '23.4500',
            'effective_date' => '2026-12-09 00:00:00',
            'review_status' => 'approved',
            'changed_by' => $user->id,
            'reviewed_by' => $user->id,
            'reason' => 'Synthetic immediate rate approval',
        ]);
    }

    public function test_client_contact_management_and_duplicate_detection_use_synthetic_records(): void
    {
        $user = $this->userWith(['clients.view', 'clients.manage']);
        $this->actingAs($user);
        $directory = app(ClientDirectoryService::class);
        $client = $directory->save([
            'company_name' => 'Synthetic Interiors Pvt Ltd',
            'billing_address' => 'Synthetic Billing Address',
            'site_address' => null,
            'gstin' => null,
            'internal_remarks' => null,
            'is_active' => true,
        ], [[
            'name' => 'Demo Contact', 'email' => 'demo@example.test', 'phone' => '0000000000',
            'is_primary' => true, 'notes' => null,
        ]]);

        $this->assertDatabaseHas('client_contacts', ['client_id' => $client->id, 'name' => 'Demo Contact', 'is_primary' => true]);
        $duplicates = $directory->likelyDuplicates('  SYNTHETIC   INTERIORS PVT LTD ');
        $this->assertSame($client->id, $duplicates[0]['id']);

        $directory->deactivate($client);
        $this->assertFalse($client->fresh()->is_active);
    }

    public function test_add_to_quotation_shows_two_decimals_and_saves_without_retyping(): void
    {
        $user = $this->userWith(['mboq.items.view', 'mboq.rates.view', 'quotations.view_own', 'quotations.create', 'quotations.edit_own', 'quotations.override_rate']);
        $this->actingAs($user);
        $item = MboqItem::query()->create(['item_code' => 'SYN-2DP', 'title' => 'Synthetic two decimal item', 'historical_rate' => '6500.1250']);
        $draft = app(\App\Services\QuotationDraftService::class)->create($user);

        Livewire::test(CatalogManager::class)
            ->assertDontSeeHtml('wire:click="openAddToQuotation(')
            ->assertSeeHtml('wire:click="openBulkAddToQuotation"');

        Livewire::test(CatalogManager::class, ['itemId' => $item->id])
            ->assertSeeHtml('wire:click="openAddToQuotation('.$item->id.')"')
            ->call('openAddToQuotation', $item->id)
            ->assertSet('quotationLineQuantity', '1.00')
            ->assertSet('quotationLineRate', '6500.13')
            ->call('addItemToQuotation')
            ->assertHasNoErrors()
            ->assertSet('addToQuotationOpen', false);

        $line = $draft->fresh()->payload['lines'][0];
        $this->assertSame('1.00', $line['quantity']);
        $this->assertSame('6500.13', $line['selling_rate']);
    }

    public function test_rate_service_rejects_unprivileged_writes(): void
    {
        $this->actingAs($this->userWith([]));
        $item = MboqItem::query()->create(['item_code' => 'SYN-LOCK', 'title' => 'Synthetic locked item']);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(MboqCatalogService::class)->recordHistoricalRate($item, '1.0000', null, null, null);
    }

    public function test_catalog_route_does_not_render_rate_values_to_users_without_rate_view_permission(): void
    {
        $item = MboqItem::query()->create([
            'item_code' => 'SYN-SECRET-RATE', 'title' => 'Synthetic item with restricted rate',
            'historical_rate' => '202.1250', 'reviewed_rate' => '188.7500',
            'approval_status' => 'approved', 'rate_locked' => true,
        ]);
        $user = $this->userWith(['mboq.items.view']);
        $response = $this->actingAs($user)->get(route('mboq.items'));

        $response->assertOk()->assertSee('Synthetic item with restricted rate')
            ->assertDontSee('202.1250')->assertDontSee('188.7500');
        $details = $this->get(route('mboq.details', ['itemId' => $item->id]));
        $details->assertOk()->assertSee('Synthetic item with restricted rate')
            ->assertDontSee('202.1250')->assertDontSee('188.7500');
    }

    public function test_catalog_search_supports_all_and_any_keyword_modes(): void
    {
        $this->actingAs($this->userWith(['mboq.items.view']));
        MboqItem::query()->create(['item_code' => 'SYN-A', 'title' => 'Gypsum partition walls']);
        MboqItem::query()->create(['item_code' => 'SYN-B', 'title' => 'Painting gypsum board']);

        Livewire::test(CatalogManager::class)
            ->set('search', 'gypsum walls')
            ->set('keywordMode', 'all')
            ->assertSee('SYN-A')
            ->assertDontSee('SYN-B')
            ->set('keywordMode', 'any')
            ->assertSee('SYN-A')
            ->assertSee('SYN-B');
    }

    public function test_item_details_route_opens_the_editor_and_saves_all_editable_fields(): void
    {
        $category = MboqCategory::query()->firstOrFail();
        $unit = BillingUnit::query()->firstOrFail();
        $item = MboqItem::query()->create(['item_code' => 'SYN-EDIT', 'title' => 'Before edit']);
        $this->actingAs($this->userWith(['mboq.items.view', 'mboq.items.update']));

        Livewire::test(CatalogManager::class, ['itemId' => $item->id])
            ->call('startEdit', $item->id)
            ->assertSee('Edit catalog item')
            ->assertSee('Item code')
            ->assertSee('SYN-EDIT')
            ->assertDontSee('Legacy identifier')
            ->assertDontSee('wire:model="item_code"', false)
            ->set('legacy_identifier', 'LEGACY-EDITED')
            ->set('title', 'After edit')
            ->set('category_id', (string) $category->id)
            ->set('unit_id', (string) $unit->id)
            ->set('description', 'Updated synthetic specification')
            ->set('internal_notes', 'Updated synthetic note')
            ->call('save')
            ->assertSet('editing', false)
            ->assertSee('After edit');

        $this->assertDatabaseHas('mboq_items', [
            'id' => $item->id, 'item_code' => 'CW-001', 'legacy_identifier' => null, 'title' => 'After edit',
            'category_id' => $category->id, 'unit_id' => $unit->id,
            'description' => 'Updated synthetic specification', 'internal_notes' => 'Updated synthetic note',
        ]);
    }

    public function test_initial_item_rate_is_recorded_as_a_pending_review_proposal(): void
    {
        $this->actingAs($this->userWith(['mboq.items.view', 'mboq.items.create', 'mboq.rates.edit']));
        Livewire::test(CatalogManager::class)
            ->call('startCreate')
            ->set('category_id', (string) MboqCategory::query()->where('name', 'Civil Works')->value('id'))
            ->set('title', 'Synthetic item with initial rate')
            ->set('initial_rate', '125.50')
            ->call('save')
            ->assertSee('sent for review');

        $item = MboqItem::query()->where('title', 'Synthetic item with initial rate')->firstOrFail();
        $this->assertSame('CW-001', $item->item_code);
        $this->assertSame('pending', $item->approval_status);
        $this->assertNull($item->reviewed_rate);
        $this->assertDatabaseHas('item_rate_history', [
            'mboq_item_id' => $item->id, 'rate_type' => 'reviewed', 'new_rate' => '125.5000', 'review_status' => 'pending',
        ]);
    }

    public function test_users_without_rate_edit_cannot_submit_an_initial_rate(): void
    {
        $this->actingAs($this->userWith(['mboq.items.view', 'mboq.items.create']));
        Livewire::test(CatalogManager::class)
            ->call('startCreate')
            ->set('title', 'Synthetic restricted rate')
            ->set('initial_rate', '12.0000')
            ->call('save')
            ->assertStatus(403);

        $this->assertDatabaseMissing('mboq_items', ['title' => 'Synthetic restricted rate']);
    }

    public function test_configured_custom_item_fields_render_validate_and_persist_on_create_and_edit(): void
    {
        $fieldId = 'a1b2c3d4e5f6';
        ApplicationModule::query()->create([
            'module_key' => 'mboq_items', 'label' => 'MBOQ Items', 'description' => 'Synthetic test configuration',
            'is_enabled' => true, 'custom_fields' => [$fieldId => ['id' => $fieldId, 'label' => 'Finish code', 'type' => 'text', 'required' => true, 'options' => []]],
        ]);
        $this->actingAs($this->userWith(['mboq.items.view', 'mboq.items.create', 'mboq.items.update']));
        $component = Livewire::test(CatalogManager::class)
            ->call('startCreate')
            ->assertSee('Finish code')
            ->set('title', 'Synthetic custom field item')
            ->set('customValues.'.$fieldId, 'MATTE-WHITE')
            ->call('save');

        $item = MboqItem::query()->where('title', 'Synthetic custom field item')->firstOrFail();
        $this->assertSame('MATTE-WHITE', $item->custom_fields[$fieldId]);
        $component->call('startEdit', $item->id)->assertSet('customValues.'.$fieldId, 'MATTE-WHITE')
            ->set('customValues.'.$fieldId, 'SATIN-BLACK')->call('save');
        $this->assertSame('SATIN-BLACK', $item->fresh()->custom_fields[$fieldId]);
    }

    public function test_item_form_uses_configured_builtin_labels_visibility_order_and_required_fields(): void
    {
        ApplicationModule::query()->create([
            'module_key' => 'mboq_items', 'label' => 'MBOQ Items', 'description' => 'Synthetic form field settings',
            'is_enabled' => true, 'custom_fields' => [], 'field_settings' => [
                'title' => ['label' => 'Specification heading', 'visible' => true, 'required' => true, 'order' => 10],
                'description' => ['label' => 'Hidden specification', 'visible' => false, 'required' => false, 'order' => 30],
                'category_id' => ['label' => 'Classification', 'visible' => true, 'required' => true, 'order' => 5],
            ],
        ]);
        $category = MboqCategory::query()->firstOrFail();
        $this->actingAs($this->userWith(['mboq.items.view', 'mboq.items.create']));

        $component = Livewire::test(CatalogManager::class)
            ->call('startCreate')
            ->assertSee('Classification')
            ->assertSee('Specification heading')
            ->assertDontSee('Hidden specification');

        $html = $component->html();
        $this->assertStringNotContainsString('wire:model="item_code"', $html);

        $component->set('title', 'Configured synthetic item')
            ->set('description', 'This hidden value must not be saved.')
            ->call('save')
            ->assertHasErrors('category_id')
            ->set('category_id', (string) $category->id)
            ->call('save');

        $this->assertDatabaseHas('mboq_items', [
            'item_code' => 'CW-001', 'title' => 'Configured synthetic item',
            'category_id' => $category->id, 'description' => null,
        ]);
    }

    public function test_mboq_listing_links_each_requested_cell_to_the_item_details_without_an_actions_column(): void
    {
        $item = MboqItem::query()->create(['item_code' => 'SYN-ROW', 'title' => 'Clickable synthetic item']);
        $this->actingAs($this->userWith(['mboq.items.view', 'mboq.rates.view']));

        $component = Livewire::test(CatalogManager::class)
            ->assertSee('mboq-row-clickable')
            ->assertSee(route('mboq.details', ['itemId' => $item->id]), false)
            ->assertDontSee('>Actions<', false)
            ->assertDontSee('Historical</button>', false);

        $this->assertSame(5, substr_count($component->html(), 'class="mboq-cell-link"'));
        $this->assertSame(5, substr_count($component->html(), 'href="'.route('mboq.details', ['itemId' => $item->id]).'"'));
    }

    public function test_category_codes_are_generated_from_names_when_created_and_edited(): void
    {
        $this->actingAs($this->userWith(['administration.system.manage']));
        $existing = MboqCategory::query()->firstOrFail();
        $this->assertNotEmpty($existing->code);

        $component = Livewire::test(CatalogConfiguration::class)
            ->assertDontSee('Category code *')
            ->assertSee('wire:model="categoryName"', false)
            ->assertDontSee('wire:model.live="categoryName"', false)
            ->set('categoryName', 'Synthetic new category')
            ->call('saveCategory')
            ->assertSee('Synthetic new category');
        $category = MboqCategory::query()->where('name', 'Synthetic new category')->firstOrFail();
        $this->assertSame('SNC', $category->code);

        $component->call('startEditCategory', $category->id)
            ->set('categoryName', 'Synthetic updated category')
            ->call('saveCategory')
            ->assertSee('Synthetic updated category');

        $this->assertDatabaseHas('mboq_categories', ['id' => $category->id, 'code' => 'SUC', 'name' => 'Synthetic updated category']);
    }

    public function test_category_code_generation_uses_the_name_rules_and_rejects_collisions(): void
    {
        $codes = app(\App\Services\CatalogCodeGenerator::class);
        $this->assertSame('CW', $codes->categoryCode('Civil Works'));
        $this->assertSame('ELE', $codes->categoryCode('Electrical'));
        $this->assertSame('FS', $codes->categoryCode('Flooring & Stone'));
        $this->assertSame('ABC', $codes->categoryCode('Alpha Beta Construction'));

        $this->actingAs($this->userWith(['administration.system.manage']));
        $civilWorks = MboqCategory::query()->where('name', 'Civil Works')->firstOrFail();
        Livewire::test(CatalogConfiguration::class)->call('startEditCategory', $civilWorks->id)->set('categoryName', 'Civil Work')->call('saveCategory');
        Livewire::test(CatalogConfiguration::class)->set('categoryName', 'Community Works')->call('saveCategory')->assertHasErrors('categoryName');
    }

    public function test_item_codes_are_generated_from_category_and_advance_per_prefix(): void
    {
        $this->actingAs($this->userWith(['mboq.items.view', 'mboq.items.create', 'mboq.items.update']));
        $civilWorks = MboqCategory::query()->where('name', 'Civil Works')->firstOrFail();
        $electrical = MboqCategory::query()->where('name', 'Electrical')->firstOrFail();

        $first = Livewire::test(CatalogManager::class)->call('startCreate')->set('category_id', (string) $civilWorks->id)->set('title', 'Generated civil item one')->call('save');
        $second = Livewire::test(CatalogManager::class)->call('startCreate')->set('category_id', (string) $civilWorks->id)->set('title', 'Generated civil item two')->call('save');
        $firstItem = MboqItem::query()->where('title', 'Generated civil item one')->firstOrFail();
        $secondItem = MboqItem::query()->where('title', 'Generated civil item two')->firstOrFail();
        $this->assertSame('CW-001', $firstItem->item_code);
        $this->assertSame('CW-002', $secondItem->item_code);

        $first->call('startEdit', $firstItem->id)->set('category_id', (string) $electrical->id)->call('save');
        $this->assertSame('ELE-001', $firstItem->fresh()->item_code);
    }

    public function test_catalog_reference_form_uses_module_field_labels_and_keeps_core_validation(): void
    {
        $this->actingAs($this->userWith(['administration.system.manage']));
        $configuration = app(ModuleConfigurationService::class);
        $settings = [];
        foreach ($configuration->formFields('catalog_reference') as $field) {
            $settings[$field['id']] = [
                'label' => $field['id'] === 'category_name' ? 'Classification name' : $field['label'],
                'visible' => true,
                'required' => true,
                'order' => $field['order'],
            ];
        }
        $configuration->update('catalog_reference', [
            'label' => 'Catalog Categories & Units', 'description' => 'Reference forms', 'is_enabled' => true,
            'field_settings' => $settings, 'custom_fields' => [],
        ]);

        Livewire::test(CatalogConfiguration::class)
            ->assertSee('Classification name')
            ->set('categoryName', 'Synthetic category validation')
            ->call('saveCategory')
            ->assertHasNoErrors();
    }

    /** @param list<string> $permissionKeys */
    private function userWith(array $permissionKeys): User
    {
        $user = User::factory()->create([
            'status' => 'active',
            'entra_tenant_id' => '11111111-1111-4111-8111-111111111111',
            'entra_object_id' => fake()->uuid(),
        ]);
        $role = Role::query()->where('slug', 'estimator')->firstOrFail();
        if ($permissionKeys !== []) {
            $permissionIds = Permission::query()->whereIn('key', $permissionKeys)->pluck('id');
            $role->permissions()->sync($permissionIds);
        }
        $user->roles()->attach($role);
        return $user;
    }
}
