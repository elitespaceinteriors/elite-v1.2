<div>
    <div class="page-header"><div><div class="eyebrow">Elite Marketing</div><h1 class="page-title">Logs</h1><p class="page-description">Every request made to the sending services. Keys are never recorded.</p></div>
        <div class="page-actions"><button type="button" class="ui-button button button-quiet" wire:click="export">Export</button>
            @can('marketing.settings.manage')<label class="help-text">Older than <select class="filter-select" wire:model.live="clearDays" aria-label="Age of logs to delete">@foreach([30, 90, 180, 365] as $days)<option value="{{ $days }}">{{ $days }} days</option>@endforeach</select></label><button type="button" class="ui-button button button-quiet" wire:click="clearOld" wire:confirm="Delete all log entries older than {{ (int) $clearDays }} days? This can't be undone. Campaign results are kept.">Delete old logs</button>@endcan</div></div>
    @if($notice)<div class="notice notice-{{ $noticeTone }}" role="status">{{ $notice }}</div>@endif
    <section class="panel" style="margin-top:14px" aria-label="Logs">
        <div class="toolbar">
            <input class="search-input" type="search" wire:model.live.debounce.400ms="recipient" maxlength="254" placeholder="Search recipients" aria-label="Recipient">
            <select class="filter-select" wire:model.live="channel" aria-label="Channel"><option value="">All channels</option>@foreach(\App\Models\MarketingCampaign::CHANNELS as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select>
            <select class="filter-select" wire:model.live="campaign" aria-label="Campaign" style="max-width:200px"><option value="">All campaigns</option>@foreach($campaigns as $item)<option value="{{ $item->id }}">{{ $item->name }}</option>@endforeach</select>
            <select class="filter-select" wire:model.live="status" aria-label="Answer"><option value="">All answers</option>@foreach(\App\Models\MarketingApiLog::STATUSES as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select>
            <input class="filter-select" type="text" inputmode="numeric" wire:model.live.debounce.400ms="code" maxlength="3" placeholder="HTTP code" aria-label="HTTP code" style="width:105px">
            <input class="filter-select" type="date" wire:model.live="from" aria-label="From date"><input class="filter-select" type="date" wire:model.live="to" aria-label="To date">
            @if($filtered)<button type="button" class="ui-button button button-quiet button-sm" wire:click="clearFilters">Clear</button>@endif
            <span class="toolbar-count">{{ number_format($logs->total()) }} {{ \Illuminate\Support\Str::plural('entry', $logs->total()) }}</span>
        </div>
        <div class="table-wrap fit-workspace-scroll"><table class="data-table fit-workspace-table" data-default-column-widths="14,22,20,14,30">
            <thead><tr><th scope="col" data-min-width="130">Time</th><th scope="col" data-min-width="160">Recipient</th><th scope="col" data-min-width="140">Campaign</th><th scope="col" data-min-width="130">Answer</th><th scope="col" data-min-width="220">Details</th></tr></thead>
            <tbody>@forelse($logs as $log)
                <tr wire:key="log-{{ $log->id }}"><td class="whitespace-nowrap">{{ $log->created_at->format('d M Y, H:i:s') }}</td><td>{{ $log->recipient }}<div class="muted">{{ \App\Models\MarketingCampaign::CHANNELS[$log->channel] }}</div></td><td>{{ $log->campaign?->name ?? 'Deleted' }}</td><td><x-ui-status :status="match($log->status) { 'accepted' => 'success', 'throttled' => 'warning', 'unknown' => 'returned', default => 'failed' }" :label="\App\Models\MarketingApiLog::STATUSES[$log->status]" />@if($log->http_code)<div class="muted">Code {{ $log->http_code }}</div>@endif</td>
                    <td><details><summary style="cursor:pointer">{{ \Illuminate\Support\Str::limit($log->message_excerpt ?: ($log->file_info ?: 'Show details'), 60) }}</summary><dl class="marketing-log-details"><dt>Message</dt><dd>{{ $log->message_excerpt ?: '—' }}</dd><dt>Files</dt><dd>{{ $log->file_info ?: '—' }}</dd><dt>Response</dt><dd>{{ $log->response ?: 'Empty' }}</dd></dl></details></td></tr>
            @empty<tr><td colspan="5" class="empty-state">{{ $filtered ? 'No log entries match these filters.' : 'Nothing has been sent yet.' }}</td></tr>@endforelse</tbody></table></div>
        <div class="table-pager">{{ $logs->links() }}</div>
    </section>
</div>
