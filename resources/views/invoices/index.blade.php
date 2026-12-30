<x-layouts.app>
@php($search = trim((string) request('q')))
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

    <section class="elite-panel-shadow overflow-hidden rounded-xl border border-slate-200 bg-white" aria-label="RA bill list">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 p-4">
            <form method="GET" role="search" class="flex w-full gap-2 sm:w-auto">
                <input type="hidden" name="per_page" value="{{ request('per_page', 10) }}">
                <label class="sr-only" for="ra-search">Search RA bills</label>
                <input id="ra-search" name="q" value="{{ $search }}" placeholder="Search RA number or client" class="h-9 w-full min-w-0 rounded border-slate-300 text-sm sm:w-80">
                <button class="ui-button h-9 shrink-0 rounded border border-slate-300 px-3 text-sm hover:bg-slate-50">Search</button>
                @if ($search !== '')<a href="{{ route('invoices.index', ['per_page' => request('per_page', 10)]) }}" class="ui-button inline-flex h-9 shrink-0 items-center rounded px-2 text-sm text-slate-600 hover:underline">Clear</a>@endif
            </form>
            <p class="text-sm text-slate-500">{{ $raBills->total() }} {{ \Illuminate\Support\Str::plural('RA bill', $raBills->total()) }}</p>
        </div>

        <div class="overflow-x-auto fit-workspace-scroll">
            <table class="fit-workspace-table w-full text-left text-sm" data-default-column-widths="22,28,17,14,19">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-600">
                    <tr>
                        <th scope="col" data-min-width="140" class="px-4 py-3">RA bill</th>
                        <th scope="col" data-min-width="140" class="px-4 py-3">Client</th>
                        <th scope="col" data-min-width="110" class="px-4 py-3">Customer PO</th>
                        <th scope="col" data-min-width="110" class="px-4 py-3">Status</th>
                        <th scope="col" data-min-width="140" class="px-4 py-3 text-right">Bill total (incl. GST)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    @forelse ($raBills as $raBill)
                        <tr class="relative hover:bg-slate-50">
                            <td class="px-4 py-3">
                                {{-- The link covers the whole row. --}}
                                <a class="font-semibold text-brand after:absolute after:inset-0 hover:underline" href="{{ route('invoices.show', $raBill) }}">{{ $raBill->ra_number }}</a>
                                <span class="mt-0.5 block text-xs text-slate-500">RA{{ $raBill->sequence }}{{ $raBill->is_final ? ' · Final bill' : '' }}</span>
                            </td>
                            <td class="px-4 py-3 text-slate-800">{{ $raBill->client?->company_name ?? '—' }}@if ($raBill->project_name)<span class="mt-0.5 block text-xs text-slate-500">{{ $raBill->project_name }}</span>@endif</td>
                            <td class="px-4 py-3 text-slate-600">{{ $raBill->purchaseOrder?->po_number ?? '—' }}</td>
                            <td class="px-4 py-3"><span class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-medium {{ $raBill->status === 'submitted' ? 'bg-amber-50 text-amber-800' : 'bg-slate-100 text-slate-700' }}"><span class="h-1.5 w-1.5 rounded-full bg-current" aria-hidden="true"></span>{{ \Illuminate\Support\Str::headline($raBill->status) }}</span></td>
                            <td class="whitespace-nowrap px-4 py-3 text-right font-medium tabular-nums text-slate-900">{{ $raBill->total !== null ? number_format((float) $raBill->total, 2) : '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-10 text-center text-slate-500">{{ $search !== '' ? 'No RA bills match your search.' : 'No RA bills yet.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{ $raBills->links() }}
</div>
</x-layouts.app>
