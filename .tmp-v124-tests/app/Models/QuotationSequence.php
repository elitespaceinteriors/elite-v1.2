<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuotationSequence extends Model
{
    protected $fillable = ['quotation_number_series_id', 'financial_year', 'next_value'];
    public function series(): BelongsTo { return $this->belongsTo(QuotationNumberSeries::class, 'quotation_number_series_id'); }
}
