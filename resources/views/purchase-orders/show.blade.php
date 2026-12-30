<x-layouts.app>
@php
    $status = $purchaseOrder->status ?? 'approved';
    $statusTone = match ($status) {
        'approved' => 'bg-emerald-50 text-emerald-800',
        'submitted' => 'bg-amber-50 text-amber-800',
        'returned' => 'bg-orange-50 text-orange-800',
        'rejected' => 'bg-rose-50 text-rose-800',
        default => 'bg-slate-100 text-slate-700',
    };
    $snapshot = $purchaseOrder->commercial_snapshot ?? [];
    $canEditDetails = auth()->user()->hasPermission('edit_po_details') && in_array($status, ['draft', 'returned'], true);
    $canViewAttachment = auth()->user()->hasPermission('view_po_details') || auth()->user()->hasPermission('purchase_orders.download');
@endphp
<div x-data x-cloak class="space-y-5">
    <header class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <p class="text-xs font-semibold uppercase tracking-wide text-brand">Purchase orders / Record</p>
                <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium {{ $statusTone }}"><span class="h-1.5 w-1.5 rounded-full bg-current" aria-hidden="true"></span>{{ \Illuminate\Support\Str::headline($status) }}</span>
            </div>
            <h1 class="mt-1 text-2xl font-bold text-slate-900">PO #{{ $purchaseOrder->po_number }} <span class="text-slate-400">—</span> {{ $snapshot['quotation_number'] ?? 'Quotation' }}</h1>
            <p class="mt-1 text-sm text-slate-600">{{ $purchaseOrder->client->company_name }} · {{ $purchaseOrder->received_date->format('d M Y') }} · PO details and approval review</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if (auth()->user()->hasPermission('purchase_orders.download'))
                <details class="relative">
                    <summary class="ui-button inline-flex h-10 cursor-pointer list-none items-center gap-2 rounded-md border border-slate-300 bg-white px-3 text-sm hover:bg-slate-50"><span class="material-symbols-outlined text-[18px]" aria-hidden="true">download</span>Download <span aria-hidden="true">▾</span></summary>
                    <div class="absolute right-0 top-full z-20 mt-1 w-40 overflow-hidden rounded-md border border-slate-200 bg-white py-1 shadow-lg">
                        <a class="block px-3 py-2 text-sm hover:bg-slate-50" href="{{ route('purchase-orders.download', [$purchaseOrder, 'pdf']) }}">PDF (.pdf)</a>
                        <a class="block px-3 py-2 text-sm hover:bg-slate-50" href="{{ route('purchase-orders.download', [$purchaseOrder, 'xls']) }}">Excel (.xls)</a>
                    </div>
                </details>
            @endif
            @if ($canEditDetails)
                <button x-ref="editPoTrigger" id="edit-po-details-trigger" x-on:click="$refs.editPoDialog.showModal()" type="button" class="ui-button inline-flex h-10 items-center gap-2 rounded-md border border-slate-300 bg-white px-3 text-sm font-medium text-slate-700 hover:bg-slate-50"><span class="material-symbols-outlined text-[18px]" aria-hidden="true">edit</span>Edit PO</button>
            @endif
            @if (in_array($status, ['draft', 'returned'], true) && auth()->user()->hasPermission('submit_po_for_approval'))
                <form method="POST" action="{{ route('purchase-orders.transition', [$purchaseOrder, 'submit']) }}">@csrf<button id="submit-po-for-approval" @disabled(! $lineReconciliationState['matches']) title="{{ $lineReconciliationState['matches'] ? 'PO line total matches the customer PO value.' : 'Complete all PO lines and match their total to the customer PO value before submitting.' }}" class="ui-button inline-flex h-10 items-center gap-2 rounded-md bg-brand px-4 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:opacity-50"><span class="material-symbols-outlined text-[17px]" aria-hidden="true">send</span>Submit for approval</button></form>
            @elseif ($status === 'submitted' && auth()->user()->hasPermission('approve_po') && (((int) $purchaseOrder->recorded_by !== (int) auth()->id() && (int) $purchaseOrder->submitted_by !== (int) auth()->id()) || auth()->user()->hasPermission('self_approve_po')))
                <form method="POST" action="{{ route('purchase-orders.transition', [$purchaseOrder, 'approve']) }}">@csrf<button class="ui-button h-10 rounded-md bg-emerald-700 px-4 text-sm font-semibold text-white">Approve PO</button></form>
            @endif
        </div>
    </header>

    @if (session('status'))
        <div role="status" class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">{{ session('status') }}</div>
    @endif
    @if ($purchaseOrder->decision_note)
        <div role="note" class="rounded-lg border border-slate-200 bg-white px-4 py-3 text-sm text-slate-600"><span class="font-semibold text-slate-800">Latest review note:</span> {{ $purchaseOrder->decision_note }}</div>
    @endif

    <div role="note" class="flex items-center gap-2 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-brand-dark">
        <span class="material-symbols-outlined shrink-0 text-[18px] text-brand" aria-hidden="true">info</span>
        <p>This is Elite Space Interiors’ internal record of a customer purchase order. It is not the customer’s original purchase-order document.</p>
    </div>

    @include('purchase-orders._reconciliation', ['purchaseOrder' => $purchaseOrder])

    <section aria-label="Quotation and PO financial summary" class="grid gap-4 lg:grid-cols-3">
        <article class="elite-panel-shadow flex flex-col justify-between gap-4 rounded-xl border border-slate-200 bg-white p-4">
            <div><h2 class="font-semibold text-slate-900">Accepted quotation snapshot</h2><p class="mt-1 text-sm text-slate-500">{{ $snapshot['quotation_number'] ?? '—' }}</p></div>
            <dl class="grid grid-cols-3 gap-3 border-t border-slate-200 pt-3 text-sm">
                <div><dt class="text-xs text-slate-500">Subtotal</dt><dd class="mt-1 font-semibold tabular-nums">{{ number_format((float) ($snapshot['subtotal'] ?? 0), 2) }}</dd></div>
                <div><dt class="text-xs text-slate-500">Tax</dt><dd class="mt-1 font-semibold tabular-nums">{{ number_format((float) ($snapshot['tax_amount'] ?? 0), 2) }}</dd></div>
                <div><dt class="text-xs text-slate-500">Accepted total</dt><dd class="mt-1 font-semibold tabular-nums">{{ number_format((float) ($snapshot['grand_total'] ?? 0), 2) }}</dd></div>
            </dl>
            <a class="inline-flex items-center gap-1 text-sm font-medium text-brand hover:underline" href="{{ route('quotations.show', $purchaseOrder->revision) }}">Open exact quotation revision <span aria-hidden="true">→</span></a>
        </article>

        <article class="elite-panel-shadow flex flex-col justify-between gap-4 rounded-xl border border-slate-200 bg-white p-4">
            <div><h2 class="font-semibold text-slate-900">Customer PO value</h2><p class="mt-1 text-sm text-slate-500">Entered PO value: {{ $purchaseOrder->po_value !== null ? number_format((float) $purchaseOrder->po_value, 2) : '—' }} · GST {{ number_format((float) ($purchaseOrder->gst_percentage ?? 0), 0) }}% · GST {{ $purchaseOrder->gst_included ? 'included' : 'added' }}</p></div>
            <dl class="grid grid-cols-3 gap-3 border-t border-slate-200 pt-3 text-sm">
                <div><dt class="text-xs text-slate-500">Subtotal</dt><dd class="mt-1 font-semibold tabular-nums">{{ $purchaseOrder->po_subtotal !== null ? number_format((float) $purchaseOrder->po_subtotal, 2) : '—' }}</dd></div>
                <div><dt class="text-xs text-slate-500">GST</dt><dd class="mt-1 font-semibold tabular-nums">{{ $purchaseOrder->po_gst_amount !== null ? number_format((float) $purchaseOrder->po_gst_amount, 2) : '—' }}</dd></div>
                <div><dt class="text-xs text-slate-500">Total value</dt><dd class="mt-1 font-semibold tabular-nums">{{ $purchaseOrder->po_total_value !== null ? number_format((float) $purchaseOrder->po_total_value, 2) : '—' }}</dd></div>
            </dl>
        </article>

        <article class="elite-panel-shadow flex flex-col justify-between gap-4 rounded-xl border border-slate-200 bg-white p-4">
            <div><h2 class="font-semibold text-slate-900">Customer-issued PO document</h2><p class="mt-1 text-sm text-slate-500">Original attachment uploaded on receipt</p></div>
            @if ($purchaseOrder->customer_attachment_path && $canViewAttachment)
                <div class="flex min-w-0 items-center gap-3 rounded-lg border border-slate-200 bg-slate-50 p-3">
                    <span class="material-symbols-outlined grid h-9 w-9 shrink-0 place-items-center rounded bg-rose-50 text-brand" aria-hidden="true">description</span>
                    <div class="min-w-0"><p class="truncate text-sm font-medium">{{ $purchaseOrder->customer_attachment_name ?? 'Customer PO document' }}</p><p class="text-xs text-slate-500">{{ strtoupper(pathinfo($purchaseOrder->customer_attachment_name ?? '', PATHINFO_EXTENSION)) }} · {{ number_format(($purchaseOrder->customer_attachment_size ?? 0) / 1024, 1) }} KB</p></div>
                </div>
                <a href="{{ route('purchase-orders.attachment', $purchaseOrder) }}" class="inline-flex items-center gap-1 text-sm font-medium text-brand hover:underline"><span class="material-symbols-outlined text-[16px]" aria-hidden="true">download</span>Download original attachment</a>
            @elseif ($purchaseOrder->customer_attachment_path)
                <p class="rounded-lg bg-slate-50 px-3 py-4 text-sm text-slate-500">Customer PO document attached. Your current permission does not allow opening it.</p>
            @else
                <p class="rounded-lg bg-slate-50 px-3 py-4 text-sm text-slate-500">No customer-issued document is attached.</p>
            @endif
        </article>
    </section>

    @if ($status === 'submitted' && (auth()->user()->hasPermission('return_po_for_correction') || auth()->user()->hasPermission('reject_po')))
        <section aria-label="PO review decisions" class="grid items-start gap-4 lg:grid-cols-2">
            @foreach (['return' => ['return_po_for_correction', 'Return for correction'], 'reject' => ['reject_po', 'Reject']] as $action => [$permission, $label])
                @if (auth()->user()->hasPermission($permission))
                    <form method="POST" action="{{ route('purchase-orders.transition', [$purchaseOrder, $action]) }}" class="elite-panel-shadow flex flex-col gap-2 rounded-xl border border-slate-200 bg-white p-4">@csrf<h2 class="font-semibold text-slate-900">{{ $label }}</h2><label class="text-xs font-medium text-slate-600" for="po-{{ $action }}-note">Reason</label><input id="po-{{ $action }}-note" name="note" required maxlength="2000" placeholder="Enter reason" class="h-9 min-w-0 rounded-md border-slate-300 bg-white text-sm"><button class="ui-button h-9 self-start rounded-md border border-slate-300 bg-white px-3 text-sm">{{ $label }}</button></form>
                @endif
            @endforeach
        </section>
    @endif

    <section aria-label="PO amendment management" class="space-y-4">
        @if (auth()->user()->hasPermission('purchase_orders.amend'))
            <section class="elite-panel-shadow rounded-xl border border-slate-200 bg-white p-4" aria-labelledby="po-amend-heading">
                <h2 id="po-amend-heading" class="font-semibold text-slate-900">Record an amendment</h2>
                <form method="POST" action="{{ route('purchase-orders.amend', $purchaseOrder) }}" class="mt-3 grid gap-3 sm:grid-cols-2">@csrf
                    <label class="block text-sm font-medium">PO number<input name="po_number" required maxlength="100" value="{{ old('po_number', $purchaseOrder->po_number) }}" class="mt-1 h-9 w-full rounded-md border-slate-300 text-sm"></label>
                    <label class="block text-sm font-medium">Received date<input type="text" name="received_date" required value="{{ old('received_date', $purchaseOrder->received_date->format('d/m/Y')) }}" placeholder="DD/MM/YYYY" inputmode="numeric" autocomplete="off" maxlength="10" pattern="(0[1-9]|[12][0-9]|3[01])/(0[1-9]|1[0-2])/[0-9]{4}" class="mt-1 h-9 w-full rounded-md border-slate-300 text-sm tabular-nums"></label>
                    <label class="block text-sm font-medium sm:col-span-2">Reason<input name="reason" required maxlength="500" value="{{ old('reason') }}" placeholder="Describe the PO amendment reason" class="mt-1 h-9 w-full rounded-md border-slate-300 text-sm"></label>
                    <button class="ui-button h-9 justify-self-start rounded-md bg-brand px-3 text-sm font-semibold text-white sm:col-span-2">Record amendment</button>
                </form>
            </section>
        @endif

            <section class="elite-panel-shadow rounded-xl border border-slate-200 bg-white p-4" aria-labelledby="po-amendments-heading">
                <h2 id="po-amendments-heading" class="font-semibold text-slate-900">Amendment history</h2>
                <ol class="mt-3 divide-y divide-slate-200 text-sm">
                    @forelse ($purchaseOrder->amendments as $amendment)
                        <li class="py-3 first:pt-0"><p><strong>Amendment {{ $amendment->amendment_number }}</strong> · {{ $amendment->created_at->format('d M Y, g:i A') }} · {{ $amendment->actor->name }}</p><p class="mt-1 text-slate-600">{{ $amendment->before_snapshot['po_number'] }} → {{ $amendment->after_snapshot['po_number'] }} · {{ $amendment->reason }}</p></li>
                    @empty
                        <li class="pt-2 text-slate-500">No amendments recorded.</li>
                    @endforelse
                </ol>
            </section>
    </section>

    @if ($canEditDetails)
        <dialog x-ref="editPoDialog" x-on:click.self="$el.close()" x-on:close="$refs.editPoTrigger?.focus()" @if ($errors->has('po_number') || $errors->has('received_date') || $errors->has('customer_attachment')) x-init="$el.showModal()" @endif aria-labelledby="edit-po-heading" class="m-auto max-h-[90vh] w-[calc(100%-2rem)] max-w-3xl flex-col overflow-hidden open:flex rounded-xl border border-slate-200 bg-white p-0 text-slate-900 shadow-2xl backdrop:bg-slate-950/50">
            <header class="sticky top-0 z-10 flex shrink-0 items-start justify-between gap-4 border-b border-slate-200 bg-white px-5 py-4 sm:px-6">
                <div><h2 id="edit-po-heading" class="text-lg font-semibold">Edit Purchase Order</h2><p class="mt-1 text-sm text-slate-500">{{ $snapshot['quotation_number'] ?? 'Purchase order' }} · Update PO details or replace the attachment.</p></div>
                <button x-on:click="$refs.editPoDialog.close()" type="button" class="ui-button grid h-9 w-9 shrink-0 place-items-center rounded-md border border-slate-300 bg-white text-slate-600 hover:bg-slate-50" aria-label="Close edit purchase order"><span class="material-symbols-outlined text-[18px]" aria-hidden="true">close</span></button>
            </header>
            <div class="min-h-0 overflow-y-auto p-4 sm:p-5">
                <form method="POST" enctype="multipart/form-data" action="{{ route('purchase-orders.details.update', $purchaseOrder) }}" class="space-y-6 rounded-lg border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                    @csrf @method('PUT')
                    <div class="grid gap-5 sm:grid-cols-2">
                        <label class="block text-sm font-medium sm:col-span-2">Purchase Order Number <span class="text-rose-700">*</span><input name="po_number" required maxlength="100" value="{{ old('po_number', $purchaseOrder->po_number) }}" class="mt-1 block h-10 w-full rounded border-slate-300" placeholder="Enter customer PO number"></label>
                        <label class="block text-sm font-medium sm:col-span-2">Purchase Order Date <span class="text-rose-700">*</span><input type="text" name="received_date" required value="{{ old('received_date', $purchaseOrder->received_date->format('d/m/Y')) }}" placeholder="DD/MM/YYYY" inputmode="numeric" autocomplete="off" maxlength="10" pattern="(0[1-9]|[12][0-9]|3[01])/(0[1-9]|1[0-2])/[0-9]{4}" aria-describedby="edit-po-date-help" class="mt-1 block h-10 w-full rounded border-slate-300 tabular-nums"><span id="edit-po-date-help" class="mt-1 block text-xs font-normal text-slate-500">Enter date as DD/MM/YYYY.</span></label>
                        <div class="text-sm font-medium sm:col-span-2"><span>Replace Purchase Order Document <span class="font-normal text-slate-500">(optional)</span></span><div x-data="{ fileName: '' }" x-on:dragover.prevent x-on:drop.prevent="const file = $event.dataTransfer.files?.[0]; if (file) { $refs.fileInput.files = $event.dataTransfer.files; fileName = file.name; }" class="mt-2 rounded-md border border-dashed border-slate-300 bg-slate-50 p-5 text-center"><p class="text-sm font-normal text-slate-700">Choose a replacement document or <label for="edit-po-attachment" class="cursor-pointer font-semibold text-brand underline">browse files</label></p><p class="mt-1 text-xs font-normal text-slate-500">PDF, JPG, JPEG, or PNG up to 10 MB. The current document stays unless replaced.</p><input id="edit-po-attachment" x-ref="fileInput" x-on:change="fileName = $event.target.files?.[0]?.name || ''" type="file" name="customer_attachment" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" class="sr-only"><p x-show="fileName" x-text="fileName" class="mt-3 break-all text-xs font-medium text-slate-700"></p></div></div>
                    </div>
                    <div class="flex flex-col-reverse gap-2 border-t border-slate-200 pt-4 sm:flex-row sm:items-center sm:justify-between"><p class="text-xs text-slate-500"><span class="text-rose-700">*</span> Required fields</p><div class="flex justify-end gap-2"><button x-on:click.prevent="$refs.editPoDialog.close()" type="button" class="ui-button inline-flex h-10 items-center rounded border border-slate-300 px-4 text-sm">Cancel</button><button class="ui-button h-10 rounded bg-brand px-5 text-sm font-semibold text-white">Save PO details</button></div></div>
                </form>
            </div>
        </dialog>
    @endif
</div>
</x-layouts.app>
