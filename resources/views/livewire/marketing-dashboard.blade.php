<div @if($live) wire:poll.10s @endif>
    <div class="page-header">
        <div><div class="eyebrow">Elite Marketing</div><h1 class="page-title">Campaigns</h1><p class="page-description">WhatsApp and email campaigns. One campaign runs on each channel at a time.</p></div>
        @can('marketing.campaigns.edit')<div class="page-actions"><button type="button" class="ui-button button button-quiet" wire:click="clearFinished" wire:confirm="Clear all finished campaigns from this list? Their results are kept.">Clear finished</button><button type="button" class="ui-button button button-primary" wire:click="$set('creating', true)">New campaign</button></div>@endcan
    </div>
    @if($notice)<div class="notice notice-{{ $noticeTone }}" role="status">{{ $notice }}</div>@endif
    @unless($schedulerRunning)<div class="notice notice-warning">Background sending isn't running on this server, so no campaign can send. An administrator can find the cron job in Marketing settings.</div>@endunless

    <div class="marketing-cards">
        @foreach($cards as $key => $card)
            @php($current = $card['current'])
            <section class="panel" aria-label="{{ \App\Models\MarketingCampaign::CHANNELS[$key] }}">
                <div class="panel-heading"><h2>{{ \App\Models\MarketingCampaign::CHANNELS[$key] }}</h2><x-ui-status :status="! $card['connected'] ? 'neutral' : ($current ? 'running' : 'active')" :label="! $card['connected'] ? 'Not connected' : ($current ? $current->status_label : 'Ready')" /></div>
                <div class="panel-content">
                    @if($current)
                        @php($done = $current->recipients_count - $current->pending_count - $current->sending_count)
                        <a class="font-semibold text-brand hover:underline" href="{{ route('marketing.campaigns.show', $current->id) }}">{{ $current->name }}</a>
                        <progress class="marketing-progress" max="{{ max(1, $current->recipients_count) }}" value="{{ $done }}" aria-label="Progress of {{ $current->name }}"></progress>
                        <p class="help-text">{{ number_format($done) }} of {{ number_format($current->recipients_count) }} done{{ $current->failed_count ? ', '.number_format($current->failed_count).' failed' : '' }}{{ $current->unknown_count ? ', '.number_format($current->unknown_count).' to review' : '' }}@if($current->status_label === 'Waiting'). Continues at {{ $current->next_run_at->format('H:i') }}@endif</p>
                    @else
                        <p class="help-text">Nothing is sending.</p>
                    @endif
                    <p class="help-text">{{ $card['waiting'] }} {{ \Illuminate\Support\Str::plural('campaign', $card['waiting']) }} queued or scheduled</p>
                </div>
            </section>
        @endforeach
    </div>

    <section class="panel" style="margin-top:14px" aria-label="Campaigns">
        <div class="toolbar">
            <input class="search-input" type="search" wire:model.live.debounce.400ms="search" maxlength="150" placeholder="Search campaigns" aria-label="Search campaigns">
            <select class="filter-select" wire:model.live="channel" aria-label="Channel"><option value="">All channels</option>@foreach(\App\Models\MarketingCampaign::CHANNELS as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select>
            <select class="filter-select" wire:model.live="status" aria-label="Status"><option value="">All statuses</option>@foreach(\App\Models\MarketingCampaign::STATUSES as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach<option value="cleared">Cleared</option></select>
            <span class="toolbar-count">{{ number_format($campaigns->total()) }} {{ \Illuminate\Support\Str::plural('campaign', $campaigns->total()) }}</span>
        </div>
        <div class="table-wrap fit-workspace-scroll">
            <table class="data-table fit-workspace-table has-pinned-actions" data-default-column-widths="28,11,12,19,12,18">
                <thead><tr><th scope="col" data-min-width="190">Campaign</th><th scope="col" data-min-width="95">Channel</th><th scope="col" data-min-width="110">Status</th><th scope="col" data-min-width="170">Progress</th><th scope="col" data-min-width="120">Starts</th><th scope="col" class="text-right" data-min-width="210">Actions</th></tr></thead>
                <tbody>
                    @forelse($campaigns as $campaign)
                        <tr wire:key="campaign-{{ $campaign->id }}">
                            <td><a class="font-semibold text-brand hover:underline" href="{{ route($campaign->status === 'draft' && auth()->user()->can('marketing.campaigns.edit') ? 'marketing.campaigns.edit' : 'marketing.campaigns.show', $campaign->id) }}">{{ $campaign->name }}</a><div class="muted">{{ $campaign->code }} · {{ $campaign->list?->name ?? 'List deleted' }}</div></td>
                            <td>{{ \App\Models\MarketingCampaign::CHANNELS[$campaign->channel] }}</td>
                            <td><x-ui-status :status="$campaign->status" :label="$campaign->status_label" /></td>
                            <td>@if($campaign->status === 'draft')—@else{{ number_format($campaign->sent_count) }} of {{ number_format($campaign->recipients_count) }} sent<div class="muted">{{ implode(', ', array_filter([$campaign->failed_count ? $campaign->failed_count.' failed' : null, $campaign->unknown_count ? $campaign->unknown_count.' to review' : null, $campaign->skipped_count ? $campaign->skipped_count.' skipped' : null])) }}</div>@endif</td>
                            <td class="whitespace-nowrap">{{ $campaign->scheduled_at?->format('d M Y, H:i') ?? '—' }}</td>
                            <td><div class="row-actions">@include('livewire.partials.marketing-campaign-actions')
                                @if($campaign->status === 'draft')@can('marketing.campaigns.edit')<a class="ui-button button button-quiet button-sm" href="{{ route('marketing.campaigns.edit', $campaign->id) }}" aria-label="Edit {{ $campaign->name }}">Edit</a><button type="button" class="ui-button button button-quiet button-sm" wire:click="deleteDraft({{ $campaign->id }})" wire:confirm="Delete the draft &quot;{{ $campaign->name }}&quot;? This can't be undone." aria-label="Delete {{ $campaign->name }}">Delete</button>@endcan
                                @else<a class="ui-button button button-quiet button-sm" href="{{ route('marketing.campaigns.show', $campaign->id) }}" aria-label="View {{ $campaign->name }}">View</a>@endif
                            </div></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="empty-state">{{ $search !== '' || $channel !== '' || $status !== '' ? 'No campaigns match these filters.' : 'No campaigns yet. Add a contact list, then create a campaign.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="table-pager">{{ $campaigns->links() }}</div>
    </section>

    @if($creating)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/40 p-4" role="presentation" x-data @keydown.escape.window="$wire.set('creating', false)">
            <form wire:submit="create" class="panel panel-padded w-full max-w-md space-y-4" role="dialog" aria-modal="true" aria-labelledby="new-campaign-title">
                <h2 id="new-campaign-title" class="section-title">New campaign</h2>
                <label class="field"><span class="field-label">Name *</span><input class="input" wire:model="newName" maxlength="150" required x-init="$el.focus()">@error('newName')<span class="field-error">{{ $message }}</span>@enderror</label>
                <label class="field"><span class="field-label">Channel *</span><select class="select" wire:model.live="newChannel">@foreach(\App\Models\MarketingCampaign::CHANNELS as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></label>
                <label class="field"><span class="field-label">Contact list *</span><select class="select" wire:model="newList" required><option value="">Choose a list</option>@foreach($lists as $list)<option value="{{ $list->id }}">{{ $list->name }}</option>@endforeach</select>@if($lists->isEmpty())<span class="help-text">There are no lists for this channel yet. Add one under Contact lists.</span>@endif @error('newList')<span class="field-error">{{ $message }}</span>@enderror</label>
                <div class="flex justify-end gap-2"><button type="button" class="ui-button button button-quiet" wire:click="$set('creating', false)">Cancel</button><button type="submit" class="ui-button button button-primary" wire:loading.attr="disabled">Create draft</button></div>
            </form>
        </div>
    @endif
</div>
