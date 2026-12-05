<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class ApplicationModule extends Model
{
    protected $primaryKey = 'module_key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['module_key', 'label', 'description', 'is_enabled', 'field_settings', 'custom_fields', 'updated_by'];

    protected function casts(): array
    {
        return ['is_enabled' => 'boolean', 'field_settings' => 'array', 'custom_fields' => 'array'];
    }
}
