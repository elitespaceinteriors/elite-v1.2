<?php

namespace App\Providers;

use App\Auth\PermissionCatalog;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        foreach (array_keys(PermissionCatalog::all()) as $permission) {
            Gate::define($permission, fn (User $user): bool => $user->hasPermission($permission));
        }
        Gate::define('quotations.access-register', fn (User $user): bool => $user->hasPermission('quotations.view_all') || $user->hasPermission('quotations.view_own'));
        Gate::define('administration.users-or-permissions.manage', fn (User $user): bool => $user->hasPermission('administration.users.manage') || $user->hasPermission('administration.permissions.manage'));
    }
}
