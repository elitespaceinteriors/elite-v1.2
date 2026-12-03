<?php

use App\Livewire\ResourceLibrary;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'approved'])->group(function (): void {
    Route::get('/resources', ResourceLibrary::class)->middleware('can:resources.view')->name('resources.library');
});
