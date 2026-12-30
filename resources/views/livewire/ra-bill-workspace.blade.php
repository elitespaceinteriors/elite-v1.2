@php
    use App\Support\IndianNumber as N;
    $meters = fn ($mm) => ($v = N::format((string) \Brick\Math\BigDecimal::of($mm)->multipliedBy('0.001'), 6)) === '0' ? '' : str_replace(',', '', $v);
    $plain = fn ($value) => str_replace(',', '', N::format($value, 4));
    $figure = $item ? $figures[$item->id][$bill->id] : null;
    $positive = fn ($value) => \Brick\Math\BigDecimal::of($value)->isPositive();
    $button = 'ui-button inline-flex h-9 items-center justify-center rounded border border-slate-300 px-3 text-sm hover:bg-slate-50';
    $primary = 'ui-button inline-flex h-9 items-center justify-center rounded bg-brand px-3 text-sm font-semibold text-white hover:bg-brand-dark';
    $input = 'h-9 w-full rounded border-slate-300 text-sm disabled:bg-slate-50';
    $earlier = $bills->where('sequence', '<', $bill->sequence)->filter(fn ($b) => $item && $measurements->where('ra_bill_id', $b->id)->where('ra_billing_item_id', $item->id)->isNotEmpty());
    $hints = ['area' => 'Enter length with width or height in metres.', 'length' => 'Enter running length in metres.', 'volume' => 'Enter length, width and height in metres.', 'count' => 'Enter the number completed at each location.'];
@endphp
<div class="space-y-5">
    <header class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-xs uppercase tracking-wide text-slate-500">Measurement to invoice</p>
            <h1 class="mt-1 text-xl font-semibold text-slate-900">Prepare your running bill</h1>
            <p class="mt-1 text-sm text-slate-600">{{ $bill->ra_number }} · RA{{ $bill->sequence }} · {{ ucfirst($bill->status) }}{{ $bill->is_final ? ' · Final bill' : '' }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <span class="text-xs text-slate-500" aria-live="polite"><span wire:loading>Saving…</span><span wire:loading.remove>{{ $editable ? 'All changes saved' : 'Read only' }}</span></span>
            @if ($editable)<button type="button" wire:click="openDialog('details')" class="{{ $button }}">Project &amp; bill details</button>@endif
            @if ($canSubmit)<button type="button" wire:click="openDialog('submit')" class="{{ $primary }}">Submit RA{{ $bill->sequence }}</button>@endif
        </div>
    </header>

    <section class="flex flex-wrap items-end justify-between gap-4 rounded-md border border-slate-200 bg-white p-4">
        <div>
            <p class="text-xs text-slate-500">Received Purchase Order</p>
            <p class="font-semibold text-slate-900">{{ $purchaseOrder->po_number }}</p>
            <p class="text-sm text-slate-600">{{ $profile->project ?: 'No project' }} · {{ $purchaseOrder->client?->company_name }}</p>
        </div>
        <div class="flex flex-wrap items-end gap-2">
            <label class="text-sm text-slate-700">Which bill are these measurements for?
                <select class="mt-1 block h-9 min-w-64 rounded border-slate-300 text-sm" x-on:change="window.location.assign($event.target.value)">
                    @foreach ($bills as $b)<option value="{{ route('invoices.show', ['raBill' => $b, 'item' => $item?->id]) }}" @selected($b->id === $bill->id)>RA{{ $b->sequence }} · {{ ucfirst($b->status) }}{{ $b->is_final ? ' · Final' : '' }} — {{ $b->invoice_number }}</option>@endforeach
                </select>
            </label>
            @if ($canCreate)<button type="button" wire:click="openDialog('bill')" class="{{ $button }}">+ Add RA bill</button>@endif
            @if ($canAmend)<button type="button" wire:click="openDialog('amendment')" class="{{ $button }}">Record PO amendment</button>@endif
        </div>
    </section>

    <dl class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ([['This RA claim · before GST', N::money($kpis['claim'])], ['Cumulative billed · before GST', N::money($kpis['cumulative'])], ['Excess awaiting amendment', N::money($kpis['excess'])], ['Measurement lines · this RA', $kpis['lines']]] as [$label, $value])
            <div class="rounded-md border border-slate-200 bg-white p-4"><dt class="text-xs text-slate-500">{{ $label }}</dt><dd class="mt-1 text-lg font-semibold tabular-nums text-slate-900">{{ $value }}</dd></div>
        @endforeach
    </dl>

    <div class="grid items-start gap-5 lg:grid-cols-[17rem_minmax(0,1fr)]">
        <section class="rounded-md border border-slate-200 bg-white" aria-labelledby="boq-heading">
            <div class="border-b border-slate-200 p-4">
                <h2 id="boq-heading" class="font-semibold">BOQ items <span class="text-sm font-normal text-slate-500">{{ $items->count() }}</span></h2>
                <label class="sr-only" for="boq-search">Search BOQ items</label>
                <input id="boq-search" type="search" wire:model.live.debounce.250ms="search" placeholder="Search item, number or unit" class="{{ $input }} mt-2">
            </div>
            <ul class="max-h-[34rem] divide-y divide-slate-200 overflow-y-auto">
                @forelse ($visibleItems as $row)
                    <li wire:key="item-{{ $row->id }}"><button type="button" wire:click="selectItem({{ $row->id }})" @if ($row->id === $item?->id) aria-current="true" @endif class="block w-full px-4 py-3 text-left text-sm {{ $row->id === $item?->id ? 'bg-[var(--elite-burgundy-tint)]' : 'hover:bg-slate-50' }}">
                        <span class="block font-medium text-slate-900">{{ $row->item_no }} · {{ $row->title }}</span>
                        <span class="block text-xs text-slate-500">{{ N::format($row->approved_quantity, 4) }} {{ $row->uom }} · {{ N::money($row->rate) }}@if ($lineCounts[$row->id] ?? 0) · {{ $lineCounts[$row->id] }} {{ Str::plural('line', $lineCounts[$row->id]) }}@endif</span>
                    </button></li>
                @empty
                    <li class="px-4 py-8 text-center text-sm text-slate-500">No matching items.</li>
                @endforelse
            </ul>
            @if ($editable)<div class="border-t border-slate-200 p-4"><button type="button" wire:click="openDialog('extra')" class="{{ $button }} w-full">+ Add NT / extra item</button></div>@endif
        </section>

        @if ($item)
        <section class="min-w-0 rounded-md border border-slate-200 bg-white" wire:key="entry-{{ $item->id }}" aria-labelledby="item-heading">
            <div class="border-b border-slate-200 p-4">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-xs uppercase tracking-wide text-slate-500">{{ $item->is_extra ? 'NT item' : 'BOQ item' }} {{ $item->item_no }}</p>
                        <h2 id="item-heading" class="font-semibold text-slate-900">{{ $item->title }}</h2>
                        <p class="text-sm text-slate-600">PO quantity {{ N::format($item->approved_quantity, 4) }} {{ $item->uom }} · Rate {{ N::money($item->rate) }}</p>
                    </div>
                    <span class="rounded-full border border-slate-300 bg-slate-50 px-3 py-1 text-xs font-semibold">RA{{ $bill->sequence }}</span>
                </div>
                @if (filled($item->description))<details class="mt-2 text-sm"><summary class="cursor-pointer text-brand">Full BOQ specification</summary><p class="mt-2 whitespace-pre-line text-slate-600">{{ $item->description }}</p></details>@endif
            </div>

            @if ($earlier->isNotEmpty())
                <details class="border-b border-slate-200 p-4 text-sm">
                    <summary class="cursor-pointer font-medium">Previous RA measurement lines <span class="font-normal text-slate-500">({{ $measurements->whereIn('ra_bill_id', $earlier->pluck('id'))->where('ra_billing_item_id', $item->id)->count() }} lines · {{ $earlier->count() }} {{ Str::plural('bill', $earlier->count()) }})</span></summary>
                    @foreach ($earlier as $old)
                        @php($oldFigure = $figures[$item->id][$old->id])
                        <div class="mt-4 overflow-x-auto rounded border border-slate-200">
                            <div class="flex items-center justify-between gap-3 bg-slate-50 px-3 py-2"><strong>RA{{ $old->sequence }} · {{ $old->invoice_number }}</strong><a class="text-brand underline" href="{{ route('invoices.show', ['raBill' => $old, 'item' => $item->id]) }}">Open RA{{ $old->sequence }}</a></div>
                            <table data-no-column-resize class="w-full text-left text-xs">
                                <thead class="text-slate-500"><tr><th class="px-3 py-2">Location</th><th class="px-3 py-2 text-right">No.</th><th class="px-3 py-2 text-right">Length m</th><th class="px-3 py-2 text-right">Width m</th><th class="px-3 py-2 text-right">Height m</th><th class="px-3 py-2">Basis</th><th class="px-3 py-2 text-right">Measured qty</th></tr></thead>
                                <tbody class="divide-y divide-slate-200">
                                    @foreach ($measurements->where('ra_bill_id', $old->id)->where('ra_billing_item_id', $item->id) as $line)
                                        <tr><td class="px-3 py-2">{{ $line->location ?: 'Location pending' }}</td><td class="px-3 py-2 text-right tabular-nums">{{ N::format($line->count, 4) }}</td><td class="px-3 py-2 text-right tabular-nums">{{ $meters($line->length_mm) ?: '—' }}</td><td class="px-3 py-2 text-right tabular-nums">{{ $meters($line->width_mm) ?: '—' }}</td><td class="px-3 py-2 text-right tabular-nums">{{ $meters($line->height_mm) ?: '—' }}</td><td class="px-3 py-2">{{ $item->mode === 'area' ? ($calculator->basis($line) === 'width' ? 'L × W' : 'L × H') : '—' }}</td><td class="px-3 py-2 text-right tabular-nums">{{ N::format((string) $calculator->quantity($line, $item)) }} {{ $item->uom }}</td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                            <p class="border-t border-slate-200 px-3 py-2 text-xs text-slate-600">Measured in RA{{ $old->sequence }}: <strong>{{ N::format($oldFigure['period']) }} {{ $item->uom }}</strong> · Claimed in RA{{ $old->sequence }}: <strong>{{ N::format($oldFigure['claim']) }} {{ $item->uom }} · {{ N::money($oldFigure['amount']) }}</strong>. PO-capped claim, including any quantity released by amendment.</p>
                        </div>
                    @endforeach
                </details>
            @endif

            <div class="p-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <p class="text-sm text-slate-600">{{ $hints[$item->mode] }}</p>
                    @if ($editable)<button type="button" wire:click="addLine" class="{{ $primary }}">+ Add measurement line</button>@endif
                </div>
                @error('line')<p class="mt-3 text-sm text-rose-700" role="alert">{{ $message }}</p>@enderror
                @error('status')<p class="mt-3 text-sm text-rose-700" role="alert">{{ $message }}</p>@enderror
                @if ($deleted)<div class="mt-3 flex items-center justify-between rounded border border-slate-200 bg-slate-50 px-3 py-2 text-sm" aria-live="polite"><span>Measurement line deleted.</span><button type="button" wire:click="undoDelete" class="font-semibold text-brand underline">Undo</button></div>@endif

                @if ($lines->isEmpty())
                    <div class="mt-4 rounded border border-dashed border-slate-300 px-4 py-10 text-center"><p class="font-medium">Start with a site location</p><p class="mt-1 text-sm text-slate-500">Add a line for each room, wall or area measured for RA{{ $bill->sequence }}.</p></div>
                @else
                    <div class="mt-4 overflow-x-auto">
                        <table data-no-column-resize class="w-full min-w-[40rem] text-left text-sm">
                            <thead class="text-xs text-slate-500"><tr>
                                <th class="px-1 py-2">Location / description</th><th class="w-16 px-1 py-2">No.</th>
                                @if ($item->mode !== 'count')<th class="w-20 px-1 py-2">Length m</th>@endif
                                @if (in_array($item->mode, ['area', 'volume']))<th class="w-20 px-1 py-2">Width m</th><th class="w-20 px-1 py-2">Height m</th>@endif
                                @if ($item->mode === 'area')<th class="w-24 px-1 py-2">Area basis</th>@endif
                                <th class="w-28 px-1 py-2 text-right">Quantity</th><th class="w-10"><span class="sr-only">Actions</span></th>
                            </tr></thead>
                            <tbody>
                                @foreach ($lines as $n => $line)
                                    <tr wire:key="line-{{ $line->id }}">
                                        <td class="px-1 py-1" wire:ignore><input aria-label="Location, line {{ $n + 1 }}" maxlength="240" value="{{ $line->location }}" wire:input.debounce.400ms="updateLine({{ $line->id }}, 'location', $event.target.value)" placeholder="e.g. Reception, north wall" class="{{ $input }}" @disabled(! $editable)></td>
                                        <td class="px-1 py-1" wire:ignore><input type="number" step="any" aria-label="Number, line {{ $n + 1 }}" value="{{ $plain($line->count) }}" wire:input.debounce.400ms="updateLine({{ $line->id }}, 'count', $event.target.value)" class="{{ $input }} px-2 text-right tabular-nums" @disabled(! $editable)></td>
                                        @foreach (match ($item->mode) { 'length' => ['length'], 'area', 'volume' => ['length', 'width', 'height'], default => [] } as $field)
                                            <td class="px-1 py-1" wire:ignore><input type="number" step="any" min="0" aria-label="{{ ucfirst($field) }} in metres, line {{ $n + 1 }}" value="{{ $meters($line->{$field.'_mm'}) }}" wire:input.debounce.400ms="updateLine({{ $line->id }}, '{{ $field }}', $event.target.value)" class="{{ $input }} px-2 text-right tabular-nums" @disabled(! $editable)></td>
                                        @endforeach
                                        @if ($item->mode === 'area')
                                            <td class="px-1 py-1"><select wire:key="basis-{{ $line->id }}-{{ $line->basis }}" aria-label="Area basis, line {{ $n + 1 }}" wire:change="updateLine({{ $line->id }}, 'basis', $event.target.value)" class="{{ $input }}" @disabled(! $editable)>
                                                @foreach (['auto' => 'Auto', 'height' => 'L × H', 'width' => 'L × W'] as $value => $label)<option value="{{ $value }}" @selected($line->basis === $value)>{{ $label }}</option>@endforeach
                                            </select></td>
                                        @endif
                                        <td class="px-1 py-1 text-right tabular-nums"><strong>{{ N::format((string) $calculator->quantity($line, $item)) }}</strong> {{ $item->uom }}<span class="block text-xs text-slate-500">{{ match ($item->mode) { 'area' => 'No. × L × '.($calculator->basis($line) === 'width' ? 'W' : 'H'), 'length' => 'No. × L', 'volume' => 'No. × L × W × H', default => 'No.' } }}</span></td>
                                        <td class="px-1 py-1 text-right">@if ($editable)<button type="button" wire:click="deleteLine({{ $line->id }})" aria-label="Delete line {{ $n + 1 }}" class="ui-button h-9 rounded px-2 text-lg text-rose-700 hover:bg-rose-50" title="Delete line">×</button>@endif</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
                @if ($editable)<p class="mt-3 text-xs text-slate-500">Use a negative count for openings or deductions. Rows can be edited or deleted; all draft RA bills recalculate.</p>@endif

                <dl class="mt-4 grid gap-3 rounded bg-slate-50 p-4 text-sm sm:grid-cols-3 xl:grid-cols-5">
                    @foreach (['Measured to date' => 'measured', 'Approved PO limit' => 'limit', 'Previous RA claims' => 'previous', 'This RA claim' => 'claim', 'Awaiting amendment' => 'pending'] as $label => $key)
                        <div><dt class="text-xs text-slate-500">{{ $label }}</dt><dd class="font-semibold tabular-nums">{{ N::format($figure[$key]) }} {{ $item->uom }}</dd></div>
                    @endforeach
                </dl>
                <p class="mt-3 text-sm text-slate-600">RA{{ $bill->sequence }}: min({{ N::format($figure['measured']) }} measured, {{ N::format($figure['limit']) }} approved) − {{ N::format($figure['previous']) }} previously claimed = <strong>{{ N::format($figure['claim']) }} {{ $item->uom }}</strong>. Abstract value <strong>{{ N::money($figure['amount']) }}</strong>.</p>
                @if ($positive($figure['pending']))<p class="mt-2 text-sm text-amber-700">{{ N::format($figure['pending']) }} {{ $item->uom }} is above the approved limit and stays out of the claim until a PO amendment is recorded.</p>@endif
                @if (\Brick\Math\BigDecimal::of($figure['claim'])->isNegative())<p class="mt-2 text-sm text-amber-700">This claim is negative because it corrects quantity claimed in an earlier RA bill.</p>@endif
            </div>
        </section>
        @endif
    </div>

    <section class="rounded-md border border-slate-200 bg-white" x-data="{ zoom: 80, scope: 'package' }" aria-labelledby="prepared-heading">
        <div class="flex flex-wrap items-center justify-between gap-3 p-4">
            <div><h2 id="prepared-heading" class="font-semibold">Your prepared bill</h2><p class="text-sm text-slate-600">RA{{ $bill->sequence }}: previous bills combined, this bill and cumulative totals.</p></div>
            @if ($canDownload)
                <div class="flex flex-wrap items-center gap-2">
                    <label class="sr-only" for="pdf-scope">PDF contents</label>
                    <select id="pdf-scope" x-model="scope" class="h-9 rounded border-slate-300 text-sm"><option value="package">PDF: selected RA package</option><option value="sheet">PDF: selected sheet</option></select>
                    <a class="{{ $button }}" href="{{ route('invoices.download', [$bill, 'xlsx']) }}">Download Excel</a>
                    <a class="{{ $primary }}" href="{{ route('invoices.download', [$bill, 'pdf']) }}" x-bind:href="scope === 'sheet' ? @js(route('invoices.download', [$bill, 'pdf'])) + '?sheet=' + encodeURIComponent($refs.preview.dataset.sheet) : @js(route('invoices.download', [$bill, 'pdf']))" x-on:click="if (scope === 'sheet') $el.href = @js(route('invoices.download', [$bill, 'pdf'])) + '?sheet=' + encodeURIComponent($refs.preview.dataset.sheet)">Download PDF</a>
                </div>
            @endif
        </div>
        <div class="flex flex-wrap items-center justify-between gap-3 border-y border-slate-200 px-4 py-2">
            <div class="flex flex-wrap gap-1" role="tablist" aria-label="Bill sheets">
                @foreach ($sheets as $name => $unused)<button type="button" role="tab" wire:click="$set('tab', @js($name))" aria-selected="{{ $name === $sheet['name'] ? 'true' : 'false' }}" class="ui-button h-9 rounded px-3 text-sm {{ $name === $sheet['name'] ? 'bg-[var(--elite-burgundy-tint)] font-semibold text-brand' : 'hover:bg-slate-50' }}">{{ $name }}</button>@endforeach
            </div>
            <label class="flex items-center gap-2 text-xs text-slate-500">Zoom <select x-model.number="zoom" class="h-9 rounded border-slate-300 text-sm"><option value="65">65%</option><option value="80">80%</option><option value="100">100%</option></select></label>
        </div>
        <p class="px-4 pt-3 text-xs text-slate-500">{{ $sheet['name'] }} · {{ count($sheet['rows']) }} rows · Hover a calculated cell to see its formula</p>
        <div class="ra-preview" x-ref="preview" data-sheet="{{ $sheet['name'] }}" tabindex="0" role="tabpanel" aria-label="{{ $sheet['name'] }}">
            <div class="ra-paper" x-bind:style="`zoom: ${zoom / 100}`" style="zoom: .8; width: {{ $sheet['portrait'] ? 860 : 1440 }}px">@include('invoices.partials.sheet', ['sheet' => $sheet, 'formulas' => true])</div>
        </div>
    </section>

    @if ($dialog !== '')
        @php($titles = ['bill' => 'Add RA bill', 'amendment' => 'Record approved PO amendment', 'extra' => 'Add NT / extra item', 'details' => 'Project and bill details', 'submit' => 'Submit RA'.$bill->sequence])
        <div class="fixed inset-0 z-50 grid place-items-center p-4" style="background: var(--elite-scrim)" wire:key="dialog-{{ $dialog }}" x-data x-init="$nextTick(() => $el.querySelector('form input, form select, form textarea')?.focus())" x-on:keydown.escape.window="$wire.closeDialog()">
            <form wire:submit="saveDialog" role="dialog" aria-modal="true" aria-labelledby="ra-dialog-title" class="flex max-h-[90vh] w-full {{ $dialog === 'details' ? 'max-w-3xl' : 'max-w-lg' }} flex-col overflow-hidden rounded-xl border border-slate-200 bg-white shadow-2xl">
                <h2 id="ra-dialog-title" class="border-b border-slate-200 px-5 py-4 font-semibold">{{ $titles[$dialog] }}</h2>
                <div class="grid gap-4 overflow-y-auto p-5 text-sm {{ $dialog === 'details' ? 'sm:grid-cols-2' : '' }}">
                    @php($field = function (string $name, string $label, string $attributes = '', string $modifier = '') use ($input) { return new \Illuminate\Support\HtmlString('<label class="block font-medium text-slate-700">'.e($label).'<input wire:model'.$modifier.'="form.'.$name.'" '.$attributes.' class="'.$input.' mt-1 font-normal"></label>'); })
                    @if ($dialog === 'bill')
                        {{ $field('invoice_number', 'Invoice number', 'maxlength="64" placeholder="Leave blank to use the RA number"') }}
                        {{ $field('invoice_date', 'Invoice date', 'type="date" required') }}
                        <label class="block font-medium text-slate-700">Bill type<select wire:model="form.is_final" class="{{ $input }} mt-1 font-normal"><option value="0">Running account bill</option><option value="1">Final bill</option></select></label>
                    @elseif ($dialog === 'amendment')
                        <p class="text-slate-600">Only an approved amendment raises the claimable quantity. Historical reference POs alone do not authorise a claim. The purchase order record itself is not changed.</p>
                        <label class="block font-medium text-slate-700">BOQ item<select wire:model="form.item_id" class="{{ $input }} mt-1 font-normal">@foreach ($items as $row)<option value="{{ $row->id }}">{{ $row->item_no }} · {{ Str::limit($row->title, 70) }} ({{ $row->uom }})</option>@endforeach</select></label>
                        <label class="block font-medium text-slate-700">Effective from<select wire:model="form.ra_bill_id" class="{{ $input }} mt-1 font-normal"><option value="">Choose a draft bill</option>@foreach ($bills->where('status', 'draft') as $b)<option value="{{ $b->id }}">RA{{ $b->sequence }} — {{ $b->invoice_number }}</option>@endforeach</select></label>
                        {{ $field('quantity', 'Additional approved quantity', 'type="number" step="any" min="0" required') }}
                        {{ $field('reference', 'Amendment PO / document number', 'maxlength="160" required') }}
                        @if ($amendments->isNotEmpty())<div><h3 class="font-medium">Recorded amendments</h3><ul class="mt-1 space-y-1 text-slate-600">@foreach ($amendments as $a)<li>{{ $a->item->item_no }}: +{{ N::format($a->quantity, 4) }} {{ $a->item->uom }} from RA{{ $a->raBill->sequence }} · {{ $a->reference }}</li>@endforeach</ul></div>@endif
                    @elseif ($dialog === 'extra')
                        <p class="text-slate-600">NT items start with zero approved quantity. They appear in NT MS and Variation st, and become billable after an amendment is recorded.</p>
                        {{ $field('title', 'Description', 'maxlength="240" required') }}
                        <label class="block font-medium text-slate-700">UOM<select wire:model="form.uom" class="{{ $input }} mt-1 font-normal">@foreach (\App\Services\RaBillingService::EXTRA_UNITS as $unit)<option>{{ $unit }}</option>@endforeach</select></label>
                        {{ $field('rate', 'Rate (₹)', 'type="number" step="0.01" min="0" required') }}
                        {{ $field('reference', 'Historical PO / item reference', 'maxlength="240"') }}
                    @elseif ($dialog === 'submit')
                        <p class="text-slate-600">After submission this bill's measurements, amendments, claims and printed details are frozen.</p>
                        <label class="block font-medium text-slate-700">Note for the reviewer<textarea wire:model="form.remark" rows="3" maxlength="2000" class="mt-1 w-full rounded border-slate-300 text-sm font-normal"></textarea></label>
                    @else
                        <p class="text-slate-600 sm:col-span-2">Printed on every draft RA invoice of PO {{ $purchaseOrder->po_number }} ({{ $purchaseOrder->received_date->format('d-m-Y') }}). Submitted invoices keep the details they were submitted with. The client and PO records are not changed.</p>
                        {{ $field('project', 'Project', 'maxlength="240"') }}
                        {{ $field('bill_to', 'Bill to', 'maxlength="240" required') }}
                        {{ $field('invoice_number', 'RA invoice number', 'maxlength="64" required') }}
                        {{ $field('invoice_date', 'RA invoice date', 'type="date" required') }}
                        @php($impliedGst = \App\Services\RaBillingService::gstTypeFor($form['client_gstin'] ?? null, $form['supplier_gstin'] ?? null))
                        <label class="block font-medium text-slate-700 sm:col-span-2">GST type for RA{{ $bill->sequence }}<select wire:model="form.gst_type" aria-describedby="gst-type-help" class="{{ $input }} mt-1 font-normal"><option value="cgst_sgst">CGST + SGST (same state)</option><option value="igst">IGST (another state)</option></select><span id="gst-type-help" class="mt-1 block text-xs font-normal text-slate-500">@if ($impliedGst === null)Enter both GSTINs to set this automatically.@else{{ 'Client state '.substr(trim($form['client_gstin']), 0, 2).', supplier state '.substr(trim($form['supplier_gstin']), 0, 2).': '.($impliedGst === 'igst' ? 'IGST' : 'CGST + SGST').'.' }}@if ($impliedGst !== ($form['gst_type'] ?? null)) You have chosen a different type for this bill.@endif @endif</span></label>
                        @foreach (['client_address' => 'Client / project address', 'supplier_address' => 'Supplier address'] as $name => $label)<label class="block font-medium text-slate-700">{{ $label }}<textarea wire:model="form.{{ $name }}" rows="3" maxlength="1000" class="mt-1 w-full rounded border-slate-300 text-sm font-normal"></textarea></label>@endforeach
                        {{ $field('client_gstin', 'Client GSTIN', 'maxlength="15"', '.live.debounce.300ms') }}
                        {{ $field('supplier_gstin', 'Supplier GSTIN', 'maxlength="15"', '.live.debounce.300ms') }}
                        {{ $field('client_contact', 'Client contact', 'maxlength="240"') }}
                        {{ $field('supplier_contact', 'Supplier contact', 'maxlength="240"') }}
                        {{ $field('vendor_code', 'Vendor code', 'maxlength="80"') }}
                        {{ $field('bank_name', 'Bank', 'maxlength="160"') }}
                        {{ $field('bank_account', 'Account number', 'maxlength="40" autocomplete="off"') }}
                        {{ $field('bank_ifsc', 'IFSC', 'maxlength="20"') }}
                    @endif
                    @if ($errors->any())<p class="text-rose-700 {{ $dialog === 'details' ? 'sm:col-span-2' : '' }}" role="alert">{{ $errors->first() }}</p>@endif
                </div>
                <div class="flex justify-end gap-2 border-t border-slate-200 px-5 py-4">
                    <button type="button" wire:click="closeDialog" class="{{ $button }}">Cancel</button>
                    <button type="submit" wire:loading.attr="disabled" class="{{ $primary }}">{{ ['bill' => 'Add RA bill', 'amendment' => 'Record amendment', 'extra' => 'Add item', 'details' => 'Save details', 'submit' => 'Submit RA bill'][$dialog] }}</button>
                </div>
            </form>
        </div>
    @endif
</div>
