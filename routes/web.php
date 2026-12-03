<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\MicrosoftAuthController;
use App\Livewire\PrototypeScreen;
use App\Livewire\RoleManager;
use App\Livewire\UserManager;

Route::redirect('/', '/dashboard');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [MicrosoftAuthController::class, 'login'])->name('login');
    Route::get('/auth/microsoft/redirect', [MicrosoftAuthController::class, 'redirect'])->middleware('throttle:10,1')->name('auth.microsoft.redirect');
    Route::get('/auth/microsoft/callback', [MicrosoftAuthController::class, 'callback'])->middleware('throttle:10,1')->name('auth.microsoft.callback');
});

if (app()->environment('local')) {
    Route::post('/__dev/login', [MicrosoftAuthController::class, 'developmentLogin'])->middleware('throttle:10,1')->name('dev.login');
}

Route::post('/logout', [MicrosoftAuthController::class, 'logout'])->middleware(['auth', 'approved'])->name('logout');

Route::middleware(['auth', 'approved'])->group(function (): void {
    Route::get('/dashboard', PrototypeScreen::class)->defaults('screen', 'dashboard')->middleware('can:dashboard.view')->name('dashboard');
    Route::get('/mboq/items', PrototypeScreen::class)->defaults('screen', 'items')->middleware('can:mboq.items.view')->name('mboq.items');
    Route::get('/mboq/items/preview', PrototypeScreen::class)->defaults('screen', 'item-details')->middleware('can:mboq.items.view')->name('mboq.details');
    Route::get('/mboq/rate-review', PrototypeScreen::class)->defaults('screen', 'rate-review')->middleware('can:mboq.rates.view')->name('mboq.rate-review');
    Route::get('/quotations/prepare', PrototypeScreen::class)->defaults('screen', 'prepare-quote')->middleware('can:quotations.create')->name('quotations.prepare');
    Route::get('/quotations/drafts', PrototypeScreen::class)->defaults('screen', 'drafts')->middleware('can:quotations.access-register')->name('quotations.drafts');
    Route::get('/quotations/saved', PrototypeScreen::class)->defaults('screen', 'saved-quotations')->middleware('can:quotations.access-register')->name('quotations.saved');
    Route::get('/purchase-orders', PrototypeScreen::class)->defaults('screen', 'purchase-orders')->middleware('can:purchase_orders.view')->name('purchase-orders');
    Route::get('/clients', PrototypeScreen::class)->defaults('screen', 'clients')->middleware('can:clients.view')->name('clients');
    Route::get('/sources', PrototypeScreen::class)->defaults('screen', 'sources')->middleware('can:mboq.sources.review')->name('sources');
    Route::get('/admin/users', UserManager::class)->middleware('can:administration.users-or-permissions.manage')->name('admin.users');
    Route::get('/admin/roles', RoleManager::class)->middleware('can:administration.roles.manage')->name('admin.roles');
    Route::get('/admin/settings', PrototypeScreen::class)->defaults('screen', 'settings')->middleware('can:administration.system.manage')->name('admin.settings');

    if (app()->environment('local') && config('app.ui_showcase_enabled')) {
        Route::get('/__dev/components', PrototypeScreen::class)->defaults('screen', 'showcase')->middleware('can:administration.system.manage')->name('dev.components');
    }
});
