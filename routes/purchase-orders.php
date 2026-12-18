<?php

use App\Http\Controllers\PurchaseOrderController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'approved'])->prefix('purchase-orders')->name('purchase-orders.')->group(function (): void {
    Route::get('/', [PurchaseOrderController::class, 'index'])->name('index');
    Route::get('/{purchaseOrder}', [PurchaseOrderController::class, 'show'])->whereNumber('purchaseOrder')->name('show');
    Route::put('/{purchaseOrder}/reconciliation', [PurchaseOrderController::class, 'updateReconciliation'])->whereNumber('purchaseOrder')->name('reconciliation.update');
    Route::post('/{purchaseOrder}/amend', [PurchaseOrderController::class, 'amend'])->whereNumber('purchaseOrder')->middleware('can:purchase_orders.amend')->name('amend');
    Route::put('/{purchaseOrder}/details', [PurchaseOrderController::class, 'updateDetails'])->whereNumber('purchaseOrder')->name('details.update');
    Route::post('/{purchaseOrder}/transition/{action}', [PurchaseOrderController::class, 'transition'])->whereNumber('purchaseOrder')->whereIn('action', ['submit', 'approve', 'reject', 'return'])->name('transition');
    Route::get('/{purchaseOrder}/pdf', [PurchaseOrderController::class, 'pdf'])->whereNumber('purchaseOrder')->name('pdf');
    Route::get('/{purchaseOrder}/download/{format}', [PurchaseOrderController::class, 'download'])->whereNumber('purchaseOrder')->whereIn('format', ['pdf', 'xls'])->name('download');
    Route::get('/{purchaseOrder}/customer-attachment', [PurchaseOrderController::class, 'customerAttachment'])->whereNumber('purchaseOrder')->name('attachment');
});
