<div>
    <div class="page-header"><div><div class="eyebrow">Administration · Operations</div><h1 class="page-title">Queue and background jobs</h1><p class="page-description">Database queue status and failed jobs. Worker process health is managed outside the web request.</p></div></div>
    @if($notice)<div class="notice" role="status">{{ $notice }}</div>@endif
    <section class="panel panel-content settings-list" style="margin:14px 0"><div><span>Queue driver</span><strong>{{ $driver }}</strong></div><div><span>Pending jobs</span><strong>{{ $pendingCount ?? 'Unavailable' }}</strong></div><div><span>Failed jobs</span><strong>{{ $failedCount ?? 'Unavailable' }}</strong></div></section>
    <section class="panel"><div class="panel-heading"><div><h2>Recent failed jobs</h2><span class="help-text">Payloads and exception messages are not shown. Web retries require an explicit class allowlist.</span></div></div>
        <div class="panel-content"><p class="help-text">{{ $workerStatus }}</p></div>
        <div class="table-wrap"><table class="data-table"><thead><tr><th>Job ID</th><th>Type</th><th>Queue</th><th>Failed at</th><th class="text-right">Actions</th></tr></thead><tbody>
            @forelse($failedRows as $job)<tr><td>{{ $job['uuid'] }}</td><td>{{ $job['job'] }}</td><td>{{ $job['queue'] }}</td><td>{{ $job['failed_at'] }}</td><td class="text-right">@if($job['retryable'])<button type="button" class="ui-button button button-secondary button-sm" wire:click="retry({{ $job['id'] }})" wire:confirm="Retry this approved idempotent job?">Retry approved job</button>@else<span class="help-text">Manual review required</span>@endif</td></tr>
            @empty<tr><td colspan="5"><div class="empty-state">No failed jobs are available, or the failed-jobs table has not been configured.</div></td></tr>@endforelse
        </tbody></table></div>
    </section>
</div>
