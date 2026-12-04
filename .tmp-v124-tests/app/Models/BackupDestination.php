<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class BackupDestination extends Model
{
    protected $fillable = ['name', 'disk', 'path_prefix', 'enabled', 'validation_status', 'validation_message', 'validated_at', 'validated_by'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'validated_at' => 'immutable_datetime'];
    }
}
