<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuotationStatusHistory extends Model
{
    public $timestamps = false;
    protected $fillable = ['quotation_revision_id', 'status_type', 'from_status', 'to_status', 'changed_by', 'remark', 'created_at'];
    protected function casts(): array { return ['created_at' => 'immutable_datetime']; }
    public function revision(): BelongsTo { return $this->belongsTo(QuotationRevision::class, 'quotation_revision_id'); }
    public function actor(): BelongsTo { return $this->belongsTo(User::class, 'changed_by'); }
}
