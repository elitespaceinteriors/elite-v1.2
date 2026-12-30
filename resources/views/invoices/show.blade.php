<x-layouts.app>
@php($editable = $raBill->status === 'draft' && (auth()->user()->hasPermission('invoices.edit_all') || (auth()->user()->hasPermission('invoices.edit') && (int) $raBill->created_by === (int) auth()->id())))
<div class="space-y-5">
    <header class="flex items-start justify-between gap-4">
        <div>
            <p class="text-xs uppercase tracking-wide text-slate-500">Billing / Invoices</p>
            <h1 class="mt-1 text-xl font-semibold text-slate-900">{{ $raBill->ra_number }} <span class="text-slate-400">· RA{{ $raBill->sequence }}</span></h1>
            <p class="mt-1 text-sm text-slate-600">{{ $raBill->client?->company_name }} · PO {{ $raBill->purchaseOrder?->po_number }} · {{ $raBill->project_name ?: 'No project' }}</p>
        </div>
        <span class="inline-flex h-7 items-center rounded-full border border-slate-300 bg-slate-50 px-3 text-xs font-semibold uppercase tracking-wide text-slate-700">{{ ucfirst($raBill->status) }}</span>
    </header>

    @if (session('status'))<div class="rounded-md border border-emerald-300 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="rounded-md border border-rose-300 bg-rose-50 px-4 py-3 text-sm text-rose-900">{{ $errors->first() }}</div>@endif

    <form method="POST" action="{{ route('invoices.items.update', $raBill) }}" class="rounded-md border border-slate-200 bg-white">
        @csrf
        @method('PUT')
        <input type="hidden" name="lock_version" value="{{ $raBill->lock_version }}">
        <div class="overflow-x-auto fit-workspace-scroll">
            <table class="fit-workspace-table w-full text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-600">
                    <tr>
                        <th class="px-4 py-3">#</th>
                        <th class="px-4 py-3">Item</th>
                        <th class="px-4 py-3">Unit</th>
                        <th class="px-4 py-3 text-right">Approved qty</th>
                        <th class="px-4 py-3 text-right">Rate</th>
                        <th class="px-4 py-3 text-right">This bill qty</th>
                        <th class="px-4 py-3 text-right">This bill amount</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    @foreach ($raBill->items as $item)
                        <tr>
                            <td class="px-4 py-3 text-slate-500">{{ $item->display_order }}</td>
                            <td class="px-4 py-3"><div class="font-medium text-slate-900">{{ $item->source_snapshot['item_code'] ?? '' }} {{ $item->source_snapshot['title'] ?? '' }}</div><div class="text-xs text-slate-500">{{ $item->source_snapshot['description'] ?? '' }}</div></td>
                            <td class="px-4 py-3">{{ $item->source_snapshot['unit'] ?? '' }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ number_format((float) ($item->source_snapshot['approved_qty'] ?? 0), 2) }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ number_format((float) ($item->source_snapshot['rate'] ?? 0), 2) }}</td>
                            <td class="px-4 py-3 text-right">
                                @if ($editable)
                                    <input type="number" step="0.0001" min="0" name="items[{{ $item->id }}][this_bill_quantity]" value="{{ $item->this_bill_quantity !== null ? rtrim(rtrim((string) $item->this_bill_quantity, '0'), '.') : '' }}" class="h-9 w-28 rounded border-slate-300 text-right text-sm tabular-nums">
                                @else
                                    <span class="tabular-nums">{{ $item->this_bill_quantity !== null ? number_format((float) $item->this_bill_quantity, 2) : '—' }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $item->this_bill_amount !== null ? number_format((float) $item->this_bill_amount, 2) : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr class="bg-slate-50 font-semibold">
                        <td class="px-4 py-3" colspan="6">This bill subtotal</td>
                        <td class="px-4 py-3 text-right tabular-nums">{{ $raBill->total !== null ? number_format((float) $raBill->total, 2) : '0.00' }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
        @if ($editable)
            <div class="flex items-center justify-end gap-2 border-t border-slate-200 p-4">
                <button class="ui-button h-9 rounded border border-slate-300 px-3 text-sm font-medium hover:bg-slate-50">Save quantities</button>
            </div>
        @endif
    </form>

    @if ($raBill->status === 'draft' && auth()->user()->hasPermission('invoices.submit'))
        <form method="POST" action="{{ route('invoices.submit', $raBill) }}" class="rounded-md border border-slate-200 bg-white p-4">
            @csrf
            <input type="hidden" name="lock_version" value="{{ $raBill->lock_version }}">
            <label class="block text-sm font-medium text-slate-700" for="submit-remark">Submit for review</label>
            <textarea id="submit-remark" name="remark" rows="2" class="mt-1 block w-full rounded border-slate-300 text-sm" placeholder="Optional note for the reviewer"></textarea>
            <div class="mt-3 flex justify-end"><button class="ui-button h-9 rounded bg-brand px-4 text-sm font-semibold text-white hover:bg-brand-dark">Submit RA bill</button></div>
        </form>
    @endif

    <section class="rounded-md border border-slate-200 bg-white p-4">
        <h2 class="text-sm font-semibold text-slate-900">History</h2>
        <ul class="mt-2 space-y-1 text-sm text-slate-600">
            @forelse ($raBill->statusHistory as $event)
                <li>{{ $event->created_at?->format('d M Y H:i') }} — {{ $event->from_status ? ucfirst($event->from_status).' → ' : '' }}{{ ucfirst($event->to_status) }} by {{ $event->changedBy?->name }}@if ($event->remark) · {{ $event->remark }}@endif</li>
            @empty
                <li class="text-slate-500">No history yet.</li>
            @endforelse
        </ul>
    </section>
</div>
</x-layouts.app>
