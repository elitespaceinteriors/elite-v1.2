<?php
namespace Tests\Feature;

use App\Livewire\DashboardScreen;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardPermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_does_not_query_or_expose_catalog_and_quotation_counts_without_grants(): void
    {
        $this->seed();
        $user = User::factory()->create(['status' => 'active', 'entra_tenant_id' => '11111111-1111-4111-8111-111111111111', 'entra_object_id' => fake()->uuid()]);
        $role = Role::query()->where('slug', 'estimator')->firstOrFail();
        $role->permissions()->sync(Permission::query()->where('key', 'dashboard.view')->pluck('id'));
        $user->roles()->attach($role);
        $this->actingAs($user);
        DB::enableQueryLog();
        DB::flushQueryLog();
        Livewire::test(DashboardScreen::class)
            ->assertViewHas('items', null)
            ->assertViewHas('approvedItems', null)
            ->assertViewHas('pendingRates', null)
            ->assertViewHas('drafts', null)
            ->assertViewHas('commercial', [])
            ->assertViewHas('purchaseOrders', null);
        $queries = collect(DB::getQueryLog())->pluck('query')->implode("\n");
        DB::disableQueryLog();
        $this->assertStringNotContainsString('from "mboq_items"', $queries);
        $this->assertStringNotContainsString('from "quotation_revisions"', $queries);
        $this->assertStringNotContainsString('from "quotation_drafts"', $queries);
    }
}
