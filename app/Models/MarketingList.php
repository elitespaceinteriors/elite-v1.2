<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MarketingList extends Model
{
    public const CHANNELS = ['whatsapp' => 'WhatsApp', 'email' => 'Email', 'combined' => 'WhatsApp and email'];

    protected $fillable = ['name', 'channel', 'consent_source', 'columns', 'phone_column', 'email_column', 'import_errors', 'created_by'];
    protected $casts = ['columns' => 'array', 'import_errors' => 'array'];

    public function contacts(): HasMany
    {
        return $this->hasMany(MarketingContact::class);
    }

    public function serves(string $channel): bool
    {
        return $this->channel === 'combined' || $this->channel === $channel;
    }
}
