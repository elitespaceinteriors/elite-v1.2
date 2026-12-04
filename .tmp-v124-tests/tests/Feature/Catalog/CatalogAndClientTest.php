<?php

namespace Tests\Feature\Catalog;

use App\Models\BillingUnit;
use App\Models\Client;
use App\Models\MboqCategory;
use App\Models\MboqItem;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Livewire\CatalogManager;
use App\Services\ClientDirectoryService;
use App\Services\MboqCatalogService;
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
