<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

class MarketingContact extends Model
{
    protected $fillable = ['marketing_list_id', 'phone', 'email', 'fields'];
    protected $casts = ['fields' => 'array'];

    public function latestRecipient(): HasOne
    {
        return $this->hasOne(MarketingRecipient::class)->latestOfMany();
    }
}
