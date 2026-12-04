<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuotationNumberSeries extends Model
{
    protected $fillable = ['series_name', 'display_prefix', 'start_sequence', 'is_active', 'first_allocated_at'];
    protected function casts(): array { return ['is_active' => 'boolean', 'first_allocated_at' => 'immutable_datetime']; }
    public function sequences(): HasMany { return $this->hasMany(QuotationSequence::class, 'quotation_number_series_id'); }
}
