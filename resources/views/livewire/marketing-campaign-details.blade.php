<div @if(in_array($campaign->status, ['queued', 'running'], true)) wire:poll.10s @endif>
    <div class="page-header">
        <div><div class="eyebrow"><a href="{{ route('marketing.index') }}">Campaigns</a></div><h1 class="page-title">{{ $campaign->name }}</h1><p class="page-description">{{ $campaign->code }} · {{ \App\Models\MarketingCampaign::CHANNELS[$campaign->channel] }} · {{ $campaign->list?->name ?? 'List deleted' }}@if($campaign->parent) · Retry of <a class="text-brand hover:underline" href="{{ route('marketing.campaigns.show', $campaign->parent_id) }}">{{ $campaign->parent->code }}</a>@endif</p></div>
        <div class="page-actions"><x-ui-status :status="$campaign->status" :label="$campaign->status_label" />
            @if($retried)<a class="ui-button button button-quiet button-sm" href="{{ route('marketing.campaigns.show', $retried->id) }}">View retry</a>@php($campaign->failed_count = 0)@endif
            @include('livewire.partials.marketing-campaign-actions')
            @if($campaign->status === 'draft')@can('marketing.campaigns.edit')<a class="ui-button button button-primary button-sm" href="{{ route('marketing.campaigns.edit', $campaign->id) }}">Edit draft</a>@endcan @endif
            @can('marketing.logs.view')<a class="ui-button button button-quiet button-sm" href="{{ route('marketing.logs', ['campaign' => $campaign->id]) }}">Logs</a>@endcan
        </div>
    </div>
    @if($notice)<div class="notice notice-{{ $noticeTone }}" role="status">{{ $notice }}</div>@endif
    @if($campaign->status === 'paused' && $campaign->pause_reason)<div class="notice notice-warning">{{ $campaign->pause_reason }}</div>@endif

    <section class="grid gap-3 sm:grid-cols-3 xl:grid-cols-6" style="margin-top:14px" aria-label="Results">
        @foreach(['pending' => 'Pending', 'sent' => 'Sent', 'failed' => 'Failed', 'unknown' => 'Needs review', 'skipped' => 'Skipped'] as $key => $label)
            <div class="panel metric-card"><div class="metric-label">{{ $label }}</div><div class="metric-value">{{ number_format($campaign->{$key.'_count'} + ($key === 'pending' ? $campaign->sending_count : 0)) }}</div></div>
        @endforeach
        <div class="panel metric-card"><div class="metric-label">Total</div><div class="metric-value">{{ number_format($campaign->recipients_count) }}</div></div>
    </section>
    <p class="help-text" style="margin:10px 2px">"Sent" means the service accepted the message. It doesn't confirm delivery.@if($campaign->unknown_count) Messages that need review may have been sent, so they are never sent again automatically.@endif @if($campaign->scheduled_at) Starts {{ $campaign->scheduled_at->format('d M Y, H:i') }}.@endif @if($campaign->completed_at) Ended {{ $campaign->completed_at->format('d M Y, H:i') }}.@endif</p>

    <section class="panel" aria-label="Recipients">
        <div class="toolbar">
            <input class="search-input" type="search" wire:model.live.debounce.400ms="search" maxlength="254" placeholder="Search recipients" aria-label="Search recipients">
            <select class="filter-select" wire:model.live="status" aria-label="Result"><option value="">All results</option>@foreach(\App\Models\MarketingRecipient::STATUSES as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select>
            @can('marketing.contacts.export')<button type="button" class="ui-button button button-quiet button-sm" wire:click="export">Export</button>@endcan
            <span class="toolbar-count">{{ number_format($recipients->total()) }} {{ \Illuminate\Support\Str::plural('recipient', $recipients->total()) }}</span>
        </div>
        <div class="table-wrap fit-workspace-scroll"><table class="data-table fit-workspace-table has-pinned-actions" data-default-column-widths="26,14,28,14,18">
            <thead><tr><th scope="col" data-min-width="180">Recipient</th><th scope="col" data-min-width="120">Result</th><th scope="col" data-min-width="180">Details</th><th scope="col" data-min-width="120">Time</th><th scope="col" class="text-right" data-min-width="200">Actions</th></tr></thead>
            <tbody>
                @forelse($recipients as $recipient)
                    <tr wire:key="recipient-{{ $recipient->id }}"><td>{{ $recipient->address }}</td><td><x-ui-status :status="match($recipient->status) { 'sent' => 'success', 'sending' => 'running', 'unknown' => 'returned', 'failed' => 'failed', default => 'neutral' }" :label="\App\Models\MarketingRecipient::STATUSES[$recipient->status]" /></td><td>{{ $recipient->error_message ?? '—' }}</td><td class="whitespace-nowrap">{{ $recipient->processed_at?->format('d M, H:i') ?? '—' }}</td>
                        <td><div class="row-actions">@if($recipient->status === 'unknown')@can('marketing.campaigns.send')<button type="button" class="ui-button button button-quiet button-sm" wire:click="resolve({{ $recipient->id }}, true)" aria-label="Mark {{ $recipient->address }} as sent">Was sent</button><button type="button" class="ui-button button button-quiet button-sm" wire:click="resolve({{ $recipient->id }}, false)" wire:confirm="Mark as not sent? Retry failed will then message {{ $recipient->address }} again." aria-label="Mark {{ $recipient->address }} as not sent">Wasn't sent</button>@endcan @endif</div></td></tr>
                @empty<tr><td colspan="5" class="empty-state">{{ $campaign->status === 'draft' ? 'Recipients are added when the campaign starts.' : 'No recipients match these filters.' }}</td></tr>@endforelse
            </tbody></table></div>
        <div class="table-pager">{{ $recipients->links() }}</div>
    </section>
</div>
