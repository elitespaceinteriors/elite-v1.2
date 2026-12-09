<?php

use App\Livewire\CatalogConfiguration;
use App\Livewire\CatalogManager;
use App\Livewire\RateReviewManager;
use App\Livewire\SourceManager;
use App\Http\Controllers\CsvTransferController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'approved'])->group(function (): void {
    Route::get('/mboq/items', CatalogManager::class)->middleware('can:mboq.items.view')->name('mboq.items');
    Route::get('/mboq/items/{itemId}', CatalogManager::class)->whereNumber('itemId')->middleware('can:mboq.items.view')->name('mboq.details');
    Route::get('/mboq/rate-review', RateReviewManager::class)->middleware('can:mboq.rates.view')->name('mboq.rate-review');
    Route::get('/sources', SourceManager::class)->middleware('can:mboq.sources.review')->name('sources');
    Route::get('/admin/catalog-reference', CatalogConfiguration::class)->middleware('can:mboq.catalog_reference.access')->name('mboq.configuration');

    Route::get('/mboq/items/export', [CsvTransferController::class, 'itemsExport'])->middleware('can:mboq.items.view')->name('mboq.items.csv-export');
    Route::get('/mboq/items/sample', [CsvTransferController::class, 'itemsSample'])->middleware('can:mboq.items.view')->name('mboq.items.csv-sample');
    Route::post('/mboq/items/import', [CsvTransferController::class, 'itemsImport'])->middleware('can:mboq.items.create')->name('mboq.items.csv-import');

    Route::get('/admin/catalog-reference/categories/export', [CsvTransferController::class, 'categoriesExport'])->middleware('can:administration.system.manage')->name('catalog.categories.csv-export');
    Route::get('/admin/catalog-reference/categories/sample', [CsvTransferController::class, 'categoriesSample'])->middleware('can:administration.system.manage')->name('catalog.categories.csv-sample');
    Route::post('/admin/catalog-reference/categories/import', [CsvTransferController::class, 'categoriesImport'])->middleware('can:administration.system.manage')->name('catalog.categories.csv-import');
    Route::get('/admin/catalog-reference/units/export', [CsvTransferController::class, 'unitsExport'])->middleware('can:administration.system.manage')->name('catalog.units.csv-export');
    Route::get('/admin/catalog-reference/units/sample', [CsvTransferController::class, 'unitsSample'])->middleware('can:administration.system.manage')->name('catalog.units.csv-sample');
    Route::post('/admin/catalog-reference/units/import', [CsvTransferController::class, 'unitsImport'])->middleware('can:administration.system.manage')->name('catalog.units.csv-import');
});
