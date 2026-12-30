<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrder extends Model
{
    protected $fillable = ['client_id', 'quotation_revision_id', 'po_number', 'legacy_identifier', 'normalized_po_number', 'received_date', 'recorded_by', 'submitted_by', 'decided_by', 'customer_attachment_path', 'customer_attachment_name', 'customer_attachment_mime', 'customer_attachment_size', 'uploaded_at', 'submitted_at', 'decided_at', 'decision_note', 'status', 'commercial_snapshot', 'line_reconciliation', 'po_value', 'gst_percentage', 'gst_included', 'po_subtotal', 'po_gst_amount', 'po_total_value'];
    protected function casts(): array { return ['received_date' => 'date', 'uploaded_at' => 'immutable_datetime', 'submitted_at' => 'immutable_datetime', 'decided_at' => 'immutable_datetime', 'commercial_snapshot' => 'array', 'line_reconciliation' => 'array', 'po_value' => 'decimal:2', 'gst_percentage' => 'decimal:2', 'gst_included' => 'boolean', 'po_subtotal' => 'decimal:2', 'po_gst_amount' => 'decimal:2', 'po_total_value' => 'decimal:2']; }
    public function client(): BelongsTo { return $this->belongsTo(Client::class); }
    public function revision(): BelongsTo { return $this->belongsTo(QuotationRevision::class, 'quotation_revision_id'); }
    public function recorder(): BelongsTo { return $this->belongsTo(User::class, 'recorded_by'); }
    public function uploader(): BelongsTo { return $this->belongsTo(User::class, 'recorded_by'); }
    public function decider(): BelongsTo { return $this->belongsTo(User::class, 'decided_by'); }
    public function amendments(): HasMany { return $this->hasMany(PurchaseOrderAmendment::class)->orderBy('amendment_number'); }

    /** Read-only link to running-account bills raised against this PO. Billing never writes PO records. */
    public function raBills(): HasMany { return $this->hasMany(RaBill::class)->orderBy('sequence'); }
}
