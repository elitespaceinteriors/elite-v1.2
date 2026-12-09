<?php

namespace Tests\Feature\Authorization;

use App\Auth\PermissionCatalog;
use App\Auth\PermissionResolver;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PermissionResolverTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_role_grants_are_inherited_across_multiple_roles(): void
    {
        $user = $this->activeUser();
        $permission = Permission::query()->where('key', 'mboq.items.view')->firstOrFail();
        $firstRole = Role::query()->where('slug', 'estimator')->firstOrFail();
        $secondRole = Role::query()->where('slug', 'reviewer')->firstOrFail();
        $firstRole->permissions()->attach($permission);
        $user->roles()->attach([$firstRole->id, $secondRole->id]);

        $this->assertTrue($user->hasPermission('mboq.items.view'));
        $this->assertSame('Assigned role grant', app(PermissionResolver::class)->explain($user, 'mboq.items.view')['source']);
    }

    public function test_direct_deny_overrides_an_inherited_role_grant(): void
    {
        $user = $this->activeUser();
        $permission = Permission::query()->where('key', 'mboq.items.view')->firstOrFail();
        $role = Role::query()->where('slug', 'estimator')->firstOrFail();
        $role->permissions()->attach($permission);
        $user->roles()->attach($role);
        $user->permissionOverrides()->create(['permission_id' => $permission->id, 'decision' => 'deny', 'reason' => 'Temporary restriction']);

        $this->assertFalse($user->fresh()->hasPermission('mboq.items.view'));
        $this->assertSame('Direct user deny', app(PermissionResolver::class)->explain($user->fresh(), 'mboq.items.view')['source']);
    }

    public function test_direct_allow_grants_access_without_a_role_grant(): void
    {
        $user = $this->activeUser();
        $permission = Permission::query()->where('key', 'clients.view')->firstOrFail();
        $user->permissionOverrides()->create(['permission_id' => $permission->id, 'decision' => 'allow', 'reason' => 'Cover approved']);

        $this->assertTrue($user->fresh()->hasPermission('clients.view'));
        $this->assertSame('Direct user allow', app(PermissionResolver::class)->explain($user->fresh(), 'clients.view')['source']);
    }

    public function test_pending_and_disabled_accounts_are_denied_even_when_the_role_grants_access(): void
    {
        $permission = Permission::query()->where('key', 'dashboard.view')->firstOrFail();
        $role = Role::query()->where('slug', 'estimator')->firstOrFail();
        $role->permissions()->attach($permission);

        foreach (['pending', 'disabled'] as $status) {
            $user = $this->activeUser(['status' => $status]);
            $user->roles()->attach($role);
            $this->assertFalse($user->hasPermission('dashboard.view'), "Expected {$status} account to be denied.");
        }
    }

    public function test_super_administrator_recovery_permissions_cannot_be_denied_by_direct_override(): void
    {
        $user = $this->activeUser();
        $role = Role::query()->where('is_super_admin', true)->firstOrFail();
        $permission = Permission::query()->where('key', 'administration.roles.manage')->firstOrFail();
        $user->roles()->attach($role);
        $user->permissionOverrides()->create(['permission_id' => $permission->id, 'decision' => 'deny', 'reason' => 'Synthetic attempt']);

        $this->assertTrue($user->fresh()->hasPermission('administration.roles.manage'));
        $this->assertSame('Protected Super Administrator recovery permission', app(PermissionResolver::class)->explain($user->fresh(), 'administration.roles.manage')['source']);
    }

    public function test_unknown_permissions_are_denied_by_default(): void
    {
        $this->assertFalse($this->activeUser()->hasPermission('unknown.capability'));
    }

    public function test_rerunning_permission_seeder_adds_registry_entries_to_existing_super_administrator(): void
    {
        $role = Role::query()->where('is_super_admin', true)->firstOrFail();
        $permission = Permission::query()->where('key', 'resources.manage')->firstOrFail();
        $role->permissions()->detach($permission->id);

        $this->seed(\Database\Seeders\PermissionRoleSeeder::class);

        $this->assertTrue($role->fresh()->permissions()->whereKey($permission->id)->exists());
    }

    public function test_categories_and_transfer_permissions_are_registered_and_granted_to_super_administrator(): void
    {
        $this->seed(\Database\Seeders\PermissionRoleSeeder::class);

        $role = Role::query()->where('is_super_admin', true)->firstOrFail();
        foreach (['mboq.catalog_reference.view', 'data.import', 'data.export'] as $key) {
            $permission = Permission::query()->where('key', $key)->firstOrFail();
            $this->assertTrue($role->permissions()->whereKey($permission->id)->exists(), $key);
        }
    }

    public function test_permission_grid_uses_one_snapshot_and_refreshes_after_invalidation(): void
    {
        $user = $this->activeUser();
        $role = Role::query()->where('slug', 'estimator')->firstOrFail();
        $permission = Permission::query()->where('key', 'clients.view')->firstOrFail();
        $role->permissions()->syncWithoutDetaching([$permission->id]);
        $user->roles()->attach($role);
        $resolver = app(PermissionResolver::class);
        \Illuminate\Support\Facades\DB::enableQueryLog();
        \Illuminate\Support\Facades\DB::flushQueryLog();
        foreach (array_keys(PermissionCatalog::all()) as $key) {
            $resolver->explain($user, $key);
            $resolver->allows($user, $key);
        }
        $this->assertCount(4, \Illuminate\Support\Facades\DB::getQueryLog());
        \Illuminate\Support\Facades\DB::disableQueryLog();
        $this->assertTrue($resolver->allows($user, 'clients.view'));
        $user->permissionOverrides()->create(['permission_id' => $permission->id, 'decision' => 'deny', 'reason' => 'Synthetic revocation']);
        $resolver->forget();
        $this->assertFalse($resolver->allows($user, 'clients.view'));
        $this->assertFalse((new PermissionResolver)->allows($user, 'clients.view'));
    }

    private function activeUser(array $overrides = []): User
    {
        return User::factory()->create($overrides + [
            'status' => 'active',
            'entra_tenant_id' => '11111111-1111-4111-8111-111111111111',
            'entra_object_id' => fake()->uuid(),
        ]);
    }
}
