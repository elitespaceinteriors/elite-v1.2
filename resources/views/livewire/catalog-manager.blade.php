<div>
    @if($itemId)
        @php($item = $items)
        <div class="page-header"><div><div class="eyebrow">MBOQ / Item details</div><h1 class="page-title">{{ $item->item_code }} · {{ $item->title }}</h1><p class="page-description">Master item values are separate from quotation snapshots. Historical rates are references, not approved selling rates.</p></div><div class="page-actions"><a class="ui-button button button-quiet" href="{{ route('mboq.items') }}">Back to catalog</a>@can('mboq.items.update')<button type="button" class="ui-button button button-secondary" wire:click="startEdit({{ $item->id }})">Edit item</button>@endcan</div></div>
        @if($notice)<div class="notice notice-success" role="status">{{ $notice }}</div>@endif
        @if($editing)@include('livewire.partials.mboq-item-form')@endif
        <div class="grid-2" style="margin-top:14px">
            <section class="panel"><div class="panel-heading"><h2>Item specification</h2>@if($canViewRates)<x-ui-badge tone="{{ $item->approval_status === 'approved' ? 'success' : 'warning' }}">{{ ucfirst($item->approval_status) }}</x-ui-badge>@endif</div><div class="panel-content"><dl class="detail-grid"><dt>Item code</dt><dd class="mono">{{ $item->item_code }}</dd><dt>Category</dt><dd>{{ $item->category?->name ?? 'Uncategorized' }}@if($item->category?->code)<span class="muted"> · {{ $item->category->code }}</span>@endif</dd><dt>Billing unit</dt><dd>{{ $item->unit?->code ?? 'Not set' }}</dd><dt>Description</dt><dd>{{ $item->description ?: 'No detailed description.' }}</dd><dt>Internal notes</dt><dd>{{ $item->internal_notes ?: 'None' }}</dd>@if($canViewRates)<dt>Source</dt><dd>{{ $item->source?->name ?? 'No source attached' }}</dd><dt>Manual lock</dt><dd>{{ $item->rate_locked ? 'Locked' : 'Unlocked' }}</dd>@endif</dl></div></section>
            @if($canViewRates)
            <section class="panel"><div class="panel-heading"><h2>Rate</h2>@if($item->rate_locked)<x-ui-badge tone="warning">Manually locked</x-ui-badge>@endif</div><div class="panel-content">
                @php($latestApprovedRate = $item->latestApprovedRate)
                @php($approvedRate = $latestApprovedRate?->new_rate ?? $item->reviewed_rate)
                <div class="approved-rate-summary"><div><div class="metric-label">Latest approved rate</div><div class="approved-rate-value">{{ $approvedRate !== null ? number_format((float) $approvedRate, 2) : '—' }}</div></div><div class="help-text">@if($latestApprovedRate)Rate history · {{ ($latestApprovedRate->reviewed_at ?? $latestApprovedRate->created_at)?->timezone(config('app.timezone'))->format('d M Y, H:i') }}@else{{ $approvedRate !== null ? 'Current approved selling rate' : 'No approved rate yet' }}@endif</div></div>
                <div class="rate-chart-heading"><h3>Approved rate trend</h3><span class="help-text">From approved rate history</span></div>
                @if($rateChart && count($rateChart['points']))
                    <div class="rate-chart-wrap"><svg class="rate-chart" viewBox="0 0 760 204" role="img" aria-label="Approved rate history chart">
                        @foreach($rateChart['ticks'] as $tick)<line x1="62" y1="{{ $tick['y'] }}" x2="744" y2="{{ $tick['y'] }}" class="rate-chart-grid"/><text x="54" y="{{ $tick['y'] + 4 }}" text-anchor="end" class="rate-chart-axis">{{ $tick['value'] }}</text>@endforeach
                        <polyline points="{{ $rateChart['polyline'] }}" class="rate-chart-line"/>
                        @foreach($rateChart['points'] as $point)<circle cx="{{ $point['x'] }}" cy="{{ $point['y'] }}" r="4" class="rate-chart-point"><title>{{ $point['title'] }}</title></circle>@endforeach
                    </svg><div class="rate-chart-dates">@if(($rateChart['firstDate'] ?? null) === ($rateChart['lastDate'] ?? null))<span class="rate-chart-date-single">{{ $rateChart['firstDate'] ?? '' }}</span>@else<span>{{ $rateChart['firstDate'] ?? '' }}</span><span>{{ $rateChart['lastDate'] ?? '' }}</span>@endif</div></div>
                @else
                    <p class="empty-state rate-chart-empty">No approved rate history is available to graph.</p>
                @endif
            </div></section>
            @endif
        </div>
        @if($canViewRates)
        <section class="panel" style="margin-top:14px"><div class="panel-heading"><h2>Rate history</h2>@can('mboq.rates.view')<a class="ui-button button button-quiet button-sm" href="{{ route('mboq.rate-review') }}">Open rate review</a>@endcan</div><div class="table-wrap"><table class="data-table"><thead><tr><th>Type</th><th>Previous</th><th>New rate</th><th>Effective</th><th>Quotation</th><th>Source</th><th>Status</th><th>Updated by</th><th>Updated at</th><th>Reason</th></tr></thead><tbody>@forelse($item->rates as $rate)@php($quotationRevision = $rate->quotationLine?->revision)@php($quotationFamily = $quotationRevision?->family)<tr><td>{{ ucfirst($rate->rate_type) }}</td><td>{{ $rate->previous_rate ?? '—' }}</td><td>{{ $rate->new_rate }}</td><td>{{ $rate->effective_date?->format('d M Y') ?? '—' }}</td><td>@if($quotationRevision && $quotationFamily && filled($quotationFamily->quotation_number))@if(auth()->user()->hasPermission('quotations.view_all') || (auth()->user()->hasPermission('quotations.view_own') && (int) $quotationRevision->prepared_by === (int) auth()->id()))<a href="{{ route('quotations.show', $quotationRevision) }}">{{ $quotationFamily->quotation_number }}-R{{ $quotationRevision->revision_number }}</a>@else{{ $quotationFamily->quotation_number }}-R{{ $quotationRevision->revision_number }}@endif @else—@endif</td><td>{{ $rate->source?->name ?? '—' }}</td><td>{{ ucfirst($rate->review_status) }}</td><td>{{ $rate->reviewer?->name ?? $rate->changer?->name ?? '—' }}</td><td>{{ $rate->created_at?->timezone(config('app.timezone'))->format('d M Y, H:i') ?? '—' }}</td><td>{{ $rate->reason ?: '—' }}</td></tr>@empty<tr><td colspan="10" class="empty-state">No rate history has been recorded.</td></tr>@endforelse</tbody></table></div></section>
        @endif
    @else
        <div class="page-header"><div><div class="eyebrow">Master BOQ</div><h1 class="page-title">MBOQ item catalog</h1><p class="page-description">Search, filter and maintain the master item library.</p></div><div class="page-actions">@can('administration.system.manage')<a class="ui-button button button-quiet" href="{{ route('mboq.configuration') }}">Categories & units</a>@endcan @can('mboq.rates.view')<a class="ui-button button button-quiet" href="{{ route('mboq.rate-review') }}">Rate review</a>@endcan @can('mboq.items.create')<button type="button" class="ui-button button button-primary" wire:click="startCreate">Add item</button>@endcan</div></div>
        @if($notice)<div class="notice notice-success" role="status">{{ $notice }}</div>@endif
        @if($editing)@include('livewire.partials.mboq-item-form')@endif
        <section class="panel" style="margin-top:12px"><div class="toolbar"><input class="search-input" type="search" wire:model.live.debounce.300ms="search" placeholder="Search item code, title or description" aria-label="Search MBOQ items"><select class="filter-select" wire:model.live="keywordMode" aria-label="Keyword matching"><option value="all">All keywords</option><option value="any">Any keyword</option></select><select class="filter-select" wire:model.live="categoryFilter" aria-label="Filter category"><option value="">All categories</option>@foreach($categories as $category)<option value="{{ $category->id }}">{{ $category->name }}</option>@endforeach</select><select class="filter-select" wire:model.live="unitFilter" aria-label="Filter unit"><option value="">All units</option>@foreach($units as $unit)<option value="{{ $unit->id }}">{{ $unit->code }}</option>@endforeach</select>@if($canViewRates)<select class="filter-select" wire:model.live="approvalFilter" aria-label="Filter approval status"><option value="">All rate states</option><option value="pending">Pending</option><option value="approved">Approved</option><option value="rejected">Rejected</option></select>@endif<span class="toolbar-spacer"></span><label class="help-text">Rows <select class="filter-select" wire:model.live="perPage"><option>25</option><option>50</option><option>100</option></select></label></div>
            @if(auth()->user()->hasPermission('mboq.items.archive') || $canAddToQuotation)<div class="toolbar"><button type="button" class="ui-button button button-quiet button-sm" wire:click="selectVisiblePage">Select current page</button><span class="help-text">{{ count($selectedItemIds) }} selected</span><button type="button" class="ui-button button button-quiet button-sm" wire:click="clearSelection">Clear</button>@can('mboq.items.archive')<button type="button" class="ui-button button button-danger button-sm" wire:click="bulkArchive" wire:confirm="Archive {{ count($selectedItemIds) }} selected item(s)? Saved quotation snapshots remain intact." @disabled(count($selectedItemIds) === 0)>Archive selected</button>@endcan @if($canAddToQuotation)<button type="button" class="ui-button button button-primary button-sm" wire:click="openBulkAddToQuotation" @disabled(count($selectedItemIds) === 0)>Add to quotation</button>@endif</div>@endif
            @php($tableColumnCount = 4 + ($canViewRates ? 3 : 0) + (auth()->user()->hasPermission('mboq.items.archive') ? 1 : 0) + ($canAddToQuotation ? 1 : 0))
            <div class="table-wrap fit-workspace-scroll">
                <table class="data-table fit-workspace-table mboq-catalog-table">
                    <thead>
                        <tr>
                            @if(auth()->user()->hasPermission('mboq.items.archive') || $canAddToQuotation)<th class="mboq-select-column">Select</th>@endif
                            <th><button type="button" class="ui-button sort-button" wire:click="sortBy('item_code')">Code</button></th>
                            <th class="mboq-specification-column"><button type="button" class="ui-button sort-button" wire:click="sortBy('title')">Item / specification</button></th>
                            <th>Category</th>
                            <th>Unit</th>
                            @if($canViewRates)
                                <th class="text-right"><button type="button" class="ui-button sort-button" wire:click="sortBy('reviewed_rate')">Rate</button></th>
                                <th>State</th>
                                <th>Source</th>
                            @endif
                            @if($canAddToQuotation)<th class="mboq-quotation-action-column">Add to quotation</th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($items as $item)
                            @php($detailsUrl = route('mboq.details', ['itemId' => $item->id]))
                            <tr class="mboq-row-clickable">
                                @if(auth()->user()->hasPermission('mboq.items.archive') || $canAddToQuotation)
                                    <td class="mboq-select-column"><input class="mboq-row-select" aria-label="Select {{ $item->item_code }}" type="checkbox" wire:model.live="selectedItemIds" value="{{ $item->id }}"></td>
                                @endif
                                <td class="mono"><a class="mboq-cell-link" href="{{ $detailsUrl }}" aria-label="Open item {{ $item->item_code }} details from Code">{{ $item->item_code }}</a></td>
                                <td class="mboq-specification-column"><a class="mboq-cell-link" href="{{ $detailsUrl }}" aria-label="Open item {{ $item->item_code }} details from Item / specification"><strong>{{ $item->title }}</strong><div class="muted">{{ \Illuminate\Support\Str::limit($item->description, 95) }}</div></a></td>
                                <td><a class="mboq-cell-link" href="{{ $detailsUrl }}" aria-label="Open item {{ $item->item_code }} details from Category">{{ $item->category?->name ?? '—' }}@if($item->category?->code)<span class="muted"> · {{ $item->category->code }}</span>@endif</a></td>
                                <td><a class="mboq-cell-link" href="{{ $detailsUrl }}" aria-label="Open item {{ $item->item_code }} details from Unit">{{ $item->unit?->code ?? '—' }}</a></td>
                                @if($canViewRates)
                                    <td class="text-right"><a class="mboq-cell-link" href="{{ $detailsUrl }}" aria-label="Open item {{ $item->item_code }} details from Rate">{{ $item->approvedSellingRate() !== null ? number_format((float) $item->approvedSellingRate(), 2) : '—' }}</a></td>
                                    <td><x-ui-badge tone="{{ $item->approval_status === 'approved' ? 'success' : 'warning' }}">{{ ucfirst($item->approval_status) }}</x-ui-badge> @if($item->rate_locked)<span class="badge badge-warning">Locked</span>@endif</td>
                                    <td>{{ $item->source?->name ?? '—' }}</td>
                                @endif
                                @if($canAddToQuotation)<td class="mboq-quotation-action-column"><button type="button" class="ui-button button button-quiet button-sm" wire:click="openAddToQuotation({{ $item->id }})">Add</button></td>@endif
                            </tr>
                        @empty
                            <tr><td colspan="{{ $tableColumnCount }}" class="empty-state">No catalog items match these filters.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="panel-content">{{ $items->links() }}</div>
        </section>
        @if($addToQuotationOpen)
            <div class="fixed inset-0 z-50 grid place-items-center bg-slate-900/40 p-4" role="presentation">
                <section class="w-full max-w-xl rounded-lg border border-slate-200 bg-white p-5 shadow-xl" role="dialog" aria-modal="true" aria-labelledby="add-to-quotation-title">
                    <div class="flex items-start justify-between gap-4"><div><h2 id="add-to-quotation-title" class="text-lg font-semibold">Add item to quotation</h2><p class="mt-1 text-sm text-slate-600">Choose a working draft and review the line details.</p></div><button type="button" wire:click="$set('addToQuotationOpen', false)" class="ui-button rounded px-2 py-1 text-xl text-slate-500 hover:bg-slate-100" aria-label="Close">×</button></div>
                    <label class="mt-4 block text-sm">Quotation draft<select wire:model="targetDraftId" class="mt-1 h-10 w-full rounded border-slate-300 text-sm">@foreach($quotationDrafts as $draft)@php($draftLabel = filled($draft->payload['subject'] ?? null) ? $draft->payload['subject'] : (filled($draft->payload['project_name'] ?? null) ? $draft->payload['project_name'] : ($draft->client?->company_name ?: 'Working draft #'.$draft->id)))<option value="{{ $draft->id }}">{{ $draftLabel }} · {{ $draft->updated_at->timezone(config('app.timezone'))->format('d M Y, g:i A') }}</option>@endforeach</select>@error('targetDraftId')<span class="text-xs text-rose-700">{{ $message }}</span>@enderror</label>
                    <label class="mt-3 block text-sm">Item / specification<input wire:model="quotationLineTitle" @disabled(!$canOverrideQuotationRate) class="mt-1 h-10 w-full rounded border-slate-300 text-sm">@error('quotationLineTitle')<span class="text-xs text-rose-700">{{ $message }}</span>@enderror</label>
                    <label class="mt-3 block text-sm">Detailed specification<textarea wire:model="quotationLineDescription" @disabled(!$canOverrideQuotationRate) rows="4" class="mt-1 w-full rounded border-slate-300 text-sm"></textarea>@error('quotationLineDescription')<span class="text-xs text-rose-700">{{ $message }}</span>@enderror</label>
                    @if(!$canOverrideQuotationRate)<p class="mt-2 text-xs text-slate-500">Changing item specifications or the catalog rate requires quotation rate override permission.</p>@endif
                    <div class="mt-3 grid gap-3 sm:grid-cols-2"><label class="block text-sm">Quantity<input type="number" min="0.0001" step="0.0001" wire:model="quotationLineQuantity" class="mt-1 h-10 w-full rounded border-slate-300 text-sm">@error('quotationLineQuantity')<span class="text-xs text-rose-700">{{ $message }}</span>@enderror</label><label class="block text-sm">Rate<input type="number" min="0" step="0.0001" wire:model="quotationLineRate" @disabled(!$canOverrideQuotationRate) class="mt-1 h-10 w-full rounded border-slate-300 text-sm">@error('quotationLineRate')<span class="text-xs text-rose-700">{{ $message }}</span>@enderror</label></div>
                    <div class="mt-5 flex justify-end gap-2"><button type="button" wire:click="$set('addToQuotationOpen', false)" class="ui-button h-9 rounded border border-slate-300 px-3 text-sm">Cancel</button><button type="button" wire:click="addItemToQuotation" wire:loading.attr="disabled" class="ui-button h-9 rounded bg-brand px-4 text-sm font-semibold text-white disabled:opacity-60">Add to quotation</button></div>
                </section>
            </div>
        @endif
        @if($bulkAddToQuotationOpen)
            <div class="fixed inset-0 z-50 grid place-items-center bg-slate-900/40 p-4" role="presentation">
                <section class="w-full max-w-lg rounded-lg border border-slate-200 bg-white p-5 shadow-xl" role="dialog" aria-modal="true" aria-labelledby="bulk-add-to-quotation-title">
                    <div class="flex items-start justify-between gap-4"><div><h2 id="bulk-add-to-quotation-title" class="text-lg font-semibold">Add selected items to quotation</h2><p class="mt-1 text-sm text-slate-600">{{ count($selectedItemIds) }} selected item(s) will be added with quantity 1 and their approved rate, or historical rate when no approved rate exists.</p></div><button type="button" wire:click="$set('bulkAddToQuotationOpen', false)" class="ui-button rounded px-2 py-1 text-xl text-slate-500 hover:bg-slate-100" aria-label="Close">×</button></div>
                    <label class="mt-4 block text-sm">Quotation draft<select wire:model="targetDraftId" class="mt-1 h-10 w-full rounded border-slate-300 text-sm">@foreach($quotationDrafts as $draft)@php($draftLabel = filled($draft->payload['subject'] ?? null) ? $draft->payload['subject'] : (filled($draft->payload['project_name'] ?? null) ? $draft->payload['project_name'] : ($draft->client?->company_name ?: 'Working draft #'.$draft->id)))<option value="{{ $draft->id }}">{{ $draftLabel }} · {{ $draft->updated_at->timezone(config('app.timezone'))->format('d M Y, g:i A') }}</option>@endforeach</select>@error('targetDraftId')<span class="text-xs text-rose-700">{{ $message }}</span>@enderror</label>
                    <div class="mt-5 flex justify-end gap-2"><button type="button" wire:click="$set('bulkAddToQuotationOpen', false)" class="ui-button h-9 rounded border border-slate-300 px-3 text-sm">Cancel</button><button type="button" wire:click="addSelectedItemsToQuotation" wire:loading.attr="disabled" class="ui-button h-9 rounded bg-brand px-4 text-sm font-semibold text-white disabled:opacity-60">Add {{ count($selectedItemIds) }} items</button></div>
                </section>
            </div>
        @endif
    @endif
</div>
