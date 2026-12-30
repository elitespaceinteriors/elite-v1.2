<div class="space-y-5">
<section class="overflow-x-auto rounded-md border border-slate-200 bg-white">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 p-4">
        <div>
            <h2 class="font-semibold">Quotation items</h2>
            @if($editing)
                <p class="mt-1 text-xs text-slate-500">
                    Saving updates the line items of this submitted quotation.
                </p>
            @endif
            @if($editing && collect($lines)->contains(fn ($line) => blank($line['source_line_id'] ?? null) && blank($line['mboq_item_id'] ?? null)))
                <p class="mt-1 text-xs text-amber-700">New custom lines are added to MBOQ when submitted and remain pending until quotation approval.</p>
            @endif
        </div>
        @if($canEdit)
            <div class="flex flex-wrap gap-2">
                @if($editing)
                    @if($canAddCatalog)<button type="button" wire:click="openCatalogModal" class="ui-button h-9 rounded border border-slate-300 px-3 text-sm">Add item</button>@endif
                    @if($canAddCustom)<button type="button" wire:click="addLine" class="ui-button h-9 rounded border border-slate-300 px-3 text-sm">Add line</button>@endif
                    <button type="button" wire:click="cancelEditing" class="ui-button h-9 rounded border border-slate-300 px-3 text-sm">Cancel</button>
                    <button type="button" wire:click="saveChanges" wire:loading.attr="disabled" class="ui-button h-9 rounded bg-brand px-3 text-sm font-semibold text-white">Update line items</button>
                @else
                    <button type="button" wire:click="startEditing" class="ui-button h-9 rounded border border-slate-300 px-3 text-sm">Edit items</button>
                @endif
            </div>
        @endif
    </div>
    @php($groupedLines = collect($lines)->map(fn ($line, $index) => ['line' => $line, 'index' => $index])->groupBy(fn ($entry) => $entry['line']['category_name'] ?: 'Uncategorized'))
    <div class="overflow-x-auto fit-workspace-scroll">
        <table class="fit-workspace-table w-full min-w-[820px] text-left text-sm">
            <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-600"><tr><th class="w-14 px-4 py-3">#</th><th class="w-[40%] px-4 py-3">Item / specification</th><th class="px-4 py-3">Unit</th><th class="px-4 py-3 text-right">Qty</th><th class="px-4 py-3 text-right">Rate</th><th class="px-4 py-3 text-right">Amount</th>@if($editing)<th class="w-12 px-3 py-3 text-right">Actions</th>@endif</tr></thead>
            <tbody class="divide-y divide-slate-200">
                @forelse($groupedLines as $category => $group)
                    <tr class="bg-slate-50"><td colspan="{{ $editing ? 7 : 6 }}" class="px-4 py-2 font-semibold">{{ $category }}@if($group->first()['line']['category_description'] ?? null)<span class="ml-2 font-normal text-slate-500">{{ $group->first()['line']['category_description'] }}</span>@endif</td></tr>
                    @foreach($group as $entry)
                        @php($line = $entry['line']) @php($index = $entry['index'])
                        <tr wire:key="saved-quotation-line-{{ $line['source_line_id'] ?? ('new-'.$index) }}" class="align-top">
                            <td class="px-4 py-3">{{ $line['source_line_id'] ? $loop->parent->iteration.'.'.$loop->iteration : 'New' }}</td>
                            <td class="px-4 py-3">
                                @if($editing)
                                    @if(filled($line['item_code'] ?? null))<div class="mb-1 text-xs text-slate-500">{{ $line['item_code'] }}</div>@endif
                                    <input aria-label="Item title" wire:model="lines.{{ $index }}.title" class="input w-full" maxlength="240">
                                    <textarea aria-label="Item description" wire:model="lines.{{ $index }}.description" rows="3" class="input mt-2 w-full"></textarea>
                                    @if(blank($line['mboq_item_id'] ?? null) || $canUpdateCatalog)
                                        <label class="mt-2 block text-xs text-slate-600">Category<select aria-label="Line category" wire:model.live="lines.{{ $index }}.category_id" class="mt-1 block h-9 w-full rounded border-slate-300 text-sm"><option value="">Choose category</option>@foreach($categories as $option)<option value="{{ $option->id }}">{{ $option->name }}</option>@endforeach</select></label>
                                    @else
                                        <div class="mt-2 text-xs text-slate-500">Category: {{ $line['category_name'] ?: 'Uncategorized' }}</div>
                                    @endif
                                @else
                                    <div class="font-medium">{{ $line['title'] }}</div>
                                    @if(filled($line['description'] ?? null))<div class="mt-1 whitespace-pre-wrap text-xs text-slate-600">{{ $line['description'] }}</div>@endif
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                @if($editing)
                                    <select aria-label="Unit" wire:model.live="lines.{{ $index }}.unit_id" class="block w-full min-w-24 rounded border-slate-300 text-sm"><option value="">—</option>@foreach($billingUnits as $unit)<option value="{{ $unit->id }}">{{ $unit->label }}</option>@endforeach</select>
                                @else{{ $line['unit_name'] }}@endif
                            </td>
                            <td class="px-4 py-3 text-right">@if($editing)<input type="number" min="0.01" step="0.01" x-on:input.capture="$el.value = $el.value.replace(/(\.\d{2})\d+$/, '$1')" aria-label="Quantity" wire:model.live.debounce.300ms="lines.{{ $index }}.quantity" class="input w-24 text-right">@else{{ number_format((float) $line['quantity'], 2) }}@endif</td>
                            <td class="px-4 py-3 text-right">@if($editing)<input type="number" min="0" step="0.01" x-on:input.capture="$el.value = $el.value.replace(/(\.\d{2})\d+$/, '$1')" aria-label="Rate" wire:model.live.debounce.300ms="lines.{{ $index }}.selling_rate" class="input w-28 text-right">@else{{ number_format((float) $line['selling_rate'], 2) }}@endif</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ number_format((float) $line['quantity'] * (float) $line['selling_rate'], 2) }}</td>
                            @if($editing)<td class="px-3 py-3 text-right">@if(blank($line['source_line_id'] ?? null))<button type="button" wire:click="removeAddedLine({{ $index }})" aria-label="Remove added line" title="Remove added line" class="ui-button material-symbols-outlined rounded p-1 text-rose-700">delete</button>@endif</td>@endif
                        </tr>
                    @endforeach
                @empty
                    <tr><td colspan="{{ $editing ? 7 : 6 }}" class="px-4 py-10 text-center text-slate-500">No quotation items.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($showCatalogModal)
        <div class="fixed inset-0 z-50 grid place-items-center overflow-y-auto bg-slate-900/50 p-4" role="presentation" wire:keydown.escape="showCatalogModal = false" style="overflow-y: auto">
            <section class="flex w-full max-w-5xl flex-col rounded-lg border border-slate-200 bg-white shadow-2xl" role="dialog" aria-modal="true" aria-labelledby="revision-catalog-title" style="height: min(76vh, 760px); max-height: 76vh; min-height: 0">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 p-4"><div><h3 id="revision-catalog-title" class="font-semibold">Add catalog items</h3><p class="mt-1 text-xs text-slate-500">Select an item to add it to this quotation.</p></div><button type="button" wire:click="$set('showCatalogModal', false)" aria-label="Close item list" class="ui-button rounded px-2 py-1 text-xl">×</button></div>
                <label class="p-4 pb-0"><span class="sr-only">Search catalog items</span><input wire:model.live.debounce.300ms="catalogSearch" type="search" placeholder="Search code, item, or specification" class="h-10 w-full rounded border-slate-300 text-sm"></label>
                <div class="m-4 rounded border border-slate-200" style="flex: 1 1 0%; min-height: 0; overflow: auto">
                    <table data-default-column-widths="12,40,13,9,10,9,7" class="fit-workspace-table quotation-catalog-table w-full min-w-[700px] border-collapse text-sm">
                        <thead class="sticky top-0 z-10 bg-slate-50 text-left text-xs uppercase text-slate-600"><tr><th class="px-3 py-2">Code</th><th class="quotation-catalog-specification px-3 py-2">Item / specification</th><th class="px-3 py-2">Category</th><th class="px-3 py-2">Unit</th><th class="px-3 py-2 text-right">Rate</th><th class="px-3 py-2">State</th><th class="revision-catalog-add-column z-20 bg-slate-50 px-3 py-2 text-right">Add</th></tr></thead>
                        <tbody class="divide-y divide-slate-200">
                            @forelse($catalogItems as $item)
                                <tr wire:key="revision-catalog-item-{{ $item->id }}" class="align-top">
                                    <td class="whitespace-nowrap px-3 py-3">{{ $item->item_code }}</td>
                                    <td class="quotation-catalog-specification px-3 py-3"><button type="button" wire:click="toggleCatalogItemDetails({{ $item->id }})" aria-expanded="{{ $expandedCatalogItemId === $item->id ? 'true' : 'false' }}" class="ui-button block w-full text-left"><strong class="font-medium">{{ $item->title }}</strong><span class="mt-1 block text-xs text-slate-600 {{ $expandedCatalogItemId === $item->id ? 'whitespace-pre-line' : 'line-clamp-2' }}">{{ $item->description ?: '—' }}</span><span class="mt-1 block text-xs text-brand">{{ $expandedCatalogItemId === $item->id ? 'Show less' : 'Show full specification' }}</span></button></td>
                                    <td class="px-3 py-3">{{ $item->category?->name ?? 'Uncategorized' }}</td><td class="px-3 py-3">{{ $item->unit?->label ?? '—' }}</td>
                                    <td class="px-3 py-3 text-right tabular-nums">{{ ($item->approvedSellingRate() ?? $item->historical_rate) !== null ? number_format((float) ($item->approvedSellingRate() ?? $item->historical_rate), 2) : '—' }}</td>
                                    <td class="px-3 py-3">{{ ucfirst($item->approval_status) }}</td>
                                    <td class="revision-catalog-add-column z-10 bg-white px-3 py-3 text-right shadow-[-8px_0_10px_-10px_rgba(15,23,42,.5)]"><button type="button" wire:click="addCatalogItem({{ $item->id }})" class="ui-button rounded border border-slate-300 px-3 py-1.5">Add</button></td>
                                </tr>
                            @empty<tr><td colspan="7" class="px-4 py-8 text-center text-slate-500">No catalog items match the search.</td></tr>@endforelse
                        </tbody>
                    </table>
                </div>
                <div class="flex shrink-0 items-center justify-between border-t border-slate-200 px-4 py-3 text-sm"><span>Page {{ $catalogItems->currentPage() }} of {{ max(1, $catalogItems->lastPage()) }}</span><div class="flex gap-2"><button type="button" wire:click="goToCatalogPage({{ max(1, $catalogItems->currentPage() - 1) }})" @disabled($catalogItems->onFirstPage()) class="ui-button rounded border border-slate-300 px-3 py-1.5 disabled:opacity-40">Previous</button><button type="button" wire:click="goToCatalogPage({{ min(max(1, $catalogItems->lastPage()), $catalogItems->currentPage() + 1) }})" @disabled(! $catalogItems->hasMorePages()) class="ui-button rounded border border-slate-300 px-3 py-1.5 disabled:opacity-40">Next</button></div></div>
            </section>
        </div>
    @endif
</section>
<dl class="ml-auto max-w-sm space-y-2 rounded-md border border-slate-200 bg-white p-4 text-sm tabular-nums" aria-live="polite"><div class="flex justify-between"><dt>Subtotal</dt><dd>{{ number_format((float) $totals['subtotal'], 2) }}</dd></div><div class="flex justify-between"><dt>Tax ({{ number_format((float) $revision->tax_percent, 2) }}%)</dt><dd>{{ number_format((float) $totals['tax_amount'], 2) }}</dd></div><div class="flex justify-between border-t border-slate-200 pt-2 font-semibold"><dt>Total</dt><dd>{{ number_format((float) $totals['grand_total'], 2) }}</dd></div></dl>
</div>
