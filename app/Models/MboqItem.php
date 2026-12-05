<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('archived_at');
    }
}
