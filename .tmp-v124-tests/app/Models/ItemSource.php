<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ItemSource extends Model
{
    use SoftDeletes;

    protected $fillable = ['name', 'reference', 'source_date', 'notes', 'review_status', 'created_by', 'reviewed_by', 'reviewed_at'];

    protected function casts(): array
    {
        return ['source_date' => 'date', 'reviewed_at' => 'immutable_datetime'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(MboqItem::class, 'source_id');
    }

    public function rateHistory(): HasMany
    {
        return $this->hasMany(ItemRateHistory::class, 'source_id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(SourceReviewRecord::class, 'source_id');
    }
}
