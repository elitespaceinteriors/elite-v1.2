<?php

namespace App\Livewire;

use App\Models\BillingUnit;
use App\Models\MboqCategory;
use App\Models\MboqItem;
use App\Models\QuotationRevision;
use App\Services\QuotationAccessService;
use App\Services\QuotationDraftService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

class QuotationLineInlineEditor extends Component
{
    #[Locked]
    public int $revisionId;

    #[Locked]
    public int $revisionLockVersion = 1;

    public bool $editing = false;
    public bool $showCatalogModal = false;
    public array $lines = [];
    public string $catalogSearch = '';
    public int $catalogPage = 1;
    public ?int $expandedCatalogItemId = null;

    public function mount(QuotationRevision $revision): void
    {
        app(QuotationAccessService::class)->assertMayView(auth()->user(), $revision);
        $this->revisionId = $revision->id;
        $this->revisionLockVersion = (int) $revision->lock_version;
        $this->loadLines($revision);
    }

    public function startEditing(): void
    {
        $revision = QuotationRevision::query()->with('lines')->findOrFail($this->revisionId);
        app(QuotationAccessService::class)->assertMayEditRevision(auth()->user(), $revision);
        $this->revisionLockVersion = (int) $revision->lock_version;
        $this->loadLines($revision);
        $this->editing = true;
    }

    public function openCatalogModal(): void
    {
        $user = auth()->user();
        if (! $user->hasPermission('mboq.items.view')) throw new AuthorizationException('You may not view catalog items.');
        $this->authorizeRevisionEdit();
        if (! $this->editing) $this->startEditing();
        $this->catalogSearch = '';
        $this->catalogPage = 1;
        $this->showCatalogModal = true;
    }

    public function addCatalogItem(int $itemId): void
    {
        $user = auth()->user();
        if (! $user->hasPermission('mboq.items.view')) throw new AuthorizationException('You may not view catalog items.');
        $this->authorizeRevisionEdit();
        $item = MboqItem::query()->with(['category', 'unit', 'latestApprovedRate'])->whereNull('archived_at')->findOrFail($itemId);
        $rate = $item->approvedSellingRate() ?? $item->historical_rate;
        $this->lines[] = [
            'source_line_id' => null,
            'mboq_item_id' => $item->id,
            'item_code' => $item->item_code,
            'category_id' => $item->category_id,
            'category_name' => $item->category?->name ?? '',
            'category_description' => $item->category?->description,
            'unit_id' => $item->unit_id,
            'unit_name' => $item->unit?->label ?? $item->unit?->code ?? '',
            'title' => $item->title,
            'description' => $item->description ?? '',
            'rate_approval_status' => $item->approval_status,
            'quantity' => '1.00',
            'selling_rate' => $rate !== null ? number_format((float) $rate, 2, '.', '') : '',
            'custom_values' => [],
            'custom_images' => [],
        ];
        $this->editing = true;
        $this->showCatalogModal = false;
    }

    public function addLine(): void
    {
        $user = auth()->user();
        if (! $user->hasPermission('mboq.items.create') || ! $user->hasPermission('quotations.override_rate')) {
            throw new AuthorizationException('Adding a custom line requires item-create and quotation rate-override permissions.');
        }
        $this->authorizeRevisionEdit();
        if (! $this->editing) $this->startEditing();
        $this->lines[] = [
            'source_line_id' => null,
            'mboq_item_id' => null,
            'item_code' => null,
            'category_id' => null,
            'category_name' => '',
            'category_description' => null,
            'unit_id' => null,
            'unit_name' => '',
            'title' => '',
            'description' => '',
            'rate_approval_status' => 'custom',
            'quantity' => '1.00',
            'selling_rate' => '',
            'custom_values' => [],
            'custom_images' => [],
        ];
    }

    public function removeAddedLine(int $index): void
    {
        $this->authorizeRevisionEdit();
        if (! isset($this->lines[$index]) || filled($this->lines[$index]['source_line_id'] ?? null)) return;
        unset($this->lines[$index]);
        $this->lines = array_values($this->lines);
    }

    public function toggleCatalogItemDetails(int $itemId): void
    {
        $this->authorizeRevisionEdit();
        abort_unless(auth()->user()->hasPermission('mboq.items.view'), 403);
        abort_unless(MboqItem::query()->whereNull('archived_at')->whereKey($itemId)->exists(), 404);
        $this->expandedCatalogItemId = $this->expandedCatalogItemId === $itemId ? null : $itemId;
    }

    public function updatedCatalogSearch(): void
    {
        $this->catalogPage = 1;
    }

    public function updatedLines(mixed $value, ?string $key = null): void
    {
        if (! $key || ! preg_match('/^(\d+)\.(category_id|unit_id)$/', $key, $matches)) return;
        $index = (int) $matches[1];
        if (! isset($this->lines[$index])) return;
        if ($matches[2] === 'category_id') {
            $category = MboqCategory::query()->where('is_active', true)->find($value);
            $this->lines[$index]['category_name'] = $category?->name ?? '';
            $this->lines[$index]['category_description'] = $category?->description;
        } else {
            $unit = BillingUnit::query()->where('is_active', true)->find($value);
            $this->lines[$index]['unit_name'] = $unit?->label ?? $unit?->code ?? '';
        }
    }

    public function goToCatalogPage(int $page): void
    {
        $this->catalogPage = max(1, $page);
    }

    public function cancelEditing(): void
    {
        $this->authorizeRevisionEdit();
        $this->editing = false;
        $this->showCatalogModal = false;
        $this->resetValidation();
        $this->loadLines(QuotationRevision::query()->with('lines.mboqItem.category', 'lines.mboqItem.unit')->findOrFail($this->revisionId));
    }

    public function saveChanges(QuotationDraftService $drafts): mixed
    {
        $revision = QuotationRevision::query()->with(['family', 'lines'])->findOrFail($this->revisionId);
        app(QuotationAccessService::class)->assertMayEditRevision(auth()->user(), $revision);

        try {
            $data = $this->validate([
                'lines' => ['required', 'array', 'min:1', 'max:500'],
                'lines.*.source_line_id' => ['nullable', 'integer'],
                'lines.*.mboq_item_id' => ['nullable', 'integer', 'exists:mboq_items,id'],
                'lines.*.category_id' => ['nullable', 'integer', 'exists:mboq_categories,id'],
                'lines.*.unit_id' => ['nullable', 'integer', 'exists:billing_units,id'],
                'lines.*.item_code' => ['nullable', 'string', 'max:80'],
                'lines.*.category_name' => ['nullable', 'string', 'max:120'],
                'lines.*.category_description' => ['nullable', 'string', 'max:10000'],
                'lines.*.rate_approval_status' => ['nullable', 'string', 'max:24'],
                'lines.*.title' => ['required', 'string', 'max:240'],
                'lines.*.description' => ['nullable', 'string', 'max:10000'],
                'lines.*.unit_name' => ['nullable', 'string', 'max:40'],
                'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
                'lines.*.selling_rate' => ['required', 'numeric', 'gte:0', 'decimal:0,2'],
                'lines.*.custom_values' => ['sometimes', 'array'],
                'lines.*.custom_images' => ['sometimes', 'array'],
            ]);

            $expectedIds = $revision->lines->pluck('id')->map(fn ($id): int => (int) $id)->sort()->values()->all();
            $existingRows = collect($data['lines'])->filter(fn (array $line): bool => filled($line['source_line_id'] ?? null));
            $submittedIds = $existingRows->pluck('source_line_id')->map(fn ($id): int => (int) $id)->sort()->values()->all();
            if ($expectedIds !== $submittedIds) {
                throw ValidationException::withMessages(['lines' => 'The quotation lines changed. Reload this page before preparing an edit.']);
            }

            $newRows = collect($data['lines'])->filter(fn (array $line): bool => blank($line['source_line_id'] ?? null));
            foreach ($newRows as $index => $line) {
                if (filled($line['mboq_item_id'] ?? null)) {
                    if (! auth()->user()->hasPermission('mboq.items.view')) throw new AuthorizationException('You may not add catalog items.');
                    MboqItem::query()->whereNull('archived_at')->findOrFail($line['mboq_item_id']);
                    continue;
                }
                if (! auth()->user()->hasPermission('mboq.items.create') || ! auth()->user()->hasPermission('quotations.override_rate')) {
                    throw new AuthorizationException('Adding a custom line requires item-create and quotation rate-override permissions.');
                }
                if (blank($line['category_id'] ?? null) || ! MboqCategory::query()->where('is_active', true)->whereKey($line['category_id'])->exists()) {
                    throw ValidationException::withMessages(["lines.$index.category_id" => 'Choose an active category for each custom line.']);
                }
                if (filled($line['unit_id'] ?? null) && ! BillingUnit::query()->where('is_active', true)->whereKey($line['unit_id'])->exists()) {
                    throw ValidationException::withMessages(["lines.$index.unit_id" => 'Choose an active billing unit.']);
                }
            }

            if (in_array($revision->review_status, ['draft', 'returned'], true)) {
                return $this->updateCurrentQuotation($revision, $data['lines'], $this->revisionLockVersion);
            }

            $draft = $drafts->revise(auth()->user(), $revision, 'Inline quotation line edit');
            $payload = $draft->payload;
            $edits = $existingRows->keyBy(fn (array $line): int => (int) $line['source_line_id']);
            foreach ($payload['lines'] as &$line) {
                $edited = $edits->get((int) ($line['source_line_id'] ?? 0));
                if (! $edited) continue;
                foreach (['title', 'description', 'category_id', 'category_name', 'category_description', 'unit_name', 'quantity', 'selling_rate'] as $field) $line[$field] = $edited[$field] ?? null;
            }
            unset($line);

            foreach ($newRows as $line) {
                $customValues = $line['custom_values'] ?? [];
                $customImages = $line['custom_images'] ?? [];
                if (filled($line['mboq_item_id'] ?? null)) {
                    $item = MboqItem::query()->with(['category', 'unit', 'latestApprovedRate'])->whereNull('archived_at')->findOrFail($line['mboq_item_id']);
                    $payload['lines'][] = [
                        'source_line_id' => null, 'mboq_item_id' => $item->id, 'item_code' => $item->item_code,
                        'category_id' => $item->category_id, 'category_name' => $item->category?->name ?? '',
                        'category_description' => $item->category?->description, 'unit_id' => $item->unit_id,
                        'unit_name' => $item->unit?->label ?? $item->unit?->code ?? '', 'title' => $line['title'],
                        'description' => $line['description'] ?? '', 'rate_approval_status' => $item->approval_status,
                        'quantity' => $line['quantity'], 'selling_rate' => $line['selling_rate'],
                        'custom_values' => $customValues, 'custom_images' => $customImages,
                    ];
                    continue;
                }
                $category = MboqCategory::query()->where('is_active', true)->findOrFail($line['category_id']);
                $unit = filled($line['unit_id'] ?? null) ? BillingUnit::query()->where('is_active', true)->findOrFail($line['unit_id']) : null;
                $payload['lines'][] = [
                    'source_line_id' => null, 'mboq_item_id' => null, 'item_code' => null,
                    'category_id' => $category->id, 'category_name' => $category->name,
                    'category_description' => $category->description, 'unit_id' => $unit?->id,
                    'unit_name' => $unit?->label ?? $unit?->code ?? '', 'title' => $line['title'],
                    'description' => $line['description'] ?? '', 'rate_approval_status' => 'custom',
                    'quantity' => $line['quantity'], 'selling_rate' => $line['selling_rate'],
                    'custom_values' => $customValues, 'custom_images' => $customImages,
                ];
            }

            $saved = $drafts->save(auth()->user(), $draft, $draft->lock_version, $payload);
            session(['quotation.last_opened_draft_id' => $saved->id]);
            return $this->redirect(route('quotations.draft', $saved), navigate: true);
        } catch (ValidationException $exception) {
            $this->dispatch('application-toast', message: collect($exception->errors())->flatten()->first() ?? 'The quotation revision could not be prepared.', tone: 'error');
            return null;
        } catch (AuthorizationException $exception) {
            $this->dispatch('application-toast', message: $exception->getMessage(), tone: 'error');
            return null;
        }
    }

    /** @param array<int, array<string, mixed>> $submittedLines */
    private function updateCurrentQuotation(QuotationRevision $revision, array $submittedLines, int $expectedVersion): mixed
    {
        return \Illuminate\Support\Facades\DB::transaction(fn () => $this->persistCurrentQuotation($revision, $submittedLines, $expectedVersion));
    }

    /** @param array<int, array<string, mixed>> $submittedLines */
    private function persistCurrentQuotation(QuotationRevision $revision, array $submittedLines, int $expectedVersion): mixed
    {
        $user = auth()->user();
        $prepared = [];
        $existingById = $revision->lines->keyBy('id');

        foreach ($submittedLines as $index => $line) {
            if (filled($line['source_line_id'] ?? null)) {
                $stored = $existingById->get((int) $line['source_line_id']);
                abort_unless($stored, 422, 'A quotation line was changed. Reload and try again.');
                $item = $stored->mboq_item_id ? MboqItem::query()->with('latestApprovedRate')->find($stored->mboq_item_id) : null;
                $line['mboq_item_id'] = $stored->mboq_item_id;
                $line['item_code'] = $stored->item_code;
                if (filled($line['category_id'] ?? null)) {
                    $category = MboqCategory::query()->where('is_active', true)->find($line['category_id']);
                    if (! $category) throw ValidationException::withMessages(["lines.$index.category_id" => 'Choose an active category for this item.']);
                    if ($item && (int) ($item->category_id ?? 0) !== (int) $category->id) {
                        if (! $user->hasPermission('mboq.items.update')) {
                            throw new AuthorizationException('You may not change the category of a master BOQ item.');
                        }
                        $item = app(\App\Services\MboqCatalogService::class)->saveItem(['category_id' => $category->id], $item);
                        $item->load('latestApprovedRate');
                    }
                    $line['category_name'] = $category->name;
                    $line['category_description'] = $category->description;
                } else {
                    $line['category_name'] = $stored->category_name;
                    $line['category_description'] = $stored->category_description;
                }
                $line['rate_approval_status'] = $item && $item->approvedSellingRate() !== null
                    && \Brick\Math\BigDecimal::of((string) $item->approvedSellingRate())->isEqualTo((string) $line['selling_rate'])
                    ? 'approved'
                    : ($item ? 'pending' : $stored->rate_approval_status);
                $line['_stored_id'] = $stored->id;
                if ($item?->rate_locked && ($item->approvedSellingRate() === null
                    || ! \Brick\Math\BigDecimal::of((string) $item->approvedSellingRate())->isEqualTo((string) $line['selling_rate']))) {
                    throw ValidationException::withMessages(["lines.$index.selling_rate" => 'This catalog item has a manually locked rate. Unlock it before changing the quotation rate.']);
                }
                $prepared[] = $line;
                continue;
            }

            if (filled($line['mboq_item_id'] ?? null)) {
                $item = MboqItem::query()->with(['category', 'unit', 'latestApprovedRate'])->whereNull('archived_at')->findOrFail($line['mboq_item_id']);
                $line['item_code'] = $item->item_code;
                $line['category_name'] = $item->category?->name ?? '';
                $line['category_description'] = $item->category?->description;
                $line['unit_name'] = $item->unit?->label ?? $item->unit?->code ?? '';
                $line['rate_approval_status'] = $item->approvedSellingRate() !== null
                    && \Brick\Math\BigDecimal::of((string) $item->approvedSellingRate())->isEqualTo((string) $line['selling_rate'])
                    ? 'approved' : 'pending';
                if ($item->rate_locked && ($item->approvedSellingRate() === null
                    || ! \Brick\Math\BigDecimal::of((string) $item->approvedSellingRate())->isEqualTo((string) $line['selling_rate']))) {
                    throw ValidationException::withMessages(["lines.$index.selling_rate" => 'This catalog item has a manually locked rate. Unlock it before changing the quotation rate.']);
                }
                $prepared[] = $line;
                continue;
            }

            if (! $user->hasPermission('mboq.items.create') || ! $user->hasPermission('quotations.override_rate')) {
                throw new AuthorizationException('Adding a custom line requires item-create and quotation rate-override permissions.');
            }
            $category = MboqCategory::query()->where('is_active', true)->findOrFail($line['category_id']);
            $unit = filled($line['unit_id'] ?? null) ? BillingUnit::query()->where('is_active', true)->findOrFail($line['unit_id']) : null;
            $item = app(\App\Services\MboqCatalogService::class)->saveItem([
                'title' => $line['title'], 'description' => $line['description'] ?? null,
                'category_id' => $category->id, 'unit_id' => $unit?->id,
                'internal_notes' => 'Created from quotation '.$revision->family?->quotation_number.'; rate pending quotation approval.',
            ]);
            $line['mboq_item_id'] = $item->id;
            $line['item_code'] = $item->item_code;
            $line['category_name'] = $category->name;
            $line['category_description'] = $category->description;
            $line['unit_name'] = $unit?->label ?? $unit?->code ?? '';
            $line['rate_approval_status'] = 'pending';
            $prepared[] = $line;
        }

        try {
            $calculation = app(\App\Services\QuotationCalculationService::class)->calculate($prepared, (string) $revision->tax_percent);
        } catch (ValidationException $exception) {
            throw $exception;
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($revision, $calculation, $user, $expectedVersion): void {
            $locked = QuotationRevision::query()->with('lines')->lockForUpdate()->findOrFail($revision->id);
            app(QuotationAccessService::class)->assertMayEditRevision($user, $locked);
            abort_unless(in_array($locked->review_status, ['draft', 'returned'], true), 409, 'This quotation can no longer be edited in place.');
            if ((int) $locked->lock_version !== $expectedVersion) {
                throw ValidationException::withMessages(['lines' => 'This quotation changed in another session. Reload it before saving your edits.']);
            }
            foreach ($calculation['lines'] as $order => $line) {
                $attributes = [
                    'display_order' => $order + 1, 'mboq_item_id' => $line['mboq_item_id'] ?? null,
                    'item_code' => $line['item_code'] ?? null, 'title' => $line['title'],
                    'description' => $line['description'] ?? null, 'category_name' => $line['category_name'] ?? null,
                    'category_description' => $line['category_description'] ?? null, 'unit_name' => $line['unit_name'] ?? null,
                    'rate_approval_status' => $line['rate_approval_status'] ?? 'pending',
                    'quantity' => $line['quantity'], 'selling_rate' => $line['selling_rate'], 'amount' => $line['amount'],
                ];
                if (! empty($line['_stored_id'])) {
                    $stored = $locked->lines->firstWhere('id', (int) $line['_stored_id']);
                    abort_unless($stored, 409, 'A quotation line changed. Reload and try again.');
                    $stored->fill($attributes)->save();
                } else {
                    $locked->lines()->create($attributes);
                }
            }

            $before = ['subtotal' => $locked->subtotal, 'tax_amount' => $locked->tax_amount, 'grand_total' => $locked->grand_total];
            $locked->forceFill([
                'subtotal' => $calculation['subtotal'], 'tax_amount' => $calculation['tax_amount'],
                'grand_total' => $calculation['grand_total'],
                'has_unapproved_rates' => collect($calculation['lines'])->contains(fn (array $line): bool => ($line['rate_approval_status'] ?? 'pending') !== 'approved'),
                'lock_version' => ((int) $locked->lock_version) + 1,
            ])->save();
            app(\App\Services\AuditLogger::class)->record('quotation.lines_updated', $locked, $before, [
                'subtotal' => $locked->subtotal, 'tax_amount' => $locked->tax_amount, 'grand_total' => $locked->grand_total,
                'line_count' => count($calculation['lines']),
            ]);
        });

        $updatedRevision = QuotationRevision::query()->with('lines.mboqItem.category', 'lines.mboqItem.unit')->findOrFail($revision->id);
        $this->revisionLockVersion = (int) $updatedRevision->lock_version;
        $this->loadLines($updatedRevision);
        $this->editing = false;
        $this->showCatalogModal = false;
        $this->dispatch('application-toast', message: 'Quotation items updated.', tone: 'success');

        return null;
    }

    public function render(): mixed
    {
        $revision = QuotationRevision::query()->with('lines')->findOrFail($this->revisionId);
        $access = app(QuotationAccessService::class);
        $access->assertMayView(auth()->user(), $revision);
        $user = auth()->user();
        $canEdit = $access->mayEditRevision($user, $revision);
        $catalogItems = null;
        if ($this->showCatalogModal) {
            $query = MboqItem::query()->with(['category', 'unit', 'latestApprovedRate'])->whereNull('archived_at');
            if (trim($this->catalogSearch) !== '') {
                $term = trim($this->catalogSearch);
                $query->where(fn ($match) => $match->where('item_code', 'like', '%'.$term.'%')->orWhere('title', 'like', '%'.$term.'%')->orWhere('description', 'like', '%'.$term.'%'));
            }
            $catalogItems = $query->orderBy('item_code')->paginate(8, ['*'], 'inline_catalog_page', $this->catalogPage);
            $this->catalogPage = $catalogItems->currentPage();
        }

        return view('livewire.quotation-line-inline-editor', [
            'revision' => $revision,
            'canEdit' => $canEdit,
            'canAddCatalog' => $canEdit && $user->hasPermission('mboq.items.view'),
            'canAddCustom' => $canEdit && $user->hasPermission('mboq.items.create') && $user->hasPermission('quotations.override_rate'),
            'canUpdateCatalog' => $user->hasPermission('mboq.items.update'),
            'catalogItems' => $catalogItems,
            'categories' => MboqCategory::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(),
            'billingUnits' => BillingUnit::query()->where('is_active', true)->orderBy('code')->get(),
        ]);
    }

    private function authorizeRevisionEdit(): void
    {
        $revision = QuotationRevision::query()->findOrFail($this->revisionId);
        app(QuotationAccessService::class)->assertMayEditRevision(auth()->user(), $revision);
    }

    private function loadLines(QuotationRevision $revision): void
    {
        $revision->loadMissing('lines.mboqItem.category', 'lines.mboqItem.unit');
        $units = BillingUnit::query()->where('is_active', true)->get();
        $categories = MboqCategory::query()->where('is_active', true)->get();
        $this->lines = $revision->lines->map(fn ($line): array => [
            'source_line_id' => $line->id,
            'mboq_item_id' => $line->mboq_item_id,
            'item_code' => $line->item_code,
            'category_id' => $categories->first(fn ($category): bool => mb_strtolower($category->name) === mb_strtolower((string) $line->category_name))?->id ?? $line->mboqItem?->category_id,
            'category_name' => $line->category_name,
            'category_description' => $line->category_description,
            'unit_id' => $line->mboqItem?->unit_id ?? $units->first(fn ($unit): bool => mb_strtolower($unit->label) === mb_strtolower((string) $line->unit_name) || mb_strtolower($unit->code) === mb_strtolower((string) $line->unit_name))?->id,
            'title' => $line->title,
            'description' => $line->description,
            'unit_name' => $line->unit_name,
            'quantity' => (string) BigDecimal::of((string) $line->quantity)->toScale(2, RoundingMode::HalfUp),
            'selling_rate' => (string) BigDecimal::of((string) $line->selling_rate)->toScale(2, RoundingMode::HalfUp),
            'rate_approval_status' => $line->rate_approval_status,
            'custom_values' => [],
            'custom_images' => [],
        ])->all();
    }
}
