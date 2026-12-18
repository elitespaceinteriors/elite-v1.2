<?php

use App\Http\Controllers\QuotationController;
use App\Livewire\QuotationEditor;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'approved'])->group(function (): void {
    Route::get('/quotations/create', QuotationEditor::class)->middleware('can:quotations.create')->name('quotations.create');
    Route::get('/quotations/drafts/{draftId}', QuotationEditor::class)->whereNumber('draftId')->name('quotations.draft');
    Route::post('/quotations/drafts/delete-selected', [QuotationController::class, 'deleteDrafts'])->name('quotations.drafts.delete-selected');
    Route::post('/quotations/drafts/{draftId}/duplicate', [QuotationController::class, 'duplicateDraft'])->whereNumber('draftId')->name('quotations.drafts.duplicate');
    Route::get('/quotations/drafts/{draftId}/images/{line}/{column}', [QuotationController::class, 'draftImage'])->whereNumber('draftId')->whereNumber('line')->whereNumber('column')->name('quotations.drafts.images.show');
    Route::get('/quotations/saved', [QuotationController::class, 'index'])->middleware('can:quotations.access-register')->name('quotations.saved');

    Route::post('/quotations/{revision}/submit', [QuotationController::class, 'submit'])->whereNumber('revision')->name('quotations.submit');
    Route::post('/quotations/{revision}/approve', [QuotationController::class, 'approve'])->whereNumber('revision')->name('quotations.approve');
    Route::post('/quotations/{revision}/return', [QuotationController::class, 'returnForCorrection'])->whereNumber('revision')->name('quotations.return');
    Route::post('/quotations/{revision}/po-received', [QuotationController::class, 'markPoReceived'])->whereNumber('revision')->name('quotations.po-received');
    Route::get('/quotations/{revision}/record-purchase-order', [\App\Http\Controllers\PurchaseOrderController::class, 'create'])->whereNumber('revision')->name('quotations.purchase-orders.create');
    Route::post('/quotations/{revision}/revise', [QuotationController::class, 'revise'])->whereNumber('revision')->name('quotations.revise');
    Route::get('/quotations/{revision}/correct', [QuotationController::class, 'correctReturned'])->whereNumber('revision')->name('quotations.correct');
    Route::post('/quotations/{revision}/duplicate', [QuotationController::class, 'duplicate'])->whereNumber('revision')->name('quotations.duplicate');
    Route::get('/quotations/{revision}/draft-pdf', [QuotationController::class, 'draftPdf'])->whereNumber('revision')->name('quotations.draft-pdf');
    Route::post('/quotations/{revision}/members', [QuotationController::class, 'addMember'])->whereNumber('revision')->name('quotations.members.store');
    Route::delete('/quotations/{revision}/members/{member}', [QuotationController::class, 'removeMember'])->whereNumber('revision')->whereNumber('member')->name('quotations.members.destroy');
    Route::get('/quotations/{revision}/pdf', [QuotationController::class, 'pdf'])->whereNumber('revision')->name('quotations.pdf');
    Route::get('/quotations/{revision}/download/{format}', [QuotationController::class, 'download'])->whereNumber('revision')->whereIn('format', ['doc', 'xlsx', 'pdf'])->name('quotations.download');
    Route::get('/quotations/{revision}/images/{value}', [QuotationController::class, 'image'])->whereNumber('revision')->whereNumber('value')->name('quotations.image');
    Route::post('/quotations/{revision}/purchase-orders', [\App\Http\Controllers\PurchaseOrderController::class, 'store'])->whereNumber('revision')->name('quotations.purchase-orders.store');
    Route::get('/quotations/{revision}', [QuotationController::class, 'show'])->whereNumber('revision')->name('quotations.show');
});
