<?php

namespace App\Services;

use App\Models\BackupDestination;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

final class BackupDestinationValidator
{
    /** @return array{ok:bool,message:string} */
    public function validate(BackupDestination $destination): array
    {
        try {
            $driver = config("filesystems.disks.{$destination->disk}.driver");
            if (! in_array($driver, config('backups.eligible_disk_drivers', []), true)) {
                throw new RuntimeException('Select a configured external filesystem disk. Local and public application disks are not permitted.');
            }
            $disk = Storage::disk($destination->disk);
            $probe = trim($destination->path_prefix, '/').'/'.'.elite-backup-check-'.Str::uuid();
            if (! $disk->put($probe, 'elite-backup-connection-check')) throw new RuntimeException('The destination rejected the validation write.');
            if (! $disk->exists($probe)) throw new RuntimeException('The destination did not confirm the validation file.');
            $disk->delete($probe);
            if ($disk->exists($probe)) throw new RuntimeException('The destination did not remove the validation file.');

            return ['ok' => true, 'message' => 'Connection, write, read check, and cleanup succeeded.'];
        } catch (\Throwable $exception) {
            report($exception);
            return ['ok' => false, 'message' => 'Validation failed: '.str($exception->getMessage())->limit(190)];
        }
    }
}
