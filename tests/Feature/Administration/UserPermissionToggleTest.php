<?php

namespace Tests\Feature\Administration;

use App\Auth\PermissionResolver;
use App\Livewire\UserManager;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

final class UserPermissionToggleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_permission_toggle_requires_a_reason_and_saves_allow_then_deny_overrides(): void
    {
        $admin = $this->superAdministrator();
        $target = $this->activeUser();
        $permission = Permission::query()->where('key', 'clients.view')->firstOrFail();

        $component = Livewire::actingAs($admin)->test(UserManager::class)
            ->set('selectedUserId', $target->id)
            ->call('openPermissionToggle', $permission->key)
            ->assertSet('pendingToggleDecision', 'allow')
            ->call('applyPermissionToggle')
            ->assertHasErrors(['toggleReason' => 'required']);

        $this->assertDatabaseMissing('user_permission_overrides', [
            'user_id' => $target->id,
            'permission_id' => $permission->id,
        ]);

        $component->set('toggleReason', 'Temporary client access')
            ->call('applyPermissionToggle')
            ->assertHasNoErrors()
            ->assertSet('pendingTogglePermissionKey', null);

        $this->assertDatabaseHas('user_permission_overrides', [
            'user_id' => $target->id,
            'permission_id' => $permission->id,
            'decision' => 'allow',
            'reason' => 'Temporary client access',
            'changed_by' => $admin->id,
        ]);
        $this->assertTrue($target->fresh()->hasPermission('clients.view'));

        $component->call('openPermissionToggle', $permission->key)
            ->assertSet('pendingToggleDecision', 'deny')
            ->set('toggleReason', 'Access no longer required')
            ->call('applyPermissionToggle');

        $this->assertDatabaseHas('user_permission_overrides', [
            'user_id' => $target->id,
            'permission_id' => $permission->id,
            'decision' => 'deny',
            'reason' => 'Access no longer required',
        ]);
        $this->assertFalse($target->fresh()->hasPermission('clients.view'));
    }

    public function test_toggle_cannot_deny_protected_super_administrator_permissions(): void
    {
        $admin = $this->superAdministrator();
        $permission = Permission::query()->where('key', 'administration.roles.manage')->firstOrFail();

        Livewire::actingAs($admin)->test(UserManager::class)
            ->set('selectedUserId', $admin->id)
            ->call('openPermissionToggle', $permission->key)
            ->assertSet('pendingTogglePermissionKey', null);

        $this->assertDatabaseMissing('user_permission_overrides', [
            'user_id' => $admin->id,
            'permission_id' => $permission->id,
            'decision' => 'deny',
        ]);
    }

    private function superAdministrator(): User
    {
        $user = $this->activeUser();
        $user->roles()->attach(Role::query()->where('is_super_admin', true)->firstOrFail());
        app(PermissionResolver::class)->forget();

        return $user->fresh();
    }

    private function activeUser(): User
    {
        return User::factory()->create([
            'status' => 'active',
            'entra_tenant_id' => '11111111-1111-4111-8111-111111111111',
            'entra_object_id' => fake()->uuid(),
        ]);
    }
}
