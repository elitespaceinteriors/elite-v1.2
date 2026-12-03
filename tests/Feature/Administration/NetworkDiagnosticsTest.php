<?php

namespace Tests\Feature\Administration;

use App\Services\RedisConnectionTester;
use App\Services\SettingsService;
use App\Services\SmtpConnectionTester;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NetworkDiagnosticsTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_redis_probe_refuses_unapproved_host_without_connecting(): void
    {
        config(['operations.approved_redis_hosts' => []]);
        $settings = $this->createMock(SettingsService::class);
        $settings->method('get')->willReturnMap([
            ['redis.host', '127.0.0.1'],
            ['redis.prefix', 'elite_mboq:'],
        ]);
        $result = app(RedisConnectionTester::class)->test($settings);

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('allowlist', $result['message']);
    }
}
