    @php($poNumberInvalid = $errors->has('po_number'))
    @php($receivedDateInvalid = $errors->has('received_date'))
    @php($poValueInvalid = $errors->has('po_value'))
    @php($gstPercentageInvalid = $errors->has('gst_percentage'))
    @php($gstIncludedInvalid = $errors->has('gst_included'))
    @php($attachmentInvalid = $errors->has('customer_attachment') || $errors->has('attachment'))
    @if ($errors->any())
        <div role="alert" class="rounded-md border border-rose-300 bg-rose-50 p-3 text-sm text-rose-800">
            <p class="font-medium">Please correct these fields and submit again:</p>
            <ul class="mt-1 list-inside list-disc">
                @if ($poNumberInvalid)<li><a class="underline" href="#po-number">Purchase Order Number: {{ $errors->first('po_number') }}</a></li>@endif
                @if ($receivedDateInvalid)<li><a class="underline" href="#received-date">Purchase Order Date: {{ $errors->first('received_date') }}</a></li>@endif
                @if ($poValueInvalid)<li><a class="underline" href="#po-value">PO Value: {{ $errors->first('po_value') }}</a></li>@endif
                @if ($gstPercentageInvalid)<li><a class="underline" href="#gst-percentage">GST Percentage: {{ $errors->first('gst_percentage') }}</a></li>@endif
                @if ($gstIncludedInvalid)<li><a class="underline" href="#gst-included">Included GST: {{ $errors->first('gst_included') }}</a></li>@endif
                @if ($errors->has('customer_attachment'))<li><a class="underline" href="#customer_attachment">Purchase Order Document: {{ $errors->first('customer_attachment') }}</a></li>@endif
                @if ($errors->has('attachment'))<li><a class="underline" href="#customer_attachment">Purchase Order Document: {{ $errors->first('attachment') }}</a></li>@endif
                @if ($errors->has('revision'))<li>Quotation: {{ $errors->first('revision') }}</li>@endif
                @if ($errors->has('status'))<li>Purchase Order: {{ $errors->first('status') }}</li>@endif
            </ul>
        </div>
    @endif
    <form method="POST" enctype="multipart/form-data" action="{{ route('quotations.purchase-orders.store', $revision) }}" class="space-y-6 rounded-lg border border-slate-200 bg-white p-5 shadow-sm sm:p-6">@csrf
        <div class="grid gap-5 sm:grid-cols-2">
            <label class="block text-sm font-medium sm:col-span-2">Purchase Order Number <span class="text-rose-700">*</span><input id="po-number" name="po_number" required maxlength="100" value="{{ old('po_number') }}" aria-invalid="{{ $poNumberInvalid ? 'true' : 'false' }}" class="mt-1 block h-10 w-full rounded {{ $poNumberInvalid ? 'border-rose-500 ring-1 ring-rose-300' : 'border-slate-300' }}" placeholder="Enter customer PO number">@error('po_number')<span class="mt-1 block text-xs text-rose-700">{{ $message }}</span>@enderror</label>
            <label class="block text-sm font-medium sm:col-span-2">Purchase Order Date <span class="text-rose-700">*</span><span class="mt-1 flex"><input id="received-date" type="text" name="received_date" required value="{{ old('received_date', now('Asia/Kolkata')->format('d/m/Y')) }}" class="block h-10 min-w-0 flex-1 rounded-l border-r-0 {{ $receivedDateInvalid ? 'border-rose-500 ring-1 ring-rose-300' : 'border-slate-300' }}" placeholder="DD/MM/YYYY" inputmode="numeric" autocomplete="off" maxlength="10" pattern="(0[1-9]|[12][0-9]|3[01])/(0[1-9]|1[0-2])/[0-9]{4}" aria-describedby="po-date-format" aria-invalid="{{ $receivedDateInvalid ? 'true' : 'false' }}"><button id="po-date-picker-trigger" type="button" class="ui-button inline-flex h-10 w-11 items-center justify-center rounded-r border border-slate-300 bg-white text-slate-600 hover:bg-slate-50" aria-label="Choose purchase order date" title="Choose date"><span class="material-symbols-outlined" aria-hidden="true">calendar_month</span></button></span><input id="po-date-picker" type="date" value="{{ now('Asia/Kolkata')->format('Y-m-d') }}" style="position:fixed;left:-10000px;top:0;width:1px;height:1px;opacity:0;pointer-events:none" tabindex="-1" aria-hidden="true"><span id="po-date-format" class="mt-1 block text-xs font-normal text-slate-500">Enter date as DD/MM/YYYY. Defaults to today (IST).</span>@error('received_date')<span class="mt-1 block text-xs text-rose-700">{{ $message }}</span>@enderror</label>
            <section class="space-y-4 rounded-md border border-slate-200 bg-slate-50 p-4 sm:col-span-2" aria-labelledby="po-value-heading">
                <h2 id="po-value-heading" class="text-sm font-semibold">Purchase Order Value</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <label for="po-value" class="block text-sm font-medium">PO Value <span class="text-rose-700">*</span><input id="po-value" name="po_value" type="number" required min="0" step="0.01" inputmode="decimal" value="{{ old('po_value') }}" placeholder="Enter PO amount" aria-invalid="{{ $poValueInvalid ? 'true' : 'false' }}" class="mt-1 block h-10 w-full rounded {{ $poValueInvalid ? 'border-rose-500 ring-1 ring-rose-300' : 'border-slate-300' }}">@error('po_value')<span class="mt-1 block text-xs text-rose-700">{{ $message }}</span>@enderror</label>
                    <label for="gst-percentage" class="block text-sm font-medium">GST Percentage <span class="text-rose-700">*</span><select id="gst-percentage" name="gst_percentage" required aria-invalid="{{ $gstPercentageInvalid ? 'true' : 'false' }}" class="mt-1 block h-10 w-full rounded {{ $gstPercentageInvalid ? 'border-rose-500 ring-1 ring-rose-300' : 'border-slate-300' }}">@foreach ([0, 5, 18, 28, 40] as $rate)<option value="{{ $rate }}" @selected((string) old('gst_percentage', '18') === (string) $rate)>{{ $rate }}%</option>@endforeach</select>@error('gst_percentage')<span class="mt-1 block text-xs text-rose-700">{{ $message }}</span>@enderror</label>
                    <div class="sm:col-span-2"><input type="hidden" name="gst_included" value="0"><label for="gst-included" class="inline-flex cursor-pointer items-center gap-3 text-sm font-medium"><input id="gst-included" type="checkbox" name="gst_included" value="1" @checked((bool) old('gst_included', false)) aria-describedby="gst-included-help" class="h-4 w-4 rounded border-slate-300 text-brand focus:ring-brand">Included GST</label><p id="gst-included-help" class="mt-1 text-xs text-slate-500">Turn on when the PO Value already includes GST.</p>@error('gst_included')<span class="mt-1 block text-xs text-rose-700">{{ $message }}</span>@enderror</div>
                    <dl class="grid gap-2 border-t border-slate-200 pt-3 text-sm sm:col-span-2 sm:grid-cols-3"><div class="flex justify-between gap-2"><dt class="text-slate-600">Subtotal</dt><dd id="po-subtotal-output" class="font-semibold tabular-nums">0.00</dd></div><div class="flex justify-between gap-2"><dt class="text-slate-600">GST</dt><dd id="po-gst-output" class="font-semibold tabular-nums">0.00</dd></div><div class="flex justify-between gap-2"><dt class="text-slate-800">Total value</dt><dd id="po-total-output" class="font-semibold tabular-nums">0.00</dd></div></dl>
                </div>
            </section>
            <div class="sm:col-span-2"><label for="customer_attachment" class="block text-sm font-medium">Upload Purchase Order Document <span class="text-rose-700">*</span></label><div id="po-dropzone" class="mt-2 flex min-h-24 flex-col items-center justify-center rounded-md border-2 border-dashed {{ $attachmentInvalid ? 'border-rose-500 bg-rose-50 ring-1 ring-rose-300' : 'border-slate-300 bg-slate-50/60' }} p-5 text-center transition-colors"><p class="text-sm text-slate-700">Drop a file here or <label for="customer_attachment" class="cursor-pointer font-semibold text-brand underline">browse files</label></p><p class="mt-1 text-xs text-slate-500">PDF, JPG, JPEG, or PNG up to 10 MB.</p><input id="customer_attachment" type="file" name="customer_attachment" required accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" class="sr-only" onchange="showPoFile(this.files?.[0])"></div><div id="po-file-preview" class="mt-2 hidden items-center justify-between gap-3 rounded border border-slate-200 bg-slate-50 p-3 text-sm"><span id="po-file-info" class="min-w-0 break-all"></span><button type="button" id="po-file-remove" class="ui-button h-8 shrink-0 rounded border border-slate-300 px-2 text-xs">Remove file</button></div>@error('customer_attachment')<span class="mt-1 block text-xs text-rose-700">{{ $message }}</span>@enderror</div>
        </div>
        <div class="flex flex-col-reverse gap-2 border-t border-slate-200 pt-4 sm:flex-row sm:items-center sm:justify-between"><p class="text-xs text-slate-500"><span class="text-rose-700">*</span> Required fields</p><div class="flex justify-end gap-2">@if($asModal ?? false)<button type="button" @click="poModalOpen = false" class="ui-button inline-flex h-10 items-center rounded border border-slate-300 px-4 text-sm">Cancel</button>@else<a href="{{ route('quotations.show', $revision) }}" class="ui-button inline-flex h-10 items-center rounded border border-slate-300 px-4 text-sm">Cancel</a>@endif<button id="po-submit" type="submit" class="ui-button h-10 rounded bg-brand px-5 text-sm font-semibold text-white">Submit PO Details</button></div></div>
    </form>
</div>
<script>
    const poDateInput = document.getElementById('received-date');
    const poDatePicker = document.getElementById('po-date-picker');
    document.getElementById('po-date-picker-trigger').addEventListener('click', () => {
        const parts = poDateInput.value.match(/^(\d{2})\/(\d{2})\/(\d{4})$/);
        if (parts) poDatePicker.value = `${parts[3]}-${parts[2]}-${parts[1]}`;
        if (typeof poDatePicker.showPicker === 'function') {
            try { poDatePicker.showPicker(); } catch (error) { /* The visible DD/MM/YYYY field remains usable if the browser blocks its picker. */ }
        }
    });
    poDatePicker.addEventListener('change', () => {
        if (poDatePicker.value) {
            const [year, month, day] = poDatePicker.value.split('-');
            poDateInput.value = `${day}/${month}/${year}`;
        }
    });
    function showPoFile(file) {
        const preview = document.getElementById('po-file-preview');
        const input = document.getElementById('customer_attachment');
        if (!file) { input.required = true; preview.classList.add('hidden'); preview.classList.remove('flex'); return; }
        document.getElementById('po-file-info').textContent = `${file.name} · ${file.type || 'file'} · ${(file.size / 1024).toFixed(1)} KB`;
        preview.classList.remove('hidden'); preview.classList.add('flex');
    }
    document.getElementById('po-file-remove').addEventListener('click', () => { const input = document.getElementById('customer_attachment'); input.value = ''; showPoFile(null); });
    const dropzone = document.getElementById('po-dropzone');
    dropzone.addEventListener('dragover', event => { event.preventDefault(); dropzone.classList.add('border-brand', 'bg-slate-50'); });
    dropzone.addEventListener('dragleave', () => dropzone.classList.remove('border-brand', 'bg-slate-50'));
    dropzone.addEventListener('drop', event => {
        event.preventDefault(); dropzone.classList.remove('border-brand', 'bg-slate-50');
        const input = document.getElementById('customer_attachment');
        if (event.dataTransfer.files.length) { input.files = event.dataTransfer.files; showPoFile(input.files[0]); }
    });
    const poValueInput = document.getElementById('po-value');
    const gstPercentageInput = document.getElementById('gst-percentage');
    const gstIncludedInput = document.getElementById('gst-included');
    const formatCents = cents => `${cents / 100n}.${String(cents % 100n).padStart(2, '0')}`;
    function updatePoTotals() {
        const value = poValueInput.value.trim();
        if (!/^\d+(?:\.\d{0,2})?$/.test(value)) {
            document.getElementById('po-subtotal-output').textContent = '—';
            document.getElementById('po-gst-output').textContent = '—';
            document.getElementById('po-total-output').textContent = '—';
            return;
        }
        const [whole, fraction = ''] = value.split('.');
        const entered = BigInt(whole) * 100n + BigInt(fraction.padEnd(2, '0'));
        const rate = BigInt(gstPercentageInput.value);
        let subtotal, gst, total;
        if (gstIncludedInput.checked) {
            const divisor = 100n + rate;
            subtotal = (entered * 100n + divisor / 2n) / divisor;
            gst = entered - subtotal;
            total = entered;
        } else {
            subtotal = entered;
            gst = (entered * rate + 50n) / 100n;
            total = subtotal + gst;
        }
        document.getElementById('po-subtotal-output').textContent = formatCents(subtotal);
        document.getElementById('po-gst-output').textContent = formatCents(gst);
        document.getElementById('po-total-output').textContent = formatCents(total);
    }
    poValueInput.addEventListener('input', updatePoTotals);
    gstPercentageInput.addEventListener('change', updatePoTotals);
    gstIncludedInput.addEventListener('change', updatePoTotals);
    updatePoTotals();
    document.querySelector('form[enctype="multipart/form-data"]').addEventListener('submit', () => { const button = document.getElementById('po-submit'); button.disabled = true; button.textContent = 'Submitting…'; });
</script>
