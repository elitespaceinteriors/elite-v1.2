<x-layouts.app>
<div class="space-y-5">
    <header class="flex flex-wrap items-end justify-between gap-4">
        <div><p class="text-xs uppercase tracking-wide text-slate-500">Quotations</p><h1 class="mt-1 text-xl font-semibold text-slate-900">All Quotations</h1><p class="mt-1 text-sm text-slate-600">View quotation drafts and their current review status within your access scope.</p></div>
        @if (auth()->user()->hasPermission('quotations.create'))<a href="{{ route('quotations.create') }}" class="ui-button inline-flex h-9 items-center rounded bg-brand px-3 text-sm font-semibold text-white hover:bg-brand-dark">Prepare quotation</a>@endif
    </header>
    <div class="rounded-md border border-slate-200 bg-white">
        <form method="GET" class="flex flex-wrap gap-2 border-b border-slate-200 p-4">
            <input type="hidden" name="per_page" value="{{ request('per_page', 10) }}">
            <label class="sr-only" for="quotation-search">Search quotations</label><input id="quotation-search" name="q" value="{{ request('q') }}" placeholder="Search number, client, or subject" class="h-9 w-80 rounded border-slate-300 text-sm">
            <label class="sr-only" for="quotation-status">Quotation status</label><select id="quotation-status" name="status" class="h-9 rounded border-slate-300 text-sm">
                <option value="">All statuses</option>
                @foreach (['draft' => 'Draft', 'submitted' => 'Submitted', 'approved' => 'Approved', 'returned' => 'Returned', 'waiting_for_approval' => 'Waiting for Approval', 'po_received' => 'PO Received'] as $value => $label)<option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>@endforeach
            </select>
            <button class="ui-button h-9 rounded border border-slate-300 px-3 text-sm hover:bg-slate-50">Search</button>
        </form>
        <div class="overflow-x-auto fit-workspace-scroll">
            <table class="fit-workspace-table w-full text-left text-sm"><thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-600"><tr><th class="px-4 py-3">Quotation</th><th class="px-4 py-3">Client</th><th class="px-4 py-3">Subject / project</th><th class="px-4 py-3">Date</th><th class="px-4 py-3 text-right">Grand total</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Prepared by</th><th class="px-4 py-3">Actions</th></tr></thead><tbody class="divide-y divide-slate-200">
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
                        $href = $draft ? route('quotations.draft', $draft) : ($revision ? route('quotations.show', $revision) : '#');
                    @endphp
                    <tr class="cursor-pointer hover:bg-slate-50 focus-within:bg-slate-50" role="link" tabindex="0" onclick="if(!event.target.closest('a,button,details,summary'))window.location.href='{{ $href }}'" onkeydown="if((event.key==='Enter'||event.key===' ') && event.target===this){event.preventDefault();window.location.href='{{ $href }}'}">
                        <td class="px-4 py-3 font-medium text-slate-900">{{ $number }}</td>
                        <td class="px-4 py-3">{{ $clientName }}</td>
                        <td class="px-4 py-3">{{ $subject }}</td>
                        <td class="px-4 py-3">{{ $date?->format('d M Y') }}</td>
                        <td class="px-4 py-3 text-right tabular-nums">{{ $revision && ! $draft ? number_format((float) $revision->grand_total, 2) : '—' }}</td>
                        <td class="px-4 py-3"><span class="inline-flex rounded-full px-2 py-1 text-xs {{ in_array($status, ['approved','po_received'], true) ? 'bg-emerald-50 text-emerald-800' : (in_array($status, ['returned'], true) ? 'bg-amber-50 text-amber-800' : 'bg-slate-100 text-slate-700') }}">{{ $statusLabel }}</span></td>
                        <td class="px-4 py-3">{{ $draft?->creator?->name ?? $revision?->preparer?->name ?? $family->creator?->name ?? '—' }}</td>
                        <td class="px-4 py-3" onclick="event.stopPropagation()">
                            @if ($draft)<a class="material-symbols-outlined rounded p-2 text-brand hover:bg-slate-100" aria-label="{{ $status === 'returned' ? 'Correct returned quotation' : 'Edit draft' }}" title="{{ $status === 'returned' ? 'Correct returned quotation' : 'Edit draft' }}" href="{{ $href }}">edit_document</a>
                            @elseif ($revision && in_array($status, ['approved','po_received'], true) && auth()->user()->hasPermission('quotations.download'))<details class="relative"><summary class="material-symbols-outlined cursor-pointer list-none rounded p-2 hover:bg-slate-100" aria-label="Download quotation" title="Download quotation">download</summary><div class="absolute right-0 top-full z-20 mt-1 w-40 rounded border bg-white py-1 shadow-lg"><a class="block px-3 py-2 hover:bg-slate-50" href="{{ route('quotations.download', [$revision, 'pdf']) }}">PDF</a><a class="block px-3 py-2 hover:bg-slate-50" href="{{ route('quotations.download', [$revision, 'doc']) }}">Document</a><a class="block px-3 py-2 hover:bg-slate-50" href="{{ route('quotations.download', [$revision, 'xlsx']) }}">Excel</a></div></details>@endif
                        </td>
                    </tr>
                @empty<tr><td colspan="8" class="px-4 py-10 text-center text-slate-500">No quotations found.</td></tr>@endforelse
            </tbody></table>
        </div>
        <div class="border-t border-slate-200 p-4">{{ $records->links() }}</div>
    </div>
</div>
</x-layouts.app>
