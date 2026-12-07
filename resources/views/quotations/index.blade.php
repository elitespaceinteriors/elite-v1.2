<x-layouts.app>
<div class="space-y-5">
    <header class="flex flex-wrap items-end justify-between gap-4">
        <div><p class="text-xs uppercase tracking-wide text-slate-500">Quotations</p><h1 class="mt-1 text-xl font-semibold text-slate-900">{{ $mode === 'drafts' ? 'Working drafts' : 'Saved quotations' }}</h1><p class="mt-1 text-sm text-slate-600">{{ $mode === 'drafts' ? 'Resume your saved work; each draft has a visible last-save time.' : 'Committed immutable quotation revisions and their commercial status.' }}</p></div>
        @if ($mode === 'saved' && auth()->user()->hasPermission('quotations.create'))<a href="{{ route('quotations.create') }}" class="inline-flex h-9 items-center rounded bg-brand px-3 text-sm font-semibold text-white hover:bg-brand-dark">Prepare quotation</a>@endif
    </header>
    <div class="rounded-md border border-slate-200 bg-white">
        <form method="GET" class="flex flex-wrap gap-2 border-b border-slate-200 p-4">
            <label class="sr-only" for="quotation-search">Search quotations</label><input id="quotation-search" name="q" value="{{ request('q') }}" placeholder="Search number, client, or subject" class="h-9 w-80 rounded border-slate-300 text-sm">
            @if ($mode === 'saved')<label class="sr-only" for="commercial-status">Commercial status</label><select id="commercial-status" name="status" class="h-9 rounded border-slate-300 text-sm"><option value="">All statuses</option>@foreach (['Prepared','Submitted','Negotiating','PO Received','Other'] as $status)<option value="{{ $status }}" @selected(request('status') === $status)>{{ $status }}</option>@endforeach</select>@endif
            <button class="h-9 rounded border border-slate-300 px-3 text-sm hover:bg-slate-50">Search</button>
        </form>
        <div class="overflow-x-auto">
            @if ($mode === 'drafts')
                <table class="w-full min-w-[800px] text-left text-sm"><thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-600"><tr><th class="px-4 py-3">Client</th><th class="px-4 py-3">Subject / project</th><th class="px-4 py-3">Owner</th><th class="px-4 py-3">Last saved</th><th class="px-4 py-3 text-right">Action</th></tr></thead><tbody class="divide-y divide-slate-200">
                    @forelse ($records as $draft)<tr class="cursor-pointer hover:bg-slate-50 focus-within:bg-slate-50" role="link" tabindex="0" onclick="window.location.href='{{ route('quotations.draft', $draft) }}'" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();window.location.href='{{ route('quotations.draft', $draft) }}'}"><td class="px-4 py-3">{{ $draft->client?->company_name ?? 'Client not selected' }}</td><td class="px-4 py-3">{{ $draft->payload['subject'] ?? $draft->payload['project_name'] ?? 'Untitled draft' }}</td><td class="px-4 py-3">{{ $draft->creator?->name }}</td><td class="px-4 py-3">{{ $draft->last_saved_at?->format('d M Y, g:i A') ?? $draft->updated_at->format('d M Y, g:i A') }}</td><td class="px-4 py-3 text-right"><a class="relative z-10 font-medium text-brand hover:underline" href="{{ route('quotations.draft', $draft) }}">Resume draft</a></td></tr>@empty<tr><td colspan="5" class="px-4 py-10 text-center text-slate-500">No working drafts found.</td></tr>@endforelse
                </tbody></table>
            @else
                <table class="w-full min-w-[1100px] text-left text-sm"><thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-600"><tr><th class="px-4 py-3">Quotation / revision</th><th class="px-4 py-3">Client</th><th class="px-4 py-3">Subject</th><th class="px-4 py-3">Date</th><th class="px-4 py-3 text-right">Grand total</th><th class="px-4 py-3">Review</th><th class="px-4 py-3">Commercial status</th><th class="px-4 py-3">Prepared by</th><th class="px-4 py-3">Actions</th></tr></thead><tbody class="divide-y divide-slate-200">
                    @forelse ($records as $revision)<tr><td class="px-4 py-3 font-medium text-slate-900">{{ $revision->family->quotation_number }}-R{{ $revision->revision_number }}</td><td class="px-4 py-3">{{ $revision->client_snapshot['company_name'] ?? 'Client record removed' }}</td><td class="px-4 py-3">{{ $revision->subject ?: $revision->project_name }}</td><td class="px-4 py-3">{{ $revision->quotation_date?->format('d M Y') }}</td><td class="px-4 py-3 text-right tabular-nums">{{ number_format((float) $revision->grand_total, 2) }}</td><td class="px-4 py-3">{{ ucfirst($revision->review_status) }}</td><td class="px-4 py-3">{{ $revision->commercial_status }}</td><td class="px-4 py-3">{{ $revision->preparer?->name }}</td><td class="px-4 py-3"><a class="font-medium text-brand hover:underline" href="{{ route('quotations.show', $revision) }}">Open</a></td></tr>@empty<tr><td colspan="9" class="px-4 py-10 text-center text-slate-500">No saved quotations found.</td></tr>@endforelse
                </tbody></table>
            @endif
        </div>
        <div class="border-t border-slate-200 p-4">{{ $records->links() }}</div>
    </div>
</div>
</x-layouts.app>
