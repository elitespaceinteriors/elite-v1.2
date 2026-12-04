<?php

namespace Tests\Feature\Administration;

use App\Auth\PermissionResolver;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class UiShowcaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_showcase_is_hidden_unless_explicitly_enabled(): void
    {
        config(['app.ui_showcase_enabled' => false]);
        $this->seed();
        $admin = $this->superAdministrator();

        $this->actingAs($admin)->get('/__dev/components')->assertNotFound();
    }

    public function test_enabled_showcase_still_requires_system_management_permission(): void
    {
        config(['app.ui_showcase_enabled' => true]);
        $user = User::factory()->create([
            'status' => 'active',
            'entra_tenant_id' => '11111111-1111-4111-8111-111111111111',
            'entra_object_id' => fake()->uuid(),
        ]);

        $this->actingAs($user)->get('/__dev/components')->assertForbidden();
    }

    public function test_super_administrator_can_open_enabled_showcase(): void
    {
        config(['app.ui_showcase_enabled' => true]);
        $this->seed();
        $admin = $this->superAdministrator();

        $this->actingAs($admin)
            ->get('/__dev/components')
            ->assertOk()
            ->assertSee('Development-only route')
            ->assertSee('Feedback states');
    }

    private function superAdministrator(): User
    {
        $user = User::factory()->create([
            'status' => 'active',
            'entra_tenant_id' => '11111111-1111-4111-8111-111111111111',
            'entra_object_id' => fake()->uuid(),
        ]);
        $user->roles()->attach(Role::query()->where('is_super_admin', true)->firstOrFail());
        app(PermissionResolver::class)->forget();

        return $user->fresh();
    }
}
