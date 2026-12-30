<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RaBillItem extends Model
{
    protected $fillable = [
        'ra_bill_id', 'ra_billing_item_id', 'quotation_line_id', 'mboq_item_id', 'display_order',
        'source_snapshot', 'this_bill_quantity', 'this_bill_amount',
    ];

    protected function casts(): array
    {
        return [
            'source_snapshot' => 'array',
            'this_bill_quantity' => 'decimal:4',
            'this_bill_amount' => 'decimal:2',
        ];
    }

    public function raBill(): BelongsTo
    {
        return $this->belongsTo(RaBill::class);
    }

    public function quotationLine(): BelongsTo
    {
        return $this->belongsTo(QuotationLine::class);
    }

    public function mboqItem(): BelongsTo
    {
        return $this->belongsTo(MboqItem::class);
    }
}
