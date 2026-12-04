<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class DataTransferRun extends Model
{
    protected $fillable = [
        'run_token', 'performed_by', 'module_key', 'direction', 'format', 'file_name', 'private_file_path', 'status',
        'total_records', 'successful_records', 'skipped_records', 'failed_records', 'selected_fields',
        'filters', 'report', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'selected_fields' => 'array', 'filters' => 'array', 'report' => 'array',
            'completed_at' => 'immutable_datetime',
        ];
    }

    public function performer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }
}
