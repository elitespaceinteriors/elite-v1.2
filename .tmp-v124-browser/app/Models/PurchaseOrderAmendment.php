<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseOrderAmendment extends Model
{
    protected $fillable = ['purchase_order_id', 'amendment_number', 'amended_by', 'reason', 'before_snapshot', 'after_snapshot'];
    protected function casts(): array { return ['before_snapshot' => 'array', 'after_snapshot' => 'array']; }
    public function purchaseOrder(): BelongsTo { return $this->belongsTo(PurchaseOrder::class); }
    public function actor(): BelongsTo { return $this->belongsTo(User::class, 'amended_by'); }
}
