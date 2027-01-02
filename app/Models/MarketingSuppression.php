<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Someone who must not receive campaigns on a channel, whichever list they are in. */
class MarketingSuppression extends Model
{
    protected $fillable = ['channel', 'address', 'reason', 'created_by'];
}
