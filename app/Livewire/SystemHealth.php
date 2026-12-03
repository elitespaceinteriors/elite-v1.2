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
        $smtp = ! $settings->get('email.enabled')
            ? 'Disabled by configuration'
            : ($checks->get('smtp')?->outcome === 'passed' ? 'Last transport check passed' : 'Enabled, but no successful check recorded');
        $redis = ! $settings->get('redis.enabled')
            ? 'Disabled by configuration'
            : ($checks->get('redis')?->outcome === 'passed' ? 'Last cache check passed' : 'Enabled, but no successful check recorded');

        return view('livewire.system-health', [
            'items' => [
                ['Application', config('app.name').' · '.(string) config('app.env'), 'healthy'],
                ['Laravel / PHP', app()->version().' / '.PHP_VERSION, 'healthy'],
                ['Database', $database, $database === 'Connected' ? 'healthy' : 'failed'],
                ['Storage', is_writable(storage_path()) ? 'Writable' : 'Not writable', is_writable(storage_path()) ? 'healthy' : 'failed'],
                ['Cache', 'Configured driver: '.(string) config('cache.default'), 'info'],
                ['Redis', $redis, str_contains($redis, 'passed') || str_starts_with($redis, 'Disabled') ? 'healthy' : 'warning'],
                ['SMTP', $smtp, str_contains($smtp, 'passed') || str_starts_with($smtp, 'Disabled') ? 'healthy' : 'warning'],
                ['Queue', 'Configured driver: '.(string) config('queue.default').'; worker status is deployment-managed.', 'info'],
                ['Failed jobs', $this->failedJobCount(), 'info'],
                ['Scheduler', 'Not verifiable without an external scheduler heartbeat.', 'warning'],
                ['Backup', 'No automated backup integration is configured or verified.', 'warning'],
                ['Maintenance', app()->isDownForMaintenance() ? 'Application is in maintenance mode' : 'Application is online', app()->isDownForMaintenance() ? 'warning' : 'healthy'],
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
}
