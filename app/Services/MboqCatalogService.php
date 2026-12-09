<?php

namespace App\Services;

use App\Models\ItemRateHistory;
use App\Models\MboqItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MboqCatalogService
{
    /** @param array<string, mixed> $attributes */
    public function saveItem(array $attributes, ?MboqItem $item = null): MboqItem
    {
        $permission = $item ? 'mboq.items.update' : 'mboq.items.create';
        abort_unless(auth()->user()?->hasPermission($permission), 403);

        return DB::transaction(function () use ($attributes, $item): MboqItem {
            $before = $item?->only(['item_code', 'legacy_identifier', 'title', 'description', 'category_id', 'unit_id', 'internal_notes', 'custom_fields']);
            $record = $item ? MboqItem::query()->lockForUpdate()->findOrFail($item->id) : new MboqItem();
            if (! $item) {
                $record->created_by = auth()->id();
                $record->approval_status = 'pending';
            }
            $categoryId = array_key_exists('category_id', $attributes)
                ? (filled($attributes['category_id']) ? (int) $attributes['category_id'] : null)
                : $record->category_id;
            $categoryChanged = $record->exists && (int) ($record->category_id ?? 0) !== (int) ($categoryId ?? 0);
            if ((! $record->exists || $categoryChanged) && ! filled($attributes['item_code'] ?? null)) {
                $attributes['item_code'] = app(CatalogCodeGenerator::class)->nextItemCode($categoryId);
            }
            $record->fill($attributes);
            $record->updated_by = auth()->id();
            $record->save();

            $this->audit($item ? 'mboq.item.updated' : 'mboq.item.created', $record, $before ?? [], $record->only(['item_code', 'legacy_identifier', 'title', 'description', 'category_id', 'unit_id', 'internal_notes', 'custom_fields']));

            return $record;
        });
    }

    public function archive(MboqItem $item): void
    {
        abort_unless(auth()->user()?->hasPermission('mboq.items.archive'), 403);
        DB::transaction(function () use ($item): void {
            $record = MboqItem::query()->lockForUpdate()->findOrFail($item->id);
            $record->archived_at = now();
            $record->updated_by = auth()->id();
            $record->save();
            $this->audit('mboq.item.archived', $record);
        });
    }

    /** @param list<int> $ids */
    public function archiveMany(array $ids): int
    {
        abort_unless(auth()->user()?->hasPermission('mboq.items.archive'), 403);
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === [] || count($ids) > 100) {
            throw ValidationException::withMessages(['selectedItemIds' => 'Select between one and one hundred active catalog items.']);
        }
        return DB::transaction(function () use ($ids): int {
            $records = MboqItem::query()->active()->whereIn('id', $ids)->lockForUpdate()->get();
            if ($records->count() !== count($ids)) {
                throw ValidationException::withMessages(['selectedItemIds' => 'One or more selected catalog items are no longer active. Refresh the list and try again.']);
            }
            foreach ($records as $record) {
                $record->forceFill(['archived_at' => now(), 'updated_by' => auth()->id()])->save();
                $this->audit('mboq.item.archived', $record);
            }
            return $records->count();
        });
    }

    public function recordHistoricalRate(MboqItem $item, string $rate, ?int $sourceId, ?string $effectiveDate, ?string $reason): ItemRateHistory
    {
        abort_unless(auth()->user()?->hasPermission('mboq.rates.edit'), 403);

        return DB::transaction(function () use ($item, $rate, $sourceId, $effectiveDate, $reason): ItemRateHistory {
            $record = MboqItem::query()->lockForUpdate()->findOrFail($item->id);
            if ($record->rate_locked) {
                throw ValidationException::withMessages(['rate' => 'This item has a manually locked rate. An authorized user must unlock it before recording a new historical rate.']);
            }
            $history = $record->rates()->create([
                'rate_type' => 'historical', 'previous_rate' => $record->historical_rate,
                'new_rate' => $rate, 'source_id' => $sourceId, 'effective_date' => $effectiveDate,
                'review_status' => 'recorded', 'reason' => $reason, 'changed_by' => auth()->id(),
            ]);
            $record->forceFill(['historical_rate' => $rate, 'source_id' => $sourceId, 'updated_by' => auth()->id()])->save();
            $this->audit('mboq.historical_rate.recorded', $record, ['rate' => $history->previous_rate], ['rate' => $history->new_rate, 'source_id' => $sourceId]);

            return $history;
        });
    }

    public function proposeReviewedRate(MboqItem $item, string $rate, ?int $sourceId, ?string $effectiveDate, string $reason): ItemRateHistory
    {
        abort_unless(auth()->user()?->hasPermission('mboq.rates.edit'), 403);
        return DB::transaction(function () use ($item, $rate, $sourceId, $effectiveDate, $reason): ItemRateHistory {
            $record = MboqItem::query()->lockForUpdate()->findOrFail($item->id);
            $proposal = $record->rates()->create([
                'rate_type' => 'reviewed', 'previous_rate' => $record->reviewed_rate,
                'new_rate' => $rate, 'source_id' => $sourceId, 'effective_date' => $effectiveDate,
                'review_status' => 'pending', 'reason' => $reason, 'changed_by' => auth()->id(),
            ]);
            $this->audit('mboq.reviewed_rate.proposed', $record, ['reviewed_rate' => $record->reviewed_rate], ['proposed_rate' => $proposal->new_rate, 'rate_history_id' => $proposal->id, 'source_id' => $sourceId]);
            return $proposal;
        });
    }

    public function approveReviewedRateImmediately(MboqItem $item, string $rate, string $effectiveDate, string $reason): ItemRateHistory
    {
        $user = auth()->user();
        abort_unless($user?->hasPermission('mboq.rates.edit') && $user->hasPermission('mboq.rates.approve'), 403);

        return DB::transaction(function () use ($item, $rate, $effectiveDate, $reason, $user): ItemRateHistory {
            $record = MboqItem::query()->lockForUpdate()->findOrFail($item->id);
            if ($record->rate_locked) {
                throw ValidationException::withMessages(['rateUpdateValue' => 'Unlock this item rate before approving a new rate.']);
            }

            $previousRate = $record->approvedRates()->latest('id')->value('new_rate') ?? $record->reviewed_rate;
            $pending = $record->rates()->where('rate_type', 'reviewed')->where('review_status', 'pending')->lockForUpdate()->get();
            foreach ($pending as $proposal) {
                $proposal->forceFill([
                    'review_status' => 'rejected',
                    'reason' => trim($proposal->reason."\nSuperseded by a directly approved rate update."),
                    'reviewed_by' => $user->id,
                    'reviewed_at' => now(),
                ])->save();
                $this->audit('mboq.reviewed_rate.rejected', $record, [], ['rate_history_id' => $proposal->id, 'reason' => 'Superseded by a directly approved rate update.']);
            }

            $history = $record->rates()->create([
                'rate_type' => 'reviewed',
                'previous_rate' => $previousRate,
                'new_rate' => $rate,
                'effective_date' => $effectiveDate,
                'review_status' => 'approved',
                'reason' => $reason,
                'changed_by' => $user->id,
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
            ]);
            $record->forceFill([
                'reviewed_rate' => $rate,
                'approval_status' => 'approved',
                'updated_by' => $user->id,
            ])->save();
            $this->audit('mboq.reviewed_rate.approved', $record, ['reviewed_rate' => $previousRate], ['reviewed_rate' => $rate, 'rate_history_id' => $history->id, 'effective_date' => $effectiveDate, 'reason' => $reason, 'direct' => true]);

            return $history;
        });
    }

    public function decideReviewedRate(ItemRateHistory $history, bool $approve, ?string $reason = null): ItemRateHistory
    {
        abort_unless(auth()->user()?->hasPermission('mboq.rates.approve'), 403);
        return DB::transaction(function () use ($history, $approve, $reason): ItemRateHistory {
            $review = ItemRateHistory::query()->lockForUpdate()->findOrFail($history->id);
            if ($review->rate_type !== 'reviewed' || $review->review_status !== 'pending') {
                throw ValidationException::withMessages(['review' => 'This rate proposal is no longer awaiting a decision.']);
            }
            $item = MboqItem::query()->lockForUpdate()->findOrFail($review->mboq_item_id);
            if ($approve && $item->rate_locked) {
                throw ValidationException::withMessages(['review' => 'Unlock the item rate before approving a new reviewed rate.']);
            }
            $review->forceFill([
                'review_status' => $approve ? 'approved' : 'rejected',
                'reason' => $reason ? trim($review->reason."\nDecision: ".$reason) : $review->reason,
                'reviewed_by' => auth()->id(), 'reviewed_at' => now(),
            ])->save();
            if ($approve) {
                $old = $item->reviewed_rate;
                $item->forceFill(['reviewed_rate' => $review->new_rate, 'approval_status' => 'approved', 'source_id' => $review->source_id, 'updated_by' => auth()->id()])->save();
                $this->audit('mboq.reviewed_rate.approved', $item, ['reviewed_rate' => $old], ['reviewed_rate' => $review->new_rate, 'rate_history_id' => $review->id]);
            } else {
                $this->audit('mboq.reviewed_rate.rejected', $item, [], ['rate_history_id' => $review->id, 'reason' => $reason]);
            }
            return $review->fresh();
        });
    }

    public function setManualLock(MboqItem $item, bool $locked, ?string $reason = null): MboqItem
    {
        $permission = $locked ? 'mboq.rates.edit' : 'mboq.rates.unlock';
        abort_unless(auth()->user()?->hasPermission($permission), 403);
        return DB::transaction(function () use ($item, $locked, $reason): MboqItem {
            $record = MboqItem::query()->lockForUpdate()->findOrFail($item->id);
            $before = $record->rate_locked;
            $record->rate_locked = $locked;
            $record->updated_by = auth()->id();
            $record->save();
            $this->audit($locked ? 'mboq.rate.locked' : 'mboq.rate.unlocked', $record, ['rate_locked' => $before], ['rate_locked' => $locked, 'reason' => $reason]);
            return $record;
        });
    }

    /** @param array<string, mixed> $before @param array<string, mixed> $after */
    private function audit(string $action, MboqItem $item, array $before = [], array $after = []): void
    {
        if (class_exists(AuditLogger::class)) {
            app(AuditLogger::class)->record($action, $item, $before, $after);
        }
    }
}
