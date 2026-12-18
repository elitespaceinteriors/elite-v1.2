<?php

namespace App\Services;

use App\Models\Client;
use App\Models\QuotationCustomColumn;
use App\Models\QuotationFamily;
use App\Models\QuotationLine;
use App\Models\QuotationRevision;
use App\Models\QuotationStatusHistory;
use App\Models\QuotationDraft;
use App\Models\MboqItem;
use App\Models\MboqCategory;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class QuotationWorkflowService
{
    public function __construct(
        private readonly QuotationAccessService $access,
        private readonly QuotationCalculationService $calculator,
        private readonly QuotationNumberingService $numbering,
        private readonly QuotationApprovalPolicy $approvalPolicy,
    ) {}

    public function commitDraft(User $user, QuotationDraft $draft, int $expectedVersion): QuotationRevision
    {
        $this->access->assertMayEditDraft($user, $draft);
        return DB::transaction(function () use ($user, $draft, $expectedVersion): QuotationRevision {
            $locked = QuotationDraft::query()->lockForUpdate()->findOrFail($draft->id);
            $this->access->assertMayEditDraft($user, $locked);
            if ($locked->committed_revision_id !== null) return QuotationRevision::query()->with(['lines', 'family'])->findOrFail($locked->committed_revision_id);
            if ($locked->lock_version !== $expectedVersion) abort(409, 'This draft changed in another session. Reload it before saving.');
            if (! $locked->client_id) throw ValidationException::withMessages(['client_id' => 'Select a client before saving a quotation.']);

            $payload = $locked->payload;
            $moduleConfiguration = app(ModuleConfigurationService::class);
            $storedCustomFields = $payload['custom_fields'] ?? [];
            $activeCustomFields = array_fill_keys(array_keys($moduleConfiguration->fields('quotations')), true);
            $payload['custom_fields'] = $moduleConfiguration->validatedValues(
                'quotations',
                array_intersect_key($storedCustomFields, $activeCustomFields),
                $storedCustomFields,
                true,
            );
            if (empty($payload['lines'])) throw ValidationException::withMessages(['lines' => 'Add at least one line before saving the quotation.']);
            $quotationRules = [
                'client_id' => ['required', 'integer', 'exists:clients,id'],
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
                'lines' => ['required', 'array', 'min:1', 'max:500'],
                'lines.*.mboq_item_id' => ['nullable', 'integer', 'exists:mboq_items,id'],
                'lines.*.category_id' => ['nullable', 'integer', 'exists:mboq_categories,id'],
                'lines.*.source_line_id' => ['nullable', 'integer', 'exists:quotation_lines,id'],
                'lines.*.item_code' => ['nullable', 'string', 'max:80'],
                'lines.*.title' => ['required', 'string', 'max:240'],
                'lines.*.description' => ['nullable', 'string', 'max:10000'],
                'lines.*.category_name' => ['nullable', 'string', 'max:120'],
                'lines.*.category_description' => ['nullable', 'string', 'max:10000'],
                'lines.*.unit_name' => ['nullable', 'string', 'max:40'],
                'lines.*.rate_approval_status' => ['nullable', 'string', 'max:24'],
                'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
                'lines.*.selling_rate' => ['required', 'numeric', 'gte:0', 'decimal:0,2'],
                'lines.*.custom_values' => ['sometimes', 'array'],
                'lines.*.custom_values.*' => ['nullable', 'string', 'max:2000'],
                'lines.*.custom_images' => ['sometimes', 'array'],
                'lines.*.custom_images.*' => ['nullable', 'string', 'max:500'],
                'custom_columns' => ['present', 'array', 'max:12'],
                'custom_columns.*.label' => ['required', 'string', 'max:100'],
                'custom_columns.*.value_type' => ['required', 'in:text,image'],
            ];
            foreach ($moduleConfiguration->formFields('quotations') as $fieldId => $field) {
                if (! $field['required'] || $fieldId === 'client' || preg_match('/^[a-f0-9]{12}$/', (string) $fieldId)) continue;
                $property = match ($fieldId) {
                    'project_name', 'location', 'subject', 'reference', 'terms', 'internal_notes' => $fieldId,
                    default => null,
                };
                if ($property !== null && isset($quotationRules[$property])) {
                    $quotationRules[$property][0] = 'required';
                }
            }
            $payload = Validator::make($payload, $quotationRules)->validate();
            foreach ($payload['lines'] as $index => &$line) {
                if (! empty($line['mboq_item_id'])) {
                    // The quotation editor lets users correct a catalog item's category.
                    // Keep the master item and the saved quotation snapshot in sync.
                    if (filled($line['category_id'] ?? null)) {
                        $category = MboqCategory::query()->where('is_active', true)->find($line['category_id']);
                        if (! $category) {
                            throw ValidationException::withMessages(["lines.$index.category_id" => 'Choose an active category for this item.']);
                        }
                        $item = MboqItem::query()->whereNull('archived_at')->findOrFail($line['mboq_item_id']);
                        if ((int) ($item->category_id ?? 0) !== (int) $category->id) {
                            if (! $user->hasPermission('mboq.items.update')) {
                                throw new AuthorizationException('You may not change the category of a master BOQ item.');
                            }
                            app(MboqCatalogService::class)->saveItem(['category_id' => $category->id], $item);
                        }
                        $line['category_name'] = $category->name;
                        if (! array_key_exists('category_description', $line)) $line['category_description'] = $category->description;
                    }
                    continue;
                }
                if (! $user->hasPermission('mboq.items.create') || ! $user->hasPermission('quotations.override_rate')) {
                    throw ValidationException::withMessages(["lines.$index" => 'Saving a custom line as an MBOQ item requires item-create and quotation rate-override permissions.']);
                }
                // Older or concurrently submitted editor state may contain the selected category name
                // without its ID. Resolve that selection before rejecting the custom line.
                if (! filled($line['category_id'] ?? null) && filled($line['category_name'] ?? null)) {
                    $categoryName = mb_strtolower(trim((string) $line['category_name']));
                    $line['category_id'] = \App\Models\MboqCategory::query()
                        ->where('is_active', true)
                        ->whereRaw('LOWER(name) = ?', [$categoryName])
                        ->value('id');
                }
                if (! filled($line['category_id'] ?? null)) {
                    throw ValidationException::withMessages(["lines.$index.category_id" => 'Choose a category for each custom item before saving the quotation.']);
                }
                $category = \App\Models\MboqCategory::query()->where('is_active', true)->find($line['category_id']);
                if (! $category) throw ValidationException::withMessages(["lines.$index.category_id" => 'Choose an active category for this custom item.']);
                $unit = filled($line['unit_id'] ?? null) ? \App\Models\BillingUnit::query()->where('is_active', true)->find($line['unit_id']) : null;
                $item = app(MboqCatalogService::class)->saveItem([
                    'title' => $line['title'], 'description' => $line['description'] ?? null,
                    'category_id' => $category->id, 'unit_id' => $unit?->id,
                    'internal_notes' => 'Created from quotation '.$locked->family?->quotation_number.'; rate pending quotation approval.',
                ]);
                $line['mboq_item_id'] = $item->id;
                $line['item_code'] = $item->item_code;
                $line['category_name'] = $category->name;
                if (! array_key_exists('category_description', $line)) $line['category_description'] = $category->description;
                $line['unit_name'] = $unit?->label ?? $unit?->code ?? '';
                $line['rate_approval_status'] = 'pending';
            }
            unset($line);
            $client = Client::query()->findOrFail($locked->client_id);
            $calc = $this->calculator->calculate($payload['lines'], (string) ($payload['tax_percent'] ?? '0'));

            $mboqItemIds = collect($calc['lines'])->pluck('mboq_item_id')->filter()->map(fn ($id): int => (int) $id)->unique()->sort()->values();
            $mboqItems = $mboqItemIds->isEmpty()
                ? collect()
                : MboqItem::query()->with('latestApprovedRate')->whereIn('id', $mboqItemIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            foreach ($calc['lines'] as $index => $line) {
                if (empty($line['mboq_item_id'])) continue;
                $item = $mboqItems->get((int) $line['mboq_item_id']);
                if (! $item || $item->archived_at !== null) {
                    throw ValidationException::withMessages(["lines.$index.mboq_item_id" => 'This catalog item is no longer available. Refresh the quotation and try again.']);
                }
                $currentApprovedRate = $item->approvedSellingRate();
                $rateIsUnchanged = $currentApprovedRate !== null
                    && \Brick\Math\BigDecimal::of((string) $currentApprovedRate)->isEqualTo((string) $line['selling_rate']);
                if ($item->rate_locked && ! $rateIsUnchanged) {
                    throw ValidationException::withMessages(["lines.$index.mboq_item_id" => 'This catalog item has a manually locked rate. Unlock it before saving a quotation that changes its approved rate.']);
                }
            }

            $source = $locked->sourceRevision;
            if ($source) {
                $source = QuotationRevision::query()->lockForUpdate()->findOrFail($source->id);
                $this->access->assertMayEditRevision($user, $source);
                $family = QuotationFamily::query()->lockForUpdate()->findOrFail($source->quotation_family_id);
                if ($source->review_status === 'returned') {
                    // A returned quotation is corrected and resubmitted as the same revision.
                    $revisionNumber = (int) $source->revision_number;
                } elseif ($source->review_status === 'approved') {
                    // Only an approved quotation may start a newly numbered revision.
                    $revisionNumber = ((int) $family->revisions()->max('revision_number')) + 1;
                } else {
                    abort(409, 'A new numbered revision can only be created from an approved quotation.');
                }
                $family->client_id = $client->id;
                $family->save();
            } elseif ($locked->quotation_family_id !== null) {
                $family = QuotationFamily::query()->lockForUpdate()->findOrFail($locked->quotation_family_id);
                $family->client_id = $client->id;
                $family->save();
                $revisionNumber = 0;
            } else {
                $this->access->assertMayCreate($user);
                $allocation = $this->numbering->allocate($payload['series_name'] ?? 'standard');
                $family = QuotationFamily::query()->create([
                    'quotation_number' => $allocation['quotation_number'],
                    'quotation_number_series_id' => $allocation['series_id'],
                    'client_id' => $client->id,
                    'created_by' => $user->id,
                ]);
                $revisionNumber = 0;
            }

            $revisionAttributes = [
                'client_id' => $client->id,
                'commercial_template_id' => $payload['commercial_template_id'] ?? null,
                'commercial_template_snapshot' => $payload['commercial_template_snapshot'] ?? null,
                'client_snapshot' => $this->clientSnapshot($client),
                'project_name' => $payload['project_name'] ?? null,
                'location' => $payload['location'] ?? null,
                'subject' => $payload['subject'] ?? null,
                'reference' => $payload['reference'] ?? null,
                'quotation_date' => now()->toDateString(),
                'tax_percent' => (string) ($payload['tax_percent'] ?? '0'),
                'commercial_status' => 'Prepared',
                'review_status' => 'draft',
                'terms' => $payload['terms'] ?? null,
                'inclusions' => $payload['inclusions'] ?? null,
                'exclusions' => $payload['exclusions'] ?? null,
                'internal_notes' => $payload['internal_notes'] ?? null,
                'custom_fields' => $payload['custom_fields'] ?? [],
                'prepared_by' => $user->id,
                'revision_reason' => $payload['revision_reason'] ?? null,
                'subtotal' => $calc['subtotal'],
                'tax_amount' => $calc['tax_amount'],
                'grand_total' => $calc['grand_total'],
                'has_unapproved_rates' => collect($calc['lines'])->contains(fn (array $line): bool => ($line['rate_approval_status'] ?? 'custom') !== 'approved'),
                'committed_at' => now(),
            ];

            if ($source?->review_status === 'returned') {
                $revision = QuotationRevision::query()->lockForUpdate()->findOrFail($source->id);
                if ($revision->lines()->whereHas('rateHistory')->exists()) {
                    abort(409, 'This returned quotation has linked rate history and cannot be replaced in place.');
                }
                $revision->lines()->delete();
                $revision->customColumns()->delete();
                $revision->fill($revisionAttributes);
                $revision->review_status = 'draft';
                $revision->reviewed_by = null;
                $revision->reviewed_at = null;
                $revision->reviewer_comment = null;
                $revision->save();
                $revision->history()->create([
                    'status_type' => 'review',
                    'from_status' => 'returned',
                    'to_status' => 'draft',
                    'changed_by' => $user->id,
                    'remark' => filled($payload['revision_reason'] ?? null) ? $payload['revision_reason'] : 'Returned quotation corrected and saved as the same revision.',
                ]);
            } else {
                $revision = QuotationRevision::query()->create($revisionAttributes + [
                    'quotation_family_id' => $family->id,
                    'revision_number' => $revisionNumber,
                    'source_revision_id' => $source?->id,
                ]);
                $revision->history()->create(['status_type' => 'review', 'from_status' => null, 'to_status' => 'draft', 'changed_by' => $user->id, 'remark' => 'Committed quotation snapshot.']);
            }

            foreach ($calc['lines'] as $order => $line) {
                $savedLine = $revision->lines()->create([
                    'display_order' => $order + 1,
                    'mboq_item_id' => $line['mboq_item_id'] ?? null,
                    'item_code' => $line['item_code'] ?? null,
                    'title' => $line['title'],
                    'description' => $line['description'] ?? null,
                    'category_name' => $line['category_name'] ?? null,
                    'category_description' => $line['category_description'] ?? null,
                    'unit_name' => $line['unit_name'] ?? null,
                    'rate_approval_status' => $line['rate_approval_status'] ?? 'custom',
                    'quantity' => $line['quantity'],
                    'selling_rate' => $line['selling_rate'],
                    'amount' => $line['amount'],
                ]);

            }

            foreach (($payload['custom_columns'] ?? []) as $order => $column) {
                // Preserve declared custom columns independently from line values.
                $revision->customColumns()->create(['label' => $column['label'], 'value_type' => $column['value_type'], 'display_order' => $order + 1]);
            }

            // Text custom values are persisted after the column records exist.
            $columns = $revision->customColumns()->orderBy('display_order')->get();
            foreach ($revision->lines as $lineIndex => $savedLine) {
                foreach (($payload['lines'][$lineIndex]['custom_values'] ?? []) as $columnIndex => $value) {
                    $column = $columns->get((int) $columnIndex);
                    if ($column && $column->value_type === 'text') {
                        $savedLine->customValues()->updateOrCreate(
                            ['quotation_custom_column_id' => $column->id],
                            ['text_value' => (string) $value],
                        );
                    }
                }
                foreach (($payload['lines'][$lineIndex]['custom_images'] ?? []) as $columnIndex => $imagePath) {
                    $column = $columns->get((int) $columnIndex);
                    if ($column && $column->value_type === 'image' && is_string($imagePath)
                        && str_starts_with($imagePath, 'private/quotation-drafts/'.$locked->id.'/')
                        && Storage::disk('local')->exists($imagePath)) {
                        $savedLine->customValues()->updateOrCreate(
                            ['quotation_custom_column_id' => $column->id],
                            ['private_image_path' => $imagePath],
                        );
                    }
                }
            }

            $locked->committed_revision_id = $revision->id;
            $locked->save();
            $this->audit('quotation.committed', $revision, [], ['revision_number' => $revisionNumber, 'grand_total' => $calc['grand_total'], 'has_unapproved_rates' => $revision->has_unapproved_rates]);
            return $revision->load(['family', 'lines', 'customColumns']);
        });
    }

    public function submitForReview(User $user, QuotationRevision $revision): QuotationRevision
    {
        return DB::transaction(function () use ($user, $revision): QuotationRevision {
            $locked = QuotationRevision::query()->lockForUpdate()->findOrFail($revision->id);
            $this->access->assertMayModifyRevision($user, $locked);
            $isOwner = (int) $locked->prepared_by === (int) $user->id
                && ($user->hasPermission('quotations.edit_own') || $user->hasPermission('quotations.edit_all'));
            $isSharedEditor = $this->access->mayEditRevision($user, $locked);
            if (! $isOwner && ! $isSharedEditor) throw new AuthorizationException('You may not submit this quotation.');
            if ($locked->review_status !== 'draft') abort(409, 'Only a draft quotation can be submitted for review.');
            $this->changeReviewStatus($user, $locked, 'submitted');
            return $locked->refresh();
        });
    }

    public function approve(User $user, QuotationRevision $revision, ?string $comment = null): QuotationRevision
    {
        return DB::transaction(function () use ($user, $revision, $comment): QuotationRevision {
            $locked = QuotationRevision::query()->with(['lines', 'family'])->lockForUpdate()->findOrFail($revision->id);
            $this->access->assertMayView($user, $locked);
            $this->access->assertMayModifyRevision($user, $locked);
            $this->approvalPolicy->assertMayApprove($user, $locked);
            if ($locked->review_status !== 'submitted') abort(409, 'Only a submitted quotation can be approved.');
            $locked->review_status = 'approved';
            $locked->reviewed_by = $user->id;
            $locked->reviewed_at = now();
            $locked->reviewer_comment = $comment;
            $locked->save();
            $mboqItemIds = $locked->lines->pluck('mboq_item_id')->filter()->map(fn ($id): int => (int) $id)->unique()->sort()->values();
            $items = $mboqItemIds->isEmpty() ? collect() : MboqItem::query()->with('latestApprovedRate')->whereIn('id', $mboqItemIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $currentRates = $items->mapWithKeys(fn (MboqItem $item): array => [$item->id => $item->approvedSellingRate()]);
            foreach ($locked->lines as $line) {
                if (! $line->mboq_item_id) continue;
                $item = $items->get((int) $line->mboq_item_id);
                if (! $item || $item->archived_at !== null) continue;
                $previousRate = $currentRates->get($item->id);
                $sameRate = $previousRate !== null && \Brick\Math\BigDecimal::of((string) $previousRate)->isEqualTo((string) $line->selling_rate);
                if ($item->rate_locked && ! $sameRate) {
                    throw ValidationException::withMessages(['approval' => "Item {$item->item_code} has a manually locked rate that differs from this quotation."]);
                }
                $previousStatus = $item->approval_status;
                if (! $sameRate || $previousStatus !== 'approved') {
                    $item->forceFill(['reviewed_rate' => $line->selling_rate, 'approval_status' => 'approved', 'updated_by' => $user->id])->save();
                    $rateHistory = $item->rates()->create([
                        'rate_type' => 'reviewed', 'previous_rate' => $previousRate, 'new_rate' => $line->selling_rate,
                        'quotation_line_id' => $line->id, 'effective_date' => now()->toDateString(), 'review_status' => 'approved',
                        'reason' => 'Approved with quotation '.$locked->family->quotation_number.'-R'.$locked->revision_number.'.',
                        'changed_by' => $user->id, 'reviewed_by' => $user->id, 'reviewed_at' => now(),
                    ]);
                    app(AuditLogger::class)->record('mboq.reviewed_rate.approved_from_quotation', $item,
                        ['reviewed_rate' => $previousRate, 'approval_status' => $previousStatus],
                        ['reviewed_rate' => $item->reviewed_rate, 'approval_status' => 'approved', 'quotation_line_id' => $line->id, 'rate_history_id' => $rateHistory->id]);
                }
                if ($line->rate_approval_status !== 'approved') {
                    $line->rate_approval_status = 'approved';
                    $line->save();
                }
                $currentRates->put($item->id, (string) $line->selling_rate);
            }
            $hasUnapprovedRates = $locked->lines->contains(fn (QuotationLine $line): bool => $line->rate_approval_status !== 'approved');
            $locked->has_unapproved_rates = $hasUnapprovedRates;
            $locked->save();
            $warning = $hasUnapprovedRates ? 'Warning: quotation approved with unapproved or custom rates.' : null;
            $locked->history()->create(['status_type' => 'review', 'from_status' => 'submitted', 'to_status' => 'approved', 'changed_by' => $user->id, 'remark' => trim(($comment ?? '').' '.$warning) ?: null]);
            $this->audit('quotation.approved', $locked, ['review_status' => 'submitted'], ['review_status' => 'approved', 'has_unapproved_rates' => $hasUnapprovedRates]);
            return $locked->refresh();
        });
    }

    public function returnForCorrection(User $user, QuotationRevision $revision, string $comment): QuotationRevision
    {
        if (! $user->hasPermission('quotations.review')) throw new AuthorizationException('You may not review quotations.');
        if (trim($comment) === '') throw ValidationException::withMessages(['comment' => 'A review comment is required.']);
        return DB::transaction(function () use ($user, $revision, $comment): QuotationRevision {
            $locked = QuotationRevision::query()->lockForUpdate()->findOrFail($revision->id);
            $this->access->assertMayView($user, $locked);
            $this->access->assertMayModifyRevision($user, $locked);
            if ($locked->review_status !== 'submitted') abort(409, 'Only a submitted quotation can be returned.');
            $from = $locked->review_status;
            $locked->review_status = 'returned';
            $locked->reviewed_by = $user->id;
            $locked->reviewed_at = now();
            $locked->reviewer_comment = $comment;
            $locked->save();
            $locked->history()->create(['status_type' => 'review', 'from_status' => $from, 'to_status' => 'returned', 'changed_by' => $user->id, 'remark' => $comment]);
            $this->audit('quotation.returned', $locked, ['review_status' => $from], ['review_status' => 'returned']);
            return $locked->refresh();
        });
    }

    public function markPoReceived(User $user, QuotationRevision $revision): QuotationRevision
    {
        abort_if(app(ModuleConfigurationService::class)->isEnabled('purchase_orders'), 409, 'Record the customer PO details through the Purchase Orders module.');
        return DB::transaction(function () use ($user, $revision): QuotationRevision {
            $locked = QuotationRevision::query()->lockForUpdate()->findOrFail($revision->id);
            $this->access->assertMayView($user, $locked);
            $this->access->assertMayModifyRevision($user, $locked);
            $isOwner = (int) $locked->family()->value('created_by') === (int) $user->id;
            $isReviewer = ($user->hasPermission('quotations.review') || $user->hasPermission('quotations.approve'))
                && ((int) $locked->reviewed_by === (int) $user->id || $user->hasPermission('quotations.view_all'));
            if (! $isOwner && ! $isReviewer) throw new AuthorizationException('Only the quotation creator or an authorized reviewer can mark PO received.');
            if ($locked->review_status !== 'approved') abort(409, 'Only an approved quotation can be marked PO Received.');
            $locked->review_status = 'po_received';
            $locked->save();
            $locked->history()->create(['status_type' => 'review', 'from_status' => 'approved', 'to_status' => 'po_received', 'changed_by' => $user->id]);
            $this->audit('quotation.po_received', $locked, ['review_status' => 'approved'], ['review_status' => 'po_received']);
            return $locked->refresh();
        });
    }

    /**
     * Legacy commercial lifecycle support for the dormant Purchase Orders module.
     * The quotation workflow no longer exposes or invokes this action.
     */
    public function changeCommercialStatus(User $user, QuotationRevision $revision, string $status, ?string $remark): QuotationRevision
    {
        $allowed = ['Prepared', 'Submitted', 'Negotiating', 'Other'];
        if (! in_array($status, $allowed, true)) throw ValidationException::withMessages(['status' => 'Choose an available commercial status.']);
        if (! $user->hasPermission('quotations.change_status')) throw new AuthorizationException('You may not change quotation status.');
        return DB::transaction(function () use ($user, $revision, $status, $remark): QuotationRevision {
            $locked = QuotationRevision::query()->lockForUpdate()->findOrFail($revision->id);
            $this->access->assertMayView($user, $locked);
            $this->access->assertMayModifyRevision($user, $locked);
            $this->assertCommercialTransition($locked, $status, $remark);
            $from = $locked->commercial_status;
            $locked->commercial_status = $status;
            $locked->save();
            $locked->history()->create(['status_type' => 'commercial', 'from_status' => $from, 'to_status' => $status, 'changed_by' => $user->id, 'remark' => $remark]);
            $this->audit('quotation.commercial_status_changed', $locked, ['commercial_status' => $from], ['commercial_status' => $status]);
            return $locked->refresh();
        });
    }

    private function assertCommercialTransition(QuotationRevision $revision, string $status, ?string $remark): void
    {
        $currentStatus = $revision->commercial_status;
        if ($currentStatus === 'PO Received') throw ValidationException::withMessages(['status' => 'A received PO status can only be changed by an authorized PO amendment process.']);
        if ($currentStatus === $status) throw ValidationException::withMessages(['status' => 'The quotation already has this status.']);
        if ($status === 'Submitted' && $revision->review_status !== 'approved') {
            throw ValidationException::withMessages(['status' => 'Internal approval is required before commercial issue.']);
        }
        if ($status === 'Negotiating' && ! in_array($currentStatus, ['Prepared', 'Submitted', 'Negotiating'], true)) {
            throw ValidationException::withMessages(['status' => 'A quotation must be prepared or issued before it can be marked as negotiating.']);
        }
        $order = ['Prepared' => 0, 'Submitted' => 1, 'Negotiating' => 2];
        $isReopening = isset($order[$currentStatus], $order[$status]) && $order[$status] < $order[$currentStatus];
        if (($status === 'Other' || $isReopening) && trim((string) $remark) === '') {
            throw ValidationException::withMessages(['remark' => 'Enter a remark for this exceptional or reopening status change.']);
        }
        if (in_array($status, ['Submitted', 'Negotiating'], true) && $revision->has_unapproved_rates && (bool) app(SettingsService::class)->get('commercial.require_approved_rates_for_issue')) {
            throw ValidationException::withMessages(['status' => 'The current commercial policy requires approved rates before a quotation can be issued.']);
        }
    }

    private function changeReviewStatus(User $user, QuotationRevision $revision, string $status): void
    {
        $from = $revision->review_status;
        $revision->review_status = $status;
        $revision->save();
        $revision->history()->create(['status_type' => 'review', 'from_status' => $from, 'to_status' => $status, 'changed_by' => $user->id]);
        $this->audit('quotation.submitted', $revision, ['review_status' => $from], ['review_status' => $status]);
    }

    /** @return array<string, mixed> */
    private function clientSnapshot(Client $client): array
    {
        return [
            'company_name' => $client->company_name,
            'billing_address' => $client->billing_address,
            'site_address' => $client->site_address,
            'gstin' => $client->gstin,
            'contacts' => $client->contacts()->get()->map(fn ($contact): array => [
                'name' => $contact->name ?? null,
                'email' => $contact->email ?? null,
                'phone' => $contact->phone ?? null,
            ])->all(),
        ];
    }

    /** @param array<string, mixed> $before @param array<string, mixed> $after */
    private function audit(string $action, QuotationRevision $revision, array $before, array $after): void
    {
        if (class_exists(\App\Services\AuditLogger::class)) {
            app(\App\Services\AuditLogger::class)->record($action, $revision, $before, $after);
        }
    }
}
