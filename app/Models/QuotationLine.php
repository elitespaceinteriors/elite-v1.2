<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class QuotationLine extends Model
{
    protected $fillable = ['quotation_revision_id', 'display_order', 'mboq_item_id', 'item_code', 'title', 'description', 'category_name', 'category_description', 'unit_name', 'rate_approval_status', 'quantity', 'selling_rate', 'amount'];
    public function revision(): BelongsTo { return $this->belongsTo(QuotationRevision::class, 'quotation_revision_id'); }
    public function mboqItem(): BelongsTo { return $this->belongsTo(MboqItem::class); }
    public function rateHistory(): HasOne { return $this->hasOne(ItemRateHistory::class, 'quotation_line_id'); }
    public function customValues(): HasMany { return $this->hasMany(QuotationCustomValue::class); }
}
