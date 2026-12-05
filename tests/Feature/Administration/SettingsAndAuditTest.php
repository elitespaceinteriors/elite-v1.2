<?php

namespace Tests\Feature\Administration;

use App\Models\AuditEvent;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\SettingsService;
use App\Services\RuntimeMailConfiguration;
use App\Services\RuntimeCacheConfiguration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SettingsAndAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_commercial_safety_settings_have_approved_defaults(): void
    {
        $settings = app(SettingsService::class);
        $this->assertFalse($settings->get('commercial.allow_self_approval'));
        $this->assertFalse($settings->get('commercial.require_approved_rates_for_issue'));
    }

    public function test_runtime_mail_and_cache_share_one_settings_table_probe_per_request(): void
    {
        app()->forgetScopedInstances();
        $schemaProbes = 0;
        DB::listen(function ($query) use (&$schemaProbes): void {
            $sql = strtolower($query->sql);
            if (str_contains($sql, 'sqlite_master') && str_contains($sql, 'system_settings')) {
                $schemaProbes++;
            }
        });

        app(RuntimeMailConfiguration::class)->apply();
        app(RuntimeCacheConfiguration::class)->apply();

        $this->assertSame(1, $schemaProbes);
    }

    public function test_repeated_setting_reads_and_secret_checks_share_one_row_lookup(): void
    {
        app()->forgetScopedInstances();
        $settingReads = 0;
        DB::listen(function ($query) use (&$settingReads): void {
            $sql = strtolower($query->sql);
            if (str_contains($sql, 'system_settings')
                && ! str_contains($sql, 'sqlite_master')
                && in_array('email.password', $query->bindings, true)) {
                $settingReads++;
            }
        });

        $settings = app(SettingsService::class);
        $this->assertNull($settings->get('email.password'));
        $this->assertNull($settings->get('email.password'));
        $this->assertFalse($settings->hasStoredSecret('email.password'));
        $this->assertFalse($settings->hasSecret('email.password'));

        $this->assertSame(1, $settingReads);
    }

    public function test_secret_clear_and_setting_reset_invalidate_request_cached_rows(): void
    {
        Auth::login($this->adminUser());
        $settings = app(SettingsService::class);

        $settings->set('email.password', 'synthetic-test-secret');
        $this->assertSame('synthetic-test-secret', $settings->get('email.password'));
        $settings->clearSecret('email.password');
        $this->assertNull($settings->get('email.password'));
        $this->assertFalse($settings->hasStoredSecret('email.password'));
        $this->assertFalse($settings->hasSecret('email.password'));

        $settings->set('commercial.allow_self_approval', true);
        $this->assertTrue($settings->get('commercial.allow_self_approval'));
        $settings->reset('commercial.allow_self_approval');
        $this->assertFalse($settings->get('commercial.allow_self_approval'));
    }

    public function test_typed_setting_changes_are_recorded_with_actor(): void
    {
        $user = $this->adminUser();
        Auth::login($user);

        app(SettingsService::class)->set('commercial.allow_self_approval', true);

        $this->assertTrue(app(SettingsService::class)->get('commercial.allow_self_approval'));
        $event = AuditEvent::query()->where('action', 'system_setting.updated')->firstOrFail();
        $this->assertSame($user->id, $event->actor_id);
        $this->assertSame('commercial.allow_self_approval', $event->metadata['setting_key']);
        $this->assertFalse($event->before_values['value']);
        $this->assertTrue($event->after_values['value']);
    }

    public function test_decimal_settings_preserve_two_decimal_places_without_floats(): void
    {
        Auth::login($this->adminUser());
        $settings = app(SettingsService::class);
        $settings->set('commercial.default_tax_percent', '18.25');
        $this->assertSame('18.25', $settings->get('commercial.default_tax_percent'));

        try {
            $settings->set('commercial.default_tax_percent', '100.01');
            $this->fail('A tax percentage above 100 must be rejected.');
        } catch (\Illuminate\Validation\ValidationException) {
            $this->assertSame('18.25', $settings->get('commercial.default_tax_percent'));
        }
    }

    public function test_reset_removes_only_the_application_override_and_audits_it(): void
    {
        $user = $this->adminUser();
        Auth::login($user);
        $settings = app(SettingsService::class);
        $settings->set('commercial.allow_self_approval', true);
        $settings->reset('commercial.allow_self_approval');

        $this->assertFalse($settings->get('commercial.allow_self_approval'));
        $this->assertDatabaseMissing('system_settings', ['key' => 'commercial.allow_self_approval']);
        $event = AuditEvent::query()->where('action', 'system_setting.reset')->firstOrFail();
        $this->assertSame($user->id, $event->actor_id);
        $this->assertTrue($event->before_values['value']);
        $this->assertFalse($event->after_values['value']);
    }

    public function test_secret_settings_are_encrypted_and_empty_update_preserves_them(): void
    {
        Auth::login($this->adminUser());
        $settings = app(SettingsService::class);
        $settings->set('email.password', 'synthetic-test-secret');

        $row = SystemSetting::query()->where('key', 'email.password')->firstOrFail();
        $this->assertTrue($row->is_encrypted);
        $this->assertNotSame('synthetic-test-secret', $row->value);
        $this->assertSame('synthetic-test-secret', $settings->get('email.password'));

        $settings->set('email.password', '');
        $this->assertSame('synthetic-test-secret', $settings->get('email.password'));
        $this->assertTrue($settings->hasSecret('email.password'));
        $event = AuditEvent::query()->where('action', 'system_setting.updated')->firstOrFail();
        $this->assertSame(['configured' => true], $event->after_values);
    }

    public function test_audit_logger_redacts_nested_secret_values(): void
    {
        Auth::login($this->activeUser());
        $event = app(AuditLogger::class)->record('diagnostic.example', null, [], [], [
            'transport' => ['password' => 'do-not-store', 'host' => 'mail.example.invalid'],
            'token_value' => 'also-do-not-store',
        ]);

        $json = json_encode($event->metadata);
        $this->assertStringNotContainsString('do-not-store', $json);
        $this->assertStringNotContainsString('also-do-not-store', $json);
        $this->assertSame('[REDACTED]', $event->metadata['transport']['password']);
    }

    public function test_audit_events_are_immutable_through_the_model(): void
    {
        $event = AuditEvent::query()->create(['action' => 'test.immutable']);
        $this->expectException(\LogicException::class);
        $event->update(['action' => 'test.changed']);
    }

    public function test_unknown_settings_cannot_be_written(): void
    {
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(SettingsService::class)->set('app.key', 'not-editable');
    }

    public function test_service_level_setting_write_requires_the_matching_permission(): void
    {
        Auth::login($this->activeUser());
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        app(SettingsService::class)->set('commercial.allow_self_approval', true);
    }

    public function test_system_administration_permission_does_not_grant_smtp_settings_access(): void
    {
        $user = $this->activeUser();
        $role = \App\Models\Role::query()->where('slug', 'viewer')->firstOrFail();
        $systemPermission = \App\Models\Permission::query()->where('key', 'administration.system.manage')->firstOrFail();
        $role->permissions()->attach($systemPermission);
        $user->roles()->attach($role);
        Auth::login($user);

        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        app(SettingsService::class)->set('email.enabled', false);
    }

    public function test_redis_cache_is_activated_only_after_a_matching_successful_test_and_keeps_other_drivers(): void
    {
        $user = $this->adminUser();
        Auth::login($user);
        config(['operations.approved_redis_hosts' => ['redis.example.test']]);
        $settings = app(SettingsService::class);
        $settings->set('redis.enabled', true);
        $settings->set('redis.cache_enabled', true);
        $settings->set('redis.host', 'redis.example.test');
        $settings->set('redis.port', 6379);
        $settings->set('redis.scheme', 'tls');
        $settings->set('redis.database', 0);
        $settings->set('redis.cache_database', 3);
        $settings->set('redis.prefix', 'elite-test:');

        $sessionDriver = config('session.driver');
        $queueDriver = config('queue.default');
        $runtime = app(RuntimeCacheConfiguration::class);
        $this->assertSame('pending-test-database-fallback', $runtime->apply());
        $this->assertSame('database', config('cache.default'));

        \App\Models\OperationalCheck::query()->create([
            'service' => 'redis', 'outcome' => 'passed', 'message' => 'synthetic probe',
            'configuration_fingerprint' => $settings->configurationFingerprint('redis'),
            'resolved_address' => '1.1.1.1', 'actor_id' => $user->id, 'created_at' => now(),
        ]);
        $this->assertSame('redis-failover-active', $runtime->apply());
        $this->assertSame('operations_failover', config('cache.default'));
        $this->assertSame('1.1.1.1', config('database.redis.cache.host'));
        $this->assertSame('redis.example.test', config('database.redis.cache.context.stream.peer_name'));
        $this->assertSame($sessionDriver, config('session.driver'));
        $this->assertSame($queueDriver, config('queue.default'));

        $settings->set('redis.host', 'different.example.test');
        $this->assertSame('pending-test-database-fallback', $runtime->apply());
        $this->assertSame('database', config('cache.default'));
    }

    public function test_skipped_redis_keeps_the_configured_cache_store(): void
    {
        config(['cache.default' => 'file']);

        $this->assertSame('configured-cache', app(RuntimeCacheConfiguration::class)->apply());
        $this->assertSame('file', config('cache.default'));
    }

    public function test_disabled_application_mail_uses_the_no_delivery_driver(): void
    {
        $previous = config('mail.default');
        Auth::login($this->adminUser());
        app(SettingsService::class)->set('email.enabled', false);

        $this->assertSame('disabled', app(RuntimeMailConfiguration::class)->apply());
        $this->assertSame('operations-suppressed', config('mail.default'));

        config(['mail.default' => $previous]);
    }

    public function test_mail_runtime_requires_a_matching_tls_test_and_uses_the_pinned_ip(): void
    {
        $user = $this->adminUser();
        Auth::login($user);
        config(['operations.approved_smtp_hosts' => ['mail.example.test']]);
        $settings = app(SettingsService::class);
        $settings->set('email.enabled', true);
        $settings->set('email.host', 'mail.example.test');
        $settings->set('email.port', 465);
        $settings->set('email.encryption', 'tls');
        $settings->set('email.password', 'synthetic-test-secret');
        $settings->set('email.from_address', 'noreply@example.test');

        $previous = config('mail.default');
        $runtime = app(RuntimeMailConfiguration::class);
        $this->assertSame('pending', $runtime->apply());
        $this->assertSame('operations-suppressed', config('mail.default'));

        \App\Models\OperationalCheck::query()->create([
            'service' => 'smtp', 'outcome' => 'passed', 'message' => 'synthetic check',
            'configuration_fingerprint' => $settings->configurationFingerprint('smtp'),
            'resolved_address' => '8.8.8.8', 'actor_id' => $user->id, 'created_at' => now(),
        ]);
        $this->assertSame('active', $runtime->apply());
        $this->assertSame('smtp', config('mail.default'));
        $this->assertSame('operations-smtp-pinned', config('mail.mailers.smtp.transport'));
        $this->assertSame('8.8.8.8', config('mail.mailers.smtp.resolved_address'));

        config(['mail.default' => $previous]);
    }

    public function test_pinned_smtp_factory_preserves_tls_hostname_verification(): void
    {
        $transport = app(\App\Mail\PinnedSmtpTransportFactory::class)->create([
            'scheme' => 'smtps', 'host' => 'mail.example.test', 'resolved_address' => '8.8.8.8',
            'port' => 465, 'timeout' => 5, 'username' => null, 'password' => null,
        ]);
        $stream = $transport->getStream();

        $this->assertSame('8.8.8.8', $stream->getHost());
        $this->assertTrue($stream->getStreamOptions()['ssl']['verify_peer']);
        $this->assertTrue($stream->getStreamOptions()['ssl']['verify_peer_name']);
        $this->assertSame('mail.example.test', $stream->getStreamOptions()['ssl']['peer_name']);
    }

    public function test_unreadable_smtp_credential_degrades_safely_without_breaking_runtime(): void
    {
        Auth::login($this->adminUser());
        config(['operations.approved_smtp_hosts' => ['mail.example.test']]);
        $settings = app(SettingsService::class);
        $settings->set('email.enabled', true);
        $settings->set('email.password', 'synthetic-secret');
        $originalKey = config('app.key');
        $previousMailer = config('mail.default');
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        app()->forgetInstance('encrypter');
        Crypt::clearResolvedInstance('encrypter');
        try {
            $this->assertTrue($settings->hasStoredSecret('email.password'));
            $this->assertFalse($settings->hasSecret('email.password'));
            $this->assertSame('degraded', app(RuntimeMailConfiguration::class)->apply());
            $this->assertSame('operations-suppressed', config('mail.default'));
            $this->assertSame('degraded', config('operations.mail_status'));
        } finally {
            config(['app.key' => $originalKey, 'mail.default' => $previousMailer]);
            app()->forgetInstance('encrypter');
            Crypt::clearResolvedInstance('encrypter');
        }
    }

    private function activeUser(): User
    {
        return User::factory()->create([
            'status' => 'active',
            'entra_tenant_id' => '11111111-1111-4111-8111-111111111111',
            'entra_object_id' => fake()->uuid(),
        ]);
    }

    private function adminUser(): User
    {
        $user = $this->activeUser();
        $user->roles()->attach(\App\Models\Role::query()->where('is_super_admin', true)->firstOrFail());
        return $user;
    }
}
