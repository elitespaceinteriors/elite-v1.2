<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class BackupArtifact extends Model
{
    protected $fillable = ['backup_run_id', 'kind', 'local_path', 'size_bytes', 'sha256'];
}
