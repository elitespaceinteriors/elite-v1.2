<div>
    <div class="page-header"><div><div class="eyebrow">Elite Marketing</div><h1 class="page-title">Opt-outs</h1><p class="page-description">These people never get campaigns on the channel shown, whichever list they are in.</p></div></div>
    @if($notice)<div class="notice notice-{{ $noticeTone }}" role="status">{{ $notice }}</div>@endif
    @can('marketing.contacts.manage')
        <form class="panel" wire:submit="add" style="margin-top:14px" aria-label="Add an opt-out"><div class="panel-heading"><h2>Add an opt-out</h2></div><div class="panel-content" style="display:flex;flex-wrap:wrap;gap:12px;align-items:flex-start">
            <label class="field"><span class="field-label">Channel</span><select class="select" wire:model="channel">@foreach(\App\Models\MarketingCampaign::CHANNELS as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></label>
            <label class="field" style="flex:1 1 200px"><span class="field-label">Phone number or email</span><input class="input" wire:model="address" maxlength="254" required>@error('address')<span class="field-error">{{ $message }}</span>@enderror</label>
            <label class="field" style="flex:1 1 200px"><span class="field-label">Reason</span><input class="input" wire:model="reason" maxlength="255" required placeholder="For example: replied STOP">@error('reason')<span class="field-error">{{ $message }}</span>@enderror</label>
            <button type="submit" class="ui-button button button-primary" style="align-self:flex-end" wire:loading.attr="disabled">Add</button>
        </div></form>
    @endcan
    <section class="panel" style="margin-top:14px" aria-label="Opt-outs">
        <div class="toolbar"><input class="search-input" type="search" wire:model.live.debounce.400ms="search" maxlength="254" placeholder="Search opt-outs" aria-label="Search opt-outs"><span class="toolbar-count">{{ number_format($rows->total()) }} {{ \Illuminate\Support\Str::plural('opt-out', $rows->total()) }}</span></div>
        <div class="table-wrap fit-workspace-scroll"><table class="data-table fit-workspace-table has-pinned-actions" data-default-column-widths="28,14,30,14,14">
            <thead><tr><th scope="col" data-min-width="180">Phone or email</th><th scope="col" data-min-width="100">Channel</th><th scope="col" data-min-width="180">Reason</th><th scope="col" data-min-width="110">Added</th><th scope="col" class="text-right" data-min-width="110">Actions</th></tr></thead>
            <tbody>@forelse($rows as $row)<tr wire:key="opt-out-{{ $row->id }}"><td>{{ $row->address }}</td><td>{{ \App\Models\MarketingCampaign::CHANNELS[$row->channel] }}</td><td>{{ $row->reason }}</td><td class="whitespace-nowrap">{{ $row->created_at->format('d M Y') }}</td><td><div class="row-actions">@can('marketing.contacts.manage')<button type="button" class="ui-button button button-quiet button-sm" wire:click="remove({{ $row->id }})" wire:confirm="Remove this opt-out? Only do this if {{ $row->address }} asked to get messages again." aria-label="Remove the opt-out for {{ $row->address }}">Remove</button>@endcan</div></td></tr>
            @empty<tr><td colspan="5" class="empty-state">{{ $search !== '' ? 'No opt-outs match this search.' : 'No one has opted out.' }}</td></tr>@endforelse</tbody></table></div>
        <div class="table-pager">{{ $rows->links() }}</div>
    </section>
</div>
