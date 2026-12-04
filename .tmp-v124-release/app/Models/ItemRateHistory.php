<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ItemRateHistory extends Model
{
    protected $table = 'item_rate_history';

    protected $fillable = ['mboq_item_id', 'rate_type', 'previous_rate', 'new_rate', 'source_id', 'effective_date', 'review_status', 'reason', 'changed_by', 'reviewed_by', 'reviewed_at'];

    protected function casts(): array
    {
        return ['previous_rate' => 'decimal:4', 'new_rate' => 'decimal:4', 'effective_date' => 'date', 'reviewed_at' => 'immutable_datetime'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(MboqItem::class, 'mboq_item_id');
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(ItemSource::class, 'source_id');
    }
}
