<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuotationFamilyMember extends Model
{
    protected $fillable = ['quotation_family_id', 'user_id', 'access_level', 'granted_by'];

    public function family(): BelongsTo { return $this->belongsTo(QuotationFamily::class, 'quotation_family_id'); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function granter(): BelongsTo { return $this->belongsTo(User::class, 'granted_by'); }
}
