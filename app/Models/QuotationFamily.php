<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class QuotationFamily extends Model
{
    protected $fillable = ['quotation_number', 'legacy_identifier', 'quotation_number_series_id', 'client_id', 'created_by'];

    public function client(): BelongsTo { return $this->belongsTo(Client::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function numberSeries(): BelongsTo { return $this->belongsTo(QuotationNumberSeries::class, 'quotation_number_series_id'); }
    public function revisions(): HasMany { return $this->hasMany(QuotationRevision::class, 'quotation_family_id'); }
    public function members(): HasMany { return $this->hasMany(QuotationFamilyMember::class, 'quotation_family_id'); }
}
