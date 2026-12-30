<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RaBillingItem extends Model
{
    protected $fillable = [
        'purchase_order_id', 'quotation_line_id', 'mboq_item_id', 'display_order', 'item_no', 'is_extra', 'section',
        'item_code', 'title', 'description', 'uom', 'mode', 'approved_quantity', 'rate', 'reference', 'created_by',
    ];

    protected function casts(): array
    {
        return ['is_extra' => 'boolean', 'approved_quantity' => 'decimal:4', 'rate' => 'decimal:4'];
    }
}
