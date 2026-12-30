<?php

namespace App\Services;

use App\Exceptions\QuotationDraftConflict;
use App\Models\QuotationDraft;
use App\Models\QuotationRevision;
use App\Models\MboqItem;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;

final class QuotationDraftService
{
    public function __construct(private readonly QuotationAccessService $access) {}

    public function create(User $user): QuotationDraft
    {
        $this->access->assertMayCreate($user);
        $payload = $this->emptyPayload();
        $payload['tax_percent'] = (string) app(SettingsService::class)->get('commercial.default_tax_percent');
        $defaultTemplate = \App\Models\CommercialTemplate::query()->where('is_active', true)->where('is_default', true)->first();
        if ($defaultTemplate) $payload = $this->applyTemplate($payload, $defaultTemplate);
        return DB::transaction(function () use ($user, $payload): QuotationDraft {
            $allocation = app(QuotationNumberingService::class)->allocate($payload['series_name']);
            $family = \App\Models\QuotationFamily::query()->create([
                'quotation_number' => $allocation['quotation_number'],
                'quotation_number_series_id' => $allocation['series_id'],
                'created_by' => $user->id,
            ]);

            return QuotationDraft::query()->create([
                'created_by' => $user->id,
                'quotation_family_id' => $family->id,
                'payload' => $payload,
                'lock_version' => 1,
                'last_saved_at' => now(),
            ]);
        });
    }

    /** Assign numbers to drafts created before draft numbering was introduced. */
    public function ensureNumbered(User $user, QuotationDraft $draft): QuotationDraft
    {
        return DB::transaction(function () use ($user, $draft): QuotationDraft {
            $locked = QuotationDraft::query()->lockForUpdate()->findOrFail($draft->id);
            $this->access->assertMayEditDraft($user, $locked);
            if ($locked->quotation_family_id !== null) return $locked;

            if ($locked->source_revision_id !== null) {
                $familyId = QuotationRevision::query()->whereKey($locked->source_revision_id)->value('quotation_family_id');
                $locked->quotation_family_id = $familyId;
            } else {
                $seriesName = $locked->payload['series_name'] ?? 'standard';
                $allocation = app(QuotationNumberingService::class)->allocate($seriesName);
                $family = \App\Models\QuotationFamily::query()->create([
                    'quotation_number' => $allocation['quotation_number'],
                    'quotation_number_series_id' => $allocation['series_id'],
                    'created_by' => $locked->created_by,
                ]);
                $locked->quotation_family_id = $family->id;
            }

            $locked->save();
            return $locked->refresh();
        });
    }

    public function revise(User $user, QuotationRevision $source, ?string $reason = null): QuotationDraft
    {
        $source = QuotationRevision::query()->findOrFail($source->id);
        $this->access->assertMayEditRevision($user, $source);
        if ($source->committed_at === null) abort(409, 'Only a committed quotation can be revised.');
        if (! in_array($source->review_status, ['approved', 'returned'], true)) {
            abort(409, 'A new numbered revision can only be created from an approved quotation.');
        }
        $existingDraft = QuotationDraft::query()->where('source_revision_id', $source->id)->whereNull('committed_revision_id')->first();
        if ($existingDraft) {
            $this->access->assertMayEditDraft($user, $existingDraft);
            return $existingDraft;
        }

        $columns = $source->customColumns()->orderBy('display_order')->get();
        $payload = [
            'client_id' => $source->client_id,
            'project_name' => $source->project_name,
            'location' => $source->location,
            'subject' => $source->subject,
            'reference' => $source->reference,
            'tax_percent' => (string) $source->tax_percent,
            'terms' => $source->terms,
            'inclusions' => $source->inclusions,
            'exclusions' => $source->exclusions,
            'commercial_template_id' => $source->commercial_template_id,
            'commercial_template_snapshot' => $source->commercial_template_snapshot,
            'series_name' => $source->family->numberSeries?->series_name ?? 'standard',
            'internal_notes' => $source->internal_notes,
            'custom_fields' => $source->custom_fields ?? [],
            'revision_reason' => $reason,
            'lines' => $source->lines()->with('customValues')->get()->map(function ($line) use ($columns): array {
                $customValues = [];
                $customImages = [];
                foreach ($line->customValues as $value) {
                    $columnIndex = $columns->search(fn ($column): bool => (int) $column->id === (int) $value->quotation_custom_column_id);
                    if ($columnIndex === false) continue;
                    if ($value->text_value !== null) $customValues[$columnIndex] = $value->text_value;
                    if ($value->private_image_path) $customImages[$columnIndex] = $value->private_image_path;
                }
                return [
                'source_line_id' => $line->id,
                'mboq_item_id' => $line->mboq_item_id,
                'item_code' => $line->item_code,
                'category_id' => $line->mboqItem?->category_id,
                'title' => $line->title,
                'description' => $line->description,
                'category_name' => $line->category_name,
                'category_description' => $line->category_description,
                'unit_name' => $line->unit_name,
                'rate_approval_status' => $line->rate_approval_status,
                'quantity' => (string) $line->quantity,
                'selling_rate' => (string) $line->selling_rate,
                'custom_values' => $customValues,
                'custom_images' => $customImages,
            ];
            })->all(),
            'custom_columns' => $columns->map(fn ($column): array => ['label' => $column->label, 'value_type' => $column->value_type])->all(),
        ];

        $draft = QuotationDraft::query()->create([
            'created_by' => $user->id,
            'quotation_family_id' => $source->quotation_family_id,
            'source_revision_id' => $source->id,
            'client_id' => $source->client_id,
            'payload' => $payload,
            'lock_version' => 1,
            'last_saved_at' => now(),
        ]);
        foreach ($payload['lines'] as $lineIndex => &$line) {
            foreach ($line['custom_images'] as $columnIndex => $oldPath) {
                if (! Storage::disk('local')->exists($oldPath)) {
                    unset($line['custom_images'][$columnIndex]);
                    continue;
                }
                $extension = strtolower(pathinfo($oldPath, PATHINFO_EXTENSION));
                $newPath = 'private/quotation-drafts/'.$draft->id.'/'.Str::uuid()->toString().'.'.$extension;
                if (Storage::disk('local')->copy($oldPath, $newPath)) $line['custom_images'][$columnIndex] = $newPath;
                else unset($line['custom_images'][$columnIndex]);
            }
        }
        unset($line);
        $draft->payload = $payload;
        $draft->save();
        return $draft->refresh();
    }

    public function duplicate(User $user, QuotationRevision $source): QuotationDraft
    {
        $this->access->assertMayView($user, $source);
        $this->access->assertMayCreate($user);
        abort_if($source->committed_at === null, 404);
        $source->loadMissing(['family.numberSeries', 'lines.customValues']);
        $columns = $source->customColumns()->orderBy('display_order')->get();
        $payload = [
            'client_id' => $source->client_id, 'project_name' => $source->project_name,
            'location' => $source->location, 'subject' => $source->subject, 'reference' => $source->reference,
            'tax_percent' => (string) $source->tax_percent, 'terms' => $source->terms,
            'inclusions' => $source->inclusions, 'exclusions' => $source->exclusions,
            'commercial_template_id' => $source->commercial_template_id,
            'commercial_template_snapshot' => $source->commercial_template_snapshot,
            'series_name' => $source->family->numberSeries?->series_name ?? 'standard',
            'internal_notes' => $source->internal_notes, 'custom_fields' => $source->custom_fields ?? [],
            'lines' => $source->lines->map(function ($line) use ($columns): array {
                $customValues = [];
                $customImages = [];
                foreach ($line->customValues as $value) {
                    $columnIndex = $columns->search(fn ($column): bool => (int) $column->id === (int) $value->quotation_custom_column_id);
                    if ($columnIndex === false) continue;
                    if ($value->text_value !== null) $customValues[$columnIndex] = $value->text_value;
                    if ($value->private_image_path) $customImages[$columnIndex] = $value->private_image_path;
                }
                return [
                    'mboq_item_id' => $line->mboq_item_id, 'item_code' => $line->item_code,
                    'title' => $line->title, 'description' => $line->description,
                    'category_name' => $line->category_name, 'category_description' => $line->category_description,
                    'unit_name' => $line->unit_name, 'quantity' => (string) $line->quantity,
                    'selling_rate' => (string) $line->selling_rate, 'rate_approval_status' => $line->rate_approval_status,
                    'custom_values' => $customValues, 'custom_images' => $customImages,
                ];
            })->all(),
            'custom_columns' => $columns->map(fn ($column): array => ['label' => $column->label, 'value_type' => $column->value_type])->all(),
        ];

        $draft = DB::transaction(function () use ($user, $payload, $source): QuotationDraft {
            $allocation = app(QuotationNumberingService::class)->allocate($payload['series_name']);
            $family = \App\Models\QuotationFamily::query()->create([
                'quotation_number' => $allocation['quotation_number'],
                'quotation_number_series_id' => $allocation['series_id'],
                'created_by' => $user->id,
            ]);

            return QuotationDraft::query()->create([
                'created_by' => $user->id, 'quotation_family_id' => $family->id,
                'client_id' => $source->client_id, 'payload' => $payload,
                'lock_version' => 1, 'last_saved_at' => now(),
            ]);
        });
        foreach ($payload['lines'] as $lineIndex => &$line) {
            foreach ($line['custom_images'] as $columnIndex => $oldPath) {
                if (! Storage::disk('local')->exists($oldPath)) { unset($line['custom_images'][$columnIndex]); continue; }
                $extension = strtolower(pathinfo($oldPath, PATHINFO_EXTENSION));
                $newPath = 'private/quotation-drafts/'.$draft->id.'/'.Str::uuid()->toString().'.'.$extension;
                if (Storage::disk('local')->copy($oldPath, $newPath)) $line['custom_images'][$columnIndex] = $newPath;
                else unset($line['custom_images'][$columnIndex]);
            }
        }
        unset($line);
        $draft->forceFill(['payload' => $payload])->save();
        return $draft->refresh();
    }

    public function duplicateDraft(User $user, QuotationDraft $source): QuotationDraft
    {
        $this->access->assertMayViewDraft($user, $source);
        $this->access->assertMayCreate($user);
        abort_if($source->committed_revision_id !== null, 404);
        $payload = $source->payload ?: $this->emptyPayload();
        $payload['lines'] ??= [];
        $seriesName = $payload['series_name'] ?? 'standard';
        $copy = DB::transaction(function () use ($user, $source, $payload, $seriesName): QuotationDraft {
            $locked = QuotationDraft::query()->lockForUpdate()->findOrFail($source->id);
            $this->access->assertMayViewDraft($user, $locked);
            abort_if($locked->committed_revision_id !== null, 404);
            $allocation = app(QuotationNumberingService::class)->allocate($seriesName);
            $family = \App\Models\QuotationFamily::query()->create([
                'quotation_number' => $allocation['quotation_number'],
                'quotation_number_series_id' => $allocation['series_id'],
                'created_by' => $user->id,
                'client_id' => $payload['client_id'] ?? null,
            ]);
            return QuotationDraft::query()->create([
                'created_by' => $user->id, 'quotation_family_id' => $family->id,
                'client_id' => $payload['client_id'] ?? null, 'payload' => $payload,
                'lock_version' => 1, 'last_saved_at' => now(),
            ]);
        });
        foreach ($payload['lines'] as &$line) {
            foreach (($line['custom_images'] ?? []) as $columnIndex => $oldPath) {
                if (! is_string($oldPath) || ! str_starts_with($oldPath, 'private/quotation-drafts/'.$source->id.'/') || ! Storage::disk('local')->exists($oldPath)) {
                    unset($line['custom_images'][$columnIndex]);
                    continue;
                }
                $extension = strtolower(pathinfo($oldPath, PATHINFO_EXTENSION)) ?: 'jpg';
                $newPath = 'private/quotation-drafts/'.$copy->id.'/'.Str::uuid()->toString().'.'.$extension;
                if (Storage::disk('local')->copy($oldPath, $newPath)) $line['custom_images'][$columnIndex] = $newPath;
                else unset($line['custom_images'][$columnIndex]);
            }
        }
        unset($line);
        $copy->forceFill(['payload' => $payload])->save();
        return $copy->refresh();
    }

    /** @param array<string, mixed> $payload */
    public function save(User $user, QuotationDraft $draft, int $expectedVersion, array $payload): QuotationDraft
    {
        $this->access->assertMayEditDraft($user, $draft);
        if ($draft->committed_revision_id !== null) abort(409, 'Committed quotation drafts are immutable.');
        // Livewire updates bypass Laravel's HTTP empty-string normalization.
        // Keep an intentionally blank draft rate nullable so it can be edited
        // without sending an empty string to decimal comparison/calculation.
        if (isset($payload['lines']) && is_array($payload['lines'])) {
            foreach ($payload['lines'] as &$line) {
                if (is_array($line) && (! array_key_exists('selling_rate', $line) || trim((string) $line['selling_rate']) === '')) {
                    $line['selling_rate'] = null;
                }
            }
            unset($line);
        }
        // Revisions store tax with four decimals; drop only insignificant zeros
        // so 18.0000 is accepted while a genuine 18.125 still fails validation.
        if (is_string($payload['tax_percent'] ?? null)) {
            $payload['tax_percent'] = preg_replace('/^(\d+\.\d{2})0+$/', '$1', $payload['tax_percent']);
        }
        $payload['custom_fields'] = app(ModuleConfigurationService::class)->validatedValues(
            'quotations',
            $payload['custom_fields'] ?? [],
            $draft->payload['custom_fields'] ?? [],
            false,
        );
        $validated = Validator::make($payload, $this->rules())->validate();
        $validated = $this->normalizeCatalogLines($user, $draft->id, $validated);

        return DB::transaction(function () use ($user, $draft, $expectedVersion, $validated): QuotationDraft {
            $locked = QuotationDraft::query()->lockForUpdate()->findOrFail($draft->id);
            $this->access->assertMayEditDraft($user, $locked);
            if ($locked->committed_revision_id !== null) abort(409, 'Committed quotation drafts are immutable.');
            if ($locked->lock_version !== $expectedVersion) throw new QuotationDraftConflict($locked->lock_version);

            if ($locked->source_revision_id === null && $locked->quotation_family_id !== null) {
                $currentSeries = $locked->family()->first()?->numberSeries?->series_name;
                if ($currentSeries !== $validated['series_name']) {
                    $allocation = app(QuotationNumberingService::class)->allocate($validated['series_name']);
                    $family = \App\Models\QuotationFamily::query()->create([
                        'quotation_number' => $allocation['quotation_number'],
                        'quotation_number_series_id' => $allocation['series_id'],
                        'created_by' => $user->id,
                    ]);
                    $locked->quotation_family_id = $family->id;
                }
            }
            $locked->payload = $validated;
            $locked->client_id = $validated['client_id'] ?? null;
            $locked->lock_version++;
            $locked->last_saved_at = now();
            $locked->save();
            return $locked->refresh();
        });
    }

    /** @return array<string, mixed> */
    public function emptyPayload(): array
    {
        return ['client_id' => null, 'commercial_template_id' => null, 'commercial_template_snapshot' => null, 'series_name' => 'standard', 'project_name' => '', 'location' => '', 'subject' => '', 'reference' => '', 'tax_percent' => '0', 'terms' => '', 'inclusions' => '', 'exclusions' => '', 'internal_notes' => '', 'custom_fields' => [], 'revision_reason' => '', 'lines' => [], 'custom_columns' => []];
    }

    private function rules(): array
    {
        return [
            'client_id' => ['nullable', 'integer', 'exists:clients,id'],
            'commercial_template_id' => ['nullable', 'integer', 'exists:commercial_templates,id'],
            'commercial_template_snapshot' => ['nullable', 'array'],
            'series_name' => ['required', 'string', 'max:64', 'exists:quotation_number_series,series_name'],
            'project_name' => ['nullable', 'string', 'max:180'],
            'location' => ['nullable', 'string', 'max:180'],
            'subject' => ['nullable', 'string', 'max:240'],
            'reference' => ['nullable', 'string', 'max:120'],
            'tax_percent' => ['required', 'numeric', 'between:0,100', 'decimal:0,2'],
            'terms' => ['nullable', 'string', 'max:20000'],
            'inclusions' => ['nullable', 'string', 'max:20000'],
            'exclusions' => ['nullable', 'string', 'max:20000'],
            'internal_notes' => ['nullable', 'string', 'max:10000'],
            'custom_fields' => ['sometimes', 'array', 'max:30'],
            'custom_fields.*' => ['nullable'],
            'revision_reason' => ['nullable', 'string', 'max:500'],
            // Empty working drafts are valid and must remain saveable; committing
            // still requires at least one complete line in QuotationWorkflowService.
            'lines' => ['present', 'array', 'max:500'],
            'lines.*.mboq_item_id' => ['nullable', 'integer', 'exists:mboq_items,id'],
            'lines.*.source_line_id' => ['nullable', 'integer', 'exists:quotation_lines,id'],
            'lines.*.item_code' => ['nullable', 'string', 'max:80'],
            'lines.*.title' => ['nullable', 'string', 'max:240'],
            'lines.*.description' => ['nullable', 'string', 'max:10000'],
            'lines.*.category_name' => ['nullable', 'string', 'max:120'],
            'lines.*.category_description' => ['nullable', 'string', 'max:10000'],
            'lines.*.category_id' => ['nullable', 'integer', 'exists:mboq_categories,id'],
            'lines.*.unit_id' => ['nullable', 'integer', 'exists:billing_units,id'],
            'lines.*.unit_name' => ['nullable', 'string', 'max:40'],
            'lines.*.rate_approval_status' => ['nullable', 'string', 'max:24'],
            'lines.*.quantity' => ['nullable', 'numeric', 'gt:0', 'decimal:0,2'],
            'lines.*.selling_rate' => ['nullable', 'numeric', 'gte:0', 'decimal:0,2'],
            'lines.*.custom_values' => ['sometimes', 'array'],
            'lines.*.custom_values.*' => ['nullable', 'string', 'max:2000'],
            'custom_columns' => ['present', 'array', 'max:12'],
            'custom_columns.*.label' => ['required', 'string', 'max:100'],
            'custom_columns.*.value_type' => ['required', 'in:text,image'],
            'lines.*.custom_images' => ['sometimes', 'array'],
            'lines.*.custom_images.*' => ['nullable', 'string', 'max:500'],
        ];
    }

    private function normalizeCatalogLines(User $user, int $draftId, array $payload): array
    {
        $draft = QuotationDraft::query()->with('sourceRevision.lines')->findOrFail($draftId);
        $sourceRevision = $draft->sourceRevision;
        foreach ($payload['lines'] as $index => &$line) {
            foreach (($line['custom_values'] ?? []) as $value) {
                if (is_string($value) && str_starts_with($value, 'private/')) {
                    throw ValidationException::withMessages(['lines' => 'Image values must be uploaded through the private quotation image action.']);
                }
            }
            foreach (($line['custom_images'] ?? []) as $path) {
                $expectedPrefix = 'private/quotation-drafts/'.$draftId.'/';
                if ($path !== null && (! str_starts_with($path, $expectedPrefix) || ! Storage::disk('local')->exists($path))) {
                    throw ValidationException::withMessages(['lines' => 'A custom image path is invalid or does not belong to this draft.']);
                }
            }
            $sourceLine = null;
            if (! empty($line['source_line_id'])) {
                $sourceLine = $sourceRevision?->lines->firstWhere('id', (int) $line['source_line_id']);
                if (! $sourceLine || (int) $sourceLine->mboq_item_id !== (int) ($line['mboq_item_id'] ?? 0)) {
                    throw ValidationException::withMessages(["lines.$index" => 'The source quotation line does not match this draft.']);
                }
                $sourceRate = $sourceLine->selling_rate;
                $sameSourceRate = $line['selling_rate'] !== null && $sourceRate !== null
                    && BigDecimal::of((string) $line['selling_rate'])->toScale(4, RoundingMode::Unnecessary)
                        ->isEqualTo(BigDecimal::of((string) $sourceRate)->toScale(4, RoundingMode::Unnecessary));
                if (! $sameSourceRate && ! $user->hasPermission('quotations.override_rate')) {
                    throw ValidationException::withMessages(["lines.$index.selling_rate" => 'Changing a committed quotation rate requires rate override permission.']);
                }
                $line['rate_approval_status'] = $sameSourceRate ? $sourceLine->rate_approval_status : 'quote_override';
                continue;
            }
            if (empty($line['mboq_item_id'])) {
                $line['rate_approval_status'] = 'custom';
                if (! $user->hasPermission('quotations.override_rate')) {
                    throw ValidationException::withMessages(["lines.$index" => 'Custom quotation lines require permission to override catalog rates.']);
                }
                continue;
            }

            $item = MboqItem::query()->with(['category', 'unit', 'latestApprovedRate'])->findOrFail($line['mboq_item_id']);
            if ($item->archived_at !== null) throw ValidationException::withMessages(["lines.$index.mboq_item_id" => 'Archived items cannot be added to a quotation.']);
            $approvedRate = $item->approvedSellingRate();
            $snapshotRate = $approvedRate ?? $item->historical_rate;
            $matchesCurrentSnapshot = $snapshotRate !== null && $line['selling_rate'] !== null
                && BigDecimal::of((string) $line['selling_rate'])->toScale(4, RoundingMode::Unnecessary)
                    ->isEqualTo(BigDecimal::of((string) $snapshotRate)->toScale(4, RoundingMode::Unnecessary));
            if ($line['selling_rate'] !== null && ! $matchesCurrentSnapshot) {
                if (! $user->hasPermission('quotations.override_rate')) {
                    throw ValidationException::withMessages(["lines.$index.selling_rate" => 'A quotation-specific rate requires the override-rate permission.']);
                }
            }
            $line['item_code'] = $item->item_code;
            $line['category_name'] = $item->category?->name;
            if (! array_key_exists('category_description', $line)) $line['category_description'] = $item->category?->description;
            if (! $user->hasPermission('quotations.override_rate')) {
                $line['title'] = $item->title;
                $line['description'] = $item->description;
                $line['unit_name'] = $item->unit?->name ?? $item->unit?->symbol;
            }
            $line['rate_approval_status'] = $matchesCurrentSnapshot ? (string) $item->approval_status : ($line['selling_rate'] === null ? (string) $item->approval_status : 'quote_override');
        }
        unset($line);
        return $payload;
    }

    /** @param array<string, mixed> $payload @return array<string, mixed> */
    public function applyTemplate(array $payload, \App\Models\CommercialTemplate $template): array
    {
        $payload['commercial_template_id'] = $template->id;
        $payload['commercial_template_snapshot'] = ['name' => $template->name, 'terms' => $template->terms, 'inclusions' => $template->inclusions, 'exclusions' => $template->exclusions];
        $payload['terms'] = $template->terms ?? '';
        $payload['inclusions'] = $template->inclusions ?? '';
        $payload['exclusions'] = $template->exclusions ?? '';
        return $payload;
    }
}
