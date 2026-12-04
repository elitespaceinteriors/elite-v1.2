<?php

namespace App\Services;

use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;

final class RedisConnectionTester
{
    public function __construct(private readonly HostAddressResolver $resolver) {}

    /** @return array{ok:bool,message:string,ip?:string} */
    public function test(SettingsService $settings): array
    {
        $host = strtolower(trim((string) $settings->get('redis.host')));
        if ($host === '' || ! in_array($host, config('operations.approved_redis_hosts', []), true)) {
            return ['ok' => false, 'message' => 'Redis host is not in the deployment-managed allowlist.'];
        }
        $addresses = $this->resolver->resolve($host);
        if ($addresses === [] || count(array_filter($addresses, $this->resolver->isPublicAddress(...))) !== count($addresses)) {
            return ['ok' => false, 'message' => 'Redis host DNS must resolve only to public, non-reserved addresses.'];
        }

        $name = 'operations_probe';
        $prefix = preg_replace('/[^A-Za-z0-9:_-]/', '', (string) $settings->get('redis.prefix')) ?: 'elite_mboq:';
        $key = $prefix.'health:'.Str::uuid();
        $client = extension_loaded('redis') ? 'phpredis' : 'predis';
        $tls = ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host, 'SNI_enabled' => true];
        config(['database.redis.client' => $client, 'database.redis.'.$name => [
            'url' => null,
            'scheme' => 'tls',
            'host' => $addresses[0],
            'username' => $settings->get('redis.username') ?: null,
            'password' => $settings->get('redis.password') ?: null,
            'port' => (int) $settings->get('redis.port'),
            'database' => (int) $settings->get('redis.database'),
            'read_timeout' => min((int) $settings->get('redis.timeout'), 5),
            'timeout' => min((int) $settings->get('redis.timeout'), 5),
            'persistent' => false,
            'ssl' => $tls,
            'context' => ['stream' => $tls],
        ]]);

        try {
            $connection = Redis::connection($name);
            $connection->setex($key, 20, 'ok');
            $read = $connection->get($key);
            $connection->del($key);
            return $read === 'ok'
                ? ['ok' => true, 'message' => 'Redis connection and scoped write/read/delete succeeded.', 'ip' => $addresses[0]]
                : ['ok' => false, 'message' => 'Redis connection succeeded but the scoped cache round-trip failed.'];
        } catch (\Throwable) {
            try {
                Redis::purge($name);
            } catch (\Throwable) {
                // Suppress driver details from a health probe.
            }
            return ['ok' => false, 'message' => 'Redis connection or cache check failed; server details were suppressed.'];
        } finally {
            try {
                Redis::purge($name);
            } catch (\Throwable) {
                // Keep failures sanitized.
            }
        }
    }
}
