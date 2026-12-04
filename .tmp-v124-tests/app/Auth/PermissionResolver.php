<?php

namespace App\Auth;

use App\Models\Permission;
use App\Models\User;

final class PermissionResolver
{
    private \WeakMap $snapshots;

    public function __construct()
    {
        $this->snapshots = new \WeakMap;
    }

    /** Discard request-local snapshots after an administrative permission write. */
    public function forget(): void
    {
        $this->snapshots = new \WeakMap;
    }

    private function snapshot(User $user): array
    {
        if (! isset($this->snapshots[$user])) {
            $roles = $user->roles()->with('permissions:id,key')->get();
            $permissions = Permission::query()->pluck('id', 'key')->all();
            $overrides = $user->permissionOverrides()->pluck('decision', 'permission_id')->all();
            $this->snapshots[$user] = [
                'super' => $roles->contains('is_super_admin', true),
                'permissions' => $permissions,
                'grants' => $roles->flatMap(fn ($role) => $role->permissions)->pluck('id')->flip()->all(),
                'overrides' => $overrides,
            ];
        }

        return $this->snapshots[$user];
    }

    public function allows(User $user, string $key): bool
    {
        if (! $user->isApproved() || ! array_key_exists($key, PermissionCatalog::all())) {
            return false;
        }

        $snapshot = $this->snapshot($user);
        if ($snapshot['super']
            && in_array($key, PermissionCatalog::protectedSuperAdminPermissions(), true)) {
            return true;
        }

        $permission = $snapshot['permissions'][$key] ?? null;
        if (! $permission) {
            return false;
        }

        $override = $snapshot['overrides'][$permission] ?? null;

        if ($override === 'deny') {
            return false;
        }

        if ($override === 'allow') {
            return true;
        }

        return isset($snapshot['grants'][$permission]);
    }

    /** @return array{inherited: bool, override: string, effective: bool, source: string} */
    public function explain(User $user, string $key): array
    {
        $snapshot = $this->snapshot($user);
        $permission = $snapshot['permissions'][$key] ?? null;
        $inherited = $permission !== null && isset($snapshot['grants'][$permission]);
        $override = $snapshot['overrides'][$permission] ?? null;
        $superAdminProtection = $user->isApproved() && $snapshot['super']
            && in_array($key, PermissionCatalog::protectedSuperAdminPermissions(), true);

        $source = match (true) {
            ! $user->isApproved() => 'Account is pending or disabled',
            $superAdminProtection => 'Protected Super Administrator recovery permission',
            $override === 'deny' => 'Direct user deny',
            $override === 'allow' => 'Direct user allow',
            $inherited => 'Assigned role grant',
            default => 'No grant; denied by default',
        };

        return [
            'inherited' => $inherited,
            'override' => $override ?? 'inherit',
            'effective' => $this->allows($user, $key),
            'source' => $source,
        ];
    }
}
