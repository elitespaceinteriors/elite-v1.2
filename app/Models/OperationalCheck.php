<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OperationalCheck extends Model
{
    public $timestamps = false;

    protected $fillable = ['service', 'outcome', 'message', 'configuration_fingerprint', 'resolved_address', 'actor_id', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }
}
