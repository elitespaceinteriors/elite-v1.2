<?php

namespace App\Services;

use App\Models\BackupArtifact;
use App\Models\BackupDestination;
use App\Models\BackupRun;
use App\Models\SystemSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use ZipArchive;

final class BackupManagerService
{
    private const SETTING_KEY = 'backup.configuration';
    private const ARTIFACTS = ['database' => 'database-backup.zip', 'directory' => 'full-directory-backup.zip', 'combined' => 'combined-backup.zip'];

    /** @return array<string,mixed> */
    public function configuration(): array
    {
        $stored = SystemSetting::query()->where('key', self::SETTING_KEY)->value('value');
        $config = is_string($stored) ? json_decode($stored, true) : null;
        return array_replace_recursive($this->defaults(), is_array($config) ? $config : []);
    }

    /** @param array<string,mixed> $configuration */
    public function saveConfiguration(array $configuration): void
    {
        $normalized = $this->validateConfiguration($configuration);
        DB::transaction(function () use ($normalized): void {
            SystemSetting::query()->updateOrCreate(['key' => self::SETTING_KEY], [
                'value' => json_encode($normalized, JSON_THROW_ON_ERROR), 'value_type' => 'json', 'is_encrypted' => false, 'updated_by' => auth()->id(),
            ]);
            app(AuditLogger::class)->record('backup.configuration.updated', null, [], ['schedules' => $normalized['schedules'], 'notification_configured' => $normalized['notification_email'] !== '']);
        });
    }

    /** @return array<string,mixed> */
    public function defaults(): array
    {
        return [
            'run_time' => '02:00', 'notification_email' => '', 'strict_retention' => false,
            'schedules' => [
                'daily' => ['enabled' => false, 'days' => [], 'retention' => 7],
                'weekly' => ['enabled' => false, 'day' => 1, 'retention' => 4],
                'monthly' => ['enabled' => false, 'days' => [], 'retention' => 12],
            ],
        ];
    }

    /** @param array<string,mixed> $candidate @return array<string,mixed> */
    private function validateConfiguration(array $candidate): array
    {
        $base = $this->defaults();
        $configuration = array_replace_recursive($base, $candidate);
        $enabled = [];
        foreach (['daily', 'weekly', 'monthly'] as $type) {
            $schedule = $configuration['schedules'][$type] ?? [];
            $enabled[$type] = filter_var($schedule['enabled'] ?? false, FILTER_VALIDATE_BOOL);
            if (! filter_var($schedule['retention'] ?? null, FILTER_VALIDATE_INT) || (int) $schedule['retention'] < 1 || (int) $schedule['retention'] > 9999) {
                throw ValidationException::withMessages(["schedules.{$type}.retention" => 'Retention must be a whole number from 1 to 9999.']);
            }
            if ($type === 'daily') {
                $days = $this->validDays($schedule['days'] ?? []);
                if ($enabled[$type] && $days === []) throw ValidationException::withMessages(['schedules.daily.days' => 'Select at least one day for daily backups.']);
                $configuration['schedules'][$type]['days'] = $days;
            }
            if ($type === 'weekly') {
                $day = filter_var($schedule['day'] ?? null, FILTER_VALIDATE_INT);
                if ($enabled[$type] && ($day === false || $day < 0 || $day > 6)) throw ValidationException::withMessages(['schedules.weekly.day' => 'Choose one weekday for weekly backups.']);
                $configuration['schedules'][$type]['day'] = (int) ($day === false ? 1 : $day);
            }
            if ($type === 'monthly') {
                $days = array_values(array_intersect([1, 15], array_map('intval', is_array($schedule['days'] ?? null) ? $schedule['days'] : [])));
                if ($enabled[$type] && $days === []) throw ValidationException::withMessages(['schedules.monthly.days' => 'Select the 1st and/or 15th for monthly backups.']);
                $configuration['schedules'][$type]['days'] = $days;
            }
            $configuration['schedules'][$type]['enabled'] = $enabled[$type];
            $configuration['schedules'][$type]['retention'] = (int) $schedule['retention'];
        }
        if (! in_array(true, $enabled, true)) throw ValidationException::withMessages(['schedules' => 'Enable at least one backup schedule.']);
        if (! preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', (string) $configuration['run_time'])) throw ValidationException::withMessages(['run_time' => 'Choose a valid 24-hour backup time.']);
        $email = trim((string) ($configuration['notification_email'] ?? ''));
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) throw ValidationException::withMessages(['notification_email' => 'Enter a valid notification email address.']);
        $configuration['notification_email'] = $email;
        $configuration['strict_retention'] = filter_var($configuration['strict_retention'] ?? false, FILTER_VALIDATE_BOOL);
        return $configuration;
    }

    /** @param mixed $days @return list<int> */
    private function validDays(mixed $days): array
    {
        if (! is_array($days)) return [];
        return array_values(array_unique(array_filter(array_map('intval', $days), static fn (int $day): bool => $day >= 0 && $day <= 6)));
    }

    /** Run all schedules due at the current local minute; stable order keeps daily ahead of monthly. */
    public function runDue(?\Illuminate\Support\Carbon $at = null): array
    {
        $at ??= now();
        $configuration = $this->configuration();
        $due = $this->dueSchedules($configuration, $at);
        $results = [];
        foreach ($due as $type) $results[$type] = $this->execute($type, $at->toDateString());
        return $results;
    }

    /** @param array<string,mixed> $configuration @return list<string> */
    public function dueSchedules(array $configuration, \Illuminate\Support\Carbon $at): array
    {
        if ($at->format('H:i') !== $configuration['run_time']) return [];
        $due = [];
        $weekday = (int) $at->dayOfWeek;
        $day = (int) $at->day;
        if ($configuration['schedules']['daily']['enabled'] && in_array($weekday, $configuration['schedules']['daily']['days'], true)) $due[] = 'daily';
        if ($configuration['schedules']['weekly']['enabled'] && $weekday === (int) $configuration['schedules']['weekly']['day']) $due[] = 'weekly';
        if ($configuration['schedules']['monthly']['enabled'] && in_array($day, $configuration['schedules']['monthly']['days'], true)) $due[] = 'monthly';
        return $due;
    }

    /** @return array{ok:bool,run_id:int|null,message:string} */
    public function execute(string $scheduleType, ?string $date = null): array
    {
        abort_unless(in_array($scheduleType, ['daily', 'weekly', 'monthly', 'manual'], true), 422);
        $date ??= now()->toDateString();
        $executionKey = $scheduleType === 'manual' ? 'manual:'.Str::uuid() : $scheduleType.':'.$date;
        try {
            $run = BackupRun::query()->create([
                'run_uuid' => (string) Str::uuid(), 'execution_key' => $executionKey, 'schedule_type' => $scheduleType, 'backup_date' => $date,
                'status' => 'running', 'started_at' => now(),
            ]);
        } catch (\Illuminate\Database\QueryException) {
            return ['ok' => true, 'run_id' => BackupRun::query()->where('execution_key', $executionKey)->value('id'), 'message' => 'This scheduled backup already ran for the selected date.'];
        }
        $work = storage_path('app/private/backup-work/'.$run->run_uuid);
        $final = rtrim(config('backups.root'), '/\\').'/'.$date.'/'.$scheduleType.'/'.$run->run_uuid;
        $errors = [];
        $destinationResults = [];
        try {
            if (! class_exists(ZipArchive::class)) throw new RuntimeException('The PHP zip extension (ZipArchive) is required for backups.');
            @set_time_limit(0);
            if (! mkdir($work, 0700, true) && ! is_dir($work)) throw new RuntimeException('Unable to create the private backup work directory.');
            if (! mkdir($final, 0700, true) && ! is_dir($final)) throw new RuntimeException('Unable to create the private backup archive directory.');
            $this->createDatabaseZip($work.'/'.self::ARTIFACTS['database']);
            $this->createDirectoryZip($work.'/'.self::ARTIFACTS['directory']);
            $this->createCombinedZip($work.'/'.self::ARTIFACTS['combined'], $work);
            foreach (self::ARTIFACTS as $kind => $filename) {
                $target = $final.'/'.$filename;
                if (! rename($work.'/'.$filename, $target)) throw new RuntimeException('Unable to finalize a generated backup archive.');
                $size = filesize($target) ?: 0;
                BackupArtifact::query()->create(['backup_run_id' => $run->id, 'kind' => $kind, 'local_path' => $target, 'size_bytes' => $size, 'sha256' => hash_file('sha256', $target)]);
            }
            $enabledDestinations = BackupDestination::query()->where('enabled', true)->get();
            foreach ($enabledDestinations as $destination) {
                $destinationResults[$destination->id] = ['name' => $destination->name, ...$this->uploadToDestination($destination, $run, $date)];
                if (! $destinationResults[$destination->id]['ok']) $errors[] = $destination->name.': '.$destinationResults[$destination->id]['message'];
            }
            $hasEnabledDestinations = $enabledDestinations->isNotEmpty();
            $success = $errors === [] && $hasEnabledDestinations;
            $run->update([
                'status' => $success ? 'succeeded' : ($hasEnabledDestinations ? 'partial_failure' : 'local_only'),
                'failure_summary' => $errors ? Str::limit(implode(' | ', $errors), 490) : null,
                'destination_results' => $destinationResults, 'completed_at' => now(),
            ]);
            if ($errors !== []) $this->notifyFailures($run, $date, $errors);
            if ($success || $this->configuration()['strict_retention']) {
                $retentionErrors = $this->prune($scheduleType);
                if ($retentionErrors !== []) $this->notifyFailures($run, $date, $retentionErrors);
            }
            return ['ok' => $success, 'run_id' => $run->id, 'message' => $run->status === 'local_only' ? 'Archives were created locally; no enabled external destination is configured.' : ($success ? 'All backup archives were uploaded.' : 'Backup finished with one or more destination failures.')];
        } catch (\Throwable $exception) {
            $message = $this->safeError($exception->getMessage());
            $run->update(['status' => 'failed', 'failure_summary' => $message, 'completed_at' => now()]);
            $this->notifyFailures($run, $date, [$message]);
            if ($this->configuration()['strict_retention']) {
                $retentionErrors = $this->prune($scheduleType);
                if ($retentionErrors !== []) $this->notifyFailures($run, $date, $retentionErrors);
            }
            return ['ok' => false, 'run_id' => $run->id, 'message' => 'Backup failed: '.$message];
        } finally {
            $this->deleteTree($work);
        }
    }

    private function createDatabaseZip(string $zipPath): void
    {
        $sql = dirname($zipPath).'/database.sql';
        app(DatabaseBackupWriter::class)->write($sql);
        $this->zipFiles($zipPath, ['database.sql' => $sql, 'manifest.json' => $this->manifest('database')]);
        @unlink($sql);
    }

    private function createDirectoryZip(string $zipPath): void
    {
        $root = rtrim((string) config('backups.directory_source', base_path()), '/\\');
        if (! is_dir($root)) throw new RuntimeException('The configured application directory is unavailable for backup.');
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new RuntimeException('Unable to open the full-directory ZIP archive.');
        $files = 0;
        $bytes = 0;
        $backupRoot = realpath((string) config('backups.root')) ?: (string) config('backups.root');
        try {
            $directories = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST);
            foreach ($directories as $directory) {
                if (! $directory->isDir() || $directory->isLink()) continue;
                $path = $directory->getPathname();
                $relative = str_replace('\\', '/', substr($path, strlen($root) + 1));
                if ($this->excludedDirectory($relative)) continue;
                $resolved = realpath($path);
                if ($resolved && ($resolved === $backupRoot || str_starts_with($resolved, rtrim($backupRoot, '/\\').DIRECTORY_SEPARATOR))) continue;
                if (! $zip->addEmptyDir($relative)) throw new RuntimeException('Unable to add an application directory to the ZIP archive.');
            }
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if ($file->isLink() || ! $file->isFile()) continue;
                $path = $file->getPathname();
                $relative = str_replace('\\', '/', substr($path, strlen($root) + 1));
                if ($this->excludedDirectory($relative)) continue;
                $resolved = realpath($path);
                if ($resolved && ($resolved === $backupRoot || str_starts_with($resolved, rtrim($backupRoot, '/\\').DIRECTORY_SEPARATOR))) continue;
                if (++$files > (int) config('backups.max_directory_files')) throw new RuntimeException('The project directory exceeds the configured backup file-count limit.');
                $bytes += $file->getSize();
                if ($bytes > (int) config('backups.max_directory_bytes')) throw new RuntimeException('The project directory exceeds the configured backup size limit.');
                if (! $zip->addFile($path, $relative)) throw new RuntimeException('Unable to add an application file to the directory archive.');
                $zip->setCompressionName($relative, ZipArchive::CM_DEFLATE, 1);
            }
            if (! $zip->addFromString('backup-manifest.json', $this->manifest('full-directory'))) throw new RuntimeException('Unable to write the directory archive manifest.');
        } finally {
            $zip->close();
        }
        $this->assertValidZip($zipPath);
    }

    private function createCombinedZip(string $zipPath, string $work): void
    {
        $this->zipFiles($zipPath, [
            self::ARTIFACTS['database'] => $work.'/'.self::ARTIFACTS['database'],
            self::ARTIFACTS['directory'] => $work.'/'.self::ARTIFACTS['directory'],
            'manifest.json' => $this->manifest('combined'),
        ]);
    }

    /** @param array<string,string> $files */
    private function zipFiles(string $path, array $files): void
    {
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new RuntimeException('Unable to create a backup ZIP file.');
        try {
            foreach ($files as $name => $file) {
                $added = is_file($file) ? $zip->addFile($file, $name) : $zip->addFromString($name, $file);
                if (! $added) throw new RuntimeException('Unable to add a generated backup component.');
                if (str_ends_with(strtolower($name), '.zip')) $zip->setCompressionName($name, ZipArchive::CM_STORE);
                else $zip->setCompressionName($name, ZipArchive::CM_DEFLATE, 1);
            }
        } finally { $zip->close(); }
        $this->assertValidZip($path);
    }

    private function excludedDirectory(string $relative): bool
    {
        foreach (['.git', 'build', 'storage/framework/cache', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'storage/app/private/backup-work'] as $directory) {
            if ($relative === $directory || str_starts_with($relative, $directory.'/')) return true;
        }
        return false;
    }

    private function assertValidZip(string $path): void
    {
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CHECKCONS) !== true) throw new RuntimeException('A generated backup ZIP did not pass integrity validation.');
        $hasEntries = $zip->numFiles > 0;
        $zip->close();
        if (! $hasEntries) throw new RuntimeException('A generated backup ZIP is empty.');
    }

    private function manifest(string $kind): string
    {
        return json_encode(['application' => config('app.name'), 'version' => trim((string) file_get_contents(base_path('VERSION.txt'))), 'kind' => $kind, 'created_at' => now()->toIso8601String(), 'timezone' => config('app.timezone'), 'database_driver' => DB::connection()->getDriverName()], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
    }

    /** @return array{ok:bool,message:string,files?:int} */
    private function uploadToDestination(BackupDestination $destination, BackupRun $run, string $date): array
    {
        $validation = app(BackupDestinationValidator::class)->validate($destination);
        if (! $validation['ok']) {
            $destination->update(['validation_status' => 'failed', 'validation_message' => $validation['message'], 'validated_at' => now()]);
            return ['ok' => false, 'message' => $validation['message']];
        }
        $destination->update(['validation_status' => 'passed', 'validation_message' => $validation['message'], 'validated_at' => now()]);
        $folder = trim($destination->path_prefix, '/').'/'.$date.'/'.$run->schedule_type.'/'.$run->run_uuid;
        $disk = Storage::disk($destination->disk);
        $uploaded = 0;
        try {
            foreach ($run->artifacts()->get() as $artifact) {
                $stream = fopen($artifact->local_path, 'rb');
                if (! $stream) throw new RuntimeException('A generated archive could not be read for upload.');
                try {
                    $ok = $disk->put($folder.'/'.self::ARTIFACTS[$artifact->kind], $stream);
                } finally { fclose($stream); }
                if (! $ok) throw new RuntimeException('The destination rejected an archive upload.');
                $uploaded++;
            }
            return ['ok' => true, 'message' => 'Three archives uploaded to '.$folder.'.', 'files' => $uploaded];
        } catch (\Throwable $exception) {
            // Mail transport failures are suppressed so other destination uploads continue.
            $message = 'Upload failed: '.$this->safeError($exception->getMessage());
            $destination->update(['validation_status' => 'failed', 'validation_message' => $message, 'validated_at' => now()]);
            return ['ok' => false, 'message' => $message];
        }
    }

    /** @param list<string> $reasons */
    public function notifyFailures(?BackupRun $run, string $date, array $reasons): void
    {
        $address = (string) ($this->configuration()['notification_email'] ?? '');
        if (! filter_var($address, FILTER_VALIDATE_EMAIL)) return;
        if (config('operations.mail_status') !== 'active' || config('mail.default') === 'operations-suppressed') return;
        try {
            Mail::raw("Backup date: {$date}\nRun: ".($run?->run_uuid ?? 'destination validation')."\n\n".implode("\n", $reasons), function ($message) use ($address, $date): void {
                $message->to($address)->subject('Elite MBOQ backup issue — '.$date);
            });
        } catch (\Throwable $exception) {
            // A mail failure must never stop backup work or other destinations.
        }
    }

    /** @return list<string> */
    private function prune(string $scheduleType): array
    {
        if ($scheduleType === 'manual') return [];
        $errors = [];
        $configuration = $this->configuration();
        $limit = (int) $configuration['schedules'][$scheduleType]['retention'];
        $runs = BackupRun::query()->where('schedule_type', $scheduleType)
            ->when(! $configuration['strict_retention'], fn ($query) => $query->where('status', 'succeeded'))
            ->orderByDesc('backup_date')->orderByDesc('id')->get();
        foreach ($runs->skip($limit) as $old) {
            $failed = false;
            foreach ($old->destination_results ?? [] as $destinationId => $result) {
                if (! ($result['ok'] ?? false)) continue;
                $destination = BackupDestination::query()->find($destinationId);
                if ($destination) {
                    try {
                        $diskPath = trim($destination->path_prefix, '/').'/'.$old->backup_date->toDateString().'/'.$old->schedule_type.'/'.$old->run_uuid;
                        if (! Storage::disk($destination->disk)->deleteDirectory($diskPath)) throw new RuntimeException('The remote destination did not confirm deletion.');
                    } catch (\Throwable $exception) {
                        $failed = true;
                        $errors[] = $destination->name.' retention cleanup failed: '.$this->safeError($exception->getMessage());
                    }
                }
            }
            if ($failed) continue;
            foreach ($old->artifacts as $artifact) {
                if (is_file($artifact->local_path) && ! @unlink($artifact->local_path)) {
                    $failed = true;
                    $errors[] = 'Local retention cleanup failed for run '.$old->run_uuid.'.';
                }
            }
            if (! $failed) $old->delete();
        }
        return $errors;
    }

    private function deleteTree(string $directory): void
    {
        if (! is_dir($directory)) return;
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $file) $file->isDir() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
        @rmdir($directory);
    }

    private function safeError(string $message): string
    {
        $message = preg_replace('~(://)[^/@\s]+:[^/@\s]+@~', '$1[credentials]@', $message) ?? 'External operation failed.';
        $message = preg_replace('/(password|secret|token|access[_ -]?key)\s*[=:]\s*[^\s,;]+/i', '$1=[redacted]', $message) ?? 'External operation failed.';
        return Str::limit(trim($message), 180, '');
    }
}
