<div class="space-y-5">
    <header class="page-header">
        <div><h1 class="page-title">Dashboard</h1><p class="page-description">Resume work and see what needs attention.</p></div>
        @can('quotations.create') <a class="ui-button button button-primary" href="{{ route('quotations.create') }}">Prepare quotation</a> @endcan
    </header>

    <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4" aria-label="Workspace summaries">
        @can('mboq.items.view')
            <a class="panel metric-card block transition hover:border-brand" href="{{ route('mboq.items') }}"><div class="metric-label">MBOQ items</div><div class="metric-value">{{ number_format($items ?? 0) }}</div><div class="metric-note">Catalog records</div></a>
        @endcan
        @can('mboq.rates.view')
            <a class="panel metric-card block transition hover:border-brand" href="{{ route('mboq.items', ['approvalFilter' => 'approved']) }}"><div class="metric-label">Approved items</div><div class="metric-value">{{ number_format($approvedItems ?? 0) }}</div><div class="metric-note">Approved catalog rates</div></a>
            <a class="panel metric-card block transition hover:border-brand" href="{{ route('mboq.rate-review') }}"><div class="metric-label">Items pending review</div><div class="metric-value">{{ number_format($pendingRates ?? 0) }}</div><div class="metric-note">Review rate evidence</div></a>
        @endcan
        @if(! is_null($drafts) && (auth()->user()->can('quotations.create') || auth()->user()->can('quotations.edit_own') || auth()->user()->can('quotations.edit_all')))
            <a class="panel metric-card block transition hover:border-brand" href="{{ route('quotations.saved', ['status' => 'draft']) }}"><div class="metric-label">Draft quotations</div><div class="metric-value">{{ number_format($drafts) }}</div><div class="metric-note">Open All Quotations to continue</div></a>
        @endif
        @foreach($commercial as $status => $count)
            @if(auth()->user()->can('quotations.view_all') || auth()->user()->can('quotations.view_own'))
                <a class="panel metric-card block transition hover:border-brand" href="{{ route('quotations.saved', ['status' => $status]) }}"><div class="metric-label">{{ \Illuminate\Support\Str::headline($status) }} quotations</div><div class="metric-value">{{ number_format($count) }}</div><div class="metric-note">Open All Quotations</div></a>
            @endif
        @endforeach
        @can('purchase_orders.view')
            <a class="panel metric-card block transition hover:border-brand" href="{{ route('purchase-orders.index') }}"><div class="metric-label">Purchase orders received</div><div class="metric-value">{{ number_format($purchaseOrders ?? 0) }}</div><div class="metric-note">Open purchase-order register</div></a>
        @endcan
    </section>

    <div class="grid gap-4 xl:grid-cols-2">
        @if($recentQuotes->isNotEmpty())
            <section class="panel">
                <div class="panel-heading"><h2 class="section-title">Recent quotations</h2><a class="text-link" href="{{ route('quotations.saved') }}">View register</a></div>
                <div class="overflow-x-auto"><table class="data-table w-full"><thead><tr><th>Number</th><th>Client</th><th>Status</th><th class="text-right">Total</th></tr></thead><tbody>
                    @foreach($recentQuotes as $quote)
                        <tr><td><a class="text-link" href="{{ route('quotations.saved') }}">{{ $quote->family?->quotation_number ?? 'Draft' }}-R{{ $quote->revision_number }}</a></td><td>{{ $quote->client?->company_name ?? 'Client not selected' }}</td><td><x-ui-status :status="$quote->review_status" :label="$quote->review_status === 'po_received' ? 'PO received' : null" /></td><td class="text-right">{{ number_format((float) $quote->grand_total, 2) }}</td></tr>
                    @endforeach
                </tbody></table></div>
            </section>
        @endif
        @if($recentActivity->isNotEmpty())
            <section class="panel">
                <div class="panel-heading"><h2 class="section-title">Recent activity</h2>@can('administration.audit.view')<a class="text-link" href="{{ route('admin.audit') }}">Audit log</a>@endcan</div>
                <ol class="divide-y divide-slate-100">@foreach($recentActivity as $event)<li class="activity-row flex items-start justify-between gap-4"><div><div class="font-medium">{{ str_replace('.', ' · ', $event->action) }}</div><div class="text-sm text-muted">{{ $event->created_at?->format('d M Y, H:i') }}</div></div><span class="badge badge-neutral">{{ class_basename($event->subject_type ?? 'Workspace') }}</span></li>@endforeach</ol>
            </section>
        @endif
        @if($recentQuotes->isEmpty() && $recentActivity->isEmpty())
            <section class="panel panel-padded"><h2 class="section-title">Your workspace is ready</h2><p class="mt-2 text-sm text-muted">Start by adding a client or reviewing the item catalog.</p><div class="mt-4 flex flex-wrap gap-2">@can('clients.view')<a class="ui-button button button-secondary" href="{{ route('clients') }}">View clients</a>@endcan @can('mboq.items.view')<a class="ui-button button button-secondary" href="{{ route('mboq.items') }}">Browse MBOQ</a>@endcan</div></section>
        @endif
    </div>
</div>
