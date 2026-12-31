<div>
    <div class="page-header"><div><div class="eyebrow">Directory</div><h1 class="page-title">Clients</h1><p class="page-description">Maintain reusable billing and site details with multiple contacts. Quotation revisions keep their own client snapshots.</p></div><div class="page-actions">@can('clients.manage')<button class="ui-button button button-primary" type="button" wire:click="create">Add client</button>@endcan</div></div>
    @if($notice)<div class="notice notice-success" role="status">{{ $notice }}</div>@endif
    @if($editing)
        <section class="panel" style="margin:14px 0"><div class="panel-heading"><h2>{{ $editingId ? 'Edit client' : 'New client' }}</h2><button class="ui-button button button-quiet button-sm" type="button" wire:click="$set('editing', false)">Close</button></div>
            <form class="panel-content" wire:submit="save"><div class="grid-2">
                @foreach($formFields as $fieldId => $field)
                    @php($isCustom = preg_match('/^[a-f0-9]{12}$/', $fieldId) === 1)
                    @if($field['visible'])
                        <label class="field {{ $field['type'] === 'textarea' ? 'module-custom-field-wide' : '' }}" wire:key="client-field-{{ $fieldId }}"><span class="field-label">{{ $field['label'] }}@if($field['required']) * @endif</span>
                            @if($isCustom)
                                @if($field['type'] === 'textarea')<textarea class="textarea" wire:model="customValues.{{ $fieldId }}" rows="3"></textarea>
                                @elseif($field['type'] === 'select')<select class="select" wire:model="customValues.{{ $fieldId }}"><option value="">Select…</option>@foreach($field['options'] as $option)<option value="{{ $option }}">{{ $option }}</option>@endforeach</select>
                                @elseif($field['type'] === 'checkbox')<input type="checkbox" wire:model="customValues.{{ $fieldId }}">
                                @else<input class="input" type="{{ in_array($field['type'], ['number','date'], true) ? $field['type'] : 'text' }}" wire:model="customValues.{{ $fieldId }}">@endif
                                @error("customValues.$fieldId")<span class="field-error">{{ $message }}</span>@enderror
                            @elseif($fieldId === 'billing_address' || $fieldId === 'site_address' || $fieldId === 'internal_remarks')
                                <textarea class="textarea" wire:model="{{ $fieldId }}" rows="3"></textarea>@error($fieldId)<span class="field-error">{{ $message }}</span>@enderror
                            @else
                                <input class="input" wire:model.live.debounce.300ms="{{ $fieldId }}" maxlength="{{ $fieldId === 'company_name' ? 180 : ($fieldId === 'gstin' ? 15 : 500) }}" @if($fieldId === 'gstin') autocapitalize="characters" @endif>@error($fieldId)<span class="field-error">{{ $message }}</span>@enderror
                            @endif
                        </label>
                    @endif
                @endforeach
                </div>
                @if($duplicateCandidates)<div class="notice notice-warning" style="margin-top:10px"><strong>Possible duplicate records:</strong><ul>@foreach($duplicateCandidates as $candidate)<li><a href="{{ route('clients') }}?search={{ urlencode($candidate['name']) }}">{{ $candidate['name'] }} @if($candidate['gstin']) · {{ $candidate['gstin'] }} @endif</a></li>@endforeach</ul><span class="help-text">Review these records before saving. Similar names are allowed when they represent separate legal entities.</span></div>@endif
                <div style="display:flex;justify-content:space-between;align-items:center;margin:18px 0 8px"><h3>Contact people</h3><button type="button" class="ui-button button button-secondary button-sm" wire:click="addContact">Add contact</button></div>
                @foreach($contacts as $index => $contact)<div class="grid-2 contact-entry" wire:key="contact-{{ $index }}"><label class="field"><span class="field-label">Name</span><input class="input" wire:model="contacts.{{ $index }}.name" maxlength="140"></label><label class="field"><span class="field-label">Email</span><input class="input" type="email" wire:model="contacts.{{ $index }}.email" maxlength="254">@error("contacts.$index.email")<span class="field-error">{{ $message }}</span>@enderror</label><label class="field"><span class="field-label">Phone</span><input class="input" wire:model="contacts.{{ $index }}.phone" maxlength="40"></label><label class="field"><span class="field-label">Notes</span><input class="input" wire:model="contacts.{{ $index }}.notes" maxlength="2000"></label><label><input type="checkbox" wire:model="contacts.{{ $index }}.is_primary"> Primary contact</label><button type="button" class="ui-button button button-quiet button-sm" wire:click="removeContact({{ $index }})">Remove contact</button></div>@endforeach
                <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:14px"><button type="button" class="ui-button button button-quiet" wire:click="$set('editing', false)">Cancel</button><button type="submit" class="ui-button button button-primary">Save client</button></div>
            </form>
        </section>
    @endif
    <section class="panel" style="margin-top:14px" aria-label="Client list">
        <div class="toolbar">
            <input class="search-input" type="search" wire:model.live.debounce.300ms="search" placeholder="Search clients, GSTIN or contacts" aria-label="Search clients">
            <select class="filter-select" wire:model.live="status" aria-label="Client status"><option value="active">Active</option><option value="inactive">Inactive</option><option value="all">All clients</option></select>
            <span class="toolbar-count">{{ number_format($clients->total()) }} {{ \Illuminate\Support\Str::plural('client', $clients->total()) }}</span>
        </div>
        <div class="table-wrap fit-workspace-scroll">
            <table class="data-table fit-workspace-table has-pinned-actions" data-default-column-widths="22,15,28,15,9,11">
                <thead><tr><th scope="col" data-min-width="110">Client</th><th scope="col" data-min-width="136">GSTIN</th><th scope="col" data-min-width="116">Address</th><th scope="col" data-min-width="94">Contact</th><th scope="col" data-min-width="94">Status</th><th scope="col" data-min-width="168" class="text-right">Actions</th></tr></thead>
                <tbody>
                    @forelse($clients as $client)
                        @php($contact = $client->contacts->firstWhere('is_primary', true) ?? $client->contacts->first())
                        @php($addresses = collect([$client->billing_address, $client->site_address])->map(fn ($address) => trim((string) $address))->filter()->unique()->values())
                        <tr wire:key="client-{{ $client->id }}">
                            <td><strong>{{ $client->company_name }}</strong>@if($client->internal_remarks)<div class="muted">{{ $client->internal_remarks }}</div>@endif</td>
                            <td class="mono">{{ $client->gstin ?: '—' }}</td>
                            <td>
                                @if($addresses->isEmpty())<span class="muted">No address</span>
                                @elseif($addresses->count() === 1)<div class="cell-clamp" title="{{ $addresses[0] }}">{{ $addresses[0] }}</div>@if(! $client->site_address)<div class="muted">Billing only</div>@elseif(! $client->billing_address)<div class="muted">Site only</div>@endif
                                @else<div class="cell-clamp" title="{{ $addresses[0] }}">{{ $addresses[0] }}</div><div class="muted cell-clamp" title="{{ $addresses[1] }}">Site: {{ $addresses[1] }}</div>@endif
                            </td>
                            <td>@if($contact){{ $contact->name ?: ($contact->email ?: $contact->phone) }}@if($client->contacts_count > 1)<div class="muted">+{{ $client->contacts_count - 1 }} more</div>@endif @else<span class="muted">No contact</span>@endif</td>
                            <td><x-ui-status :status="$client->is_active ? 'active' : 'inactive'" /></td>
                            <td>@can('clients.manage')<div class="row-actions"><button type="button" class="ui-button button button-quiet button-sm" wire:click="edit({{ $client->id }})" aria-label="Edit {{ $client->company_name }}">Edit</button>@if($client->is_active)<button type="button" class="ui-button button button-quiet button-sm" wire:click="deactivate({{ $client->id }})" wire:confirm="Mark this client inactive? Saved quotation snapshots are retained." aria-label="Deactivate {{ $client->company_name }}">Deactivate</button>@endif</div>@else<div class="text-right">—</div>@endcan</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="empty-state">No clients match this search.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="table-pager">{{ $clients->links() }}</div>
    </section>
</div>
