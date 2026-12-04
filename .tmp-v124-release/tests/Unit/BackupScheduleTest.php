<?php

namespace Tests\Unit;

use App\Services\BackupManagerService;
use Illuminate\Support\Carbon;
use Tests\TestCase;

final class BackupScheduleTest extends TestCase
{
    public function test_due_schedules_run_daily_before_monthly_when_the_dates_coincide(): void
    {
        $configuration = [
            'run_time' => '02:00',
            'schedules' => [
                'daily' => ['enabled' => true, 'days' => [2]],
                'weekly' => ['enabled' => true, 'day' => 2],
                'monthly' => ['enabled' => true, 'days' => [1]],
            ],
        ];

        self::assertSame(['daily', 'weekly', 'monthly'], app(BackupManagerService::class)->dueSchedules(
            $configuration,
            Carbon::parse('2026-12-01 02:00:00', 'Asia/Kolkata'),
        ));
    }

    public function test_schedule_does_not_run_outside_its_configured_local_minute(): void
    {
        $configuration = [
            'run_time' => '02:00',
            'schedules' => [
                'daily' => ['enabled' => true, 'days' => [2]],
                'weekly' => ['enabled' => false, 'day' => 2],
                'monthly' => ['enabled' => false, 'days' => []],
            ],
        ];

        self::assertSame([], app(BackupManagerService::class)->dueSchedules(
            $configuration,
            Carbon::parse('2026-12-01 02:01:00', 'Asia/Kolkata'),
        ));
    }
}
