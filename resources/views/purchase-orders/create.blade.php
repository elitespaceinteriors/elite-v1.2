<x-layouts.app>
<div class="mx-auto max-w-3xl space-y-5">
    <header>
        <p class="text-xs uppercase tracking-wide text-slate-500">Purchase orders / New record</p>
        <h1 class="mt-1 text-xl font-semibold">Record Purchase Order</h1>
        <p class="mt-1 text-sm text-slate-600">{{ $revision->family->quotation_number }}-R{{ $revision->revision_number }} · {{ $revision->client_snapshot['company_name'] ?? 'Client' }} · Approved {{ $revision->reviewed_at?->format('d M Y') ?? '' }}</p>
    </header>
    @include('purchase-orders._form', ['revision' => $revision])
</div>
</x-layouts.app>