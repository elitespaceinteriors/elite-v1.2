<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuotationCustomValue extends Model
{
    protected $fillable = ['quotation_line_id', 'quotation_custom_column_id', 'text_value', 'private_image_path'];
    public function line(): BelongsTo { return $this->belongsTo(QuotationLine::class, 'quotation_line_id'); }
    public function column(): BelongsTo { return $this->belongsTo(QuotationCustomColumn::class, 'quotation_custom_column_id'); }
}
