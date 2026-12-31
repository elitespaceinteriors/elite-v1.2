<?php

namespace App\Livewire;

use App\Models\BillingUnit;
use App\Models\MboqCategory;
use App\Models\MboqItem;
use App\Models\QuotationDraft;
use App\Services\QuotationDraftService;
use App\Services\QuotationAccessService;
use App\Services\ModuleConfigurationService;
use App\Services\CatalogCodeGenerator;
use App\Services\MboqCatalogService;
use App\Support\TablePagination;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

class CatalogManager extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';
    #[Url(except: 'all')]
    public string $keywordMode = 'all';
    #[Url(except: '')]
    public string $categoryFilter = '';
    #[Url(except: '')]
    public string $unitFilter = '';
    #[Url(except: '')]
    public string $approvalFilter = '';
    public string $sort = 'item_code';
    public string $direction = 'asc';
    #[\Livewire\Attributes\Url(as: 'per_page', except: 10)]
    public int $perPage = 10;
    public bool $editing = false;
    /** @var list<int> */
    public array $selectedItemIds = [];
    public ?int $editingId = null;
    public string $legacy_identifier = '';
    public string $title = '';
    public string $description = '';
    public string $internal_notes = '';
    public string $category_id = '';
    public string $unit_id = '';
    public string $initial_rate = '';
    /** @var array<string, mixed> */
    public array $customValues = [];
    public ?int $itemId = null;
    public ?int $expandedSpecificationId = null;
    public string $notice = '';
    public bool $addToQuotationOpen = false;
    public bool $bulkAddToQuotationOpen = false;
    public bool $rateUpdateOpen = false;
    public string $rateUpdateValue = '';
    public string $rateEffectiveDate = '';
    public string $rateReason = '';
    public ?int $addToQuotationItemId = null;
    public string $targetDraftId = '';
    public string $quotationLineTitle = '';
    public string $quotationLineDescription = '';
    public string $quotationLineQuantity = '1.00';
    public string $quotationLineRate = '';

    public function mount(?int $itemId = null): void
    {
        $this->itemId = $itemId;
        if ($itemId) {
            abort_unless(auth()->user()->hasPermission('mboq.items.view'), 403);
            abort_unless(MboqItem::active()->whereKey($itemId)->exists(), 404);
        }
    }

    public function openRateUpdateModal(): void
    {
        Gate::authorize('mboq.rates.edit');
        abort_unless($this->itemId, 404);
        $item = MboqItem::active()->findOrFail($this->itemId);
        $approvedRate = $item->approvedSellingRate();
        $this->rateUpdateValue = $approvedRate !== null ? number_format((float) $approvedRate, 2, '.', '') : '';
        $this->rateEffectiveDate = now()->toDateString();
        $this->rateReason = '';
        $this->rateUpdateOpen = true;
        $this->resetValidation(['rateUpdateValue', 'rateEffectiveDate', 'rateReason']);
    }

    public function toggleFullSpecification(int $itemId): void
    {
        abort_unless(auth()->user()->hasPermission('mboq.items.view'), 403);
        abort_unless(MboqItem::active()->whereKey($itemId)->exists(), 404);
        $this->expandedSpecificationId = $this->expandedSpecificationId === $itemId ? null : $itemId;
    }

    public function submitRateUpdate(MboqCatalogService $catalog): void
    {
        Gate::authorize('mboq.rates.edit');
        abort_unless($this->itemId, 404);
        $data = $this->validate([
            'rateUpdateValue' => ['required', 'numeric', 'min:0', 'decimal:0,2', 'max:99999999999999.99'],
            'rateEffectiveDate' => ['required', 'date'],
            'rateReason' => ['required', 'string', 'max:2000'],
        ]);
        $item = MboqItem::active()->findOrFail($this->itemId);
        Gate::authorize('mboq.rates.approve');
        $catalog->approveReviewedRateImmediately($item, (string) $data['rateUpdateValue'], (string) $data['rateEffectiveDate'], trim($data['rateReason']));
        $this->rateUpdateOpen = false;
        $this->notice = 'Rate updated and approved.';
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'keywordMode', 'categoryFilter', 'unitFilter', 'approvalFilter', 'perPage'], true)) {
            $this->resetPage();
        }
    }

    public function startCreate(): void
    {
        Gate::authorize('mboq.items.create');
        $this->resetForm();
        $this->editing = true;
    }

    public function startEdit(int $id): void
    {
        Gate::authorize('mboq.items.update');
        $item = MboqItem::active()->findOrFail($id);
        $this->editingId = $item->id;
        $this->legacy_identifier = $item->legacy_identifier ?? '';
        $this->title = $item->title;
        $this->description = $item->description ?? '';
        $this->internal_notes = $item->internal_notes ?? '';
        $this->category_id = (string) ($item->category_id ?? '');
        $this->unit_id = (string) ($item->unit_id ?? '');
        $this->initial_rate = '';
        $this->customValues = $item->custom_fields ?? [];
        $this->editing = true;
    }

    public function getItemCodePreviewProperty(): string
    {
        $item = $this->editingId ? MboqItem::query()->find($this->editingId) : null;
        if ($item && (string) ($item->category_id ?? '') === $this->category_id) return $item->item_code;

        return app(CatalogCodeGenerator::class)->previewItemCode(filled($this->category_id) ? (int) $this->category_id : null);
    }

    public function duplicate(int $id): void
    {
        Gate::authorize('mboq.items.create');
        $item = MboqItem::active()->findOrFail($id);
        $this->resetForm();
        $this->title = $item->title.' (copy)';
        $this->description = $item->description ?? '';
        $this->internal_notes = $item->internal_notes ?? '';
        $this->category_id = (string) ($item->category_id ?? '');
        $this->unit_id = (string) ($item->unit_id ?? '');
        $this->customValues = $item->custom_fields ?? [];
        $this->editing = true;
    }

    public function save(MboqCatalogService $catalog, ModuleConfigurationService $modules): void
    {
        $formFields = $modules->formFields('mboq_items');
        $rules = [
            'title' => ['required', 'string', 'max:240'],
            'description' => ['nullable', 'string', 'max:10000'],
            'internal_notes' => ['nullable', 'string', 'max:5000'],
            'category_id' => ['nullable', 'integer', Rule::exists('mboq_categories', 'id')->where('is_active', true)],
            'unit_id' => ['nullable', 'integer', Rule::exists('billing_units', 'id')->where('is_active', true)],
        ];
        foreach ($rules as $field => $fieldRules) {
            if (! isset($formFields[$field])) {
                unset($rules[$field]);
                continue;
            }
            $required = $field === 'title' || $formFields[$field]['required'];
            $fieldRules[0] = $required ? 'required' : 'nullable';
            $rules[$field] = $fieldRules;
        }
        if (auth()->user()?->hasPermission('mboq.rates.edit')) {
            $rules['initial_rate'] = ['nullable', 'numeric', 'min:0', 'decimal:0,2', 'max:99999999999999.99'];
        } elseif (filled($this->initial_rate)) {
            abort(403);
        }
        $validated = $this->validate($rules);
        $initialRate = $validated['initial_rate'] ?? null;
        unset($validated['initial_rate']);
        if ($this->editingId && filled($initialRate)) {
            throw ValidationException::withMessages(['initial_rate' => 'A rate can only be proposed when creating an item. Use Rate review for later changes.']);
        }
        $attributes = collect($validated)->map(fn ($value) => $value === '' ? null : $value)->all();
        $item = $this->editingId ? MboqItem::active()->findOrFail($this->editingId) : null;
        foreach (['title', 'description', 'internal_notes', 'category_id', 'unit_id'] as $field) {
            if (! isset($formFields[$field])) {
                $attributes[$field] = $item?->getAttribute($field);
            }
        }
        // Legacy identifiers remain available for existing records and CSV matching, but are not editable in the catalog form.
        $attributes['legacy_identifier'] = $item?->legacy_identifier;
        $activeCustomFields = $modules->fields('mboq_items');
        $customInput = array_intersect_key($this->customValues, $activeCustomFields);
        $attributes['custom_fields'] = $modules->validatedValues('mboq_items', $customInput, $item?->custom_fields ?? []);
        DB::transaction(function () use ($catalog, $attributes, $item, $initialRate): void {
            $saved = $catalog->saveItem($attributes, $item);
            if (! $item && filled($initialRate)) {
                $catalog->proposeReviewedRate($saved, (string) $initialRate, null, null, 'Initial rate proposed during item creation. Pending rate review.');
            }
        });
        $this->notice = $item ? 'Catalog item updated.' : (filled($initialRate) ? 'Catalog item created. Initial rate was sent for review.' : 'Catalog item created. Rates remain unreviewed until separately approved.');
        $this->editing = false;
        $this->editingId = null;
    }

    public function archive(int $id, MboqCatalogService $catalog): void
    {
        $catalog->archive(MboqItem::active()->findOrFail($id));
        $this->notice = 'Item archived. Existing quotation snapshots are not changed.';
    }

    public function openAddToQuotation(int $itemId): void
    {
        abort_unless(auth()->user()->hasPermission('mboq.items.view'), 403);
        abort_unless(auth()->user()->hasPermission('quotations.edit_own') || auth()->user()->hasPermission('quotations.edit_all'), 403);
        $item = MboqItem::query()->with(['category', 'unit', 'latestApprovedRate'])->active()->findOrFail($itemId);
        $drafts = $this->availableQuotationDrafts();
        if ($drafts->isEmpty()) {
            $this->dispatch('application-toast', message: 'Create or open a working quotation draft before adding catalog items.', tone: 'info');
            return;
        }
        $this->addToQuotationItemId = $item->id;
        $this->targetDraftId = (string) $drafts->first()->id;
        $this->quotationLineTitle = $item->title;
        $this->quotationLineDescription = $item->description ?? '';
        $this->quotationLineQuantity = '1.00';
        $rate = $item->approvedSellingRate() ?? $item->historical_rate;
        // Rates are stored with four decimals; the form accepts two, rounded as in the quotation editor.
        $this->quotationLineRate = $rate === null ? '' : (string) BigDecimal::of((string) $rate)->toScale(2, RoundingMode::HalfUp);
        $this->resetValidation();
        $this->addToQuotationOpen = true;
    }

    public function openBulkAddToQuotation(): void
    {
        $user = auth()->user();
        abort_unless($user->hasPermission('mboq.items.view'), 403);
        abort_unless($user->hasPermission('quotations.edit_own') || $user->hasPermission('quotations.edit_all'), 403);
        $validated = $this->validate([
            'selectedItemIds' => ['required', 'array', 'min:1', 'max:100'],
            'selectedItemIds.*' => ['required', 'integer', 'min:1'],
        ]);
        $drafts = $this->availableQuotationDrafts();
        if ($drafts->isEmpty()) {
            $this->dispatch('application-toast', message: 'Create or open a working quotation draft before adding catalog items.', tone: 'info');
            return;
        }
        $this->targetDraftId = (string) $drafts->first()->id;
        $this->resetValidation();
        $this->bulkAddToQuotationOpen = true;
    }

    public function addSelectedItemsToQuotation(): void
    {
        $user = auth()->user();
        abort_unless($user->hasPermission('mboq.items.view'), 403);
        abort_unless($user->hasPermission('quotations.edit_own') || $user->hasPermission('quotations.edit_all'), 403);
        $validated = $this->validate([
            'selectedItemIds' => ['required', 'array', 'min:1', 'max:100'],
            'selectedItemIds.*' => ['required', 'integer', 'min:1'],
            'targetDraftId' => ['required', 'integer'],
        ]);
        $draft = $this->availableQuotationDrafts()->firstWhere('id', (int) $validated['targetDraftId']);
        abort_unless($draft instanceof QuotationDraft, 404);
        app(QuotationAccessService::class)->assertMayEditDraft($user, $draft);

        $ids = collect($validated['selectedItemIds'])->map(fn ($id): int => (int) $id)->unique()->values();
        $items = MboqItem::query()->with(['category', 'unit', 'latestApprovedRate'])->active()->whereIn('id', $ids)->get()->keyBy('id');
        abort_unless($items->count() === $ids->count(), 404, 'One or more selected items are no longer available. Refresh the catalog and try again.');
        $payload = $draft->payload ?: app(QuotationDraftService::class)->emptyPayload();
        $payload['lines'] ??= [];
        abort_if(count($payload['lines']) + $items->count() > 500, 422, 'This quotation draft does not have enough space for all selected items.');

        foreach ($ids as $id) {
            $item = $items->get($id);
            $payload['lines'][] = [
                'mboq_item_id' => $item->id,
                'item_code' => $item->item_code,
                'title' => $item->title,
                'description' => $item->description ?? '',
                'category_name' => $item->category?->name,
                'unit_name' => $item->unit?->name ?? $item->unit?->symbol,
                'rate_approval_status' => $item->approval_status,
                'quantity' => '1.0000',
                'selling_rate' => $item->approvedSellingRate() ?? $item->historical_rate,
                'custom_values' => [],
                'custom_images' => [],
            ];
        }

        app(QuotationDraftService::class)->save($user, $draft, $draft->lock_version, $payload);
        $addedCount = $items->count();
        $this->selectedItemIds = [];
        $this->bulkAddToQuotationOpen = false;
        $this->dispatch('application-toast', message: "{$addedCount} catalog item(s) added to the selected working quotation.", tone: 'success');
    }

    public function addItemToQuotation(): void
    {
        $user = auth()->user();
        abort_unless($user->hasPermission('mboq.items.view'), 403);
        abort_unless($user->hasPermission('quotations.edit_own') || $user->hasPermission('quotations.edit_all'), 403);
        $validated = $this->validate([
            'targetDraftId' => ['required', 'integer'],
            'quotationLineTitle' => ['required', 'string', 'max:240'],
            'quotationLineDescription' => ['nullable', 'string', 'max:10000'],
            'quotationLineQuantity' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'quotationLineRate' => ['nullable', 'numeric', 'gte:0', 'decimal:0,2'],
        ]);
        $draft = $this->availableQuotationDrafts()->firstWhere('id', (int) $validated['targetDraftId']);
        abort_unless($draft instanceof QuotationDraft, 404);
        app(QuotationAccessService::class)->assertMayEditDraft($user, $draft);
        $item = MboqItem::query()->with(['category', 'unit', 'latestApprovedRate'])->active()->findOrFail($this->addToQuotationItemId);
        if (! $user->hasPermission('quotations.override_rate')) {
            abort_if($validated['quotationLineTitle'] !== $item->title || ($validated['quotationLineDescription'] ?? '') !== ($item->description ?? ''), 403, 'Editing item specifications requires quotation rate override permission.');
            $validated['quotationLineRate'] = $item->approvedSellingRate() ?? $item->historical_rate;
        }
        $payload = $draft->payload ?: app(QuotationDraftService::class)->emptyPayload();
        $payload['lines'] ??= [];
        abort_if(count($payload['lines']) >= 500, 422, 'This quotation draft has reached its 500 line limit.');
        $payload['lines'][] = [
            'mboq_item_id' => $item->id,
            'item_code' => $item->item_code,
            'title' => $validated['quotationLineTitle'],
            'description' => $validated['quotationLineDescription'] ?? '',
            'category_name' => $item->category?->name,
            'unit_name' => $item->unit?->name ?? $item->unit?->symbol,
            'rate_approval_status' => $item->approval_status,
            'quantity' => $validated['quotationLineQuantity'],
            'selling_rate' => $validated['quotationLineRate'] ?? null,
            'custom_values' => [],
            'custom_images' => [],
        ];
        app(QuotationDraftService::class)->save($user, $draft, $draft->lock_version, $payload);
        $this->addToQuotationOpen = false;
        $this->dispatch('application-toast', message: $item->item_code.' was added to the selected working quotation.', tone: 'success');
    }

    private function availableQuotationDrafts()
    {
        $user = auth()->user();
        return QuotationDraft::query()->whereNull('committed_revision_id')
            ->where('created_by', $user->id)
            ->with(['client', 'family', 'sourceRevision.family'])->orderByDesc('updated_at')->limit(100)->get();
    }

    public function selectVisiblePage(): void
    {
        abort_unless(auth()->user()->hasPermission('mboq.items.archive') || auth()->user()->hasPermission('quotations.edit_own') || auth()->user()->hasPermission('quotations.edit_all'), 403);
        $visibleIds = $this->items->getCollection()->modelKeys();
        $this->selectedItemIds = array_values(array_unique([...$this->selectedItemIds, ...$visibleIds]));
    }

    public function clearSelection(): void
    {
        abort_unless(auth()->user()->hasPermission('mboq.items.archive') || auth()->user()->hasPermission('quotations.edit_own') || auth()->user()->hasPermission('quotations.edit_all'), 403);
        $this->selectedItemIds = [];
    }

    public function bulkArchive(MboqCatalogService $catalog): void
    {
        $this->validate(['selectedItemIds' => ['required', 'array', 'min:1', 'max:100'], 'selectedItemIds.*' => ['required', 'integer', 'min:1']]);
        $count = $catalog->archiveMany($this->selectedItemIds);
        $this->selectedItemIds = [];
        $this->notice = "Archived {$count} catalog item(s). Existing quotation snapshots were retained.";
    }

    public function sortBy(string $column): void
    {
        abort_unless(in_array($column, ['item_code', 'title', 'approval_status', 'reviewed_rate'], true), 400);
        if (in_array($column, ['approval_status', 'reviewed_rate'], true)) Gate::authorize('mboq.rates.view');
        $this->direction = $this->sort === $column && $this->direction === 'asc' ? 'desc' : 'asc';
        $this->sort = $column;
        $this->resetPage();
    }

    public function getItemsProperty()
    {
        Gate::authorize('mboq.items.view');
        $canViewRates = auth()->user()?->hasPermission('mboq.rates.view') ?? false;
        $terms = preg_split('/\s+/', mb_strtolower(trim($this->search)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $query = MboqItem::query()->active()->with(['category', 'unit']);
        if ($canViewRates) {
            $query->with(['source', 'latestApprovedRate']);
        } else {
            $query->select(['id', 'item_code', 'title', 'description', 'category_id', 'unit_id', 'created_at']);
        }
        if ($terms !== []) {
            $query->where(function (Builder $where) use ($terms): void {
                foreach ($terms as $index => $term) {
                    $method = $index === 0 || $this->keywordMode === 'any' ? 'orWhere' : 'where';
                    $where->{$method}(function (Builder $match) use ($term): void {
                        $pattern = '%'.$term.'%';
                        $match->where('item_code', 'like', $pattern)->orWhere('title', 'like', $pattern)->orWhere('description', 'like', $pattern);
                    });
                }
            });
        }
        if ($this->categoryFilter !== '') $query->where('category_id', $this->categoryFilter);
        if ($this->unitFilter !== '') $query->where('unit_id', $this->unitFilter);
        if ($canViewRates && $this->approvalFilter !== '') $query->where('approval_status', $this->approvalFilter);
        $allowed = ['item_code', 'title', 'approval_status', 'reviewed_rate'];
        $sort = in_array($this->sort, $allowed, true) ? $this->sort : 'item_code';
        if (! $canViewRates && in_array($sort, ['approval_status', 'reviewed_rate'], true)) $sort = 'item_code';
        $direction = in_array(strtolower($this->direction), ['asc', 'desc'], true) ? strtolower($this->direction) : 'asc';
        if ($sort === 'reviewed_rate' && $canViewRates) {
            $query->orderByRaw("COALESCE(mboq_items.reviewed_rate, (SELECT item_rate_history.new_rate FROM item_rate_history WHERE item_rate_history.mboq_item_id = mboq_items.id AND item_rate_history.rate_type = 'reviewed' AND item_rate_history.review_status = 'approved' ORDER BY item_rate_history.id DESC LIMIT 1)) {$direction}");
        } else {
            $query->orderBy($sort, $direction);
        }

        $this->perPage = TablePagination::normalize($this->perPage);
        return $query->paginate($this->perPage);
    }

    public function render(): mixed
    {
        Gate::authorize('mboq.items.view');
        $title = $this->itemId ? 'Item details' : 'MBOQ item catalog';
        $canViewRates = auth()->user()?->hasPermission('mboq.rates.view') ?? false;
        $details = $this->itemId
            ? MboqItem::query()->select($canViewRates ? ['*'] : ['id', 'item_code', 'title', 'description', 'category_id', 'unit_id', 'internal_notes', 'created_at'])->active()->with(['category', 'unit'])->when($canViewRates, fn ($query) => $query->with([
                'source',
                'latestApprovedRate',
                'approvedRates' => fn ($rates) => $rates->latest('id')->limit(12),
                'rates' => fn ($rates) => $rates->with(['source', 'quotationLine.revision.family', 'changer', 'reviewer'])->latest()->limit(50),
            ]))->whereKey($this->itemId)->firstOrFail()
            : null;
        $rateChart = $details && $canViewRates ? $this->rateChart($details->approvedRates) : null;
        return view('livewire.catalog-manager', [
            'items' => $this->itemId ? $details : $this->items,
            'canViewRates' => $canViewRates,
            'rateChart' => $rateChart,
            'categories' => MboqCategory::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(),
            'units' => BillingUnit::query()->where('is_active', true)->orderBy('code')->get(),
            'customFields' => app(ModuleConfigurationService::class)->fields('mboq_items'),
            'formFields' => app(ModuleConfigurationService::class)->formFields('mboq_items'),
            'title' => $title,
            'canAddToQuotation' => auth()->user()->hasPermission('quotations.edit_own') || auth()->user()->hasPermission('quotations.edit_all'),
            'quotationDrafts' => (auth()->user()->hasPermission('quotations.edit_own') || auth()->user()->hasPermission('quotations.edit_all')) ? $this->availableQuotationDrafts() : collect(),
            'canOverrideQuotationRate' => auth()->user()->hasPermission('quotations.override_rate'),
        ])->layout('components.layouts.app', ['title' => $title]);
    }

    /** @param \Illuminate\Support\Collection<int, \App\Models\ItemRateHistory> $history */
    private function rateChart($history): array
    {
        $history = $history->sortBy('id')->values();
        if ($history->isEmpty()) return ['points' => [], 'polyline' => '', 'ticks' => [], 'firstDate' => null, 'lastDate' => null];

        $values = $history->map(fn ($rate): float => (float) $rate->new_rate);
        $minimum = $values->min();
        $maximum = $values->max();
        $padding = max(($maximum - $minimum) * 0.12, abs($maximum) * 0.02, 1);
        $domainMinimum = max(0, $minimum - $padding);
        $domainMaximum = $maximum + $padding;
        $left = 62;
        $right = 744;
        $top = 20;
        $bottom = 164;
        $domainRange = max($domainMaximum - $domainMinimum, 1);
        $count = $history->count();
        $points = $history->values()->map(function ($rate, int $index) use ($count, $left, $right, $top, $bottom, $domainMinimum, $domainRange): array {
            $value = (float) $rate->new_rate;
            $x = $count === 1 ? ($left + $right) / 2 : $left + ($right - $left) * ($index / ($count - 1));
            $y = $bottom - (($value - $domainMinimum) / $domainRange) * ($bottom - $top);
            $date = $rate->reviewed_at ?? $rate->created_at;

            return [
                'x' => round($x, 2), 'y' => round($y, 2),
                'value' => number_format($value, 2),
                'date' => $date?->timezone(config('app.timezone'))->format('d M Y'),
                'title' => number_format($value, 2).' · '.($date?->timezone(config('app.timezone'))->format('d M Y') ?? 'Date unavailable'),
            ];
        })->all();
        $ticks = [];
        for ($index = 0; $index <= 4; $index++) {
            $fraction = $index / 4;
            $ticks[] = [
                'y' => round($top + ($bottom - $top) * $fraction, 2),
                'value' => number_format($domainMaximum - $domainRange * $fraction, 2),
            ];
        }

        return [
            'points' => $points,
            'polyline' => implode(' ', array_map(fn (array $point): string => $point['x'].','.$point['y'], $points)),
            'ticks' => $ticks,
            'firstDate' => $points[0]['date'],
            'lastDate' => $points[array_key_last($points)]['date'],
        ];
    }

    private function resetForm(): void
    {
        $this->reset(['editingId', 'legacy_identifier', 'title', 'description', 'internal_notes', 'category_id', 'unit_id', 'initial_rate', 'customValues']);
    }
}
