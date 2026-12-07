<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class MboqItem extends Model
{
    protected $fillable = ['item_code', 'legacy_identifier', 'title', 'description', 'category_id', 'unit_id', 'historical_rate', 'reviewed_rate', 'source_id', 'approval_status', 'rate_locked', 'internal_notes', 'custom_fields', 'created_by', 'updated_by', 'archived_at'];

    protected function casts(): array
    {
        return ['historical_rate' => 'decimal:4', 'reviewed_rate' => 'decimal:4', 'rate_locked' => 'boolean', 'custom_fields' => 'array', 'archived_at' => 'immutable_datetime'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(MboqCategory::class, 'category_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(BillingUnit::class, 'unit_id');
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(ItemSource::class, 'source_id');
    }

    public function rates(): HasMany
    {
        return $this->hasMany(ItemRateHistory::class);
    }

    public function approvedRates(): HasMany
    {
        return $this->rates()->where('rate_type', 'reviewed')->where('review_status', 'approved');
    }

    public function latestApprovedRate(): HasOne
    {
        return $this->hasOne(ItemRateHistory::class, 'mboq_item_id')
            ->ofMany(['id' => 'max'], fn (Builder $query) => $query->where('rate_type', 'reviewed')->where('review_status', 'approved'));
    }

    public function approvedSellingRate(): ?string
    {
        return $this->latestApprovedRate?->new_rate ?? $this->reviewed_rate;
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('archived_at');
    }
}
