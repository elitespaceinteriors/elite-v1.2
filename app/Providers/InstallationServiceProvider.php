<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

final class InstallationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        if (! is_file(storage_path('app/private/installation/installed.lock'))) {
            config(['session.driver' => 'file', 'cache.default' => 'file']);
        }
    }
}
