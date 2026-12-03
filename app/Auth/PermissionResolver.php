<?php

namespace App\Auth;

use App\Models\Permission;
use App\Models\User;

final class PermissionResolver
{
    public function allows(User $user, string $key): bool
    {
        if (! $user->isApproved() || ! array_key_exists($key, PermissionCatalog::all())) {
            return false;
        }

        if ($user->roles()->where('is_super_admin', true)->exists()
            && in_array($key, PermissionCatalog::protectedSuperAdminPermissions(), true)) {
            return true;
        }

        $permission = Permission::query()->where('key', $key)->first();
        if (! $permission) {
            return false;
        }

        $override = $user->permissionOverrides()
            ->where('permission_id', $permission->id)
            ->value('decision');

        if ($override === 'deny') {
            return false;
        }

        if ($override === 'allow') {
            return true;
        }

        return $user->roles()
            ->whereHas('permissions', fn ($query) => $query->whereKey($permission->id))
            ->exists();
    }

    /** @return array{inherited: bool, override: string, effective: bool, source: string} */
    public function explain(User $user, string $key): array
    {
        $permission = Permission::query()->where('key', $key)->first();
        $inherited = $permission !== null && $user->roles()
            ->whereHas('permissions', fn ($query) => $query->whereKey($permission->id))
            ->exists();
        $override = $permission === null ? null : $user->permissionOverrides()
            ->where('permission_id', $permission->id)
            ->value('decision');
        $superAdminProtection = $user->isSuperAdministrator()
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
