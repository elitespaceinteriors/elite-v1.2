<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuotationCustomColumn extends Model
{
    protected $fillable = ['quotation_revision_id', 'label', 'value_type', 'display_order'];
    public function revision(): BelongsTo { return $this->belongsTo(QuotationRevision::class, 'quotation_revision_id'); }
    public function values(): HasMany { return $this->hasMany(QuotationCustomValue::class); }
}
