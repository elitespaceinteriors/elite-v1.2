<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ResourceDocument extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name', 'category', 'description', 'external_url', 'file_path', 'original_filename',
        'mime_type', 'size_bytes', 'is_active', 'uploaded_by',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
