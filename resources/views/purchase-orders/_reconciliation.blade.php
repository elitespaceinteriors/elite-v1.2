@php
    $snapshotLines = $purchaseOrder->commercial_snapshot['lines'] ?? [];
    $savedReconciliation = $purchaseOrder->line_reconciliation ?? [];
    $canEditReconciliation = $approverEditingLines || $snapshotLines !== [] && auth()->user()->hasPermission('edit_po_details') && in_array($purchaseOrder->status, ['draft', 'returned'], true);
    $filledReconciliationCount = collect($snapshotLines)->filter(function (array $line, int $index) use ($savedReconciliation): bool {
        $entry = $savedReconciliation[$index] ?? [];
        return trim((string) ($entry['quantity'] ?? '')) !== '' && trim((string) ($entry['rate'] ?? '')) !== '';
    })->count();
    $rateVarianceCount = collect($snapshotLines)->filter(function (array $line, int $index) use ($savedReconciliation): bool {
        $entry = $savedReconciliation[$index] ?? [];
        $poRate = trim((string) ($entry['rate'] ?? ''));
        $quotedRate = (float) ($line['selling_rate'] ?? 0);
        return $poRate !== '' && $quotedRate > 0 && abs((((float) $poRate - $quotedRate) / $quotedRate) * 100) >= 0.05;
    })->count();
@endphp

<section class="elite-panel-shadow overflow-hidden rounded-xl border border-slate-200 bg-white" aria-labelledby="po-reconciliation-heading">
    <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-200 p-4">
        <div>
            <h2 id="po-reconciliation-heading" class="font-semibold text-slate-900">Quoted vs. PO line items</h2>
            <p class="mt-1 text-sm text-slate-500">Compare the accepted quotation with the quantities and rates shown on the customer PO.</p>
        </div>
        @if ($approverEditingLines)
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('purchase-orders.show', $purchaseOrder) }}" class="ui-button inline-flex h-9 items-center rounded-md border border-slate-300 bg-white px-3 text-sm hover:bg-slate-50">Cancel</a>
                <button id="save-approver-lines" type="submit" form="po-reconciliation-form" class="ui-button h-9 rounded-md bg-brand px-3 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:opacity-50">Save line items</button>
            </div>
        @elseif ($approverMayEditLines)
            <a id="edit-po-lines" href="{{ route('purchase-orders.show', [$purchaseOrder, 'edit_lines' => 1]) }}" class="ui-button inline-flex h-9 items-center gap-2 rounded-md border border-slate-300 bg-white px-3 text-sm font-medium text-slate-700 hover:bg-slate-50"><span class="material-symbols-outlined text-[18px]" aria-hidden="true">edit</span>Edit line items</a>
        @elseif ($canEditReconciliation)
            <div class="flex flex-wrap gap-2">
                <button id="clear-po-reconciliation" type="button" class="ui-button h-9 rounded-md border border-slate-300 bg-white px-3 text-sm hover:bg-slate-50">Clear PO entries</button>
                <button type="submit" form="po-reconciliation-form" class="ui-button h-9 rounded-md bg-brand px-3 text-sm font-semibold text-white">Save PO details</button>
            </div>
        @endif
    </div>

    <div aria-label="PO reconciliation summary" class="grid grid-cols-1 gap-3 border-b border-slate-200 bg-slate-50 p-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="elite-panel-shadow flex min-h-24 flex-col justify-between gap-2 rounded-lg border border-slate-200 bg-white p-3"><p class="text-xs text-slate-500">Quotation reference</p><p class="font-semibold tabular-nums text-slate-900">{{ $purchaseOrder->commercial_snapshot['quotation_number'] ?? '—' }}</p></div>
        <div class="elite-panel-shadow flex min-h-24 flex-col justify-between gap-2 rounded-lg border border-slate-200 bg-white p-3"><p class="text-xs text-slate-500">Quoted items</p><p class="font-headline text-2xl font-bold tabular-nums text-slate-900">{{ count($snapshotLines) }} <span class="font-body text-xs font-normal text-slate-500">line items</span></p></div>
        <div class="elite-panel-shadow flex min-h-24 flex-col justify-between gap-2 rounded-lg border border-slate-200 bg-white p-3"><p class="text-xs text-slate-500">PO entries filled</p><p class="font-headline text-2xl font-bold tabular-nums text-slate-900"><span id="po-reconciliation-filled-count">{{ $filledReconciliationCount }}</span> <span class="font-body text-xs font-normal text-slate-500">of {{ count($snapshotLines) }} completed</span></p></div>
        <div class="elite-panel-shadow flex min-h-24 flex-col justify-between gap-2 rounded-lg border border-slate-200 bg-white p-3"><p class="text-xs text-slate-500">Rate variances</p><p class="font-headline text-2xl font-bold tabular-nums text-slate-900"><span id="po-reconciliation-variance-count">{{ $rateVarianceCount }}</span> <span class="font-body text-xs font-normal text-slate-500">items changed</span></p></div>
    </div>

    @if ($canEditReconciliation)
        <form id="po-reconciliation-form" method="POST" action="{{ route('purchase-orders.reconciliation.update', $purchaseOrder) }}">
            @csrf
            @method('PUT')
    @endif
    @if ($errors->has('line_reconciliation') || $errors->has('line_reconciliation.*.unit') || $errors->has('line_reconciliation.*.quantity') || $errors->has('line_reconciliation.*.rate'))
        <div role="alert" class="m-4 rounded border border-rose-300 bg-rose-50 px-3 py-2 text-sm text-rose-800">{{ $errors->first('line_reconciliation') ?: $errors->first('line_reconciliation.*.unit') ?: $errors->first('line_reconciliation.*.quantity') ?: $errors->first('line_reconciliation.*.rate') }}</div>
    @endif
    <div class="overflow-x-auto fit-workspace-scroll">
        <table class="fit-workspace-table w-full min-w-[920px] text-left text-sm" data-column-storage-version="v2" data-default-column-widths="20,13,26,10,11,10,10" data-customer-po-value="{{ $lineReconciliationState['customer_value'] ?? '' }}">
            <thead class="bg-slate-50 text-[11px] uppercase tracking-wide text-slate-500">
                <tr>
                    <th scope="col" data-min-width="160" class="px-4 py-3">Item</th>
                    <th scope="col" data-min-width="120" class="px-3 py-3">Quoted unit / qty</th>
                    <th scope="col" data-min-width="248" class="px-3 py-3">PO unit / qty</th>
                    <th scope="col" data-min-width="90" class="px-3 py-3 text-left">Quoted rate</th>
                    <th scope="col" data-min-width="100" class="px-3 py-3 text-left">PO rate</th>
                    <th scope="col" data-min-width="90" class="px-3 py-3 text-left">PO line total</th>
                    <th scope="col" data-min-width="90" class="px-4 py-3">Result</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200">
                @forelse ($snapshotLines as $index => $line)
                    @php
                        $entry = $savedReconciliation[$index] ?? [];
                        $unitValue = old("line_reconciliation.$index.unit", $entry['unit'] ?? ($line['unit'] ?? ''));
                        $quantityValue = old("line_reconciliation.$index.quantity", $entry['quantity'] ?? '');
                        $poRateValue = old("line_reconciliation.$index.rate", $entry['rate'] ?? '');
                        $knownUnitValue = collect($billingUnits)->contains(fn ($unit): bool => in_array((string) $unitValue, [(string) $unit->code, (string) $unit->label], true));
                        $quotedRate = (float) ($line['selling_rate'] ?? 0);
                        $poRate = trim((string) $poRateValue);
                        $rateChange = $poRate !== '' && $quotedRate > 0 ? (((float) $poRate - $quotedRate) / $quotedRate) * 100 : null;
                        $rateMatched = $rateChange !== null && abs($rateChange) < 0.05;
                        $poLineTotal = null;
                        if (trim((string) $quantityValue) !== '' && $poRate !== '') {
                            try {
                                $poLineTotal = (string) \Brick\Math\BigDecimal::of((string) $quantityValue)
                                    ->multipliedBy($poRate)
                                    ->toScale(2, \Brick\Math\RoundingMode::HalfUp);
                            } catch (\Throwable) {
                                $poLineTotal = null;
                            }
                        }
                    @endphp
                    <tr class="po-reconciliation-row transition-colors hover:bg-slate-50" data-quoted-rate="{{ $quotedRate }}" data-default-unit="{{ $line['unit'] ?? '' }}">
                        <td class="max-w-[300px] px-4 py-3.5 align-top"><div class="font-semibold text-slate-800">{{ $line['title'] ?? $line['item_code'] ?? 'Quotation item' }}</div>@if (!empty($line['item_code']))<span class="mt-1 block font-mono text-xs text-slate-500">{{ $line['item_code'] }}</span>@endif</td>
                        <td class="px-3 py-3.5 align-middle tabular-nums text-slate-700">
                            <span class="block">{{ $line['unit'] ?? '—' }} / {{ number_format((float) ($line['quantity'] ?? 0), 2) }}</span>
                            <span class="po-line-rate-change mt-1 block text-xs {{ $rateChange === null ? 'text-slate-500' : ($rateMatched ? 'text-emerald-700' : 'text-amber-700') }}">{{ $rateChange === null ? 'Rate change: —' : 'Rate change: '.(($rateChange > 0 ? '+' : '').number_format($rateChange, 1).'%') }}</span>
                        </td>
                        <td class="px-3 py-3 align-top">
                            @if ($canEditReconciliation)
                                <div class="inline-flex items-center gap-1.5">
                                    <label class="sr-only" for="po-line-unit-{{ $index }}">PO unit for {{ $line['title'] ?? $line['item_code'] ?? 'item '.($index + 1) }}</label>
                                    <select id="po-line-unit-{{ $index }}" name="line_reconciliation[{{ $index }}][unit]" required class="po-line-unit h-9 w-28 rounded-md border-slate-300 text-sm" aria-invalid="{{ $errors->has("line_reconciliation.$index.unit") ? 'true' : 'false' }}">
                                        @if ($unitValue === '')<option value="" selected disabled>Select unit</option>@endif
                                        @if ($unitValue !== '' && ! $knownUnitValue)<option value="{{ $unitValue }}" selected>{{ $unitValue }} (current)</option>@endif
                                        @foreach ($billingUnits as $unit)
                                            @php $optionValue = in_array((string) $unitValue, [(string) $unit->code, (string) $unit->label], true) ? $unitValue : $unit->label; @endphp
                                            <option value="{{ $optionValue }}" @selected(in_array((string) $unitValue, [(string) $unit->code, (string) $unit->label], true))>{{ $unit->code }} · {{ $unit->label }}</option>
                                        @endforeach
                                    </select>
                                    <span aria-hidden="true" class="text-slate-400">/</span>
                                    <label class="sr-only" for="po-line-quantity-{{ $index }}">PO quantity for {{ $line['title'] ?? $line['item_code'] ?? 'item '.($index + 1) }}</label>
                                    <input id="po-line-quantity-{{ $index }}" name="line_reconciliation[{{ $index }}][quantity]" type="number" min="0" step="0.01" inputmode="decimal" value="{{ $quantityValue }}" placeholder="Qty" class="po-line-quantity h-9 w-24 rounded-md border-slate-300 text-sm tabular-nums" aria-invalid="{{ $errors->has("line_reconciliation.$index.quantity") ? 'true' : 'false' }}">
                                </div>
                            @else
                                <span class="tabular-nums">{{ ($entry['unit'] ?? '') !== '' ? $entry['unit'] : '—' }} / {{ ($entry['quantity'] ?? '') !== '' ? number_format((float) $entry['quantity'], 2) : '—' }}</span>
                            @endif
                        </td>
                        <td class="px-3 py-3 text-right align-top tabular-nums">{{ number_format($quotedRate, 2) }}</td>
                        <td class="px-3 py-3 text-right align-top">
                            @if ($canEditReconciliation)
                                <label class="sr-only" for="po-line-rate-{{ $index }}">PO rate for {{ $line['title'] ?? $line['item_code'] ?? 'item '.($index + 1) }}</label>
                                <input id="po-line-rate-{{ $index }}" name="line_reconciliation[{{ $index }}][rate]" type="number" min="0" step="0.01" inputmode="decimal" value="{{ $poRateValue }}" placeholder="Enter rate" class="po-line-rate h-9 w-32 rounded-md border-slate-300 text-right text-sm tabular-nums" aria-invalid="{{ $errors->has("line_reconciliation.$index.rate") ? 'true' : 'false' }}">
                            @else
                                <span class="tabular-nums">{{ $poRate !== '' ? number_format((float) $poRate, 2) : '—' }}</span>
                            @endif
                        </td>
                        <td class="px-3 py-3 text-left align-top font-medium tabular-nums text-slate-800"><span class="po-line-total">{{ $poLineTotal === null ? '—' : number_format((float) $poLineTotal, 2) }}</span></td>
                        <td class="px-4 py-3 align-top"><span class="po-line-result inline-flex rounded-full px-2.5 py-1 text-xs {{ $rateChange === null ? 'bg-slate-100 text-slate-600' : ($rateMatched ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-800') }}">{{ $rateChange === null ? 'Pending' : ($rateMatched ? 'Matched' : 'Changed') }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-8 text-center text-slate-500">The accepted quotation has no line items to reconcile.</td></tr>
                @endforelse
            </tbody>
            @if ($snapshotLines !== [])
                <tfoot class="border-t-2 border-slate-300 bg-slate-50">
                    <tr>
                        <td colspan="5" class="px-4 py-3 text-right font-semibold text-slate-800">Total PO line amount</td>
                        <td class="px-3 py-3 font-semibold tabular-nums text-slate-900"><span id="po-reconciliation-line-total">{{ number_format((float) $lineReconciliationState['line_total'], 2) }}</span></td>
                        <td class="px-4 py-3"></td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>
    @if ($snapshotLines !== [])
        <div aria-label="Customer PO value match" class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-white px-4 py-3">
            <p class="text-sm text-slate-600">Customer PO value: <span id="po-reconciliation-customer-value" class="font-semibold tabular-nums text-slate-900">{{ $lineReconciliationState['customer_value'] !== null ? number_format((float) $lineReconciliationState['customer_value'], 2) : '—' }}</span></p>
            <div class="flex min-w-0 flex-wrap items-center justify-end gap-x-2 gap-y-1">
                <span id="po-reconciliation-total-status" aria-live="polite" class="inline-flex max-w-full rounded-full px-2.5 py-1 text-xs font-semibold {{ $lineReconciliationState['matches'] ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-800' }}">{{ $lineReconciliationState['matches'] ? 'Matches' : ($lineReconciliationState['customer_value'] === null ? 'No customer value' : ($lineReconciliationState['complete'] ? 'Does not match' : 'Incomplete')) }}</span>
                <span id="po-reconciliation-match-detail" class="max-w-full text-xs leading-5 text-slate-500">{{ $lineReconciliationState['matches'] ? (in_array($purchaseOrder->status, ['draft', 'returned'], true) ? 'Ready to submit' : 'Line total equals the customer PO value') : ($lineReconciliationState['customer_value'] === null ? 'Customer PO value not recorded' : ($lineReconciliationState['complete'] ? 'Line total must match customer value' : 'Complete every PO line')) }}</span>
            </div>
        </div>
    @endif
    @if ($canEditReconciliation)
        </form>
        <script>
            (() => {
                const form = document.getElementById('po-reconciliation-form');
                if (!form) return;
                const rows = Array.from(form.querySelectorAll('.po-reconciliation-row'));
                const filledCount = document.getElementById('po-reconciliation-filled-count');
                const varianceCount = document.getElementById('po-reconciliation-variance-count');
                const lineTotal = document.getElementById('po-reconciliation-line-total');
                const table = form.querySelector('.fit-workspace-table');
                const totalStatus = document.getElementById('po-reconciliation-total-status');
                const matchDetail = document.getElementById('po-reconciliation-match-detail');
                const submitButton = document.getElementById('submit-po-for-approval');
                const approverSaveButton = document.getElementById('save-approver-lines');
                let hasUnsavedChanges = false;
                const formatPercent = value => `${value > 0 ? '+' : ''}${value.toFixed(1)}%`;
                const decimalToCents = raw => {
                    const value = raw.trim();
                    if (!/^\d+(?:\.\d{0,2})?$/.test(value)) return null;
                    const [whole, fraction = ''] = value.split('.');
                    return BigInt(whole) * 100n + BigInt((fraction + '00').slice(0, 2));
                };
                const customerValue = decimalToCents(table?.dataset.customerPoValue ?? '');
                const formatCents = cents => {
                    const digits = cents.toString().padStart(3, '0');
                    const whole = digits.slice(0, -2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
                    return `${whole}.${digits.slice(-2)}`;
                };
                function updateSummary() {
                    let filled = 0;
                    let variances = 0;
                    let computedTotal = 0n;
                    let allComplete = rows.length > 0;
                    rows.forEach(row => {
                        const quotedRate = Number(row.dataset.quotedRate || 0);
                        const quantity = row.querySelector('.po-line-quantity')?.value.trim() ?? '';
                        const rateInput = row.querySelector('.po-line-rate');
                        const rateText = rateInput?.value.trim() ?? '';
                        const change = row.querySelector('.po-line-rate-change');
                        const result = row.querySelector('.po-line-result');
                        const total = row.querySelector('.po-line-total');
                        const quantityCents = decimalToCents(quantity);
                        const rateCents = decimalToCents(rateText);
                        if (quantityCents === null || rateCents === null || !row.querySelector('.po-line-unit')?.value) {
                            allComplete = false;
                            total.textContent = '—';
                        } else {
                            const lineAmount = (quantityCents * rateCents + 50n) / 100n;
                            computedTotal += lineAmount;
                            total.textContent = formatCents(lineAmount);
                        }
                        if (quantity !== '' && rateText !== '') filled++;
                        if (rateText === '' || quotedRate <= 0 || !Number.isFinite(Number(rateText))) {
                            change.textContent = 'Rate change: —';
                            change.className = 'po-line-rate-change mt-1 block text-xs text-slate-500';
                            result.textContent = rateText !== '' && quotedRate <= 0 ? 'No quoted rate' : 'Pending';
                            result.className = 'po-line-result inline-flex rounded-full bg-slate-100 px-2.5 py-1 text-xs text-slate-600';
                            return;
                        }
                        const difference = ((Number(rateText) - quotedRate) / quotedRate) * 100;
                        if (Math.abs(difference) < 0.05) {
                            change.textContent = 'Rate change: 0.0%';
                            change.className = 'po-line-rate-change mt-1 block text-xs text-emerald-700';
                            result.textContent = 'Matched';
                            result.className = 'po-line-result inline-flex rounded-full bg-emerald-50 px-2.5 py-1 text-xs text-emerald-800';
                        } else {
                            variances++;
                            change.textContent = `Rate change: ${formatPercent(difference)}`;
                            change.className = 'po-line-rate-change mt-1 block text-xs text-amber-700';
                            result.textContent = 'Changed';
                            result.className = 'po-line-result inline-flex rounded-full bg-amber-50 px-2.5 py-1 text-xs text-amber-800';
                        }
                    });
                    filledCount.textContent = String(filled);
                    varianceCount.textContent = String(variances);
                    lineTotal.textContent = formatCents(computedTotal);
                    const matches = allComplete && customerValue !== null && computedTotal === customerValue;
                    totalStatus.textContent = customerValue === null ? 'No customer value' : (matches ? 'Matches' : (allComplete ? 'Does not match' : 'Incomplete'));
                    totalStatus.className = `inline-flex max-w-full rounded-full px-2.5 py-1 text-xs font-semibold ${matches ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-800'}`;
                    matchDetail.textContent = matches
                        ? (approverSaveButton ? 'Line total equals the customer PO value' : (hasUnsavedChanges ? 'Save PO details before submitting' : 'Ready to submit'))
                        : (customerValue === null
                            ? 'Customer PO value not recorded'
                            : (allComplete
                            ? `${computedTotal > customerValue ? 'Over by' : 'Short by'} ${formatCents(computedTotal > customerValue ? computedTotal - customerValue : customerValue - computedTotal)}`
                            : 'Complete every PO line'));
                    if (approverSaveButton) {
                        approverSaveButton.disabled = !matches;
                        approverSaveButton.title = matches ? '' : 'Complete every PO line and match the line total to the customer PO value before saving.';
                    }
                    if (submitButton) {
                        submitButton.disabled = !matches || hasUnsavedChanges;
                        submitButton.title = submitButton.disabled
                            ? 'Complete every PO line, save any edits, and match the line total to the customer PO value before submitting.'
                            : 'PO line total matches the customer PO value.';
                    }
                }
                form.addEventListener('input', () => { hasUnsavedChanges = true; updateSummary(); });
                form.addEventListener('change', () => { hasUnsavedChanges = true; updateSummary(); });
                document.getElementById('clear-po-reconciliation')?.addEventListener('click', () => {
                    rows.forEach(row => {
                        const unit = row.querySelector('.po-line-unit');
                        const quantity = row.querySelector('.po-line-quantity');
                        const rate = row.querySelector('.po-line-rate');
                        if (unit) unit.value = row.dataset.defaultUnit || '';
                        if (quantity) quantity.value = '';
                        if (rate) rate.value = '';
                    });
                    hasUnsavedChanges = true;
                    updateSummary();
                });
                updateSummary();
            })();
        </script>
    @endif
</section>
