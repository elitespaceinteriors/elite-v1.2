<?php

use App\Http\Controllers\RaBillController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'approved'])->prefix('invoices')->name('invoices.')->group(function (): void {
    Route::get('/', [RaBillController::class, 'index'])->middleware('can:invoices.view')->name('index');
    Route::get('/create', [RaBillController::class, 'create'])->middleware('can:invoices.create')->name('create');
    Route::post('/', [RaBillController::class, 'store'])->middleware('can:invoices.create')->name('store');
    Route::get('/{raBill}', [RaBillController::class, 'show'])->whereNumber('raBill')->middleware('can:invoices.view')->name('show');
    Route::get('/{raBill}/download/{format}', [RaBillController::class, 'download'])->whereNumber('raBill')->whereIn('format', ['pdf', 'xlsx'])->middleware(['can:invoices.view', 'can:invoices.download'])->name('download');
    Route::post('/{raBill}/submit', [RaBillController::class, 'submit'])->whereNumber('raBill')->middleware('can:invoices.submit')->name('submit');
});
