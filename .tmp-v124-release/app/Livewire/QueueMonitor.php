<?php

namespace App\Livewire;

use App\Models\AuditEvent;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

class QueueMonitor extends Component
{
    public string $notice = '';

    public function retry(int $id): void
    {
        Gate::authorize('administration.system.manage');
        $failed = DB::table('failed_jobs')->where('id', $id)->first();
        abort_unless($failed, 404);
        $payload = json_decode((string) $failed->payload, true);
        $jobClass = data_get($payload, 'data.commandName');
        $allowlist = config('operations.retryable_job_classes', []);
        abort_unless(is_string($jobClass) && in_array($jobClass, $allowlist, true), 403, 'This failed job type is not approved for web retry.');

        try {
            Artisan::call('queue:retry', ['id' => [(string) $id]]);
            app(AuditLogger::class)->record('queue.job.retry_requested', null, [], [], ['failed_job_id' => $id, 'job_type' => $jobClass]);
            $this->notice = 'The approved job was returned to the queue.';
        } catch (\Throwable) {
            app(AuditLogger::class)->record('queue.job.retry_failed', null, [], [], ['failed_job_id' => $id, 'job_type' => $jobClass]);
            $this->notice = 'Retry failed. Technical details were suppressed.';
        }
    }

    public function render(): mixed
    {
        Gate::authorize('administration.system.manage');
        $pending = $this->countTable('jobs');
        $failed = $this->countTable('failed_jobs');
        $failedRows = [];
        try {
            $failedRows = DB::table('failed_jobs')->select(['id', 'uuid', 'queue', 'payload', 'failed_at'])->latest('failed_at')->limit(25)->get()
                ->map(function ($row): array {
                    $payload = json_decode((string) $row->payload, true);
                    return [
                        'id' => (int) $row->id,
                        'uuid' => substr((string) $row->uuid, 0, 8).'…',
                        'queue' => (string) $row->queue,
                        'job' => \Illuminate\Support\Str::limit(class_basename((string) data_get($payload, 'data.commandName', 'Unknown job')), 80, '…'),
                        'failed_at' => $row->failed_at,
                        'retryable' => in_array(data_get($payload, 'data.commandName'), config('operations.retryable_job_classes', []), true),
                    ];
                })->all();
        } catch (\Throwable) {
            $failedRows = [];
        }

        return view('livewire.queue-monitor', [
            'pendingCount' => $pending,
            'failedCount' => $failed,
            'failedRows' => $failedRows,
            'driver' => config('queue.default'),
            'workerStatus' => 'Worker process status is deployment-managed and cannot be inferred from the jobs table.',
        ])->layout('components.layouts.app', ['title' => 'Queue and jobs']);
    }

    private function countTable(string $table): ?int
    {
        try {
            return DB::table($table)->count();
        } catch (\Throwable) {
            return null;
        }
    }
}
