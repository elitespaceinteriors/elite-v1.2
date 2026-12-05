<?php

namespace App\Livewire;

use App\Auth\PermissionCatalog;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Component;

class RoleManager extends Component
{
    public ?int $selectedRoleId = null;
    public string $newName = '';
    public string $name = '';
    public string $description = '';

    public function mount(): void
    {
        $this->selectedRoleId = Role::query()->orderBy('id')->value('id');
        $this->loadSelected();
    }

    public function selectRole(int $id): void
    {
        Gate::authorize('administration.roles.manage');
        $this->selectedRoleId = Role::query()->findOrFail($id)->id;
        $this->loadSelected();
    }

    public function createRole(): void
    {
        Gate::authorize('administration.roles.manage');
        $this->validate(['newName' => ['required', 'string', 'min:2', 'max:100']]);
        $slug = Str::slug($this->newName);
        if ($slug === '' || Role::query()->where('slug', $slug)->exists()) $slug .= '-'.Str::lower(Str::random(6));

        $role = Role::query()->create(['name' => $this->newName, 'slug' => $slug, 'description' => '', 'is_super_admin' => false]);
        $this->selectedRoleId = $role->id;
        $this->newName = '';
        $this->loadSelected();
        $this->toast('Role created. Assign only the permissions this role needs.', 'success');
    }

    public function saveRole(): void
    {
        Gate::authorize('administration.roles.manage');
        $this->validate(['name' => ['required', 'string', 'min:2', 'max:100'], 'description' => ['nullable', 'string', 'max:500']]);
        Role::query()->findOrFail($this->selectedRoleId)->update(['name' => $this->name, 'description' => $this->description]);
        $this->toast('Role details updated.', 'success');
    }

    public function duplicateRole(): void
    {
        Gate::authorize('administration.roles.manage');
        $source = Role::query()->with('permissions')->findOrFail($this->selectedRoleId);
        $role = Role::query()->create([
            'name' => $source->name.' copy',
            'slug' => Str::slug($source->name.'-copy-'.Str::random(5)),
            'description' => 'Copied permission configuration; review before assigning users.',
            'is_super_admin' => false,
        ]);
        $role->permissions()->sync($source->permissions->modelKeys());
        $this->selectedRoleId = $role->id;
        $this->loadSelected();
        $this->toast('Role configuration copied. The copy has no Super Administrator protection.', 'success');
    }

    public function togglePermission(int $permissionId, bool $enabled): void
    {
        Gate::authorize('administration.roles.manage');
        $role = Role::query()->findOrFail($this->selectedRoleId);
        $permission = Permission::query()->findOrFail($permissionId);

        if (! $enabled && $role->is_super_admin && in_array($permission->key, PermissionCatalog::protectedSuperAdminPermissions(), true)) {
            $this->toast('Protected recovery permissions remain assigned to the Super Administrator role.', 'warning');
            return;
        }

        DB::transaction(function () use ($role, $permission, $enabled): void {
            if ($enabled) $role->permissions()->syncWithoutDetaching([$permission->id]);
            else $role->permissions()->detach($permission->id);
        });
        app(\App\Auth\PermissionResolver::class)->forget();
        $this->toast('Role permissions updated.', 'success');
    }

    public function render(): mixed
    {
        return view('livewire.role-manager', [
            'roles' => Role::query()->withCount('users')->orderBy('name')->get(),
            'selectedRole' => $this->selectedRoleId ? Role::query()->with(['permissions', 'users'])->find($this->selectedRoleId) : null,
            'permissions' => Permission::query()->orderBy('module')->orderBy('label')->get()->groupBy('module'),
        ])->layout('components.layouts.app', ['title' => 'Roles']);
    }

    private function loadSelected(): void
    {
        $role = Role::query()->find($this->selectedRoleId);
        $this->name = $role?->name ?? '';
        $this->description = $role?->description ?? '';
    }

    private function toast(string $message, string $tone): void
    {
        $this->dispatch('application-toast', message: $message, tone: $tone);
    }
}
