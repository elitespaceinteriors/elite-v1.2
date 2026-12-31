<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class RaMeasurement extends Model
{
    protected $fillable = [
        'ra_bill_id', 'ra_billing_item_id', 'position', 'location', 'count',
        'length_mm', 'width_mm', 'height_mm', 'basis', 'created_by', 'uuid',
    ];

    /** Every line has a UUID for the mobile apps, and a revision that rises with each change. */
    protected static function booted(): void
    {
        static::creating(function (self $line): void {
            $line->uuid ??= (string) Str::uuid();
            $line->revision ??= 1;
        });
        static::updating(fn (self $line) => $line->revision = (int) $line->revision + 1);
    }

    protected function casts(): array
    {
        return ['count' => 'decimal:4', 'length_mm' => 'decimal:4', 'width_mm' => 'decimal:4', 'height_mm' => 'decimal:4'];
    }

    public function raBill(): BelongsTo
    {
        return $this->belongsTo(RaBill::class);
    }
}
