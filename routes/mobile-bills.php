<?php

use App\Http\Controllers\Mobile\MobileBillController;
use App\Http\Controllers\RaBillController;
use Illuminate\Support\Facades\Route;

// Loaded twice: for the Android app (token) and the iPhone web app (session). Every route checks its own permission.
Route::get('/me', [MobileBillController::class, 'me'])->name('me');
Route::get('/bills', [MobileBillController::class, 'index'])->middleware('can:invoices.view')->name('bills');
Route::get('/purchase-orders', [MobileBillController::class, 'purchaseOrders'])->middleware('can:invoices.create')->name('purchase-orders');
Route::post('/bills', [MobileBillController::class, 'store'])->middleware(['can:invoices.view', 'can:invoices.create'])->name('bills.store');
Route::prefix('bills/{raBill}')->whereNumber('raBill')->middleware('can:invoices.view')->name('bills.')->group(function (): void {
    Route::get('/', [MobileBillController::class, 'show'])->name('show');
    Route::put('/measurements/{uuid}', [MobileBillController::class, 'saveMeasurement'])->whereUuid('uuid')->middleware('can:invoices.edit-draft')->name('measurements.save');
    Route::delete('/measurements/{uuid}', [MobileBillController::class, 'deleteMeasurement'])->whereUuid('uuid')->middleware('can:invoices.edit-draft')->name('measurements.delete');
    Route::get('/sheets/{sheet}', [MobileBillController::class, 'sheet'])->name('sheet');
    Route::get('/download/{format}', [RaBillController::class, 'download'])->whereIn('format', ['pdf', 'xlsx'])->middleware('can:invoices.download')->name('download');
    Route::post('/submit', [MobileBillController::class, 'submit'])->middleware('can:invoices.submit')->name('submit');
});
