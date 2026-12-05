<?php

namespace App\Livewire;

use App\Auth\PermissionCatalog;
use App\Auth\PermissionResolver;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Component;

class UserManager extends Component
{
    public ?int $selectedUserId = null;
    public ?int $roleToAssign = null;
    public string $status = 'pending';
    public string $permissionKey = '';
    public string $decision = 'inherit';
    public string $reason = '';
    public ?string $pendingTogglePermissionKey = null;
    public string $pendingToggleDecision = 'deny';
    public string $pendingToggleLabel = '';
    public string $toggleReason = '';

    public function mount(): void
    {
        $this->selectedUserId = User::query()
            ->orderByRaw("CASE status WHEN 'pending' THEN 0 WHEN 'active' THEN 1 ELSE 2 END")
            ->orderBy('name')->value('id');
        $this->loadSelected();
    }

    public function selectUser(int $id): void
    {
        Gate::authorize('administration.users-or-permissions.manage');
        $this->cancelPermissionToggle();
        $this->selectedUserId = User::query()->findOrFail($id)->id;
        $this->loadSelected();
    }

    public function updateStatus(): void
    {
        Gate::authorize('administration.users.manage');
        $this->validate(['status' => ['required', 'in:pending,active,disabled']]);
        $user = User::query()->findOrFail($this->selectedUserId);

        if ($this->status === 'active' && (! $user->entra_tenant_id || ! $user->entra_object_id)) {
            $this->toast('An account needs a verified Entra tenant and object identity before approval.', 'warning');
            return;
        }

        $updated = DB::transaction(function () use ($user): bool {
            if ($user->isSuperAdministrator() && $this->status !== 'active') {
                if ($this->lockActiveSuperAdmins()->count() <= 1) return false;
            }

            $user->update(['status' => $this->status]);
            return true;
        });

        if (! $updated) {
            $this->status = 'active';
            $this->toast('The final active Super Administrator cannot be disabled or made pending.', 'warning');
            return;
        }

        if ((int) auth()->id() === (int) $user->id) {
            auth()->user()->setAttribute('status', $user->status);
        }
        app(PermissionResolver::class)->forget();
        $this->toast('Account state updated. The user may need to sign in again.', 'success');
    }

    public function assignRole(): void
    {
        Gate::authorize('administration.users.manage');
        $this->validate(['roleToAssign' => ['required', 'integer', 'exists:roles,id']]);
        $user = User::query()->findOrFail($this->selectedUserId);
        $user->roles()->syncWithoutDetaching([$this->roleToAssign => ['assigned_by' => auth()->id()]]);
        app(PermissionResolver::class)->forget();
        $this->roleToAssign = null;
        $this->toast('Role assigned.', 'success');
    }

    public function removeRole(int $roleId): void
    {
        Gate::authorize('administration.users.manage');
        $user = User::query()->findOrFail($this->selectedUserId);
        $role = Role::query()->findOrFail($roleId);
        $removed = DB::transaction(function () use ($user, $role): bool {
            if ($role->is_super_admin && $user->isApproved()) {
                if ($this->lockActiveSuperAdmins()->count() <= 1) return false;
            }
            $user->roles()->detach($role->id);
            return true;
        });

        app(PermissionResolver::class)->forget();
        $this->toast($removed
            ? 'Role assignment removed.'
            : 'The final active Super Administrator role cannot be removed.', $removed ? 'success' : 'warning');
    }

    public function choosePermission(string $key): void
    {
        Gate::authorize('administration.permissions.manage');
        abort_unless(array_key_exists($key, PermissionCatalog::all()), 404);
        $this->permissionKey = $key;
        $user = User::query()->with('permissionOverrides.permission')->findOrFail($this->selectedUserId);
        $override = $user->permissionOverrides->first(fn ($row) => $row->permission->key === $key);
        $this->decision = $override?->decision ?? 'inherit';
        $this->reason = $override?->reason ?? '';
        $this->resetValidation();
    }

    public function saveOverride(): void
    {
        Gate::authorize('administration.permissions.manage');
        $this->validate([
            'permissionKey' => ['required', 'string', 'exists:permissions,key'],
            'decision' => ['required', 'in:inherit,allow,deny'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $user = User::query()->findOrFail($this->selectedUserId);

        if ($user->isSuperAdministrator() && $this->decision === 'deny'
            && in_array($this->permissionKey, PermissionCatalog::protectedSuperAdminPermissions(), true)) {
            $this->toast('This protected Super Administrator recovery permission cannot be denied.', 'warning');
            return;
        }

        if ($this->decision !== 'inherit' && mb_strlen(trim($this->reason)) < 4) {
            $this->addError('reason', 'Add a short reason for the direct permission override.');
            return;
        }

        $permission = Permission::query()->where('key', $this->permissionKey)->firstOrFail();
        if ($this->decision === 'inherit') {
            $user->permissionOverrides()->where('permission_id', $permission->id)->delete();
        } else {
            $user->permissionOverrides()->updateOrCreate(
                ['permission_id' => $permission->id],
                ['decision' => $this->decision, 'reason' => trim($this->reason), 'changed_by' => auth()->id()],
            );
        }
        app(PermissionResolver::class)->forget();
        $this->toast('Direct permission override updated.', 'success');
    }

    public function openPermissionToggle(string $permissionKey): void
    {
        Gate::authorize('administration.permissions.manage');
        abort_unless(array_key_exists($permissionKey, PermissionCatalog::all()), 404);

        $user = User::query()->with('roles')->findOrFail($this->selectedUserId);
        abort_unless($user->isApproved(), 422, 'Only active accounts can have effective permission toggles.');

        $effective = app(PermissionResolver::class)->allows($user, $permissionKey);
        $decision = $effective ? 'deny' : 'allow';
        if ($decision === 'deny' && $user->isSuperAdministrator()
            && in_array($permissionKey, PermissionCatalog::protectedSuperAdminPermissions(), true)) {
            $this->toast('This protected Super Administrator recovery permission cannot be denied.', 'warning');
            return;
        }

        $this->pendingTogglePermissionKey = $permissionKey;
        $this->pendingToggleDecision = $decision;
        $this->pendingToggleLabel = Permission::query()->where('key', $permissionKey)->value('label') ?? $permissionKey;
        $this->toggleReason = '';
        $this->resetValidation('toggleReason');
    }

    public function applyPermissionToggle(): void
    {
        Gate::authorize('administration.permissions.manage');
        $this->validate([
            'pendingTogglePermissionKey' => ['required', 'string', Rule::in(array_keys(PermissionCatalog::all()))],
            'pendingToggleDecision' => ['required', 'in:allow,deny'],
            'toggleReason' => ['required', 'string', 'min:4', 'max:500'],
        ]);

        if (mb_strlen(trim($this->toggleReason)) < 4) {
            $this->addError('toggleReason', 'Enter a reason of at least four characters.');
            return;
        }

        $user = User::query()->with('roles')->findOrFail($this->selectedUserId);
        abort_unless($user->isApproved(), 422, 'Only active accounts can have effective permission toggles.');
        if ($this->pendingToggleDecision === 'deny' && $user->isSuperAdministrator()
            && in_array($this->pendingTogglePermissionKey, PermissionCatalog::protectedSuperAdminPermissions(), true)) {
            $this->cancelPermissionToggle();
            $this->toast('This protected Super Administrator recovery permission cannot be denied.', 'warning');
            return;
        }

        $permission = Permission::query()->where('key', $this->pendingTogglePermissionKey)->firstOrFail();
        DB::transaction(fn () => $user->permissionOverrides()->updateOrCreate(
            ['permission_id' => $permission->id],
            ['decision' => $this->pendingToggleDecision, 'reason' => trim($this->toggleReason), 'changed_by' => auth()->id()],
        ));

        app(PermissionResolver::class)->forget();
        $this->cancelPermissionToggle();
        $this->toast('Direct permission override updated.', 'success');
    }

    public function cancelPermissionToggle(): void
    {
        $this->pendingTogglePermissionKey = null;
        $this->pendingToggleDecision = 'deny';
        $this->pendingToggleLabel = '';
        $this->toggleReason = '';
        $this->resetValidation('toggleReason');
    }

    public function render(): mixed
    {
        $user = $this->selectedUserId
            ? User::query()->with(['roles', 'permissionOverrides.permission'])->find($this->selectedUserId)
            : null;
        $permissions = Permission::query()->orderBy('module')->orderBy('label')->get()->groupBy('module');
        $explanations = [];
        if ($user) {
            $resolver = app(PermissionResolver::class);
            foreach ($permissions->flatten() as $permission) $explanations[$permission->key] = $resolver->explain($user, $permission->key);
        }

        return view('livewire.user-manager', [
            'users' => User::query()->with('roles')->orderByRaw("CASE status WHEN 'pending' THEN 0 WHEN 'active' THEN 1 ELSE 2 END")->orderBy('name')->get(),
            'selectedUser' => $user,
            'roles' => Role::query()->orderBy('name')->get(),
            'permissions' => $permissions,
            'explanations' => $explanations,
        ])->layout('components.layouts.app', ['title' => 'Users & permissions']);
    }

    private function loadSelected(): void
    {
        $user = User::query()->find($this->selectedUserId);
        $this->status = $user?->status ?? 'pending';
    }

    private function toast(string $message, string $tone): void
    {
        $this->dispatch('application-toast', message: $message, tone: $tone);
    }

    private function lockActiveSuperAdmins(): \Illuminate\Support\Collection
    {
        return User::query()
            ->select('users.id')
            ->where('status', 'active')
            ->whereHas('roles', fn ($query) => $query->where('is_super_admin', true))
            ->orderBy('users.id')
            ->lockForUpdate()
            ->get();
    }
}
