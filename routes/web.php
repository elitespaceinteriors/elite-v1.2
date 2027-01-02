<?php

use App\Http\Controllers\Auth\MicrosoftAuthController;
use App\Http\Controllers\InstallationController;
use App\Http\Controllers\CsvTransferController;
use App\Http\Controllers\ProfilePhotoController;
use App\Http\Middleware\EnsureUiShowcaseEnabled;
use App\Livewire\DashboardScreen;
use App\Livewire\DataManagement;
use App\Livewire\PrototypeScreen;
use App\Livewire\RoleManager;
use App\Livewire\UserManager;
use App\Livewire\UserProfile;
use App\Services\InstallationService;
use App\Services\MicrosoftOidcService;
use Illuminate\Support\Facades\Route;

Route::get('/', function (InstallationService $setup) {
    return redirect()->route($setup->installed() ? 'dashboard' : 'installation.show');
});

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [MicrosoftAuthController::class, 'login'])->name('login');
    Route::get('/auth/microsoft/redirect', [MicrosoftAuthController::class, 'redirect'])->middleware('throttle:10,1')->name('auth.microsoft.redirect');
    Route::get('/auth/microsoft/callback', function (\Illuminate\Http\Request $request, InstallationService $setup, MicrosoftAuthController $auth, InstallationController $installer, MicrosoftOidcService $oidc) {
        if (! $setup->installed() && $request->session()->has('installation.oauth')) {
            return $installer->entraCallback($request, $setup, $oidc);
        }

        return $auth->callback($request, $oidc);
    })->middleware('throttle:10,1')->name('auth.microsoft.callback');
});

if (app()->environment('local')) {
    Route::post('/__dev/login', [MicrosoftAuthController::class, 'developmentLogin'])->middleware('throttle:10,1')->name('dev.login');
}

Route::post('/logout', [MicrosoftAuthController::class, 'logout'])->middleware(['auth', 'approved'])->name('logout');

Route::middleware(['auth', 'approved'])->group(function (): void {
    Route::get('/profile', UserProfile::class)->name('profile.show');
    Route::get('/profile/photo', ProfilePhotoController::class)->name('profile.photo');
    Route::get('/dashboard', DashboardScreen::class)->middleware('can:dashboard.view')->name('dashboard');
    Route::get('/admin/data-management', DataManagement::class)->middleware('can:administration.data.manage')->name('admin.data-management');
    Route::get('/admin/users', UserManager::class)->middleware('can:administration.users-or-permissions.manage')->name('admin.users');
    Route::get('/admin/users/export', [CsvTransferController::class, 'usersExport'])->middleware('can:administration.users-or-permissions.manage')->name('admin.users.csv-export');
    Route::get('/admin/users/sample', [CsvTransferController::class, 'usersSample'])->middleware('can:administration.users-or-permissions.manage')->name('admin.users.csv-sample');
    Route::post('/admin/users/import', [CsvTransferController::class, 'usersImport'])->middleware('can:administration.users.manage')->name('admin.users.csv-import');
    Route::get('/admin/roles', RoleManager::class)->middleware('can:administration.roles.manage')->name('admin.roles');
    Route::get('/__dev/components', PrototypeScreen::class)->defaults('screen', 'showcase')->middleware([EnsureUiShowcaseEnabled::class, 'can:administration.system.manage'])->name('dev.components');
});

require __DIR__.'/catalog.php';
require __DIR__.'/clients.php';
require __DIR__.'/quotations.php';
require __DIR__.'/quotation-admin.php';
require __DIR__.'/purchase-orders.php';
require __DIR__.'/mobile.php';
require __DIR__.'/invoices.php';
require __DIR__.'/resources.php';
require __DIR__.'/blog.php';
require __DIR__.'/marketing.php';
require __DIR__.'/operations-admin.php';
require __DIR__.'/installer.php';
