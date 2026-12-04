<?php

namespace App\Livewire;

use App\Models\BackupDestination;
use App\Models\BackupRun;
use App\Services\AuditLogger;
use App\Services\BackupDestinationValidator;
use App\Services\BackupManagerService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Component;

final class BackupManager extends Component
{
    public array $configuration = [];
    public string $destinationName = '';
    public string $destinationDisk = '';
    public string $destinationPath = 'elite-backups';
    public bool $destinationEnabled = true;
    public string $notice = '';
    public string $noticeTone = 'info';

    public function mount(): void
    {
        Gate::authorize('administration.system.manage');
        $this->configuration = app(BackupManagerService::class)->configuration();
        $this->destinationDisk = array_key_first($this->externalDisks()) ?? '';
    }

    public function applyPendingMigrations(): void
    {
        Gate::authorize('administration.system.manage');
        abort_if($this->schemaReady(), 409, 'Backup tables are already installed.');
        try {
            $exit = Artisan::call('migrate', ['--force' => true, '--no-interaction' => true]);
            if ($exit !== 0 || ! $this->schemaReady()) throw new \RuntimeException('Pending migrations did not create the backup tables.');
            app(AuditLogger::class)->record('backup.schema.migrated', null, [], ['tables_ready' => true]);
            $this->notice = 'Pending application migrations completed. Backup management is ready.';
            $this->noticeTone = 'success';
        } catch (\Throwable $exception) {
            report($exception);
            $this->notice = 'The database update could not be completed. Check application logs and resolve pending migrations before retrying.';
            $this->noticeTone = 'warning';
        }
    }

    public function saveSettings(): void
    {
        Gate::authorize('administration.system.manage');
        app(BackupManagerService::class)->saveConfiguration($this->configuration);
        $this->notice = 'Backup schedule and retention settings saved.';
        $this->noticeTone = 'success';
        $this->configuration = app(BackupManagerService::class)->configuration();
    }

    public function addDestination(): void
    {
        Gate::authorize('administration.system.manage');
        $data = $this->validate([
            'destinationName' => ['required', 'string', 'max:100'],
            'destinationDisk' => ['required', 'string', 'in:'.implode(',', array_keys($this->externalDisks()))],
            'destinationPath' => ['required', 'string', 'max:500', 'regex:/^[A-Za-z0-9._\/-]+$/'],
            'destinationEnabled' => ['boolean'],
        ]);
        abort_if(str_contains($data['destinationPath'], '..'), 422, 'Destination paths may not contain parent-directory segments.');
        $destination = BackupDestination::query()->create([
            'name' => trim($data['destinationName']), 'disk' => $data['destinationDisk'],
            'path_prefix' => trim($data['destinationPath'], '/'), 'enabled' => $data['destinationEnabled'],
            'validation_status' => 'pending',
        ]);
        $this->validateDestination($destination);
        app(AuditLogger::class)->record('backup.destination.created', $destination, [], ['name' => $destination->name, 'disk' => $destination->disk, 'enabled' => $destination->enabled]);
        $this->destinationName = '';
        $this->notice = $destination->validation_status === 'passed' ? 'Destination validated and saved.' : 'Destination saved with a validation failure. Check its status; failures are emailed when SMTP is available.';
        $this->noticeTone = $destination->validation_status === 'passed' ? 'success' : 'warning';
    }

    public function testDestination(int $destinationId): void
    {
        Gate::authorize('administration.system.manage');
        $destination = BackupDestination::query()->findOrFail($destinationId);
        $this->validateDestination($destination);
        $this->notice = $destination->validation_status === 'passed' ? 'Destination validation succeeded.' : 'Destination validation failed: '.$destination->validation_message;
        $this->noticeTone = $destination->validation_status === 'passed' ? 'success' : 'warning';
    }

    public function setDestinationEnabled(int $destinationId, bool $enabled): void
    {
        Gate::authorize('administration.system.manage');
        $destination = BackupDestination::query()->findOrFail($destinationId);
        if ($enabled) $this->validateDestination($destination);
        $destination->update(['enabled' => $enabled && $destination->validation_status === 'passed']);
        app(AuditLogger::class)->record('backup.destination.status_changed', $destination, [], ['enabled' => $destination->enabled]);
        $this->notice = $destination->enabled ? 'Destination enabled after validation.' : 'Destination disabled.';
        $this->noticeTone = $destination->enabled ? 'success' : 'info';
    }

    public function deleteDestination(int $destinationId): void
    {
        Gate::authorize('administration.system.manage');
        $destination = BackupDestination::query()->findOrFail($destinationId);
        app(AuditLogger::class)->record('backup.destination.deleted', $destination, ['name' => $destination->name, 'disk' => $destination->disk], []);
        $destination->delete();
        $this->notice = 'Backup destination deleted. Previous remote backup folders are retained.';
        $this->noticeTone = 'success';
    }

    public function runNow(): void
    {
        Gate::authorize('administration.system.manage');
        $result = app(BackupManagerService::class)->execute('manual');
        $this->notice = $result['message'];
        $this->noticeTone = $result['ok'] ? 'success' : 'warning';
    }

    private function validateDestination(BackupDestination $destination): void
    {
        $result = app(BackupDestinationValidator::class)->validate($destination);
        $destination->update([
            'validation_status' => $result['ok'] ? 'passed' : 'failed', 'validation_message' => $result['message'],
            'validated_at' => now(), 'validated_by' => auth()->id(), 'enabled' => $result['ok'] && $destination->enabled,
        ]);
        if (! $result['ok']) app(BackupManagerService::class)->notifyFailures(null, now()->toDateString(), [$destination->name.' validation failed: '.$result['message']]);
    }

    /** @return array<string,string> */
    private function externalDisks(): array
    {
        $disks = [];
        foreach (config('filesystems.disks', []) as $name => $definition) {
            if (! in_array($definition['driver'] ?? '', config('backups.eligible_disk_drivers', []), true)) continue;
            try {
                \Illuminate\Support\Facades\Storage::disk($name); // Hide configured drivers whose optional adapter is not installed.
                $disks[$name] = $name.' ('.strtoupper($definition['driver']).')';
            } catch (\Throwable) {
                continue;
            }
        }
        return $disks;
    }

    public function render(): mixed
    {
        Gate::authorize('administration.system.manage');
        $ready = $this->schemaReady();
        return view('livewire.backup-manager', [
            'schemaReady' => $ready,
            'destinations' => $ready ? BackupDestination::query()->orderBy('id')->get() : collect(),
            'runs' => $ready ? BackupRun::query()->with('artifacts')->latest('started_at')->limit(20)->get() : collect(),
            'externalDisks' => $this->externalDisks(),
            'daysOfWeek' => [0 => 'Sunday', 1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday'],
        ])->layout('components.layouts.app', ['title' => 'Backup management']);
    }

    private function schemaReady(): bool
    {
        try {
            return Schema::hasTable('backup_destinations') && Schema::hasTable('backup_runs') && Schema::hasTable('backup_artifacts');
        } catch (\Throwable) { return false; }
    }
}
