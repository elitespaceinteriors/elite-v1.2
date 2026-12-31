<x-layouts.app>
<div class="space-y-5">
    <header class="flex flex-wrap items-end justify-between gap-4">
        <div><p class="text-xs uppercase tracking-wide text-slate-500">Quotations</p><h1 class="mt-1 text-xl font-semibold text-slate-900">All Quotations</h1><p class="mt-1 text-sm text-slate-600">View quotations across every status within your access scope.</p></div>
        @if (auth()->user()->hasPermission('quotations.create'))<a href="{{ route('quotations.create') }}" class="ui-button inline-flex h-9 items-center rounded bg-brand px-3 text-sm font-semibold text-white hover:bg-brand-dark">Prepare quotation</a>@endif
    </header>
    <section class="elite-panel-shadow overflow-hidden rounded-xl border border-slate-200 bg-white" aria-label="Quotation list">
        @php
            $canDeleteDrafts = auth()->user()->hasPermission('quotations.drafts.delete');
        @endphp
        <form method="GET" class="flex flex-wrap gap-2 border-b border-slate-200 p-4">
            <input type="hidden" name="per_page" value="{{ request('per_page', 10) }}">
            <label class="sr-only" for="quotation-search">Search quotations</label><input id="quotation-search" name="q" value="{{ request('q') }}" placeholder="Search number, client, or subject" class="h-9 w-full rounded border-slate-300 text-sm sm:w-80">
            <label class="sr-only" for="quotation-status">Quotation status</label><select id="quotation-status" name="status" class="h-9 rounded border-slate-300 text-sm">
                <option value="">All statuses</option>
                @foreach (['draft' => 'Draft', 'submitted' => 'Submitted', 'approved' => 'Approved', 'returned' => 'Returned', 'waiting_for_approval' => 'Waiting for Approval', 'po_received' => 'PO Received'] as $value => $label)<option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>@endforeach
            </select>
            <button class="ui-button h-9 rounded border border-slate-300 px-3 text-sm hover:bg-slate-50">Search</button>
            @if (filled(request('q')) || filled(request('status')))<a href="{{ route('quotations.saved', ['per_page' => request('per_page', 10)]) }}" class="ui-button inline-flex h-9 items-center rounded px-2 text-sm text-slate-600 hover:underline">Clear</a>@endif
            <span class="toolbar-count">{{ number_format($records->total()) }} {{ \Illuminate\Support\Str::plural('quotation', $records->total()) }}</span>
        </form>
        @if($canDeleteDrafts)
            <form id="quotation-draft-delete-form" method="POST" action="{{ route('quotations.drafts.delete-selected') }}" onsubmit="return confirm('Delete the selected draft quotations?')">@csrf</form>
            <div class="flex flex-wrap items-center gap-3 border-b border-slate-200 px-4 py-3">
                <button type="submit" form="quotation-draft-delete-form" data-delete-selected-drafts disabled class="ui-button h-9 rounded border border-rose-200 px-3 text-sm font-medium text-rose-800 disabled:cursor-not-allowed disabled:opacity-40">Delete selected drafts</button>
                <span data-selected-draft-count class="text-xs text-slate-500">0 selected</span>
                <label class="ml-auto inline-flex items-center gap-2 text-sm text-slate-600"><input type="checkbox" data-select-all-drafts class="rounded border-slate-300">Select all drafts on this page</label>
            </div>
        @endif
        <div class="overflow-x-auto fit-workspace-scroll">
            <table class="ui-table fit-workspace-table has-pinned-actions w-full text-left text-sm" data-default-column-widths="{{ $canDeleteDrafts ? '4,17,29,12,14,14,10' : '18,31,12,15,14,10' }}"><thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-600"><tr>@if($canDeleteDrafts)<th scope="col" data-min-width="40" class="px-3 py-3"><span class="sr-only">Select draft</span></th>@endif<th scope="col" data-min-width="136">Quotation</th><th scope="col" data-min-width="106">Client / subject</th><th scope="col" data-min-width="102">Date</th><th scope="col" data-min-width="106" class="text-right">Grand total</th><th scope="col" data-min-width="126">Status</th><th scope="col" data-min-width="100" class="text-right">Actions</th></tr></thead><tbody class="divide-y divide-slate-200">
                @forelse ($records as $family)
                    @php
                        $draft = $family->openDraft;
                        $revision = $family->latestRevision;
                        $sourceRevision = $draft?->sourceRevision;
                        $status = $draft ? ($sourceRevision?->review_status === 'returned' ? 'returned' : 'draft') : ($revision?->review_status ?? 'draft');
                        $ownerId = $draft?->created_by ?? $revision?->prepared_by ?? $family->created_by;
                        $showWaiting = $status === 'submitted' && (auth()->user()->hasPermission('quotations.review') || auth()->user()->hasPermission('quotations.approve')) && (int) $ownerId !== (int) auth()->id();
                        $statusLabel = $showWaiting ? 'Waiting for Approval' : match ($status) {
                            'po_received' => 'PO Received',
                            'waiting_for_approval' => 'Waiting for Approval',
                            default => \Illuminate\Support\Str::headline($status),
                        };
                        $number = $family->quotation_number.($draft && $sourceRevision ? '-R'.($sourceRevision->revision_number + 1) : ($revision ? '-R'.$revision->revision_number : ''));
                        $clientName = $draft?->client?->company_name ?? data_get($revision?->client_snapshot, 'company_name') ?? $family->client?->company_name ?? 'Client not selected';
                        $subject = $draft?->payload['subject'] ?? $draft?->payload['project_name'] ?? $revision?->subject ?? $revision?->project_name ?? 'Untitled quotation';
                        $date = $draft?->last_saved_at ?? $revision?->quotation_date ?? $family->updated_at;
                        $mayDeleteDraft = $draft && $status === 'draft' && $canDeleteDrafts && (
                            (auth()->user()->hasPermission('quotations.edit_own') && ((int) $draft->created_by === (int) auth()->id() || (int) $family->created_by === (int) auth()->id()))
                            || auth()->user()->hasPermission('quotations.edit_all')
                            || $family->members->contains(fn ($member) => (int) $member->user_id === (int) auth()->id() && $member->access_level === 'edit')
                        );
                        $canCorrectReturned = $revision && $status === 'returned' && app(\App\Services\QuotationAccessService::class)->mayEditRevision(auth()->user(), $revision);
                        $href = $draft ? route('quotations.draft', $draft) : ($canCorrectReturned ? route('quotations.correct', $revision) : ($revision ? route('quotations.show', $revision) : '#'));
                    @endphp
                    <tr class="relative">
                        @if($canDeleteDrafts)<td class="px-3 py-3">@if($mayDeleteDraft)<input form="quotation-draft-delete-form" type="checkbox" name="draft_ids[]" value="{{ $draft->id }}" data-draft-select aria-label="Select draft {{ $number }}" class="relative z-10 rounded border-slate-300">@endif</td>@endif
                        <td class="px-4 py-3">{{-- The link covers the whole row; the checkbox and actions sit above it. --}}<a class="font-semibold text-brand after:absolute after:inset-0 hover:underline" href="{{ $href }}">{{ $number }}</a><span class="muted mt-0.5 block truncate" title="Prepared by">{{ $draft?->creator?->name ?? $revision?->preparer?->name ?? $family->creator?->name ?? '—' }}</span></td>
                        <td class="px-4 py-3">{{ $clientName }}@if(filled($subject))<span class="muted mt-0.5 block">{{ $subject }}</span>@endif</td>
                        <td class="whitespace-nowrap px-4 py-3 tabular-nums">{{ $date?->format('d M Y') }}</td>
                        <td class="px-4 py-3 text-right tabular-nums">{{ $revision && ! $draft ? number_format((float) $revision->grand_total, 2) : '—' }}</td>
                        <td class="px-4 py-3"><x-ui-status :status="$showWaiting ? 'waiting_for_approval' : $status" :label="$statusLabel" class="!whitespace-normal" /></td>
                        <td class="px-4 py-3"><div class="row-actions relative z-10 w-fit ml-auto">
                            @if ($draft)
                                <a class="material-symbols-outlined rounded p-2 text-brand hover:bg-slate-100" aria-label="{{ $status === 'returned' ? 'Correct returned quotation' : 'Edit draft' }}" title="{{ $status === 'returned' ? 'Correct returned quotation' : 'Edit draft' }}" href="{{ $href }}">edit_document</a>
                                @if($mayDeleteDraft)
                                    <form method="POST" action="{{ route('quotations.drafts.delete-selected') }}" class="inline" onsubmit="return confirm('Delete this draft quotation?')">@csrf<input type="hidden" name="draft_ids[]" value="{{ $draft->id }}"><button type="submit" class="ui-button material-symbols-outlined rounded p-2 text-rose-700 hover:bg-rose-50" aria-label="Delete draft quotation" title="Delete draft quotation">delete</button></form>
                                @endif
                            @endif
                            @if (! $draft && $canCorrectReturned)
                                <a class="material-symbols-outlined rounded p-2 text-brand hover:bg-slate-100" aria-label="Correct returned quotation" title="Correct returned quotation" href="{{ $href }}">edit_document</a>
                            @endif
                            @if (! $draft && $revision && in_array($status, ['approved','po_received'], true) && auth()->user()->hasPermission('quotations.download'))
                                <div x-data="{ open: false, top: 0, left: 0, show() { const box = this.$refs.trigger.getBoundingClientRect(); this.top = Math.min(box.bottom + 4, window.innerHeight - 130); this.left = box.right - 160; this.open = true; } }" @keydown.escape.window="open = false" @scroll.window="open = false"><button type="button" x-ref="trigger" @click="open ? open = false : show()" :aria-expanded="open.toString()" class="ui-button material-symbols-outlined rounded p-2 hover:bg-slate-100" aria-label="Download {{ $number }}" title="Download quotation">download</button><template x-teleport="body"><div x-show="open" x-cloak @click.outside="if (! $refs.trigger.contains($event.target)) open = false" :style="`top:${top}px;left:${left}px`" class="fixed z-50 w-40 rounded-md border border-slate-200 bg-white py-1 text-sm shadow-lg"><a class="block px-3 py-2 hover:bg-slate-50" href="{{ route('quotations.download', [$revision, 'pdf']) }}">PDF</a><a class="block px-3 py-2 hover:bg-slate-50" href="{{ route('quotations.download', [$revision, 'doc']) }}">Document</a><a class="block px-3 py-2 hover:bg-slate-50" href="{{ route('quotations.download', [$revision, 'xlsx']) }}">Excel</a></div></template></div>
                            @endif
                        </div></td>
                    </tr>
                @empty<tr><td colspan="{{ $canDeleteDrafts ? 7 : 6 }}" class="empty-state">No quotations found.</td></tr>@endforelse
            </tbody></table>
        </div>
        <div class="table-pager">{{ $records->links() }}</div>
    </section>
</div>
@if($canDeleteDrafts)<script>
document.addEventListener('change', function (event) {
    if (event.target.matches('[data-select-all-drafts]')) {
        document.querySelectorAll('[data-draft-select]').forEach(function (checkbox) { checkbox.checked = event.target.checked; });
    }
    if (event.target.matches('[data-select-all-drafts], [data-draft-select]')) {
        var boxes = Array.from(document.querySelectorAll('[data-draft-select]'));
        var selected = boxes.filter(function (checkbox) { return checkbox.checked; }).length;
        var button = document.querySelector('[data-delete-selected-drafts]');
        var count = document.querySelector('[data-selected-draft-count]');
        if (button) button.disabled = selected === 0;
        if (count) count.textContent = selected + ' selected';
        var selectAll = document.querySelector('[data-select-all-drafts]');
        if (selectAll && event.target !== selectAll) selectAll.checked = boxes.length > 0 && selected === boxes.length;
    }
});
</script>@endif
</x-layouts.app>
