<x-layouts.app>
@php
    $search = trim((string) request('q'));
    $canViewAttachment = auth()->user()->hasPermission('view_po_details') || auth()->user()->hasPermission('purchase_orders.download');
    $statusTones = [
        'approved' => 'bg-emerald-50 text-emerald-800',
        'submitted' => 'bg-amber-50 text-amber-800',
        'returned' => 'bg-orange-50 text-orange-800',
        'rejected' => 'bg-rose-50 text-rose-800',
    ];
@endphp
<div class="space-y-5">
    <header>
        <p class="text-xs uppercase tracking-wide text-slate-500">Quotations / Purchase orders</p>
        <h1 class="mt-1 text-xl font-semibold text-slate-900">Purchase orders</h1>
        <p class="mt-1 text-sm text-slate-600">Customer POs recorded against accepted quotations.</p>
    </header>

    @if (session('status'))<div class="rounded-md border border-emerald-300 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">{{ session('status') }}</div>@endif

    <section class="elite-panel-shadow overflow-hidden rounded-xl border border-slate-200 bg-white" aria-label="Purchase order list">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 p-4">
            <form method="GET" role="search" class="flex w-full gap-2 sm:w-auto">
                <input type="hidden" name="per_page" value="{{ request('per_page', 10) }}">
                <label class="sr-only" for="po-search">Search purchase orders</label>
                <input id="po-search" name="q" value="{{ $search }}" placeholder="Search PO, client, or quotation" class="h-9 w-full min-w-0 rounded border-slate-300 text-sm sm:w-80">
                <button class="ui-button h-9 shrink-0 rounded border border-slate-300 px-3 text-sm hover:bg-slate-50">Search</button>
                @if ($search !== '')<a href="{{ route('purchase-orders.index', ['per_page' => request('per_page', 10)]) }}" class="ui-button inline-flex h-9 shrink-0 items-center rounded px-2 text-sm text-slate-600 hover:underline">Clear</a>@endif
            </form>
            <p class="text-sm text-slate-500">{{ $purchaseOrders->total() }} {{ \Illuminate\Support\Str::plural('purchase order', $purchaseOrders->total()) }}</p>
        </div>

        <div class="overflow-x-auto fit-workspace-scroll">
            <table class="fit-workspace-table w-full text-left text-sm" data-default-column-widths="22,22,13,14,16,13">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-600">
                    <tr>
                        <th scope="col" data-min-width="140" class="px-4 py-3">Purchase order</th>
                        <th scope="col" data-min-width="110" class="px-4 py-3">Client</th>
                        <th scope="col" data-min-width="100" class="px-4 py-3">Received</th>
                        <th scope="col" data-min-width="110" class="px-4 py-3">Status</th>
                        <th scope="col" data-min-width="140" class="px-4 py-3 text-right">PO total (incl. GST)</th>
                        <th scope="col" data-min-width="90" class="px-4 py-3">Document</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    @forelse ($purchaseOrders as $po)
                        @php($status = $po->status ?? 'approved')
                        <tr class="relative hover:bg-slate-50">
                            <td class="px-4 py-3">
                                {{-- The link covers the whole row; the document link sits above it. --}}
                                <a class="font-semibold text-brand after:absolute after:inset-0 hover:underline" href="{{ route('purchase-orders.show', $po) }}">{{ $po->po_number }}</a>
                                <span class="mt-0.5 block whitespace-nowrap text-xs text-slate-500">{{ $po->revision->family->quotation_number }}-R{{ $po->revision->revision_number }}</span>
                            </td>
                            <td class="px-4 py-3 text-slate-800">{{ $po->client->company_name }}</td>
                            <td class="whitespace-nowrap px-4 py-3 tabular-nums text-slate-600">{{ $po->received_date->format('d M Y') }}</td>
                            <td class="px-4 py-3"><span class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-medium {{ $statusTones[$status] ?? 'bg-slate-100 text-slate-700' }}"><span class="h-1.5 w-1.5 rounded-full bg-current" aria-hidden="true"></span>{{ \Illuminate\Support\Str::headline($status) }}</span></td>
                            <td class="whitespace-nowrap px-4 py-3 text-right font-medium tabular-nums text-slate-900">{{ $po->po_total_value !== null ? number_format((float) $po->po_total_value, 2) : '—' }}</td>
                            <td class="px-4 py-3">
                                @if (! $po->customer_attachment_path)
                                    <span class="text-slate-400">—</span>
                                @elseif ($canViewAttachment)
                                    @php($documentName = $po->customer_attachment_name ?? 'Customer original')
                                    <a class="relative z-10 text-brand underline" href="{{ route('purchase-orders.attachment', $po) }}" title="{{ $documentName }}" aria-label="View {{ $documentName }}">View</a>
                                @else
                                    <span class="text-slate-500">Private</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-10 text-center text-slate-500">{{ $search !== '' ? 'No purchase orders match your search.' : 'No purchase orders recorded yet.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{ $purchaseOrders->links() }}
</div>
</x-layouts.app>
