<?php

namespace Tests\Feature\Administration;

use App\Auth\PermissionResolver;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class DataManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_data_management_requires_authentication_and_module_access(): void
    {
        $this->get('/admin/data-management')->assertRedirect('/login');

        $user = User::factory()->create([
            'status' => 'active',
            'entra_tenant_id' => '11111111-1111-4111-8111-111111111111',
            'entra_object_id' => fake()->uuid(),
        ]);

        $this->actingAs($user)->get('/admin/data-management')->assertForbidden();
    }

    public function test_super_administrator_can_manage_supported_data_transfers(): void
    {
        $this->seed();
        $user = User::factory()->create([
            'status' => 'active',
            'entra_tenant_id' => '11111111-1111-4111-8111-111111111111',
            'entra_object_id' => fake()->uuid(),
        ]);
        $user->roles()->attach(Role::query()->where('is_super_admin', true)->firstOrFail());
        app(PermissionResolver::class)->forget();

        $this->actingAs($user->fresh())
            ->get('/admin/data-management')
            ->assertOk()
            ->assertSee('Data Management')
            ->assertSee('MBOQ items')
            ->assertSee('Catalog categories')
            ->assertSee('Billing units')
            ->assertSee('Clients')
            ->assertSee('Users')
            ->assertSee('Download sample CSV')
            ->assertSee('Export CSV')
            ->assertSee('Import CSV')
            ->assertSee(route('mboq.items.csv-export'), false);
    }
}
