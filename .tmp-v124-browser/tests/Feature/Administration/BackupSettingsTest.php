<?php

namespace Tests\Feature\Administration;

use App\Models\SystemSetting;
use App\Models\User;
use App\Services\BackupManagerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class BackupSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_backup_settings_require_at_least_one_schedule(): void
    {
        $configuration = app(BackupManagerService::class)->defaults();

        try {
            app(BackupManagerService::class)->saveConfiguration($configuration);
            self::fail('At least one schedule must be enabled.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('schedules', $exception->errors());
        }
    }

    public function test_backup_settings_accept_valid_schedules_and_retention_limits(): void
    {
        $configuration = app(BackupManagerService::class)->defaults();
        $configuration['schedules']['daily'] = ['enabled' => true, 'days' => [1, 3, 5], 'retention' => 9999];
        $configuration['notification_email'] = 'backup@example.test';
        app(BackupManagerService::class)->saveConfiguration($configuration);

        self::assertDatabaseHas('system_settings', ['key' => 'backup.configuration', 'value_type' => 'json']);
        self::assertSame([1, 3, 5], app(BackupManagerService::class)->configuration()['schedules']['daily']['days']);
    }

    public function test_backup_settings_reject_retention_above_9999(): void
    {
        $configuration = app(BackupManagerService::class)->defaults();
        $configuration['schedules']['daily'] = ['enabled' => true, 'days' => [1], 'retention' => 10000];

        $this->expectException(ValidationException::class);
        app(BackupManagerService::class)->saveConfiguration($configuration);
    }

    public function test_backup_page_is_permission_protected_and_renders_for_a_super_administrator(): void
    {
        $this->seed();
        $this->get('/admin/backups')->assertRedirect('/login');

        $user = User::factory()->create(['status' => 'active', 'entra_tenant_id' => '11111111-1111-4111-8111-111111111111', 'entra_object_id' => fake()->uuid()]);
        $this->actingAs($user)->get('/admin/backups')->assertForbidden();

        $user->roles()->attach(\App\Models\Role::query()->where('is_super_admin', true)->firstOrFail());
        app(\App\Auth\PermissionResolver::class)->forget();
        $this->actingAs($user->fresh())->get('/admin/backups')->assertOk()->assertSee('Schedule and retention')->assertSee('External destinations')->assertSee('Recent backup runs');
    }
}
