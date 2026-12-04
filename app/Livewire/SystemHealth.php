<?php

namespace App\Livewire;

use App\Models\OperationalCheck;
use App\Services\SettingsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;

class SystemHealth extends Component
{
    public function render(): mixed
    {
        Gate::authorize('administration.system.manage');
        $checks = OperationalCheck::query()->latest('created_at')->get()->unique('service')->keyBy('service');
        $settings = app(SettingsService::class);
        $database = 'Failed';
        try {
            DB::select('select 1');
            $database = 'Connected';
        } catch (\Throwable) {
            $database = 'Unavailable';
        }
        $smtp = match (config('operations.mail_status', config('mail.default'))) {
            'degraded' => 'Stored SMTP credential cannot be decrypted; delivery is suppressed',
            'pending' => 'SMTP is enabled but not completely configured/tested; delivery is suppressed',
            'disabled' => 'Disabled; application email is suppressed',
            'smtp' => $checks->get('smtp')?->outcome === 'passed' ? 'Active; last transport check passed' : 'Active; no successful connection check recorded',
            'active' => $checks->get('smtp')?->outcome === 'passed' ? 'Active; last transport check passed' : 'Active; no successful connection check recorded',
            default => 'Deployment mailer: '.(string) config('mail.default'),
        };
        $redis = ! $settings->get('redis.enabled')
            ? 'Disabled by configuration'
            : ($checks->get('redis')?->outcome === 'failed'
                ? 'Redis failed over to database cache; admin retest required'
                : ($checks->get('redis')?->outcome === 'passed' ? 'Last cache check passed' : 'Enabled, but no successful check recorded'));

        return view('livewire.system-health', [
            'items' => [
                ['Application', config('app.name').' · '.(string) config('app.env'), 'healthy'],
                ['Laravel / PHP', app()->version().' / '.PHP_VERSION, 'healthy'],
                ['Database', $database, $database === 'Connected' ? 'healthy' : 'failed'],
                ['Storage', is_writable(storage_path()) ? 'Writable' : 'Not writable', is_writable(storage_path()) ? 'healthy' : 'failed'],
                ['Cache', 'Configured driver: '.(string) config('cache.default'), 'info'],
                ['Redis cache mode', (string) config('operations.cache_status', 'deployment-managed'), 'info'],
                ['Redis', $redis, str_contains($redis, 'passed') || str_starts_with($redis, 'Disabled') ? 'healthy' : 'warning'],
                ['SMTP', $smtp, str_contains($smtp, 'passed') || str_starts_with($smtp, 'Disabled') ? 'healthy' : (str_contains($smtp, 'decrypted') ? 'failed' : 'warning')],
                ['Queue', 'Configured driver: '.(string) config('queue.default').'; worker status is deployment-managed.', 'info'],
                ['Failed jobs', $this->failedJobCount(), 'info'],
                ['Scheduler', 'Not verifiable without an external scheduler heartbeat.', 'warning'],
                ['Backup', $this->backupStatus(), 'info'],
                ['Maintenance', app()->isDownForMaintenance() ? 'Application is in maintenance mode' : 'Application is online', app()->isDownForMaintenance() ? 'warning' : 'healthy'],
                ['Production debug mode', app()->environment('production') && config('app.debug') ? 'Debug is enabled' : 'No production debug exposure detected', app()->environment('production') && config('app.debug') ? 'failed' : 'healthy'],
            ],
            'lastChecks' => $checks,
        ])->layout('components.layouts.app', ['title' => 'System health']);
    }

    private function failedJobCount(): string
    {
        try {
            return (string) DB::table('failed_jobs')->count();
        } catch (\Throwable) {
            return 'Not available';
        }
    }

    private function backupStatus(): string
    {
        try {
            $latest = \App\Models\BackupRun::query()->latest('started_at')->first();
            $destinations = \App\Models\BackupDestination::query()->where('enabled', true)->count();
            return ($latest ? 'Last run '.$latest->status.' at '.$latest->started_at?->format('d M Y H:i') : 'No runs yet').'; '.$destinations.' enabled destinations.';
        } catch (\Throwable) {
            return 'Backup monitoring tables are not available.';
        }
    }
}
