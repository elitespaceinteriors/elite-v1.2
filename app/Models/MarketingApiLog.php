<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One request to a sending service. Requests are never stored because they hold the keys. */
class MarketingApiLog extends Model
{
    public const UPDATED_AT = null;
    public const STATUSES = ['accepted' => 'Accepted', 'rejected' => 'Rejected', 'throttled' => 'Asked to wait', 'refused' => 'Sign-in refused', 'unknown' => 'No clear answer'];

    protected $fillable = ['marketing_campaign_id', 'channel', 'recipient', 'message_excerpt', 'file_info', 'http_code', 'status', 'response'];

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(MarketingCampaign::class, 'marketing_campaign_id');
    }
}
