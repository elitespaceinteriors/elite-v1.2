<?php

namespace App\Livewire;

use App\Exceptions\QuotationDraftConflict;
use App\Models\Client;
use App\Models\MboqItem;
use App\Models\QuotationDraft;
use App\Models\CommercialTemplate;
use App\Models\QuotationNumberSeries;
use App\Services\QuotationDraftService;
use App\Services\QuotationWorkflowService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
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
    public string $catalogSearch = '';
    public string $saveState = 'Saved';
    public string $saveMessage = '';
    public ?int $selectedTemplateId = null;
    public bool $showNewClient = false;
    public ?int $duplicateClientId = null;
    public array $newClient = ['company_name' => '', 'billing_address' => '', 'site_address' => '', 'gstin' => '', 'contact_name' => '', 'contact_email' => '', 'contact_phone' => ''];
    public $customImage;

    public function mount(?int $draftId = null): void
    {
        $user = auth()->user();
        if ($draftId === null) {
            $draft = app(QuotationDraftService::class)->create($user);
        } else {
            $draft = QuotationDraft::query()->findOrFail($draftId);
            app(\App\Services\QuotationAccessService::class)->assertMayEditDraft($user, $draft);
            if ($draft->committed_revision_id !== null) abort(409, 'This quotation is committed and read-only.');
        }
        $this->draftId = $draft->id;
        $this->lockVersion = $draft->lock_version;
        $this->payload = $draft->payload ?: app(QuotationDraftService::class)->emptyPayload();
        $this->payload['lines'] ??= [];
        $this->payload['custom_columns'] ??= [];
        $this->selectedTemplateId = isset($this->payload['commercial_template_id']) ? (int) $this->payload['commercial_template_id'] : null;
    }

    public function updatedPayload(): void
    {
        $this->autosave();
    }

    public function updatedCatalogSearch(): void
    {
        $this->resetPage('catalogPage');
    }

    public function createClientFromDraft(): void
    {
        $user = auth()->user();
        if (! $user->hasPermission('clients.manage')) throw new AuthorizationException('You may not create client records.');
        // Persist current editor values first so creating the client cannot drop draft work.
        $this->autosave();
        if ($this->saveState !== 'Saved') {
            throw ValidationException::withMessages(['draft' => 'Save the current draft before creating a client. The draft has been preserved.']);
        }
        $data = validator($this->newClient, [
            'company_name' => ['required', 'string', 'max:180'],
            'billing_address' => ['nullable', 'string', 'max:5000'],
            'site_address' => ['nullable', 'string', 'max:5000'],
            'gstin' => ['nullable', 'string', 'size:15', 'regex:/^[0-9A-Z]{15}$/'],
            'contact_name' => ['nullable', 'string', 'max:140'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
        ])->validate();
        $companyName = trim($data['company_name']);
        $duplicate = Client::query()->whereRaw('LOWER(company_name) = ?', [mb_strtolower($companyName)])->first();
        if ($duplicate) {
            $this->duplicateClientId = $duplicate->id;
            $this->addError('newClient.company_name', 'A client with this name already exists. You can use the existing record.');
            return;
        }
        $client = DB::transaction(function () use ($user, $data, $companyName): Client {
            $client = Client::query()->create([
                'company_name' => $companyName,
                'billing_address' => $data['billing_address'] ?? null,
                'site_address' => $data['site_address'] ?? null,
                'gstin' => isset($data['gstin']) ? mb_strtoupper($data['gstin']) : null,
                'is_active' => true,
                'created_by' => $user->id,
                'updated_by' => $user->id,
            ]);
            if (filled($data['contact_name'] ?? null) || filled($data['contact_email'] ?? null) || filled($data['contact_phone'] ?? null)) {
                $client->contacts()->create([
                    'name' => trim($data['contact_name'] ?? $companyName),
                    'email' => $data['contact_email'] ?? null,
                    'phone' => $data['contact_phone'] ?? null,
                    'is_primary' => true,
                ]);
            }
            if (class_exists(\App\Services\AuditLogger::class)) app(\App\Services\AuditLogger::class)->record('client.created_from_quotation', $client, [], ['company_name' => $client->company_name]);
            return $client;
        });
        $this->payload['client_id'] = $client->id;
        $this->newClient = ['company_name' => '', 'billing_address' => '', 'site_address' => '', 'gstin' => '', 'contact_name' => '', 'contact_email' => '', 'contact_phone' => ''];
        $this->duplicateClientId = null;
        $this->showNewClient = false;
        $this->autosave();
    }

    public function selectExistingClient(int $clientId): void
    {
        if (! auth()->user()->hasPermission('clients.view') && ! auth()->user()->hasPermission('clients.manage')) throw new AuthorizationException('You may not use client records.');
        $client = Client::query()->where('is_active', true)->findOrFail($clientId);
        $this->payload['client_id'] = $client->id;
        $this->duplicateClientId = null;
        $this->showNewClient = false;
        $this->autosave();
    }

    public function addCatalogItem(int $itemId): void
    {
        $user = auth()->user();
        if (! $user->hasPermission('mboq.items.view')) throw new AuthorizationException();
        $item = MboqItem::query()->with(['category', 'unit'])->whereNull('archived_at')->findOrFail($itemId);
        $this->payload['lines'][] = [
            'mboq_item_id' => $item->id,
            'item_code' => $item->item_code,
            'title' => $item->title,
            'description' => $item->description,
            'category_name' => $item->category?->name,
            'unit_name' => $item->unit?->name ?? $item->unit?->symbol,
            'rate_approval_status' => $item->approval_status,
            'quantity' => '1.0000',
            'selling_rate' => (string) ($item->reviewed_rate ?? $item->historical_rate ?? ''),
            'custom_values' => [],
            'custom_images' => [],
        ];
        $this->autosave();
    }

    public function addCustomLine(): void
    {
        if (! auth()->user()->hasPermission('quotations.override_rate')) throw new AuthorizationException('Custom lines require quotation rate override permission.');
        $this->payload['lines'][] = ['mboq_item_id' => null, 'item_code' => null, 'title' => '', 'description' => '', 'category_name' => '', 'unit_name' => '', 'rate_approval_status' => 'custom', 'quantity' => '1.0000', 'selling_rate' => null, 'custom_values' => [], 'custom_images' => []];
        $this->autosave();
    }

    public function addCustomColumn(string $label, string $type = 'text'): void
    {
        if (! auth()->user()->hasPermission('quotations.edit_own') && ! auth()->user()->hasPermission('quotations.edit_all')) throw new AuthorizationException();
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
            $this->payload['terms'] = '';
            $this->payload['inclusions'] = '';
            $this->payload['exclusions'] = '';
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

    public function uploadCustomImage(int $lineIndex, int $columnIndex): void
    {
        $this->authorizeDraftEdit();
        $this->validate(['customImage' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:max_width=5000,max_height=5000']]);
        $column = $this->payload['custom_columns'][$columnIndex] ?? null;
        if (($column['value_type'] ?? null) !== 'image' || ! isset($this->payload['lines'][$lineIndex])) {
            throw ValidationException::withMessages(['customImage' => 'Choose an image column and line first.']);
        }
        $path = 'private/quotation-drafts/'.$this->draftId.'/'.Str::uuid()->toString().'.jpg';
        $preparedImage = app(\App\Services\PrivateImagePreparationService::class)->prepare($this->customImage);
        if (! Storage::disk('local')->put($path, $preparedImage)) {
            throw ValidationException::withMessages(['customImage' => 'The custom image could not be stored.']);
        }
        $this->payload['lines'][$lineIndex]['custom_images'][$columnIndex] = $path;
        $this->customImage = null;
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

    public function removeCustomColumn(int $index): void
    {
        $this->authorizeDraftEdit();
        if (! isset($this->payload['custom_columns'][$index])) return;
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
            $draft = app(QuotationDraftService::class)->save(auth()->user(), QuotationDraft::query()->findOrFail($this->draftId), $this->lockVersion, $this->payload);
            $this->lockVersion = $draft->lock_version;
            $this->saveState = 'Saved';
            $this->saveMessage = 'Saved at '.$draft->last_saved_at?->timezone(config('app.timezone'))->format('g:i:s A');
            $this->resetErrorBag();
        } catch (QuotationDraftConflict $conflict) {
            $this->saveState = 'Conflict';
            $this->saveMessage = 'Another session saved a newer draft. Reload before continuing.';
        } catch (ValidationException $exception) {
            $this->saveState = 'Needs attention';
            $this->saveMessage = 'Your latest edits are not saved. Correct the highlighted fields and retry.';
            $this->setErrorBag($exception->errors());
        }
    }

    public function saveQuotation(): mixed
    {
        $this->authorizeDraftEdit();
        try {
            $draft = app(QuotationDraftService::class)->save(auth()->user(), QuotationDraft::query()->findOrFail($this->draftId), $this->lockVersion, $this->payload);
            $this->lockVersion = $draft->lock_version;
            $revision = app(\App\Services\QuotationWorkflowService::class)->commitDraft(auth()->user(), $draft, $this->lockVersion);
            return $this->redirect(route('quotations.show', $revision), navigate: true);
        } catch (QuotationDraftConflict $conflict) {
            $this->saveState = 'Conflict';
            $this->saveMessage = 'Another session saved a newer draft. Reload before committing.';
        } catch (ValidationException $exception) {
            $this->setErrorBag($exception->errors());
            $this->saveState = 'Needs attention';
            $this->saveMessage = 'Complete the required fields before saving the quotation.';
        }
        return null;
    }

    public function render(): mixed
    {
        $items = MboqItem::query()->whereNull('archived_at');
        if (! auth()->user()->hasPermission('mboq.items.view')) $items->whereRaw('1 = 0');
        if (trim($this->catalogSearch) !== '') {
            $term = trim($this->catalogSearch);
            $items->where(fn ($query) => $query->where('item_code', 'like', '%'.$term.'%')->orWhere('title', 'like', '%'.$term.'%')->orWhere('description', 'like', '%'.$term.'%'));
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

        return view('livewire.quotation-editor', [
            'clients' => (auth()->user()->hasPermission('clients.view') || auth()->user()->hasPermission('clients.manage')) ? Client::query()->where('is_active', true)->orderBy('company_name')->limit(300)->get() : collect(),
            'commercialTemplates' => CommercialTemplate::query()->where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get(),
            'numberSeries' => QuotationNumberSeries::query()->where('is_active', true)->orderBy('series_name')->get(),
            'existingDuplicateClient' => $this->duplicateClientId ? Client::query()->find($this->duplicateClientId) : null,
            'canCreateClient' => auth()->user()->hasPermission('clients.manage'),
            'catalogItems' => $items->orderBy('item_code')->paginate(8, ['*'], 'catalogPage'),
            'totals' => $preview,
            'lineAmounts' => $lineAmounts,
            'hasUnapprovedRates' => $hasUnapprovedRates,
        ])->layout('components.layouts.app');
    }

    private function authorizeDraftEdit(): void
    {
        app(\App\Services\QuotationAccessService::class)->assertMayEditDraft(auth()->user(), QuotationDraft::query()->findOrFail($this->draftId));
    }
}
