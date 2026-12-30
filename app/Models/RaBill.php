<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RaBill extends Model
{
    protected $fillable = [
        'client_id', 'purchase_order_id', 'quotation_revision_id', 'ra_number', 'normalized_ra_number',
        'sequence', 'status', 'project_name', 'location', 'subtotal', 'tax_amount', 'total',
        'created_by', 'submitted_by', 'submitted_at', 'lock_version',
        'invoice_number', 'invoice_date', 'is_final', 'gst_type', 'submitted_particulars',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'total' => 'decimal:2',
            'submitted_at' => 'immutable_datetime',
            'invoice_date' => 'date',
            'is_final' => 'boolean',
            'submitted_particulars' => 'array',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function revision(): BelongsTo
    {
        return $this->belongsTo(QuotationRevision::class, 'quotation_revision_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(RaBillItem::class)->orderBy('display_order');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(RaBillAttachment::class)->latest();
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(RaBillStatusHistory::class)->orderBy('created_at');
    }
}
