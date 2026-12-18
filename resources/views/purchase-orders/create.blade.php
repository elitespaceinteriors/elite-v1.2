<x-layouts.app>
<div class="mx-auto max-w-3xl space-y-5">
    <header><p class="text-xs uppercase tracking-wide text-slate-500">Purchase orders / New record</p><h1 class="mt-1 text-xl font-semibold">Record Purchase Order</h1><p class="mt-1 text-sm text-slate-600">{{ $revision->family->quotation_number }}-R{{ $revision->revision_number }} · {{ $revision->client_snapshot['company_name'] ?? 'Client' }} · Approved {{ $revision->reviewed_at?->format('d M Y') ?? '' }}</p></header>
    @if ($errors->any())<div role="alert" class="rounded-md border border-rose-300 bg-rose-50 p-3 text-sm text-rose-800">Please correct the highlighted fields and submit again.</div>@endif
    <form method="POST" enctype="multipart/form-data" action="{{ route('quotations.purchase-orders.store', $revision) }}" class="space-y-4 rounded-md border border-slate-200 bg-white p-5">@csrf
        <label class="block text-sm font-medium">Purchase Order Number <span class="text-rose-700">*</span><input name="po_number" required maxlength="100" value="{{ old('po_number') }}" class="mt-1 block h-10 w-full rounded border-slate-300" placeholder="Enter customer PO number">@error('po_number')<span class="text-xs text-rose-700">{{ $message }}</span>@enderror</label>
        <label class="block text-sm font-medium">Purchase Order Date <span class="text-rose-700">*</span><input type="date" name="received_date" required value="{{ old('received_date') }}" class="mt-1 block h-10 w-full rounded border-slate-300">@error('received_date')<span class="text-xs text-rose-700">{{ $message }}</span>@enderror</label>
        <div><label for="customer_attachment" class="block text-sm font-medium">Upload Purchase Order Document <span class="text-rose-700">*</span></label><div id="po-dropzone" class="mt-1 rounded-md border-2 border-dashed border-slate-300 p-4 text-center"><p class="text-sm text-slate-700">Drop a file here or <label for="customer_attachment" class="cursor-pointer font-semibold text-brand underline">browse files</label></p><p class="mt-1 text-xs text-slate-500">PDF, JPG, JPEG, or PNG up to 10 MB.</p><input id="customer_attachment" type="file" name="customer_attachment" required accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" class="sr-only" onchange="showPoFile(this.files?.[0])"></div><div id="po-file-preview" class="mt-2 hidden items-center justify-between gap-3 rounded border border-slate-200 bg-slate-50 p-3 text-sm"><span id="po-file-info" class="min-w-0 break-all"></span><button type="button" id="po-file-remove" class="ui-button h-8 shrink-0 rounded border border-slate-300 px-2 text-xs">Remove file</button></div>@error('customer_attachment')<span class="text-xs text-rose-700">{{ $message }}</span>@enderror</div>
        <div class="flex justify-end gap-2 border-t border-slate-200 pt-4"><a href="{{ route('quotations.show', $revision) }}" class="ui-button h-9 rounded border border-slate-300 px-3 text-sm">Cancel</a><button id="po-submit" class="ui-button h-9 rounded bg-brand px-4 text-sm font-semibold text-white">Submit PO Details</button></div>
    </form>
</div>
<script>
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
    document.querySelector('form[enctype="multipart/form-data"]').addEventListener('submit', () => { const button = document.getElementById('po-submit'); button.disabled = true; button.textContent = 'Submitting…'; });
</script>
</x-layouts.app>
