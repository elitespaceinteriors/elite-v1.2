<?php

namespace Tests\Feature\Administration;

use App\Services\RedisConnectionTester;
use App\Services\SettingsService;
use App\Services\SmtpConnectionTester;
use App\Listeners\RecordRedisCacheFailure;
use Illuminate\Cache\Events\CacheFailedOver;
use App\Services\HostAddressResolver;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class NetworkDiagnosticsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_smtp_probe_refuses_non_allowlisted_hosts_without_connecting(): void
    {
        config(['operations.approved_smtp_hosts' => []]);
        $result = app(SmtpConnectionTester::class)->test('127.0.0.1', 465, 'tls', 1);

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('allowlist', $result['message']);
    }

    public function test_smtp_probe_rejects_cleartext_or_unapproved_ports(): void
    {
        config(['operations.approved_smtp_hosts' => ['mail.example.invalid']]);
        $result = app(SmtpConnectionTester::class)->test('mail.example.invalid', 25, 'none', 1);

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('TLS', $result['message']);
    }

    public function test_smtp_probe_rejects_private_loopback_and_link_local_dns_results_without_connecting(): void
    {
        config(['operations.approved_smtp_hosts' => ['mail.example.test']]);
        foreach (['10.0.0.10', '127.0.0.1', '169.254.10.10'] as $ip) {
            $resolver = $this->createMock(HostAddressResolver::class);
            $resolver->method('resolve')->with('mail.example.test')->willReturn([$ip]);
            $result = (new SmtpConnectionTester($resolver))->test('mail.example.test', 465, 'tls', 1);
            $this->assertFalse($result['ok'], "Expected {$ip} to be rejected without network access.");
            $this->assertStringContainsString('public, non-reserved', $result['message']);
        }
    }

    public function test_redis_probe_refuses_unapproved_host_without_connecting(): void
    {
        config(['operations.approved_redis_hosts' => []]);
        $settings = app(SettingsService::class);
        $user = User::factory()->create([
            'status' => 'active',
            'entra_tenant_id' => '11111111-1111-4111-8111-111111111111',
            'entra_object_id' => fake()->uuid(),
        ]);
        $user->roles()->attach(Role::query()->where('is_super_admin', true)->firstOrFail());
        Auth::login($user);
        $settings->set('redis.host', '127.0.0.1');
        $result = app(RedisConnectionTester::class)->test($settings);

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('allowlist', $result['message']);
    }

    public function test_redis_runtime_failure_records_sanitized_circuit_open_state(): void
    {
        app(RecordRedisCacheFailure::class)(new CacheFailedOver('redis', new \RuntimeException('secret=do-not-store')));

        $check = \App\Models\OperationalCheck::query()->where('service', 'redis')->firstOrFail();
        $this->assertSame('failed', $check->outcome);
        $this->assertStringContainsString('database store', $check->message);
        $this->assertStringNotContainsString('do-not-store', $check->message);
    }
}
