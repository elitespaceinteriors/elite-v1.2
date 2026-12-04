<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class BackupRun extends Model
{
    protected $fillable = ['run_uuid', 'execution_key', 'schedule_type', 'backup_date', 'status', 'failure_summary', 'destination_results', 'started_at', 'completed_at'];

    protected function casts(): array
    {
        return ['backup_date' => 'immutable_date', 'destination_results' => 'array', 'started_at' => 'immutable_datetime', 'completed_at' => 'immutable_datetime'];
    }

    public function artifacts(): HasMany
    {
        return $this->hasMany(BackupArtifact::class);
    }
}
