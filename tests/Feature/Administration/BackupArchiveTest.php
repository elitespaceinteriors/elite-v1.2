<?php

namespace Tests\Feature\Administration;

use App\Models\BackupDestination;
use App\Services\BackupManagerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

final class BackupArchiveTest extends TestCase
{
    use RefreshDatabase;

    public function test_manual_backup_creates_all_three_archives_and_uploads_to_a_validated_destination(): void
    {
        if (! class_exists(ZipArchive::class)) self::markTestSkipped('ZipArchive extension is required.');
        Storage::fake('backup_remote');
        config(['filesystems.disks.backup_remote.driver' => 's3']);
        $destination = BackupDestination::query()->create([
            'name' => 'Synthetic remote', 'disk' => 'backup_remote', 'path_prefix' => 'synthetic',
            'enabled' => true, 'validation_status' => 'passed', 'validation_message' => 'Synthetic test disk',
        ]);
        config(['filesystems.disks.backup_unavailable' => ['driver' => 's3']]);
        $unavailable = BackupDestination::query()->create([
            'name' => 'Synthetic unavailable remote', 'disk' => 'backup_unavailable', 'path_prefix' => 'private-backups',
            'enabled' => true, 'validation_status' => 'passed', 'validation_message' => 'Synthetic unavailable service',
        ]);

        $result = app(BackupManagerService::class)->execute('manual', '2026-12-04');

        self::assertFalse($result['ok']);
        $run = \App\Models\BackupRun::query()->findOrFail($result['run_id']);
        self::assertSame('partial_failure', $run->status);
        self::assertSame(['combined', 'database', 'directory'], $run->artifacts()->orderBy('kind')->pluck('kind')->all());
        foreach (['database-backup.zip', 'full-directory-backup.zip', 'combined-backup.zip'] as $filename) {
            Storage::disk('backup_remote')->assertExists('synthetic/2026-12-04/manual/'.$run->run_uuid.'/'.$filename);
        }
        self::assertSame(3, $run->destination_results[$destination->id]['files']);
        self::assertTrue($run->destination_results[$destination->id]['ok']);
        self::assertFalse($run->destination_results[$unavailable->id]['ok']);
    }
}
