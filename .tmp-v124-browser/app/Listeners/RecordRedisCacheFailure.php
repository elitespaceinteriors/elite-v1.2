<?php

namespace App\Listeners;

use App\Models\OperationalCheck;
use App\Services\SettingsService;
use Illuminate\Cache\Events\CacheFailedOver;

final class RecordRedisCacheFailure
{
    public function __invoke(CacheFailedOver $event): void
    {
        if ($event->storeName !== 'redis') {
            return;
        }

        try {
            $settings = app(SettingsService::class);
            $last = OperationalCheck::query()->where('service', 'redis')->latest('created_at')->latest('id')->first();
            OperationalCheck::query()->create([
                'service' => 'redis',
                'outcome' => 'failed',
                'message' => 'Redis cache failed over to the database store. Retest the approved endpoint before reactivation.',
                'configuration_fingerprint' => $settings->configurationFingerprint('redis'),
                'resolved_address' => $last?->resolved_address,
                'actor_id' => null,
                'created_at' => now(),
            ]);
        } catch (\Throwable) {
            // A cache failure must not break the database-backed fallback path.
        }
    }
}
