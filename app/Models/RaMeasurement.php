<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RaMeasurement extends Model
{
    protected $fillable = [
        'ra_bill_id', 'ra_billing_item_id', 'position', 'location', 'count',
        'length_mm', 'width_mm', 'height_mm', 'basis', 'created_by',
    ];

    protected function casts(): array
    {
        return ['count' => 'decimal:4', 'length_mm' => 'decimal:4', 'width_mm' => 'decimal:4', 'height_mm' => 'decimal:4'];
    }

    public function raBill(): BelongsTo
    {
        return $this->belongsTo(RaBill::class);
    }
}
