<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MarketingAttachment extends Model
{
    protected $fillable = ['marketing_campaign_id', 'token', 'path', 'name', 'mime', 'size', 'inline'];
    protected $casts = ['inline' => 'boolean'];

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(MarketingCampaign::class, 'marketing_campaign_id');
    }

    /** The address ends in the file's extension because the WhatsApp service checks it. */
    public function url(bool $absolute = true): string
    {
        return route('marketing.media', [$this->token, 'file.'.pathinfo($this->name, PATHINFO_EXTENSION)], $absolute);
    }
}
