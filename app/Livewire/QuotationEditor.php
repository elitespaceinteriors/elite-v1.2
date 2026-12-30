<?php

namespace App\Livewire;

use App\Exceptions\QuotationDraftConflict;
use App\Models\Client;
use App\Models\BillingUnit;
use App\Models\MboqCategory;
use App\Models\MboqItem;
use App\Models\QuotationDraft;
use App\Models\CommercialTemplate;
use App\Models\QuotationNumberSeries;
use App\Services\QuotationDraftService;
use App\Services\QuotationWorkflowService;
use App\Support\TablePagination;
use App\Support\Utf8Sanitizer;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

class QuotationEditor extends Component
{
    use WithFileUploads;
    use WithPagination;

    #[Locked]
    public int $draftId;

    #[Locked]
    public int $lockVersion = 1;

    public array $payload = [];
    public array $customValues = [];
    public string $catalogSearch = '';
    public string $catalogCategoryFilter = '';
    public string $catalogUnitFilter = '';
    public string $catalogRateState = '';
    #[\Livewire\Attributes\Url(as: 'per_page', except: 10)]
    public int $perPage = 10;
    public ?int $expandedCatalogItemId = null;
    public string $clientSearch = '';
    public string $saveState = 'Saved';
    public string $saveMessage = '';
    public string $completionMode = 'pending';
    public bool $showSubmitConfirmation = false;
    public ?int $selectedTemplateId = null;
    public array $customImages = [];

    public function mount(?int $draftId = null): void
    {
        $user = auth()->user();
        if ($draftId === null) {
            $access = app(\App\Services\QuotationAccessService::class);
            $draft = null;
            $lastOpenedId = session('quotation.last_opened_draft_id');
            if (is_numeric($lastOpenedId)) {
                $candidate = QuotationDraft::query()->whereNull('committed_revision_id')->where('created_by', $user->id)->find((int) $lastOpenedId);
                if ($candidate) {
                    try { $access->assertMayEditDraft($user, $candidate); $draft = $candidate; }
                    catch (AuthorizationException) { /* Ignore drafts no longer accessible. */ }
                }
            }
            if (! $draft) {
                $query = QuotationDraft::query()->whereNull('committed_revision_id')->where('created_by', $user->id);
                $draft = $query->latest('updated_at')->first();
            }
            $draft ??= app(QuotationDraftService::class)->create($user);
        } else {
            $draft = QuotationDraft::query()->findOrFail($draftId);
            app(\App\Services\QuotationAccessService::class)->assertMayEditDraft($user, $draft);
            if ($draft->committed_revision_id !== null) abort(409, 'This quotation is committed and read-only.');
        }
        if ($draft->committed_revision_id === null && $draft->quotation_family_id === null) {
            $draft = app(QuotationDraftService::class)->ensureNumbered($user, $draft);
        }
        $this->draftId = $draft->id;
        session(['quotation.last_opened_draft_id' => $draft->id]);
        $this->lockVersion = $draft->lock_version;
        $this->payload = $draft->payload ?: app(QuotationDraftService::class)->emptyPayload();
        $this->normalizeDecimalPayload(pad: true);
        if ($draft->sourceRevision?->review_status === 'returned') {
            // Returned quotations reopen as editable corrections, ready for an explicit resubmission.
            $this->completionMode = 'completed';
        }
        $this->payload['lines'] ??= [];
        $this->payload['custom_columns'] ??= [];
        $this->hydrateLineReferences();
        $this->customValues = $this->payload['custom_fields'] ?? [];
        $this->selectedTemplateId = isset($this->payload['commercial_template_id']) ? (int) $this->payload['commercial_template_id'] : null;
        if ($this->selectedTemplateId && ! filled($this->payload['terms'] ?? null)) {
            $template = CommercialTemplate::query()->where('is_active', true)->find($this->selectedTemplateId);
            if ($template) {
                $this->payload = app(QuotationDraftService::class)->applyTemplate($this->payload, $template);
            }
        }
        $this->clientSearch = Client::query()->whereKey($this->payload['client_id'] ?? null)->value('company_name') ?? '';
    }

    private function hydrateLineReferences(): void
    {
        $itemIds = collect($this->payload['lines'])->pluck('mboq_item_id')->filter()->map(fn ($id): int => (int) $id)->unique();
        $items = $itemIds->isEmpty() ? collect() : MboqItem::query()->with(['category', 'unit'])->whereIn('id', $itemIds)->get()->keyBy('id');
        $categories = MboqCategory::query()->where('is_active', true)->get(['id', 'name']);
        $units = BillingUnit::query()->where('is_active', true)->get(['id', 'code', 'label']);
        foreach ($this->payload['lines'] as &$line) {
            $item = isset($line['mboq_item_id']) ? $items->get((int) $line['mboq_item_id']) : null;
            if ($item) {
                $line['category_id'] ??= $item->category_id;
                $line['unit_id'] ??= $item->unit_id;
            }
            if (empty($line['category_id']) && filled($line['category_name'] ?? null)) {
                $line['category_id'] = $categories->first(fn ($category): bool => mb_strtolower($category->name) === mb_strtolower($line['category_name']))?->id;
            }
            if (empty($line['unit_id']) && filled($line['unit_name'] ?? null)) {
                $line['unit_id'] = $units->first(fn ($unit): bool => mb_strtolower($unit->label) === mb_strtolower($line['unit_name']) || mb_strtolower($unit->code) === mb_strtolower($line['unit_name']))?->id;
            }
        }
        unset($line);
    }

    private function formatTwoDecimalInput(mixed $value, bool $pad): mixed
    {
        if (! is_scalar($value) || trim((string) $value) === '' || ! is_numeric($value)) return $value;
        $decimal = BigDecimal::of((string) $value);
        if (! $pad && $decimal->getScale() <= 2) return $value;

        return (string) $decimal->toScale(2, RoundingMode::HalfUp);
    }

    /** Without padding, "1" stays "1": Livewire would otherwise write "1.00" into the field the user is still typing in. */
    private function normalizeDecimalPayload(bool $pad = false): void
    {
        $this->payload['tax_percent'] = $this->formatTwoDecimalInput($this->payload['tax_percent'] ?? '0', $pad);
        if (! isset($this->payload['lines']) || ! is_array($this->payload['lines'])) {
            return;
        }
        // Iterate the real array by reference: `$this->payload['lines'] ?? []` would hand the
        // loop a throwaway copy, so the normalized quantity/rate writes below would be discarded.
        foreach ($this->payload['lines'] as &$line) {
            if (! is_array($line)) {
                continue;
            }
            foreach (['quantity', 'selling_rate'] as $field) {
                if (array_key_exists($field, $line)) $line[$field] = $this->formatTwoDecimalInput($line[$field], $pad);
            }
        }
        unset($line);
    }

    public function rendering(): void
    {
        $this->payload = Utf8Sanitizer::clean($this->payload);
        $this->customValues = Utf8Sanitizer::clean($this->customValues);
        $this->catalogSearch = Utf8Sanitizer::clean($this->catalogSearch);
        $this->clientSearch = Utf8Sanitizer::clean($this->clientSearch);
        $this->saveMessage = Utf8Sanitizer::clean($this->saveMessage);
        Utf8Sanitizer::clean(auth()->user());
        $this->normalizeDecimalPayload();
    }

    public function updatedPayload(mixed $value = null, ?string $key = null): void
    {
        if ($key && preg_match('/^lines\.(\d+)\.(category_id|unit_id)$/', $key, $matches)) {
            $index = (int) $matches[1];
            $field = $matches[2];
            if (isset($this->payload['lines'][$index])) {
                if ($field === 'category_id') {
                    $category = MboqCategory::query()->where('is_active', true)->find($value);
                    $this->payload['lines'][$index]['category_name'] = $category?->name ?? '';
                    $this->payload['lines'][$index]['category_description'] = $category?->description;
                } else {
                    $unit = BillingUnit::query()->where('is_active', true)->find($value);
                    $this->payload['lines'][$index]['unit_name'] = $unit?->label ?? $unit?->code ?? '';
                }
            }
        }
        if (array_key_exists('custom_fields', $this->payload)) $this->payload['custom_fields'] = $this->activeCustomValues();
    }

    public function updatedCustomValues(): void
    {
        $this->payload['custom_fields'] = $this->activeCustomValues();
    }

    public function updatedCatalogSearch(): void
    {
        $this->resetPage('catalogPage');
    }

    public function updatedCatalogCategoryFilter(): void
    {
        $this->resetPage('catalogPage');
    }

    public function updatedCatalogUnitFilter(): void
    {
        $this->resetPage('catalogPage');
    }

    public function updatedCatalogRateState(): void
    {
        $this->resetPage('catalogPage');
    }

    public function clearCatalogFilters(): void
    {
        $this->catalogSearch = '';
        $this->catalogCategoryFilter = '';
        $this->catalogUnitFilter = '';
        $this->catalogRateState = '';
        $this->resetPage('catalogPage');
    }

    public function updatedPerPage(): void
    {
        $this->perPage = TablePagination::normalize($this->perPage);
        $this->resetPage('catalogPage');
    }

    public function goToCatalogPage(int $page): void
    {
        $lastPage = MboqItem::query()->whereNull('archived_at')->when(trim($this->catalogSearch) !== '', function ($query): void {
            $term = trim($this->catalogSearch);
            $query->where(fn ($match) => $match->where('item_code', 'like', '%'.$term.'%')->orWhere('title', 'like', '%'.$term.'%')->orWhere('description', 'like', '%'.$term.'%'));
        })->count();
        $lastPage = max(1, (int) ceil($lastPage / TablePagination::normalize($this->perPage)));
        $this->setPage(max(1, min($page, $lastPage)), 'catalogPage');
    }

    public function toggleCatalogItemDetails(int $itemId): void
    {
        $this->expandedCatalogItemId = $this->expandedCatalogItemId === $itemId ? null : $itemId;
    }

    public function updatedClientSearch(string $value): void
    {
        $selectedName = Client::query()->whereKey($this->payload['client_id'] ?? null)->value('company_name');
        if ($selectedName !== null && mb_strtolower(trim($selectedName)) === mb_strtolower(trim($value))) return;

        $this->payload['client_id'] = null;
        $this->resetErrorBag('client_id');
    }

    public function createClientFromSearch(): void
    {
        $this->authorizeDraftEdit();
        $user = auth()->user();
        if (! $user->hasPermission('clients.manage')) throw new AuthorizationException('You may not create client records.');
        $this->resolveClientName($this->clientSearch, true);
    }

    public function selectExistingClient(int $clientId): void
    {
        if (! auth()->user()->hasPermission('clients.view') && ! auth()->user()->hasPermission('clients.manage')) throw new AuthorizationException('You may not use client records.');
        $client = Client::query()->where('is_active', true)->findOrFail($clientId);
        $this->payload['client_id'] = $client->id;
        $this->clientSearch = $client->company_name;
        $this->autosave();
    }

    public function addCatalogItem(int $itemId): void
    {
        $user = auth()->user();
        if (! $user->hasPermission('mboq.items.view')) throw new AuthorizationException();
        $item = MboqItem::query()->with(['category', 'unit', 'latestApprovedRate'])->whereNull('archived_at')->findOrFail($itemId);
        $approvedRate = $item->approvedSellingRate();
        $this->payload['lines'][] = [
            'mboq_item_id' => $item->id,
            'category_id' => $item->category_id,
            'unit_id' => $item->unit_id,
            'item_code' => $item->item_code,
            'title' => $item->title,
            'description' => $item->description,
            'category_name' => $item->category?->name,
            'category_description' => $item->category?->description,
            'unit_name' => $item->unit?->name ?? $item->unit?->symbol,
            'rate_approval_status' => $item->approval_status,
            'quantity' => '1.00',
            'selling_rate' => $approvedRate !== null || $item->historical_rate !== null
                ? number_format((float) ($approvedRate ?? $item->historical_rate), 2, '.', '')
                : '',
            'custom_values' => [],
            'custom_images' => [],
        ];
        $this->autosave();
    }

    public function addCustomLine(): void
    {
        if (! auth()->user()->hasPermission('quotations.override_rate')) throw new AuthorizationException('Custom lines require quotation rate override permission.');
        if (! auth()->user()->hasPermission('mboq.items.create')) throw new AuthorizationException('Creating custom quotation lines also requires permission to create MBOQ items.');
        $this->payload['lines'][] = ['mboq_item_id' => null, 'category_id' => null, 'unit_id' => null, 'item_code' => null, 'title' => '', 'description' => '', 'category_name' => '', 'category_description' => null, 'unit_name' => '', 'rate_approval_status' => 'custom', 'quantity' => '1.00', 'selling_rate' => null, 'custom_values' => [], 'custom_images' => []];
        $this->autosave();
    }

    public function addCustomColumn(string $label, string $type = 'text'): void
    {
        $this->authorizeDraftEdit();
        $validated = validator(['label' => $label, 'type' => $type], ['label' => ['required', 'string', 'max:100'], 'type' => ['required', 'in:text,image']])->validate();
        if (count($this->payload['custom_columns']) >= 12) throw ValidationException::withMessages(['custom_columns' => 'A quotation can have up to 12 custom columns.']);
        $this->payload['custom_columns'][] = ['label' => $validated['label'], 'value_type' => $validated['type']];
        $this->autosave();
    }

    public function selectTemplate(?int $templateId): void
    {
        $this->authorizeDraftEdit();
        if ($templateId === null) {
            $this->payload['commercial_template_id'] = null;
            $this->payload['commercial_template_snapshot'] = null;
        } else {
            $template = CommercialTemplate::query()->where('is_active', true)->findOrFail($templateId);
            $this->payload = app(QuotationDraftService::class)->applyTemplate($this->payload, $template);
        }
        $this->autosave();
    }

    public function updatedSelectedTemplateId(?int $templateId): void
    {
        $this->selectTemplate($templateId);
    }

    public function updatedCustomImages(mixed $image, ?string $key = null): void
    {
        if (! $key || ! preg_match('/^(\d+)\.(\d+)$/', $key, $matches) || ! $image instanceof \Livewire\Features\SupportFileUploads\TemporaryUploadedFile) return;
        $lineIndex = (int) $matches[1];
        $columnIndex = (int) $matches[2];
        $errorKey = "customImages.$lineIndex.$columnIndex";
        $this->authorizeDraftEdit();
        try {
            validator(['image' => $image], ['image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:max_width=5000,max_height=5000']])->validate();
        } catch (ValidationException $exception) {
            $this->resetValidation($errorKey);
            $this->addError($errorKey, collect($exception->errors())->flatten()->first() ?? 'Upload a valid image under 5 MB.');
            unset($this->customImages[$lineIndex][$columnIndex]);
            return;
        }
        $column = $this->payload['custom_columns'][$columnIndex] ?? null;
        if (($column['value_type'] ?? null) !== 'image' || ! isset($this->payload['lines'][$lineIndex])) {
            $this->addError($errorKey, 'Choose an image column and line first.');
            unset($this->customImages[$lineIndex][$columnIndex]);
            return;
        }
        $path = 'private/quotation-drafts/'.$this->draftId.'/'.Str::uuid()->toString().'.jpg';
        try {
            $preparedImage = app(\App\Services\PrivateImagePreparationService::class)->prepare($image);
        } catch (ValidationException $exception) {
            $this->addError($errorKey, collect($exception->errors())->flatten()->first() ?? 'The image could not be prepared.');
            unset($this->customImages[$lineIndex][$columnIndex]);
            return;
        }
        if (! Storage::disk('local')->put($path, $preparedImage)) {
            $this->addError($errorKey, 'The custom image could not be stored.');
            unset($this->customImages[$lineIndex][$columnIndex]);
            return;
        }
        $this->payload['lines'][$lineIndex]['custom_images'][$columnIndex] = $path;
        unset($this->customImages[$lineIndex][$columnIndex]);
        $this->autosave();
        if ($this->saveState !== 'Saved') {
            Storage::disk('local')->delete($path);
            unset($this->payload['lines'][$lineIndex]['custom_images'][$columnIndex]);
            $this->addError($errorKey, 'The image could not be attached because the quotation did not save.');
            return;
        }
        $this->dispatch('quotation-custom-image-saved', lineIndex: $lineIndex, columnIndex: $columnIndex);
    }

    public function removeCustomImage(int $lineIndex, int $columnIndex): void
    {
        $this->authorizeDraftEdit();
        $path = $this->payload['lines'][$lineIndex]['custom_images'][$columnIndex] ?? null;
        $prefix = 'private/quotation-drafts/'.$this->draftId.'/';
        if (is_string($path) && str_starts_with($path, $prefix)) Storage::disk('local')->delete($path);
        unset($this->customImages[$lineIndex][$columnIndex]);
        unset($this->payload['lines'][$lineIndex]['custom_images'][$columnIndex]);
        $this->autosave();
    }

    public function removeLine(int $index): void
    {
        $this->authorizeDraftEdit();
        if (! array_key_exists($index, $this->payload['lines'])) return;
        unset($this->payload['lines'][$index]);
        $this->payload['lines'] = array_values($this->payload['lines']);
        $this->autosave();
    }

    public function duplicateLine(int $index): void
    {
        $this->authorizeDraftEdit();
        if (! isset($this->payload['lines'][$index])) return;
        $copy = $this->payload['lines'][$index];
        $this->payload['lines'][] = $copy;
        $this->autosave();
    }

    public function moveLine(int $index, int $direction): void
    {
        $this->authorizeDraftEdit();
        $target = $index + ($direction < 0 ? -1 : 1);
        if (! isset($this->payload['lines'][$index], $this->payload['lines'][$target])) return;
        [$this->payload['lines'][$index], $this->payload['lines'][$target]] = [$this->payload['lines'][$target], $this->payload['lines'][$index]];
        $this->autosave();
    }

    public function reorderLines(int $from, int $to): void
    {
        $this->authorizeDraftEdit();
        $lines = array_values($this->payload['lines'] ?? []);
        if (! array_key_exists($from, $lines) || ! array_key_exists($to, $lines) || $from === $to) return;
        $line = array_splice($lines, $from, 1)[0];
        array_splice($lines, $to, 0, [$line]);
        $this->payload['lines'] = $lines;
        $this->autosave();
    }

    public function moveCustomColumn(int $index, int $direction): void
    {
        $this->authorizeDraftEdit();
        $target = $index + ($direction < 0 ? -1 : 1);
        if (! isset($this->payload['custom_columns'][$index], $this->payload['custom_columns'][$target])) return;
        [$this->payload['custom_columns'][$index], $this->payload['custom_columns'][$target]] = [$this->payload['custom_columns'][$target], $this->payload['custom_columns'][$index]];
        foreach ($this->payload['lines'] as &$line) {
            foreach (['custom_values', 'custom_images'] as $field) {
                $values = $line[$field] ?? [];
                [$values[$index], $values[$target]] = [$values[$target] ?? null, $values[$index] ?? null];
                if (($values[$index] ?? null) === null) unset($values[$index]);
                if (($values[$target] ?? null) === null) unset($values[$target]);
                $line[$field] = $values;
            }
        }
        unset($line);
        $this->autosave();
    }

    public function reorderCustomColumn(int $from, int $to): void
    {
        $this->authorizeDraftEdit();
        $columns = array_values($this->payload['custom_columns'] ?? []);
        if (! isset($columns[$from], $columns[$to]) || $from === $to) return;
        $order = array_keys($columns);
        $moved = array_splice($order, $from, 1)[0];
        array_splice($order, $to, 0, [$moved]);
        $this->payload['custom_columns'] = array_map(fn (int $oldIndex): array => $columns[$oldIndex], $order);
        foreach ($this->payload['lines'] as &$line) {
            foreach (['custom_values', 'custom_images'] as $field) {
                $old = $line[$field] ?? [];
                $line[$field] = [];
                foreach ($order as $newIndex => $oldIndex) {
                    if (array_key_exists($oldIndex, $old)) $line[$field][$newIndex] = $old[$oldIndex];
                }
            }
        }
        unset($line);
        $this->autosave();
    }

    public function renameCustomColumn(int $index, string $label): void
    {
        $this->authorizeDraftEdit();
        $data = validator(['label' => $label], ['label' => ['required', 'string', 'max:100']])->validate();
        if (! isset($this->payload['custom_columns'][$index])) abort(404);
        $this->payload['custom_columns'][$index]['label'] = trim($data['label']);
        $this->autosave();
    }

    public function updateCategoryDescription(int $lineIndex, ?string $description): void
    {
        $this->authorizeDraftEdit();
        if (! isset($this->payload['lines'][$lineIndex])) abort(404);

        $data = validator(['description' => $description], ['description' => ['nullable', 'string', 'max:10000']])->validate();
        $line = $this->payload['lines'][$lineIndex];
        $categoryName = $line['category_name'] ?: 'Uncategorized';
        foreach ($this->payload['lines'] as &$groupLine) {
            $groupName = $groupLine['category_name'] ?: 'Uncategorized';
            if ($groupName !== $categoryName) continue;
            $groupLine['category_description'] = filled($data['description'] ?? null) ? trim($data['description']) : null;
        }
        unset($groupLine);

        $this->autosave();
    }

    public function removeCustomColumn(int $index): void
    {
        $this->authorizeDraftEdit();
        if (! isset($this->payload['custom_columns'][$index])) return;
        $draftImagePrefix = 'private/quotation-drafts/'.$this->draftId.'/';
        foreach ($this->payload['lines'] as $line) {
            $imagePath = $line['custom_images'][$index] ?? null;
            if (is_string($imagePath) && str_starts_with($imagePath, $draftImagePrefix)) Storage::disk('local')->delete($imagePath);
        }
        array_splice($this->payload['custom_columns'], $index, 1);
        foreach ($this->payload['lines'] as &$line) {
            foreach (['custom_values', 'custom_images'] as $field) {
                $values = [];
                foreach (($line[$field] ?? []) as $key => $value) {
                    $key = (int) $key;
                    if ($key === $index) continue;
                    $values[$key > $index ? $key - 1 : $key] = $value;
                }
                $line[$field] = $values;
            }
        }
        unset($line);
        $this->autosave();
    }

    public function autosave(): void
    {
        try {
            $this->payload = Utf8Sanitizer::clean($this->payload);
            $this->normalizeDecimalPayload();
            $currentDraft = QuotationDraft::query()->findOrFail($this->draftId);
            if ($this->leaveCommittedDraft($currentDraft)) return;

            $draft = app(QuotationDraftService::class)->save(auth()->user(), $currentDraft, $this->lockVersion, $this->payload);
            $this->lockVersion = $draft->lock_version;
            $this->saveState = 'Saved';
            $this->saveMessage = 'Saved at '.$draft->last_saved_at?->timezone(config('app.timezone'))->format('g:i:s A');
            $this->resetErrorBag();
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() !== 409) throw $exception;

            $currentDraft = QuotationDraft::query()->findOrFail($this->draftId);
            if ($this->leaveCommittedDraft($currentDraft)) return;

            $this->saveState = 'Conflict';
            $this->saveMessage = 'Another session saved a newer draft. Reload before continuing.';
            $this->dispatch('application-toast', message: $this->saveMessage, tone: 'error');
        } catch (QuotationDraftConflict $conflict) {
            $this->saveState = 'Conflict';
            $this->saveMessage = 'Another session saved a newer draft. Reload before continuing.';
            $this->dispatch('application-toast', message: $this->saveMessage, tone: 'error');
        } catch (ValidationException $exception) {
            $this->saveState = 'Needs attention';
            $this->saveMessage = 'Your latest edits are not saved. Correct the highlighted fields and retry.';
            $this->setErrorBag($exception->errors());
            $this->dispatch('application-toast', message: collect($exception->errors())->flatten()->first() ?: $this->saveMessage, tone: 'error');
        }
    }

    public function downloadDraftPdf(): mixed
    {
        $user = auth()->user();
        abort_unless($user->hasPermission('quotations.download'), 403);

        $draft = QuotationDraft::query()->findOrFail($this->draftId);
        app(\App\Services\QuotationAccessService::class)->assertMayEditDraft($user, $draft);
        if ($this->leaveCommittedDraft($draft)) return null;

        // Save the latest Livewire form state before building the PDF so it reflects
        // the values currently visible in the editor, even if a field has focus.
        $this->autosave();
        if ($this->saveState !== 'Saved') {
            $this->dispatch('application-toast', message: 'Save the highlighted draft changes before downloading its PDF.', tone: 'error');
            return null;
        }

        $draft = QuotationDraft::query()->findOrFail($this->draftId);
        app(\App\Services\QuotationAccessService::class)->assertMayViewDraft($user, $draft);

        return app(\App\Services\QuotationDraftPdfService::class)->download($draft);
    }

    private function leaveCommittedDraft(QuotationDraft $draft): bool
    {
        if ($draft->committed_revision_id === null) return false;

        $this->saveState = 'Submitted';
        $this->saveMessage = 'This quotation has already been submitted. Opening the saved quotation.';
        $this->redirect(route('quotations.show', $draft->committed_revision_id), navigate: true);

        return true;
    }

    private function persistCurrentDraft(): QuotationDraft
    {
        $this->payload = Utf8Sanitizer::clean($this->payload);
        $this->clientSearch = Utf8Sanitizer::clean($this->clientSearch);
        if (empty($this->payload['client_id']) && filled($this->clientSearch)) {
            $this->resolveClientName($this->clientSearch, true);
            if (empty($this->payload['client_id'])) {
                throw ValidationException::withMessages(['client_id' => 'Choose or create a client before saving.']);
            }
        }
        $this->payload['custom_fields'] = Utf8Sanitizer::clean($this->activeCustomValues());
        $draft = app(QuotationDraftService::class)->save(
            auth()->user(), QuotationDraft::query()->findOrFail($this->draftId), $this->lockVersion, $this->payload,
        );
        $this->lockVersion = $draft->lock_version;
        return $draft;
    }

    public function saveQuotation(): mixed
    {
        $this->normalizeDecimalPayload(pad: true);
        if ($this->completionMode === 'completed') {
            $this->showSubmitConfirmation = true;

            return null;
        }

        return $this->saveAsDraft();
    }

    public function cancelSubmitConfirmation(): void
    {
        $this->showSubmitConfirmation = false;
    }

    public function confirmSubmitQuotation(): mixed
    {
        if ($this->completionMode !== 'completed') {
            $this->showSubmitConfirmation = false;

            return null;
        }

        $this->showSubmitConfirmation = false;

        return $this->submitQuotation();
    }

    public function saveAsDraft(): mixed
    {
        $this->authorizeDraftEdit();
        try {
            $this->persistCurrentDraft();
            $this->saveState = 'Saved';
            $this->saveMessage = 'Draft saved. It has not been submitted for review.';
            $this->dispatch('application-toast', message: 'Quotation saved as draft.', tone: 'success');
        } catch (QuotationDraftConflict $conflict) {
            $this->saveState = 'Conflict';
            $this->saveMessage = 'Another session saved a newer draft. Reload before continuing.';
            $this->dispatch('application-toast', message: $this->saveMessage, tone: 'error');
        } catch (ValidationException $exception) {
            $this->setErrorBag($exception->errors());
            $this->saveState = 'Needs attention';
            $this->saveMessage = 'Correct the highlighted fields and retry.';
            $this->dispatch('application-toast', message: collect($exception->errors())->flatten()->first() ?: $this->saveMessage, tone: 'error');
        }
        return null;
    }

    public function submitQuotation(): mixed
    {
        $this->authorizeDraftEdit();
        try {
            $draft = $this->persistCurrentDraft();
            $workflow = app(QuotationWorkflowService::class);
            $revision = $workflow->commitDraft(auth()->user(), $draft, $this->lockVersion);
            $revision = $workflow->submitForReview(auth()->user(), $revision);
            session()->forget('quotation.last_opened_draft_id');
            return $this->redirect(route('quotations.show', $revision), navigate: true);
        } catch (QuotationDraftConflict $conflict) {
            $this->saveState = 'Conflict';
            $this->saveMessage = 'Another session saved a newer draft. Reload before submitting.';
            $this->dispatch('application-toast', message: $this->saveMessage, tone: 'error');
        } catch (ValidationException $exception) {
            $this->setErrorBag($exception->errors());
            $this->saveState = 'Needs attention';
            $this->saveMessage = 'Complete the required fields before submitting for review.';
            $this->dispatch('application-toast', message: collect($exception->errors())->flatten()->first() ?: $this->saveMessage, tone: 'error');
        }
        return null;
    }

    public function createNewDraft(): mixed
    {
        $this->authorizeDraftEdit();
        try {
            $this->payload = Utf8Sanitizer::clean($this->payload);
            $this->payload['custom_fields'] = Utf8Sanitizer::clean($this->activeCustomValues());
            $draft = app(QuotationDraftService::class)->save(auth()->user(), QuotationDraft::query()->findOrFail($this->draftId), $this->lockVersion, $this->payload);
            $this->lockVersion = $draft->lock_version;
            $newDraft = app(QuotationDraftService::class)->create(auth()->user());
            session(['quotation.last_opened_draft_id' => $newDraft->id]);
            return $this->redirect(route('quotations.draft', $newDraft), navigate: true);
        } catch (QuotationDraftConflict $conflict) {
            $this->dispatch('application-toast', message: 'This draft changed in another session. Reload before creating another draft.', tone: 'error');
        } catch (ValidationException $exception) {
            $this->setErrorBag($exception->errors());
            $this->dispatch('application-toast', message: collect($exception->errors())->flatten()->first() ?: 'The current draft could not be saved.', tone: 'error');
        }
        return null;
    }

    public function render(): mixed
    {
        $this->payload = Utf8Sanitizer::clean($this->payload);
        $this->clientSearch = Utf8Sanitizer::clean($this->clientSearch);
        $this->catalogSearch = Utf8Sanitizer::clean($this->catalogSearch);
        $items = MboqItem::query()->whereNull('archived_at');
        if (! auth()->user()->hasPermission('mboq.items.view')) $items->whereRaw('1 = 0');
        if (trim($this->catalogSearch) !== '') {
            $term = trim($this->catalogSearch);
            $items->where(fn ($query) => $query->where('item_code', 'like', '%'.$term.'%')->orWhere('title', 'like', '%'.$term.'%')->orWhere('description', 'like', '%'.$term.'%'));
        }
        if (ctype_digit($this->catalogCategoryFilter) && (int) $this->catalogCategoryFilter > 0) {
            $items->where('category_id', (int) $this->catalogCategoryFilter);
        }
        if (ctype_digit($this->catalogUnitFilter) && (int) $this->catalogUnitFilter > 0) {
            $items->where('unit_id', (int) $this->catalogUnitFilter);
        }
        if (in_array($this->catalogRateState, ['pending', 'approved', 'rejected'], true)) {
            $items->where('approval_status', $this->catalogRateState);
        }
        $preview = null;
        $lineAmounts = [];
        $hasUnapprovedRates = collect($this->payload['lines'] ?? [])->contains(fn (array $line): bool => ($line['rate_approval_status'] ?? 'custom') !== 'approved');
        try {
            $completeLines = [];
            foreach (($this->payload['lines'] ?? []) as $lineIndex => $line) {
                if (! filled($line['quantity'] ?? null) || ! filled($line['selling_rate'] ?? null) || ! filled($line['title'] ?? null)) continue;
                $completeLines[] = $line;
                $lineAmount = app(\App\Services\QuotationCalculationService::class)->calculate([$line], '0')['lines'][0]['amount'];
                $lineAmounts[$lineIndex] = $lineAmount;
            }
            $preview = app(\App\Services\QuotationCalculationService::class)->calculate($completeLines, (string) ($this->payload['tax_percent'] ?? '0'));
        } catch (\Throwable) {
            // A partial draft has no authoritative totals; its save state remains the source of truth.
        }

        $suggestions = Utf8Sanitizer::clean($this->clientSuggestions());
        $canSearchClients = auth()->user()->hasPermission('clients.view') || auth()->user()->hasPermission('clients.manage');
        $exactClient = $canSearchClients && trim($this->clientSearch) !== '' && Client::query()->where('is_active', true)->whereRaw('LOWER(TRIM(company_name)) = ?', [mb_strtolower(trim($this->clientSearch))])->exists();
        $selectedClientName = $canSearchClients ? Utf8Sanitizer::clean(Client::query()->whereKey($this->payload['client_id'] ?? null)->value('company_name')) : null;
        $numberedDraft = QuotationDraft::query()->with(['family', 'sourceRevision.family'])->find($this->draftId);
        Utf8Sanitizer::clean($numberedDraft);
        $draftNumber = $numberedDraft?->sourceRevision?->family?->quotation_number ?? $numberedDraft?->family?->quotation_number;
        $commercialTemplates = Utf8Sanitizer::clean(CommercialTemplate::query()->where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get());
        $numberSeries = Utf8Sanitizer::clean(QuotationNumberSeries::query()->where('is_active', true)->orderBy('series_name')->get());
        $catalogItems = Utf8Sanitizer::clean($items->with(['category', 'unit', 'latestApprovedRate'])->orderBy('item_code')->paginate(TablePagination::normalize($this->perPage), ['*'], 'catalogPage'));
        $categories = Utf8Sanitizer::clean(MboqCategory::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'description']));
        $billingUnits = Utf8Sanitizer::clean(BillingUnit::query()->where('is_active', true)->orderBy('label')->get(['id', 'code', 'label']));
        $formFields = Utf8Sanitizer::clean(app(\App\Services\ModuleConfigurationService::class)->formFields('quotations'));

        return view('livewire.quotation-editor', [
            'clientSuggestions' => $suggestions,
            'canCreateClient' => auth()->user()->hasPermission('clients.manage'),
            'clientExactMatch' => $exactClient,
            'clientSelectionMatches' => $selectedClientName !== null && mb_strtolower(trim($selectedClientName)) === mb_strtolower(trim($this->clientSearch)),
            'formFields' => $formFields,
            'commercialTemplates' => $commercialTemplates,
            'numberSeries' => $numberSeries,
            'catalogItems' => $catalogItems,
            'totals' => $preview,
            'lineAmounts' => $lineAmounts,
            'hasUnapprovedRates' => $hasUnapprovedRates,
            'draftNumber' => $draftNumber,
            'categories' => $categories,
            'billingUnits' => $billingUnits,
        ])->layout('components.layouts.app');
    }

    private function authorizeDraftEdit(): void
    {
        app(\App\Services\QuotationAccessService::class)->assertMayEditDraft(auth()->user(), QuotationDraft::query()->findOrFail($this->draftId));
    }

    /** @return \Illuminate\Support\Collection<int, Client> */
    private function clientSuggestions(): \Illuminate\Support\Collection
    {
        if (! auth()->user()->hasPermission('clients.view') && ! auth()->user()->hasPermission('clients.manage')) return collect();
        $term = trim($this->clientSearch);
        if ($term === '') return collect();

        return Client::query()->where('is_active', true)
            ->where('company_name', 'like', '%'.$term.'%')
            ->orderBy('company_name')->limit(8)->get(['id', 'company_name']);
    }

    private function resolveClientName(string $name, bool $createIfMissing): void
    {
        if (! auth()->user()->hasPermission('clients.view') && ! auth()->user()->hasPermission('clients.manage')) {
            throw new AuthorizationException('You may not use client records.');
        }
        $validated = validator(['name' => $name], ['name' => ['required', 'string', 'max:180']])->validate();
        $companyName = preg_replace('/\s+/', ' ', trim($validated['name']));
        $canCreate = $createIfMissing && auth()->user()->hasPermission('clients.manage');
        $client = DB::transaction(function () use ($companyName, $canCreate): ?Client {
            $existing = Client::withTrashed()->whereRaw('LOWER(TRIM(company_name)) = ?', [mb_strtolower($companyName)])->lockForUpdate()->first();
            if ($existing) return $existing->is_active && ! $existing->trashed() ? $existing : null;
            if (! $canCreate) return null;

            $record = Client::query()->create([
                'company_name' => $companyName,
                'is_active' => true,
                'created_by' => auth()->id(),
                'updated_by' => auth()->id(),
            ]);
            app(\App\Services\AuditLogger::class)->record('client.created_from_quotation', $record, [], ['company_name' => $record->company_name]);
            return $record;
        });
        if (! $client) {
            $this->addError('client_id', 'A matching client is unavailable, or you do not have permission to create one. Ask an administrator to review the client record.');
            return;
        }

        $this->payload['client_id'] = $client->id;
        $this->clientSearch = $client->company_name;
        $this->resetErrorBag('client_id');
        $this->autosave();
    }

    /** @return array<string, mixed> */
    private function activeCustomValues(): array
    {
        $fields = app(\App\Services\ModuleConfigurationService::class)->fields('quotations');
        $allowed = array_fill_keys(array_keys(array_filter($fields, fn (array $field, string $id): bool => preg_match('/^[a-f0-9]{12}$/', $id) === 1, ARRAY_FILTER_USE_BOTH)), true);
        return array_intersect_key($this->customValues, $allowed);
    }
}
