<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

final class InstallationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $path = trim((string) request()->path(), '/');
        if (str_starts_with($path, 'install') || ($path === 'auth/microsoft/callback' && is_file(storage_path('app/private/installation/state')) && ! is_file(storage_path('app/private/installation/installed.lock')))) {
            config(['session.driver' => 'file', 'cache.default' => 'file']);
        }
    }
}
