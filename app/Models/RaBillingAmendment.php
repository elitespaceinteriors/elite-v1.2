<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RaBillingAmendment extends Model
{
    protected $fillable = ['purchase_order_id', 'ra_billing_item_id', 'ra_bill_id', 'quantity', 'reference', 'recorded_by'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(RaBillingItem::class, 'ra_billing_item_id');
    }

    public function raBill(): BelongsTo
    {
        return $this->belongsTo(RaBill::class);
    }
}
