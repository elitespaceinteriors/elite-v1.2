<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuotationDraft extends Model
{
    protected $fillable = ['created_by', 'source_revision_id', 'quotation_family_id', 'client_id', 'committed_revision_id', 'payload', 'lock_version', 'last_saved_at'];
    protected function casts(): array { return ['payload' => 'array', 'lock_version' => 'integer', 'last_saved_at' => 'immutable_datetime']; }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function sourceRevision(): BelongsTo { return $this->belongsTo(QuotationRevision::class, 'source_revision_id'); }
    public function family(): BelongsTo { return $this->belongsTo(QuotationFamily::class, 'quotation_family_id'); }
    public function client(): BelongsTo { return $this->belongsTo(Client::class); }
}
