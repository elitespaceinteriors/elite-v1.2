<?php

use App\Http\Controllers\Mobile\MobileSignInController;
use App\Http\Controllers\Mobile\MobileWebAppController;
use Illuminate\Support\Facades\Route;

// Browser pages that sign the Android app in.
Route::get('/mobile/connect', [MobileSignInController::class, 'show'])->middleware('throttle:30,1')->name('mobile.connect');
Route::middleware(['auth', 'approved', 'throttle:10,1'])->group(function (): void {
    Route::post('/mobile/connect', [MobileSignInController::class, 'approve'])->name('mobile.connect.approve');
    Route::post('/mobile/connect/switch', [MobileSignInController::class, 'switchAccount'])->name('mobile.connect.switch');
});

// iPhone web app: the same endpoints as Android, with the website session and CSRF protection.
Route::prefix('invoices/app')->name('invoices.app.')->group(function (): void {
    Route::get('/', [MobileWebAppController::class, 'shell'])->name('shell');
    Route::get('/manifest.webmanifest', [MobileWebAppController::class, 'manifest'])->name('manifest');
    Route::get('/sw.js', [MobileWebAppController::class, 'worker'])->name('worker');
    Route::get('/sign-in', [MobileWebAppController::class, 'signIn'])->middleware('throttle:30,1')->name('sign-in');
    Route::prefix('api')->middleware(['auth', 'throttle:240,1'])->group(function (): void {
        Route::post('/sign-out', [MobileWebAppController::class, 'signOut'])->name('sign-out');
        Route::middleware('mobile.access')->group(base_path('routes/mobile-bills.php'));
    });
});
