<?php

use App\Http\Controllers\PurchaseOrderController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'approved'])->prefix('purchase-orders')->name('purchase-orders.')->group(function (): void {
    Route::get('/', [PurchaseOrderController::class, 'index'])->middleware('can:purchase_orders.view')->name('index');
    Route::get('/{purchaseOrder}', [PurchaseOrderController::class, 'show'])->whereNumber('purchaseOrder')->middleware('can:purchase_orders.view')->name('show');
    Route::post('/{purchaseOrder}/amend', [PurchaseOrderController::class, 'amend'])->whereNumber('purchaseOrder')->middleware('can:purchase_orders.amend')->name('amend');
    Route::get('/{purchaseOrder}/pdf', [PurchaseOrderController::class, 'pdf'])->whereNumber('purchaseOrder')->middleware('can:purchase_orders.download')->name('pdf');
    Route::get('/{purchaseOrder}/download/{format}', [PurchaseOrderController::class, 'download'])->whereNumber('purchaseOrder')->whereIn('format', ['pdf', 'xls'])->middleware('can:purchase_orders.download')->name('download');
    Route::get('/{purchaseOrder}/customer-attachment', [PurchaseOrderController::class, 'customerAttachment'])->whereNumber('purchaseOrder')->middleware('can:purchase_orders.download')->name('attachment');
});
