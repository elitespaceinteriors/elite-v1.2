<div>
    <div class="page-header"><div><div class="eyebrow">Administration</div><h1 class="page-title">Users & permissions</h1><p class="page-description">Approve Entra-linked accounts, assign configurable roles, and inspect effective access.</p></div></div>
    <div class="split-layout" style="margin-top:14px">
        <section class="panel">
            <div class="panel-heading"><h2>Workspace accounts</h2><span class="badge">{{ $users->count() }}</span></div>
            <div class="panel-content" style="padding:7px">
                @forelse($users as $user)
                    <button type="button" class="ui-button list-choice {{ $selectedUser?->id === $user->id ? 'is-selected' : '' }}" wire:click="selectUser({{ $user->id }})">
                        <span style="display:flex;justify-content:space-between;gap:7px"><strong>{{ $user->name }}</strong><x-ui-badge :tone="$user->status === 'active' ? 'success' : ($user->status === 'pending' ? 'warning' : 'danger')">{{ ucfirst($user->status) }}</x-ui-badge></span>
                        <span class="help-text">{{ $user->email ?: 'No email claim' }}</span>
                        <span class="help-text" style="display:block;margin-top:3px">{{ $user->roles->pluck('name')->join(', ') ?: 'No roles assigned' }}</span>
                    </button>
                @empty
                    <div class="empty-state">No Entra accounts have signed in yet.</div>
                @endforelse
            </div>
        </section>

        @if($selectedUser)
            <div style="display:grid;gap:14px;min-width:0">
                <section class="panel">
                    <div class="panel-heading"><div><h2>{{ $selectedUser->name }}</h2><span class="help-text">{{ $selectedUser->email ?: 'Email not supplied by Microsoft' }}</span></div><x-ui-badge :tone="$selectedUser->status === 'active' ? 'success' : ($selectedUser->status === 'pending' ? 'warning' : 'danger')">{{ ucfirst($selectedUser->status) }}</x-ui-badge></div>
                    <div class="panel-content">
                        <div class="grid-2">
                            <div><span class="field-label">Entra tenant ID</span><div class="help-text mono" style="margin-top:4px">{{ $selectedUser->entra_tenant_id ?: 'Not linked' }}</div></div>
                            <div><span class="field-label">Entra object ID</span><div class="help-text mono" style="margin-top:4px">{{ $selectedUser->entra_object_id ?: 'Not linked' }}</div></div>
                            <div><span class="field-label">Last successful sign-in</span><div class="help-text" style="margin-top:4px">{{ $selectedUser->last_successful_login_at?->format('d M Y, H:i') ?? 'No successful sign-in recorded' }}</div></div>
                            <div><span class="field-label">Account access</span>
                                <form wire:submit="updateStatus" style="display:flex;gap:7px;margin-top:4px">
                                    <select class="select" wire:model="status" aria-label="Account status"><option value="pending">Pending</option><option value="active">Active</option><option value="disabled">Disabled</option></select>
                                    <x-ui-button variant="primary" type="submit">Apply</x-ui-button>
                                </form>
                                @error('status')<span class="field-error">{{ $message }}</span>@enderror
                            </div>
                        </div>
                    </div>
                </section>

                <section class="panel">
                    <div class="panel-heading"><h2>Assigned roles</h2><span class="help-text">Multiple role grants combine</span></div>
                    <div class="panel-content">
                        <div style="display:flex;flex-wrap:wrap;gap:6px;margin-bottom:12px">
                            @forelse($selectedUser->roles as $role)
                                <span class="badge {{ $role->is_super_admin ? 'badge-info' : '' }}" style="min-height:28px;gap:5px">{{ $role->name }}
                                    @if($selectedUser->roles->count() > 1 || ! $role->is_super_admin)<button type="button" wire:click="removeRole({{ $role->id }})" aria-label="Remove {{ $role->name }} role" class="ui-button" style="border:0;background:transparent;color:inherit;padding:0 2px">×</button>@endif
                                </span>
                            @empty<span class="muted" style="font-size:12px">No roles assigned. Access is denied unless a direct permission is explicitly allowed.</span>@endforelse
                        </div>
                        @can('administration.users.manage')
                            <form wire:submit="assignRole" style="display:flex;gap:8px;max-width:430px">
                                <select class="select" wire:model="roleToAssign" aria-label="Choose a role"><option value="">Select role…</option>@foreach($roles as $role)<option value="{{ $role->id }}">{{ $role->name }}</option>@endforeach</select>
                                <x-ui-button type="submit">Assign role</x-ui-button>
                            </form>
                            @error('roleToAssign')<span class="field-error">{{ $message }}</span>@enderror
                        @endcan
                    </div>
                </section>

                <section class="panel">
                    <div class="panel-heading"><div><h2>Direct permission overrides</h2><span class="help-text">Inherit uses role grants; direct Deny beats ordinary grants.</span></div></div>
                    <div class="panel-content">
                        @can('administration.permissions.manage')
                            <form wire:submit="saveOverride" class="grid-2" style="align-items:end;margin-bottom:12px">
                                <label class="field"><span class="field-label">Permission</span><select class="select" wire:model.live="permissionKey" wire:change="choosePermission($event.target.value)"><option value="">Choose permission…</option>@foreach($permissions as $module => $modulePermissions)<optgroup label="{{ $module }}">@foreach($modulePermissions as $permission)<option value="{{ $permission->key }}">{{ $permission->label }}</option>@endforeach</optgroup>@endforeach</select></label>
                                <label class="field"><span class="field-label">Direct override</span><select class="select" wire:model.live="decision"><option value="inherit">Inherit</option><option value="allow">Allow</option><option value="deny">Deny</option></select></label>
                                @if($decision !== 'inherit')<label class="field" style="grid-column:1/-1"><span class="field-label">Reason</span><input class="input" wire:model="reason" maxlength="500" placeholder="Why is this user override needed?"></label>@endif
                                <div>@error('reason')<span class="field-error">{{ $message }}</span>@enderror</div>
                                <div style="text-align:right"><x-ui-button variant="primary" type="submit" :disabled="!$permissionKey">Save override</x-ui-button></div>
                            </form>
                        @endcan
                        <div class="table-wrap">
                            <div class="permission-row" style="font-weight:700;color:#687589;border-bottom:1px solid #d9e0e8"><span>Permission</span><span>Role grant</span><span>Direct</span><span>Effective</span><span class="permission-source">Source / reason</span></div>
                            @foreach($permissions as $module => $modulePermissions)
                                <div style="padding:10px 4px 3px;color:#596579;font-weight:700;font-size:11px">{{ $module }}</div>
                                @foreach($modulePermissions as $permission)
                                    @php($state = $explanations[$permission->key])
                                    @php($override = $selectedUser->permissionOverrides->first(fn ($item) => $item->permission_id === $permission->id))
                                    <div class="permission-row" title="{{ $permission->description }}">
                                        <span><strong>{{ $permission->label }}</strong><br><code class="muted">{{ $permission->key }}</code></span>
                                        <span>{{ $state['inherited'] ? 'Granted' : '—' }}</span>
                                        <span><x-ui-badge :tone="$state['override'] === 'deny' ? 'danger' : ($state['override'] === 'allow' ? 'info' : 'neutral')">{{ ucfirst($state['override']) }}</x-ui-badge></span>
                                        <span>
                                            @can('administration.permissions.manage')
                                                @php($protectedPermission = $selectedUser->isSuperAdministrator() && in_array($permission->key, \App\Auth\PermissionCatalog::protectedSuperAdminPermissions(), true))
                                                <button type="button" class="ui-button permission-access-toggle {{ $state['effective'] ? 'is-enabled' : '' }}" role="switch" aria-checked="{{ $state['effective'] ? 'true' : 'false' }}" aria-label="{{ $state['effective'] ? 'Disable' : 'Allow' }} {{ $permission->label }} for {{ $selectedUser->name }}" title="{{ $state['effective'] ? 'Disable permission' : 'Allow permission' }}" wire:click="openPermissionToggle('{{ $permission->key }}')" @disabled(! $selectedUser->isApproved() || ($protectedPermission && $state['effective']))>
                                                    <span class="permission-access-track" aria-hidden="true"><span></span></span>
                                                    <span class="permission-access-label">{{ $state['effective'] ? 'Allow' : 'Deny' }}</span>
                                                </button>
                                            @else
                                                <x-ui-badge :tone="$state['effective'] ? 'success' : 'danger'">{{ $state['effective'] ? 'Allow' : 'Deny' }}</x-ui-badge>
                                            @endcan
                                        </span>
                                        <span class="permission-source help-text">{{ $state['source'] }}@if($override?->reason) · {{ $override->reason }}@endif</span>
                                    </div>
                                @endforeach
                            @endforeach
                        </div>
                    </div>
                </section>
            </div>
        @endif
    </div>
    @if($pendingTogglePermissionKey)
        <div class="permission-confirm-backdrop" role="presentation">
            <section class="permission-confirm-dialog" role="dialog" aria-modal="true" aria-labelledby="permission-confirm-title">
                <div class="panel-heading"><div><h2 id="permission-confirm-title">{{ $pendingToggleDecision === 'allow' ? 'Allow permission' : 'Disable permission' }}</h2><p class="help-text">{{ $pendingToggleLabel }} · {{ $selectedUser?->name }}</p></div></div>
                <form wire:submit="applyPermissionToggle" class="panel-content">
                    <p class="help-text">This change writes a direct user override and changes access immediately after confirmation. A reason is recorded in the audit trail.</p>
                    <label class="field"><span class="field-label">Reason for this change *</span><textarea class="textarea" wire:model="toggleReason" rows="3" maxlength="500" required placeholder="Explain why this permission should change"></textarea></label>
                    @error('toggleReason')<span class="field-error">{{ $message }}</span>@enderror
                    <div class="permission-confirm-actions"><button type="button" class="ui-button button" wire:click="cancelPermissionToggle">Cancel</button><button type="submit" class="ui-button button {{ $pendingToggleDecision === 'allow' ? 'button-primary' : 'button-danger' }}">Confirm {{ $pendingToggleDecision === 'allow' ? 'allow' : 'disable' }}</button></div>
                </form>
            </section>
        </div>
    @endif
</div>
