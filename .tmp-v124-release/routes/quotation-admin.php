<?php

use App\Livewire\CommercialTemplateManager;
use App\Livewire\QuotationNumberSeriesManager;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'approved', 'can:administration.system.manage'])->prefix('admin/commercial')->name('admin.commercial.')->group(function (): void {
    Route::get('/templates', CommercialTemplateManager::class)->name('templates');
    Route::get('/quotation-number-series', QuotationNumberSeriesManager::class)->name('quotation-series');
});
