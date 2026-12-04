<?php

use App\Livewire\ClientManager;
use App\Http\Controllers\CsvTransferController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'approved'])->group(function (): void {
    Route::get('/clients', ClientManager::class)->middleware('can:clients.view')->name('clients');
    Route::get('/clients/export', [CsvTransferController::class, 'clientsExport'])->middleware('can:clients.view')->name('clients.csv-export');
    Route::get('/clients/sample', [CsvTransferController::class, 'clientsSample'])->middleware('can:clients.view')->name('clients.csv-sample');
    Route::post('/clients/import', [CsvTransferController::class, 'clientsImport'])->middleware('can:clients.manage')->name('clients.csv-import');
});
