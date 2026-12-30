    @php($editingPo = $purchaseOrder ?? null)
    @php($poDefaultGst = $editingPo?->gst_percentage !== null ? (string) (float) $editingPo->gst_percentage : '18')
    @php($poGstRates = collect(['0', '5', '18', '28', '40'])->push($poDefaultGst)->unique()->sortBy(fn ($rate) => (float) $rate))
    @php($poNumberInvalid = $errors->has('po_number'))
    @php($receivedDateInvalid = $errors->has('received_date'))
    @php($poValueInvalid = $errors->has('po_value'))
    @php($gstPercentageInvalid = $errors->has('gst_percentage'))
    @php($gstIncludedInvalid = $errors->has('gst_included'))
    @php($attachmentInvalid = $errors->has('customer_attachment') || $errors->has('attachment'))
    @if ($editingPo ? $errors->hasAny(['po_number', 'received_date', 'po_value', 'gst_percentage', 'gst_included', 'customer_attachment']) : $errors->any())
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
    <form method="POST" enctype="multipart/form-data" action="{{ $editingPo ? route('purchase-orders.details.update', $editingPo) : route('quotations.purchase-orders.store', $revision) }}" class="space-y-6 rounded-lg border border-slate-200 bg-white p-5 shadow-sm sm:p-6">@csrf @if ($editingPo) @method('PUT') @endif
        <div class="grid gap-5 sm:grid-cols-2">
            <label class="block text-sm font-medium sm:col-span-2">Purchase Order Number <span class="text-rose-700">*</span><input id="po-number" name="po_number" required maxlength="100" value="{{ old('po_number', $editingPo?->po_number) }}" aria-invalid="{{ $poNumberInvalid ? 'true' : 'false' }}" class="mt-1 block h-10 w-full rounded {{ $poNumberInvalid ? 'border-rose-500 ring-1 ring-rose-300' : 'border-slate-300' }}" placeholder="Enter customer PO number">@error('po_number')<span class="mt-1 block text-xs text-rose-700">{{ $message }}</span>@enderror</label>
            <div class="relative block text-sm font-medium sm:col-span-2">
                <label for="received-date">Purchase Order Date <span class="text-rose-700">*</span></label>
                <div class="mt-1 flex">
                    <input id="received-date" type="text" name="received_date" required value="{{ old('received_date', ($editingPo?->received_date ?? now('Asia/Kolkata'))->format('d/m/Y')) }}" class="block h-10 min-w-0 flex-1 rounded-l border-r-0 {{ $receivedDateInvalid ? 'border-rose-500 ring-1 ring-rose-300' : 'border-slate-300' }}" placeholder="DD/MM/YYYY" inputmode="numeric" autocomplete="off" maxlength="10" pattern="(0[1-9]|[12][0-9]|3[01])/(0[1-9]|1[0-2])/[0-9]{4}" aria-describedby="po-date-format" aria-invalid="{{ $receivedDateInvalid ? 'true' : 'false' }}">
                    <button id="po-date-picker-trigger" type="button" class="ui-button inline-flex h-10 w-11 shrink-0 items-center justify-center rounded-r border border-slate-300 bg-white text-slate-600 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-brand" aria-label="Choose purchase order date" aria-haspopup="dialog" aria-expanded="false" aria-controls="po-date-calendar" title="Choose date"><span class="material-symbols-outlined" aria-hidden="true">calendar_month</span></button>
                </div>
                <div id="po-date-calendar" class="fixed z-[60] hidden rounded-lg border border-slate-200 bg-white p-3 text-slate-800 shadow-xl" style="width:min(18rem, calc(100vw - 2rem))" role="dialog" aria-label="Choose purchase order date" aria-modal="false">
                    <div class="mb-2 flex items-center justify-between">
                        <button type="button" data-calendar-shift="-1" class="ui-button inline-flex h-8 w-8 items-center justify-center rounded border border-slate-200 text-lg" aria-label="Previous month">‹</button>
                        <h3 id="po-calendar-month" class="text-sm font-semibold"></h3>
                        <button type="button" data-calendar-shift="1" class="ui-button inline-flex h-8 w-8 items-center justify-center rounded border border-slate-200 text-lg" aria-label="Next month">›</button>
                    </div>
                    <div class="mb-1 grid grid-cols-7 text-center text-xs font-medium text-slate-500" style="display:grid;grid-template-columns:repeat(7,minmax(0,1fr))" aria-hidden="true"><span>Mo</span><span>Tu</span><span>We</span><span>Th</span><span>Fr</span><span>Sa</span><span>Su</span></div>
                    <div id="po-calendar-days" class="grid grid-cols-7 gap-1" style="display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:.25rem" role="grid" aria-label="Calendar days"></div>
                    <div class="mt-2 flex justify-end border-t border-slate-100 pt-2"><button id="po-calendar-today" type="button" class="ui-button rounded px-2 py-1 text-xs font-medium text-brand hover:bg-slate-50">Today</button></div>
                </div>
                <span id="po-date-format" class="mt-1 block text-xs font-normal text-slate-500">Enter date as DD/MM/YYYY.{{ $editingPo ? '' : ' Defaults to today (IST).' }}</span>
                @error('received_date')<span class="mt-1 block text-xs text-rose-700">{{ $message }}</span>@enderror
            </div>
            <section class="space-y-4 rounded-md border border-slate-200 bg-slate-50 p-4 sm:col-span-2" aria-labelledby="po-value-heading">
                <h2 id="po-value-heading" class="text-sm font-semibold">Purchase Order Value</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <label for="po-value" class="block text-sm font-medium">PO Value <span class="text-rose-700">*</span><input id="po-value" name="po_value" type="number" required min="0" step="0.01" inputmode="decimal" value="{{ old('po_value', $editingPo?->po_value) }}" placeholder="Enter PO amount" aria-invalid="{{ $poValueInvalid ? 'true' : 'false' }}" class="mt-1 block h-10 w-full rounded {{ $poValueInvalid ? 'border-rose-500 ring-1 ring-rose-300' : 'border-slate-300' }}">@error('po_value')<span class="mt-1 block text-xs text-rose-700">{{ $message }}</span>@enderror</label>
                    <label for="gst-percentage" class="block text-sm font-medium">GST Percentage <span class="text-rose-700">*</span><select id="gst-percentage" name="gst_percentage" required aria-invalid="{{ $gstPercentageInvalid ? 'true' : 'false' }}" class="mt-1 block h-10 w-full rounded {{ $gstPercentageInvalid ? 'border-rose-500 ring-1 ring-rose-300' : 'border-slate-300' }}">@foreach ($poGstRates as $rate)<option value="{{ $rate }}" @selected((string) old('gst_percentage', $poDefaultGst) === (string) $rate)>{{ $rate }}%</option>@endforeach</select>@error('gst_percentage')<span class="mt-1 block text-xs text-rose-700">{{ $message }}</span>@enderror</label>
                    <div class="sm:col-span-2"><input type="hidden" name="gst_included" value="0"><label for="gst-included" class="inline-flex cursor-pointer items-center gap-3 text-sm font-medium"><input id="gst-included" type="checkbox" name="gst_included" value="1" @checked((bool) old('gst_included', $editingPo?->gst_included ?? false)) aria-describedby="gst-included-help" class="h-4 w-4 rounded border-slate-300 text-brand focus:ring-brand">Included GST</label><p id="gst-included-help" class="mt-1 text-xs text-slate-500">Turn on when the PO Value already includes GST.</p>@error('gst_included')<span class="mt-1 block text-xs text-rose-700">{{ $message }}</span>@enderror</div>
                    <dl class="grid gap-2 border-t border-slate-200 pt-3 text-sm sm:col-span-2 sm:grid-cols-3"><div class="flex justify-between gap-2"><dt class="text-slate-600">Subtotal</dt><dd id="po-subtotal-output" class="font-semibold tabular-nums">0.00</dd></div><div class="flex justify-between gap-2"><dt class="text-slate-600">GST</dt><dd id="po-gst-output" class="font-semibold tabular-nums">0.00</dd></div><div class="flex justify-between gap-2"><dt class="text-slate-800">Total value</dt><dd id="po-total-output" class="font-semibold tabular-nums">0.00</dd></div></dl>
                </div>
            </section>
            <div class="sm:col-span-2"><label for="customer_attachment" class="block text-sm font-medium">@if ($editingPo) Replace Purchase Order Document <span class="font-normal text-slate-500">(optional)</span> @else Upload Purchase Order Document <span class="text-rose-700">*</span> @endif</label><div id="po-dropzone" class="mt-2 flex min-h-24 flex-col items-center justify-center rounded-md border-2 border-dashed {{ $attachmentInvalid ? 'border-rose-500 bg-rose-50 ring-1 ring-rose-300' : 'border-slate-300 bg-slate-50/60' }} p-5 text-center transition-colors"><p class="text-sm text-slate-700">Drop a file here or <label for="customer_attachment" class="cursor-pointer font-semibold text-brand underline">browse files</label></p><p class="mt-1 text-xs text-slate-500">PDF, JPG, JPEG, or PNG up to 10 MB.{{ $editingPo ? ' The current document stays unless replaced.' : '' }}</p><input id="customer_attachment" type="file" name="customer_attachment" @required(! $editingPo) accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" class="sr-only" onchange="showPoFile(this.files?.[0])"></div><div id="po-file-preview" class="mt-2 hidden items-center justify-between gap-3 rounded border border-slate-200 bg-slate-50 p-3 text-sm"><span id="po-file-info" class="min-w-0 break-all"></span><button type="button" id="po-file-remove" class="ui-button h-8 shrink-0 rounded border border-slate-300 px-2 text-xs">Remove file</button></div>@error('customer_attachment')<span class="mt-1 block text-xs text-rose-700">{{ $message }}</span>@enderror</div>
        </div>
        <div class="flex flex-col-reverse gap-2 border-t border-slate-200 pt-4 sm:flex-row sm:items-center sm:justify-between"><p class="text-xs text-slate-500"><span class="text-rose-700">*</span> Required fields</p><div class="flex justify-end gap-2">@if($editingPo)<button type="button" x-on:click="$refs.editPoDialog.close()" class="ui-button inline-flex h-10 items-center rounded border border-slate-300 px-4 text-sm">Cancel</button>@elseif($asModal ?? false)<button type="button" @click="poModalOpen = false" class="ui-button inline-flex h-10 items-center rounded border border-slate-300 px-4 text-sm">Cancel</button>@else<a href="{{ route('quotations.show', $revision) }}" class="ui-button inline-flex h-10 items-center rounded border border-slate-300 px-4 text-sm">Cancel</a>@endif<button id="po-submit" type="submit" class="ui-button h-10 rounded bg-brand px-5 text-sm font-semibold text-white">{{ $editingPo ? 'Save PO Details' : 'Submit PO Details' }}</button></div></div>
    </form>
<script>
    const poDateInput = document.getElementById('received-date');
    const poDateTrigger = document.getElementById('po-date-picker-trigger');
    const poDateCalendar = document.getElementById('po-date-calendar');
    const poCalendarDays = document.getElementById('po-calendar-days');
    const poCalendarMonth = document.getElementById('po-calendar-month');
    const poTodayIso = @js(now('Asia/Kolkata')->format('Y-m-d'));
    const parsePoDate = value => {
        const parts = value.match(/^(\d{2})\/(\d{2})\/(\d{4})$/);
        if (!parts) return null;
        const date = new Date(Number(parts[3]), Number(parts[2]) - 1, Number(parts[1]), 12);
        return date.getFullYear() === Number(parts[3]) && date.getMonth() === Number(parts[2]) - 1 && date.getDate() === Number(parts[1]) ? date : null;
    };
    const parsePoIso = value => {
        const [year, month, day] = value.split('-').map(Number);
        return new Date(year, month - 1, day, 12);
    };
    let poCalendarView = parsePoDate(poDateInput.value) || parsePoIso(poTodayIso);
    const poDateKey = date => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
    function renderPoCalendar() {
        const year = poCalendarView.getFullYear();
        const month = poCalendarView.getMonth();
        poCalendarMonth.textContent = new Intl.DateTimeFormat('en', { month: 'long', year: 'numeric' }).format(poCalendarView);
        poCalendarDays.replaceChildren();
        const firstDay = new Date(year, month, 1, 12);
        const offset = (firstDay.getDay() + 6) % 7;
        const selected = parsePoDate(poDateInput.value);
        const selectedKey = selected ? poDateKey(selected) : '';
        const todayKey = poTodayIso;
        for (let index = 0; index < 42; index++) {
            const date = new Date(year, month, 1 - offset + index, 12);
            const key = poDateKey(date);
            const button = document.createElement('button');
            button.type = 'button';
            button.dataset.calendarDate = key;
            button.setAttribute('role', 'gridcell');
            button.setAttribute('aria-label', new Intl.DateTimeFormat('en', { dateStyle: 'full' }).format(date));
            button.textContent = String(date.getDate());
            button.className = 'ui-button h-8 rounded text-sm hover:bg-slate-100';
            if (date.getMonth() !== month) button.className += ' text-slate-300';
            if (key === todayKey) button.className += ' ring-1 ring-brand';
            if (key === selectedKey) {
                button.className += ' bg-brand font-semibold text-white hover:bg-brand';
                button.setAttribute('aria-selected', 'true');
            }
            poCalendarDays.append(button);
        }
    }
    function closePoCalendar({ restoreFocus = false } = {}) {
        poDateCalendar.classList.add('hidden');
        poDateTrigger.setAttribute('aria-expanded', 'false');
        if (restoreFocus) poDateTrigger.focus();
    }
    poDateTrigger.addEventListener('click', () => {
        if (!poDateCalendar.classList.contains('hidden')) return closePoCalendar();
        poCalendarView = parsePoDate(poDateInput.value) || parsePoIso(poTodayIso);
        renderPoCalendar();
        poDateCalendar.classList.remove('hidden');
        const triggerRect = poDateTrigger.getBoundingClientRect();
        const calendarWidth = Math.min(288, window.innerWidth - 32);
        const calendarHeight = 340;
        const left = Math.max(16, Math.min(triggerRect.right - calendarWidth, window.innerWidth - calendarWidth - 16));
        const top = window.innerHeight - triggerRect.bottom >= calendarHeight + 12
            ? triggerRect.bottom + 8
            : Math.max(16, triggerRect.top - calendarHeight - 8);
        poDateCalendar.style.left = `${left}px`;
        poDateCalendar.style.top = `${top}px`;
        poDateTrigger.setAttribute('aria-expanded', 'true');
        const selectedDate = parsePoDate(poDateInput.value) || parsePoIso(poTodayIso);
        poDateCalendar.querySelector(`[data-calendar-date="${poDateKey(selectedDate)}"]`)?.focus({ preventScroll: true });
    });
    poDateCalendar.addEventListener('click', event => {
        const shift = event.target.closest('[data-calendar-shift]');
        if (shift) {
            poCalendarView = new Date(poCalendarView.getFullYear(), poCalendarView.getMonth() + Number(shift.dataset.calendarShift), 1, 12);
            renderPoCalendar();
            return;
        }
        const day = event.target.closest('[data-calendar-date]');
        if (day) {
            const date = parsePoIso(day.dataset.calendarDate);
            poDateInput.value = `${String(date.getDate()).padStart(2, '0')}/${String(date.getMonth() + 1).padStart(2, '0')}/${date.getFullYear()}`;
            poDateInput.dispatchEvent(new Event('change', { bubbles: true }));
            closePoCalendar();
            poDateInput.focus();
        }
    });
    document.getElementById('po-calendar-today').addEventListener('click', () => {
        const date = parsePoIso(poTodayIso);
        poDateInput.value = `${String(date.getDate()).padStart(2, '0')}/${String(date.getMonth() + 1).padStart(2, '0')}/${date.getFullYear()}`;
        poDateInput.dispatchEvent(new Event('change', { bubbles: true }));
        closePoCalendar();
        poDateInput.focus();
    });
    const poModalBoundary = poDateInput.closest('form')?.closest('[role="dialog"][aria-modal="true"]');
    const poCalendarOutsideBoundaries = new Set([document, poModalBoundary].filter(Boolean));
    poCalendarOutsideBoundaries.forEach(boundary => boundary.addEventListener('click', event => {
        if (!poDateCalendar.classList.contains('hidden') && !poDateCalendar.contains(event.target) && event.target !== poDateTrigger && !poDateTrigger.contains(event.target)) closePoCalendar();
    }));
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !poDateCalendar.classList.contains('hidden')) { event.preventDefault(); closePoCalendar({ restoreFocus: true }); }
    });
    function showPoFile(file) {
        const preview = document.getElementById('po-file-preview');
        const input = document.getElementById('customer_attachment');
        if (!file) { input.required = @js(! $editingPo); preview.classList.add('hidden'); preview.classList.remove('flex'); return; }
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
        const rate = BigInt(Math.round(Number(gstPercentageInput.value) * 100));
        let subtotal, gst, total;
        if (gstIncludedInput.checked) {
            const divisor = 10000n + rate;
            subtotal = (entered * 10000n + divisor / 2n) / divisor;
            gst = entered - subtotal;
            total = entered;
        } else {
            subtotal = entered;
            gst = (entered * rate + 5000n) / 10000n;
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
    poDateInput.form.addEventListener('submit', () => { const button = document.getElementById('po-submit'); button.disabled = true; button.textContent = @js($editingPo ? 'Saving…' : 'Submitting…'); });
</script>
