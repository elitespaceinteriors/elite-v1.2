<x-layouts.app>
<div class="space-y-5">
    @if (session('status'))<div class="rounded-md border border-emerald-300 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">{{ session('status') }}</div>@endif

    <livewire:ra-bill-workspace :ra-bill="$raBill" />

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
