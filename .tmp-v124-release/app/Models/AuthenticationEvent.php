<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuthenticationEvent extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_id', 'event', 'tenant_id', 'correlation_id', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }
}
