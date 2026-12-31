<?php

use App\Http\Controllers\Mobile\MobileSignInController;
use Illuminate\Support\Facades\Route;

// Android app. Token sign-in only; website cookies are not accepted here.
Route::prefix('mobile/v1')->name('api.mobile.')->group(function (): void {
    Route::post('/token', [MobileSignInController::class, 'token'])->middleware('throttle:10,1')->name('token');
    Route::middleware(['mobile.token', 'throttle:240,1'])->group(function (): void {
        Route::delete('/token', [MobileSignInController::class, 'signOut'])->name('sign-out');
        Route::middleware('mobile.access')->group(base_path('routes/mobile-bills.php'));
    });
});
