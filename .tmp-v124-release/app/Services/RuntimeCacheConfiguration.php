<?php

namespace App\Services;

use App\Models\OperationalCheck;
use Illuminate\Support\Facades\Schema;

/** Apply only cache settings; session and queue drivers are never changed here. */
final class RuntimeCacheConfiguration
{
    public function __construct(private readonly HostAddressResolver $resolver) {}

    public function apply(): string
    {
        try {
            if (! Schema::hasTable('system_settings')) {
                return $this->state('deployment');
            }
            $settings = app(SettingsService::class);
            if (! $settings->get('redis.cache_enabled')) {
                config(['cache.default' => 'database']);
                return $this->state('database-fallback');
            }
            if (! $settings->get('redis.enabled')) {
                config(['cache.default' => 'database']);
                return $this->state('database-fallback');
            }

            $host = strtolower(trim((string) $settings->get('redis.host')));
            $check = OperationalCheck::query()->where('service', 'redis')->latest('created_at')->latest('id')->first();
            $ip = $check?->resolved_address;
            $ready = in_array($host, config('operations.approved_redis_hosts', []), true)
                && $check?->outcome === 'passed'
                && $ip !== null
                && $this->resolver->isPublicAddress($ip)
                && hash_equals((string) $check->configuration_fingerprint, $settings->configurationFingerprint('redis'));
            if (! $ready) {
                config(['cache.default' => 'database']);
                return $this->state('pending-test-database-fallback');
            }

            $client = extension_loaded('redis') ? 'phpredis' : 'predis';
            $tls = [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'peer_name' => $host,
                'SNI_enabled' => true,
            ];
            config([
                'database.redis.client' => $client,
                'database.redis.cache.url' => null,
                'database.redis.cache.scheme' => 'tls',
                'database.redis.cache.host' => $ip,
                'database.redis.cache.username' => $settings->get('redis.username') ?: null,
                'database.redis.cache.password' => $settings->get('redis.password') ?: null,
                'database.redis.cache.port' => (int) $settings->get('redis.port'),
                'database.redis.cache.database' => (int) $settings->get('redis.cache_database'),
                'database.redis.cache.timeout' => (int) $settings->get('redis.timeout'),
                'database.redis.cache.read_timeout' => (int) $settings->get('redis.timeout'),
                'database.redis.cache.ssl' => $tls,
                'database.redis.cache.context' => ['stream' => $tls],
                'cache.stores.redis.connection' => 'cache',
                'cache.stores.redis.lock_connection' => 'cache',
                'cache.stores.operations_failover' => ['driver' => 'failover', 'stores' => ['redis', 'database']],
                'cache.default' => 'operations_failover',
                'cache.prefix' => (string) $settings->get('redis.prefix'),
            ]);

            return $this->state('redis-failover-active');
        } catch (\Throwable) {
            config(['cache.default' => 'database']);
            return $this->state('degraded-database-fallback');
        }
    }

    private function state(string $state): string
    {
        config(['operations.cache_status' => $state]);
        return $state;
    }
}
