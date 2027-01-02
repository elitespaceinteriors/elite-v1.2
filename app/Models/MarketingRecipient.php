<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MarketingRecipient extends Model
{
    /** "sent" means the service accepted the message. "unknown" may have been sent, so it is never retried automatically. */
    public const STATUSES = ['pending' => 'Pending', 'sending' => 'Sending', 'sent' => 'Sent', 'failed' => 'Failed', 'skipped' => 'Skipped', 'unknown' => 'Needs review'];

    protected $fillable = ['marketing_campaign_id', 'marketing_contact_id', 'address', 'fields', 'token', 'status', 'next_part', 'attempts', 'attempt_id', 'claimed_at', 'processed_at', 'error_message'];
    protected $casts = ['fields' => 'array', 'claimed_at' => 'datetime', 'processed_at' => 'datetime'];

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(MarketingCampaign::class, 'marketing_campaign_id');
    }
}
