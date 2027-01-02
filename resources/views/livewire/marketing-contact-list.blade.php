<div>
    <div class="page-header">
        <div><div class="eyebrow"><a href="{{ route('marketing.lists') }}">Contact lists</a></div><h1 class="page-title">{{ $list->name }}</h1><p class="page-description">{{ \App\Models\MarketingList::CHANNELS[$list->channel] }} · {{ $list->consent_source }}</p></div>
        <div class="page-actions">@can('marketing.contacts.manage')@if($list->import_errors)<button type="button" class="ui-button button button-quiet" wire:click="downloadErrors">Import error report</button>@endif<button type="button" class="ui-button button button-primary" wire:click="edit">Add contact</button>@endcan</div>
    </div>
    @if($notice)<div class="notice notice-{{ $noticeTone }}" role="status">{{ $notice }}</div>@endif

    @can('marketing.contacts.manage')
        <section class="panel" style="margin-top:14px" aria-label="Import contacts">
            <div class="panel-heading"><h2>Import contacts</h2></div>
            <div class="panel-content" style="display:grid;gap:14px">
                <label class="field"><span class="field-label">CSV or Excel file</span><input class="input" type="file" wire:model="upload" accept=".csv,.xlsx" style="max-width:420px"><span class="help-text">The first row must hold the column names. Up to 5,000 rows and 10 MB. Every column can be used in messages.</span><span class="help-text" wire:loading wire:target="upload">Reading the file…</span>@error('upload')<span class="field-error">{{ $message }}</span>@enderror</label>
                @if($preview)
                    <div class="marketing-fields">
                        @if($list->serves('whatsapp'))<label class="field"><span class="field-label">Phone number column</span><select class="select" wire:model="phoneColumn"><option value="">None</option>@foreach($preview['headers'] as $header)<option value="{{ $header }}">{{ $header }}</option>@endforeach</select>@error('phoneColumn')<span class="field-error">{{ $message }}</span>@enderror</label>@endif
                        @if($list->serves('email'))<label class="field"><span class="field-label">Email column</span><select class="select" wire:model="emailColumn"><option value="">None</option>@foreach($preview['headers'] as $header)<option value="{{ $header }}">{{ $header }}</option>@endforeach</select>@unless($list->serves('whatsapp'))@error('phoneColumn')<span class="field-error">{{ $message }}</span>@enderror @endunless</label>@endif
                    </div>
                    <div class="table-wrap"><table class="data-table" data-no-column-resize><thead><tr>@foreach($preview['headers'] as $header)<th scope="col">{{ $header }}</th>@endforeach</tr></thead><tbody>@foreach($preview['rows'] as $row)<tr>@foreach($preview['headers'] as $index => $header)<td>{{ $row[$index] ?? '' }}</td>@endforeach</tr>@endforeach</tbody></table></div>
                    <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap"><button type="button" class="ui-button button button-primary" wire:click="import" wire:loading.attr="disabled">Import {{ number_format($preview['total']) }} {{ \Illuminate\Support\Str::plural('row', $preview['total']) }}</button><button type="button" class="ui-button button button-quiet" wire:click="cancelImport">Cancel</button><span class="help-text" wire:loading wire:target="import">Importing…</span></div>
                @endif
            </div>
        </section>
    @endcan

    <section class="panel" style="margin-top:14px" aria-label="Contacts">
        <div class="toolbar">
            <input class="search-input" type="search" wire:model.live.debounce.400ms="search" maxlength="150" placeholder="Search contacts" aria-label="Search contacts">
            <select class="filter-select" wire:model.live="status" aria-label="Latest result"><option value="">All results</option><option value="none">Not sent yet</option>@foreach(\App\Models\MarketingRecipient::STATUSES as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select>
            @can('marketing.contacts.export')<button type="button" class="ui-button button button-quiet button-sm" wire:click="export">Export{{ $status !== '' || $search !== '' ? ' these' : ' all' }}</button>@endcan
            <span class="toolbar-count">{{ number_format($contacts->total()) }} {{ \Illuminate\Support\Str::plural('contact', $contacts->total()) }}</span>
        </div>
        <div class="table-wrap fit-workspace-scroll"><table class="data-table fit-workspace-table has-pinned-actions">
            <thead><tr>@if($list->serves('whatsapp'))<th scope="col" data-min-width="130">Phone</th>@endif @if($list->serves('email'))<th scope="col" data-min-width="180">Email</th>@endif @foreach($shownColumns as $column)<th scope="col" data-min-width="110">{{ $column }}</th>@endforeach<th scope="col" data-min-width="130">Latest result</th><th scope="col" class="text-right" data-min-width="150">Actions</th></tr></thead>
            <tbody>@forelse($contacts as $contact)
                @php($who = $contact->phone ?? $contact->email)
                <tr wire:key="contact-{{ $contact->id }}">@if($list->serves('whatsapp'))<td>{{ $contact->phone ?? '—' }}@if(isset($optedOut[$contact->phone]))<div class="muted">Opted out</div>@endif</td>@endif @if($list->serves('email'))<td>{{ $contact->email ?? '—' }}@if(isset($optedOut[$contact->email]))<div class="muted">Opted out</div>@endif</td>@endif
                    @foreach($shownColumns as $column)<td>{{ $contact->fields[$column] ?? '' }}</td>@endforeach
                    <td>{{ $contact->latestRecipient ? \App\Models\MarketingRecipient::STATUSES[$contact->latestRecipient->status] : 'Not sent yet' }}</td>
                    <td><div class="row-actions">@can('marketing.contacts.manage')<button type="button" class="ui-button button button-quiet button-sm" wire:click="edit({{ $contact->id }})" aria-label="Edit {{ $who }}">Edit</button><button type="button" class="ui-button button button-quiet button-sm" wire:click="deleteContact({{ $contact->id }})" wire:confirm="Delete {{ $who }} from this list? This can't be undone." aria-label="Delete {{ $who }}">Delete</button>@endcan</div></td></tr>
            @empty<tr><td colspan="8" class="empty-state">{{ $search !== '' || $status !== '' ? 'No contacts match these filters.' : 'No contacts yet. Import a file or add one.' }}</td></tr>@endforelse</tbody></table></div>
        <div class="table-pager">{{ $contacts->links() }}</div>
    </section>

    @if($editing)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/40 p-4" role="presentation" x-data @keydown.escape.window="$wire.set('editing', false)">
            <form wire:submit="saveContact" class="panel panel-padded w-full max-w-lg space-y-4" style="max-height:90vh;overflow:auto" role="dialog" aria-modal="true" aria-labelledby="contact-title">
                <h2 id="contact-title" class="section-title">{{ $editingId ? 'Edit contact' : 'Add contact' }}</h2>
                @if($list->serves('whatsapp'))<label class="field"><span class="field-label">Phone number</span><input class="input" type="tel" wire:model="phone" maxlength="30" x-init="$el.focus()">@error('phone')<span class="field-error">{{ $message }}</span>@enderror</label>@endif
                @if($list->serves('email'))<label class="field"><span class="field-label">Email address</span><input class="input" type="email" wire:model="email" maxlength="254">@error('email')<span class="field-error">{{ $message }}</span>@enderror</label>@endif
                @foreach($list->columns ?? [] as $index => $column)@continue(in_array($column, [$list->phone_column, $list->email_column], true))<label class="field" wire:key="value-{{ $index }}"><span class="field-label">{{ $column }}</span><input class="input" wire:model="values.{{ $index }}" maxlength="2000"></label>@endforeach
                <div class="flex justify-end gap-2"><button type="button" class="ui-button button button-quiet" wire:click="$set('editing', false)">Cancel</button><button type="submit" class="ui-button button button-primary" wire:loading.attr="disabled">Save contact</button></div>
            </form>
        </div>
    @endif
</div>
