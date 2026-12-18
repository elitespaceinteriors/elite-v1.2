<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuotationRevision extends Model
{
    protected $fillable = [
        'quotation_family_id', 'revision_number', 'legacy_identifier', 'source_revision_id', 'client_id', 'commercial_template_id', 'client_snapshot', 'commercial_template_snapshot',
        'project_name', 'location', 'subject', 'reference', 'quotation_date', 'tax_percent',
        'commercial_status', 'review_status', 'terms', 'inclusions', 'exclusions', 'internal_notes', 'prepared_by',
        'reviewed_by', 'reviewed_at', 'reviewer_comment', 'revision_reason', 'subtotal', 'tax_amount',
        'grand_total', 'has_unapproved_rates', 'lock_version', 'committed_at', 'custom_fields',
    ];

    protected function casts(): array
    {
        return ['client_snapshot' => 'array', 'commercial_template_snapshot' => 'array', 'custom_fields' => 'array', 'quotation_date' => 'date', 'reviewed_at' => 'immutable_datetime', 'committed_at' => 'immutable_datetime', 'has_unapproved_rates' => 'boolean'];
    }

    public function family(): BelongsTo { return $this->belongsTo(QuotationFamily::class, 'quotation_family_id'); }
    public function sourceRevision(): BelongsTo { return $this->belongsTo(self::class, 'source_revision_id'); }
    public function client(): BelongsTo { return $this->belongsTo(Client::class); }
    public function commercialTemplate(): BelongsTo { return $this->belongsTo(CommercialTemplate::class); }
    public function preparer(): BelongsTo { return $this->belongsTo(User::class, 'prepared_by'); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by'); }
    public function lines(): HasMany { return $this->hasMany(QuotationLine::class)->orderBy('display_order'); }
    public function customColumns(): HasMany { return $this->hasMany(QuotationCustomColumn::class)->orderBy('display_order'); }
    public function history(): HasMany { return $this->hasMany(QuotationStatusHistory::class); }
    public function purchaseOrders(): HasMany { return $this->hasMany(PurchaseOrder::class, 'quotation_revision_id'); }
}
