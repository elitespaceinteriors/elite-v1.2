<?php

namespace App\Providers;

use App\Auth\PermissionCatalog;
use App\Mail\PinnedSmtpTransportFactory;
use App\Mail\SuppressedMailTransport;
use App\Models\User;
use App\Services\RuntimeCacheConfiguration;
use App\Services\RuntimeMailConfiguration;
use App\Support\Utf8Sanitizer;
use App\Listeners\RecordRedisCacheFailure;
use Illuminate\Cache\Events\CacheFailedOver;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(\App\Auth\PermissionResolver::class);
        $this->app->scoped(\App\Services\ModuleConfigurationService::class);
        $this->app->scoped(\App\Services\SettingsService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        \Livewire\Livewire::listen('response', static function (array $responsePayload): callable {
            return static function (&$payload): void {
                $payload = Utf8Sanitizer::clean($payload);
            };
        });
        config(['livewire.pagination_theme' => 'elite']);
        \Illuminate\Pagination\Paginator::defaultView('pagination.elite');
        Event::listen(CacheFailedOver::class, RecordRedisCacheFailure::class);
        Mail::extend('operations-suppressed', static fn () => new SuppressedMailTransport());
        Mail::extend('operations-smtp-pinned', static fn (array $config) => app(PinnedSmtpTransportFactory::class)->create($config));
        $installRequest = ! $this->app->runningInConsole() && request()->is('install', 'install/*');
        $installCommand = $this->app->runningInConsole() && in_array('install:prepare', $_SERVER['argv'] ?? [], true);
        if (! $installRequest && ! $installCommand) {
            app(RuntimeMailConfiguration::class)->apply();
            app(RuntimeCacheConfiguration::class)->apply();
        }

        foreach (array_keys(PermissionCatalog::all()) as $permission) {
            Gate::define($permission, fn (User $user): bool => $user->hasPermission($permission));
        }
        Gate::define('quotations.access-register', fn (User $user): bool => $user->hasPermission('quotations.view_all')
            || $user->hasPermission('quotations.view_own')
            || $user->hasPermission('quotations.review')
            || $user->hasPermission('quotations.approve')
            || (Schema::hasTable('quotation_family_members') && \App\Models\QuotationFamilyMember::query()->where('user_id', $user->id)->exists()));
        Gate::define('administration.users-or-permissions.manage', fn (User $user): bool => $user->hasPermission('administration.users.manage') || $user->hasPermission('administration.permissions.manage'));
        Gate::define('administration.data.manage', fn (User $user): bool => $user->hasPermission('data.import') || $user->hasPermission('data.export'));
        Gate::define('mboq.catalog_reference.access', fn (User $user): bool => $user->hasPermission('mboq.catalog_reference.view') || $user->hasPermission('administration.system.manage'));
        Gate::define('module-configuration.manage', fn (User $user): bool => $user->hasPermission('administration.system.manage') || $user->hasPermission('manage_po_settings'));
        Gate::define('invoices.edit-draft', fn (User $user): bool => $user->hasPermission('invoices.edit') || $user->hasPermission('invoices.edit_all'));
    }
}
