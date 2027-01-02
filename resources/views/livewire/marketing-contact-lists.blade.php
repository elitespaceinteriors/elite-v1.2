<div>
    <div class="page-header">
        <div><div class="eyebrow">Elite Marketing</div><h1 class="page-title">Contact lists</h1><p class="page-description">People who agreed to hear from us by WhatsApp or email.</p></div>
        @can('marketing.contacts.manage')<div class="page-actions"><button type="button" class="ui-button button button-primary" wire:click="$set('creating', true)">New list</button></div>@endcan
    </div>
    @if($notice)<div class="notice notice-{{ $noticeTone }}" role="status">{{ $notice }}</div>@endif
    <section class="panel" style="margin-top:14px" aria-label="Contact lists">
        <div class="toolbar"><input class="search-input" type="search" wire:model.live.debounce.400ms="search" maxlength="150" placeholder="Search lists" aria-label="Search lists"><span class="toolbar-count">{{ number_format($lists->total()) }} {{ \Illuminate\Support\Str::plural('list', $lists->total()) }}</span></div>
        <div class="table-wrap fit-workspace-scroll"><table class="data-table fit-workspace-table has-pinned-actions" data-default-column-widths="28,16,12,26,18">
            <thead><tr><th scope="col" data-min-width="170">List</th><th scope="col" data-min-width="140">For</th><th scope="col" class="text-right" data-min-width="90">Contacts</th><th scope="col" data-min-width="180">How they agreed</th><th scope="col" class="text-right" data-min-width="150">Actions</th></tr></thead>
            <tbody>@forelse($lists as $list)
                <tr wire:key="list-{{ $list->id }}"><td><a class="font-semibold text-brand hover:underline" href="{{ route('marketing.list', $list->id) }}">{{ $list->name }}</a><div class="muted">Added {{ $list->created_at->format('d M Y') }}</div></td><td>{{ \App\Models\MarketingList::CHANNELS[$list->channel] }}</td><td class="text-right tabular-nums">{{ number_format($list->contacts_count) }}</td><td><div class="cell-clamp">{{ $list->consent_source }}</div></td>
                    <td><div class="row-actions"><a class="ui-button button button-quiet button-sm" href="{{ route('marketing.list', $list->id) }}" aria-label="Open {{ $list->name }}">Open</a>@can('marketing.contacts.manage')<button type="button" class="ui-button button button-quiet button-sm" wire:click="delete({{ $list->id }})" wire:confirm="Delete &quot;{{ $list->name }}&quot; and its {{ $list->contacts_count }} contacts? This can't be undone. Campaigns already started keep their recipients." aria-label="Delete {{ $list->name }}">Delete</button>@endcan</div></td></tr>
            @empty<tr><td colspan="5" class="empty-state">{{ $search !== '' ? 'No lists match this search.' : 'No lists yet.' }}</td></tr>@endforelse</tbody></table></div>
        <div class="table-pager">{{ $lists->links() }}</div>
    </section>
    @if($creating)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/40 p-4" role="presentation" x-data @keydown.escape.window="$wire.set('creating', false)">
            <form wire:submit="create" class="panel panel-padded w-full max-w-md space-y-4" role="dialog" aria-modal="true" aria-labelledby="new-list-title">
                <h2 id="new-list-title" class="section-title">New contact list</h2>
                <label class="field"><span class="field-label">Name *</span><input class="input" wire:model="name" maxlength="150" required x-init="$el.focus()">@error('name')<span class="field-error">{{ $message }}</span>@enderror</label>
                <label class="field"><span class="field-label">For *</span><select class="select" wire:model="channel">@foreach(\App\Models\MarketingList::CHANNELS as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></label>
                <label class="field"><span class="field-label">How did these people agree to get marketing? *</span><textarea class="textarea" rows="3" wire:model="consentSource" maxlength="500" required placeholder="For example: ticked the box on the 2026 expo form"></textarea>@error('consentSource')<span class="field-error">{{ $message }}</span>@enderror</label>
                <div class="flex justify-end gap-2"><button type="button" class="ui-button button button-quiet" wire:click="$set('creating', false)">Cancel</button><button type="submit" class="ui-button button button-primary" wire:loading.attr="disabled">Create list</button></div>
            </form>
        </div>
    @endif
</div>
