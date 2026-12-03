<div>
    <div class="page-header"><div><div class="eyebrow">Administration</div><h1 class="page-title">Roles & permissions</h1><p class="page-description">Configure role grants. Effective access is always checked by the server.</p></div><div class="page-actions"><x-ui-button variant="secondary" wire:click="duplicateRole">Duplicate selected role</x-ui-button></div></div>
    @if($notice)<div class="notice" role="status">{{ $notice }}</div>@endif
    <div class="split-layout" style="margin-top:14px">
        <div class="panel">
            <div class="panel-heading"><h2>Role list</h2><span class="badge">{{ $roles->count() }} roles</span></div>
            <div class="panel-content" style="padding:8px">
                @foreach($roles as $role)
                    <button class="list-choice {{ $selectedRole?->id === $role->id ? 'is-selected' : '' }}" type="button" wire:click="selectRole({{ $role->id }})">
                        <span style="display:flex;justify-content:space-between;gap:8px"><strong>{{ $role->name }}</strong><span class="muted">{{ $role->users_count }}</span></span>
                        @if($role->is_super_admin)<span class="badge badge-info" style="margin-top:5px">Protected role</span>@endif
                    </button>
                @endforeach
            </div>
            <form wire:submit="createRole" class="panel-content" style="border-top:1px solid #e3e8ef;display:grid;gap:8px">
                <label class="field"><span class="field-label">New role name</span><input class="input" wire:model="newName" maxlength="100" placeholder="e.g. Project coordinator"></label>
                @error('newName')<span class="field-error">{{ $message }}</span>@enderror
                <x-ui-button variant="primary" type="submit">Create role</x-ui-button>
            </form>
        </div>

        @if($selectedRole)
            <section class="panel">
                <div class="panel-heading"><div><h2>{{ $selectedRole->name }}</h2><span class="help-text">{{ $selectedRole->users->count() }} assigned users</span></div>@if($selectedRole->is_super_admin)<x-ui-badge tone="info">Protected recovery role</x-ui-badge>@endif</div>
                <div class="panel-content">
                    <form wire:submit="saveRole" class="grid-2" style="align-items:end">
                        <label class="field"><span class="field-label">Role name</span><input class="input" wire:model="name" maxlength="100"></label>
                        <label class="field"><span class="field-label">Description</span><input class="input" wire:model="description" maxlength="500" placeholder="Purpose and intended users"></label>
                        <div>@error('name')<span class="field-error">{{ $message }}</span>@enderror</div>
                        <div style="text-align:right"><x-ui-button variant="primary" type="submit">Save role details</x-ui-button></div>
                    </form>
                    <div class="notice notice-warning" style="margin-top:14px">Role grants combine across assigned roles. A direct user Deny overrides ordinary role grants. Protected Super Administrator recovery permissions cannot be removed.</div>
                    <div style="margin-top:15px">
                        @foreach($permissions as $module => $modulePermissions)
                            <div style="display:flex;align-items:center;justify-content:space-between;margin:16px 0 5px"><strong style="font-size:12px">{{ $module }}</strong><span class="help-text">{{ $modulePermissions->count() }} permissions</span></div>
                            @foreach($modulePermissions as $permission)
                                @php($granted = $selectedRole->permissions->contains('id', $permission->id))
                                <label class="permission-row" title="{{ $permission->description }}">
                                    <span><strong>{{ $permission->label }}</strong><br><code class="muted">{{ $permission->key }}</code></span>
                                    <span class="muted" style="grid-column:span 3">{{ $permission->description }}</span>
                                    <input type="checkbox" aria-label="{{ $permission->label }}" wire:change="togglePermission({{ $permission->id }}, $event.target.checked)" @checked($granted) @disabled($selectedRole->is_super_admin && in_array($permission->key, \App\Auth\PermissionCatalog::protectedSuperAdminPermissions(), true))>
                                </label>
                            @endforeach
                        @endforeach
                    </div>
                    <div style="margin-top:16px"><strong style="font-size:12px">Assigned users</strong><div class="help-text" style="margin-top:5px">@forelse($selectedRole->users as $member)<span class="badge" style="margin:2px">{{ $member->name }}</span>@empty No users assigned.@endforelse</div></div>
                </div>
            </section>
        @endif
    </div>
</div>
