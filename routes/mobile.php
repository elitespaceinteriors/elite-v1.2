<?php

use App\Http\Controllers\Mobile\MobileSignInController;
use Illuminate\Support\Facades\Route;

// Browser pages that sign the Android app in.
Route::get('/mobile/connect', [MobileSignInController::class, 'show'])->middleware('throttle:30,1')->name('mobile.connect');
Route::middleware(['auth', 'approved', 'throttle:10,1'])->group(function (): void {
    Route::post('/mobile/connect', [MobileSignInController::class, 'approve'])->name('mobile.connect.approve');
    Route::post('/mobile/connect/switch', [MobileSignInController::class, 'switchAccount'])->name('mobile.connect.switch');
});

// iPhone web app: the same endpoints as Android, with the website session and CSRF protection.
Route::prefix('invoices/app')->name('invoices.app.')->group(function (): void {
    Route::view('/', 'mobile.app')->name('shell');
    Route::prefix('api')->middleware(['auth', 'mobile.access', 'throttle:240,1'])->group(base_path('routes/mobile-bills.php'));
});
