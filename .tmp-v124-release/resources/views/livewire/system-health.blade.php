<div>
    <div class="page-header"><div><div class="eyebrow">Administration · Operations</div><h1 class="page-title">System health</h1><p class="page-description">Read-only health summary with optional services distinguished from failures.</p></div></div>
    <section class="panel" style="margin-top:14px"><div class="table-wrap"><table class="data-table"><thead><tr><th>Service</th><th>Observed state</th><th>Status</th></tr></thead><tbody>
        @foreach($items as [$name, $value, $status])<tr><th scope="row">{{ $name }}</th><td>{{ $value }}</td><td><x-ui-badge :tone="$status === 'healthy' ? 'success' : ($status === 'failed' ? 'danger' : ($status === 'warning' ? 'warning' : 'info'))">{{ ucfirst($status) }}</x-ui-badge></td></tr>@endforeach
    </tbody></table></div></section>
    <p class="help-text" style="margin-top:10px">This page does not expose connection strings, passwords, tokens, exception traces, or backup credentials. A green state reflects the listed local observation only.</p>
</div>
