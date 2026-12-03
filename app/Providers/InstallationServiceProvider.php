<?php

namespace App\Providers;

use App\Services\InstallationService;
use Illuminate\Support\ServiceProvider;

final class InstallationServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (! app(InstallationService::class)->installed()) {
            config(['session.driver' => 'file', 'cache.default' => 'file']);
        }
    }
}
