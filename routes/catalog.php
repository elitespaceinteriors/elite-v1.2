<?php

use App\Livewire\CatalogConfiguration;
use App\Livewire\CatalogManager;
use App\Livewire\RateReviewManager;
use App\Livewire\SourceManager;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'approved'])->group(function (): void {
    Route::get('/mboq/items', CatalogManager::class)->middleware('can:mboq.items.view')->name('mboq.items');
    Route::get('/mboq/items/{itemId}', CatalogManager::class)->whereNumber('itemId')->middleware('can:mboq.items.view')->name('mboq.details');
    Route::get('/mboq/rate-review', RateReviewManager::class)->middleware('can:mboq.rates.view')->name('mboq.rate-review');
    Route::get('/sources', SourceManager::class)->middleware('can:mboq.sources.review')->name('sources');
    Route::get('/admin/catalog-reference', CatalogConfiguration::class)->middleware('can:administration.system.manage')->name('mboq.configuration');
});
