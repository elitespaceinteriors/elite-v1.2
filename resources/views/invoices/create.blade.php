<x-layouts.app>
<div class="space-y-5">
    <header>
        <p class="text-xs uppercase tracking-wide text-slate-500">Billing / Invoices</p>
        <h1 class="mt-1 text-xl font-semibold text-slate-900">New RA bill</h1>
        <p class="mt-1 text-sm text-slate-600">Choose an approved customer purchase order to bill against. The RA bill freezes the PO's accepted lines.</p>
    </header>

    @if ($errors->any())<div class="rounded-md border border-rose-300 bg-rose-50 px-4 py-3 text-sm text-rose-900">{{ $errors->first() }}</div>@endif

    <div class="rounded-md border border-slate-200 bg-white">
        <form method="GET" class="flex flex-wrap gap-2 border-b border-slate-200 p-4">
            <input type="hidden" name="per_page" value="{{ request('per_page', 10) }}">
            <label class="sr-only" for="po-search">Search purchase orders</label>
            <input id="po-search" name="q" value="{{ request('q') }}" placeholder="Search PO or client" class="h-9 w-80 rounded border-slate-300 text-sm">
            <button class="ui-button h-9 rounded border border-slate-300 px-3 text-sm hover:bg-slate-50">Search</button>
        </form>
        <div class="overflow-x-auto fit-workspace-scroll">
            <table class="ui-table fit-workspace-table w-full text-left text-sm" data-default-column-widths="18,25,20,22,15">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-600">
                    <tr>
                        <th scope="col" class="px-4 py-3" data-min-width="110">Customer PO</th>
                        <th scope="col" class="px-4 py-3" data-min-width="130">Client</th>
                        <th scope="col" class="px-4 py-3" data-min-width="140">Accepted quotation</th>
                        <th scope="col" class="px-4 py-3" data-min-width="110">Project</th>
                        <th scope="col" class="px-4 py-3 text-right" data-min-width="140">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    @forelse ($purchaseOrders as $po)
                        <tr>
                            <td class="px-4 py-3 font-medium">{{ $po->po_number }}</td>
                            <td class="px-4 py-3">{{ $po->client?->company_name }}</td>
                            <td class="whitespace-nowrap px-4 py-3">{{ $po->revision?->family?->quotation_number }}-R{{ $po->revision?->revision_number }}</td>
                            <td class="px-4 py-3">{{ $po->commercial_snapshot['project_name'] ?? '—' }}</td>
                            <td class="px-4 py-3 text-right">
                                <form method="POST" action="{{ route('invoices.store') }}" x-data="{ sending: false }" x-on:submit="sending ? $event.preventDefault() : sending = true" x-on:pageshow.window="sending = false">
                                    @csrf
                                    <input type="hidden" name="creation_token" value="{{ \Illuminate\Support\Str::uuid() }}">
                                    <input type="hidden" name="purchase_order_id" value="{{ $po->id }}">
                                    <button x-bind:disabled="sending" class="ui-button h-9 rounded bg-brand px-3 text-sm font-semibold text-white hover:bg-brand-dark disabled:opacity-60"><span x-text="sending ? 'Drafting…' : 'Draft RA bill'">Draft RA bill</span></button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="empty-state">No approved purchase orders available to bill.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="table-pager">{{ $purchaseOrders->links() }}</div>
    </div>
</div>
</x-layouts.app>
