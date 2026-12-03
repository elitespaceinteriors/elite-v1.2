<?php

namespace Tests\Feature\Administration;

use App\Models\AuditEvent;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\SettingsService;
use App\Services\RuntimeMailConfiguration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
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

    public function test_disabled_application_mail_uses_the_no_delivery_driver(): void
    {
        $previous = config('mail.default');
        Auth::login($this->adminUser());
        app(SettingsService::class)->set('email.enabled', false);

        $this->assertSame('disabled', app(RuntimeMailConfiguration::class)->apply());
        $this->assertSame('operations-suppressed', config('mail.default'));

        config(['mail.default' => $previous]);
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
