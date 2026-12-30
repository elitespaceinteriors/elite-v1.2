<x-layouts.app>
<div class="space-y-5">
    <header class="flex items-start justify-between gap-4">
        <div>
            <p class="text-xs uppercase tracking-wide text-slate-500">Billing / Invoices</p>
            <h1 class="mt-1 text-xl font-semibold text-slate-900">RA bills</h1>
            <p class="mt-1 text-sm text-slate-600">Running-account bills raised against approved customer purchase orders.</p>
        </div>
        @can('invoices.create')
            <a class="ui-button inline-flex h-9 shrink-0 items-center justify-center rounded bg-brand px-3 text-sm font-semibold text-white hover:bg-brand-dark" href="{{ route('invoices.create') }}">New RA bill</a>
        @endcan
    </header>

    @if (session('status'))<div class="rounded-md border border-emerald-300 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">{{ session('status') }}</div>@endif

    <div class="rounded-md border border-slate-200 bg-white">
        <form method="GET" class="flex gap-2 border-b border-slate-200 p-4">
            <input type="hidden" name="per_page" value="{{ request('per_page', 10) }}">
            <label class="sr-only" for="ra-search">Search RA bills</label>
            <input id="ra-search" name="q" value="{{ request('q') }}" placeholder="Search RA number or client" class="h-9 w-80 rounded border-slate-300 text-sm">
            <button class="ui-button h-9 rounded border border-slate-300 px-3 text-sm hover:bg-slate-50">Search</button>
        </form>
        <div class="overflow-x-auto fit-workspace-scroll">
            <table class="fit-workspace-table w-full text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-600">
                    <tr>
                        <th class="px-4 py-3">RA number</th>
                        <th class="px-4 py-3">Client</th>
                        <th class="px-4 py-3">Customer PO</th>
                        <th class="px-4 py-3">Project</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">This bill total (incl. GST)</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    @forelse ($raBills as $raBill)
                        <tr>
                            <td class="px-4 py-3 font-medium">{{ $raBill->ra_number }} <span class="text-slate-400">· RA{{ $raBill->sequence }}</span></td>
                            <td class="px-4 py-3">{{ $raBill->client?->company_name }}</td>
                            <td class="px-4 py-3">{{ $raBill->purchaseOrder?->po_number }}</td>
                            <td class="px-4 py-3">{{ $raBill->project_name ?: '—' }}</td>
                            <td class="px-4 py-3">{{ ucfirst($raBill->status) }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $raBill->total !== null ? number_format((float) $raBill->total, 2) : '—' }}</td>
                            <td class="px-4 py-3"><a class="text-brand underline" href="{{ route('invoices.show', $raBill) }}">Open</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-10 text-center text-slate-500">No RA bills yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-200 p-4">{{ $raBills->links() }}</div>
    </div>
</div>
</x-layouts.app>
