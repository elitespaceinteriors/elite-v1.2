<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SourceReviewRecord extends Model
{
    protected $fillable = ['source_id', 'mboq_item_id', 'proposed_historical_rate', 'status', 'review_notes', 'reviewed_by', 'reviewed_at'];

    protected function casts(): array
    {
        return ['proposed_historical_rate' => 'decimal:4', 'reviewed_at' => 'immutable_datetime'];
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(ItemSource::class, 'source_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(MboqItem::class, 'mboq_item_id');
    }
}
