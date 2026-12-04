<?php

use App\Http\Controllers\InstallationController;
use Illuminate\Support\Facades\Route;

Route::get('/install', [InstallationController::class, 'show'])->name('installation.show');
Route::post('/install/unlock', [InstallationController::class, 'unlock'])->middleware('throttle:6,1')->name('installation.unlock');
Route::post('/install', [InstallationController::class, 'advance'])->middleware('throttle:10,1')->name('installation.advance');
Route::middleware('guest')->group(function () {
    Route::get('/administrator/login', [InstallationController::class, 'localLogin'])->name('installation.local-login');
    Route::post('/administrator/login', [InstallationController::class, 'authenticate'])->middleware('throttle:5,1')->name('installation.authenticate');
});
