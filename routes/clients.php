<?php

use App\Livewire\ClientManager;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'approved'])->group(function (): void {
    Route::get('/clients', ClientManager::class)->middleware('can:clients.view')->name('clients');
});
