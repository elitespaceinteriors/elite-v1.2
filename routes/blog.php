<?php

use App\Livewire\BlogPostEditor;
use App\Livewire\BlogPosts;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'approved'])->prefix('blog')->name('blog.')->group(function (): void {
    Route::get('/', BlogPosts::class)->middleware('can:blog.view')->name('index');
    Route::get('/create', BlogPostEditor::class)->middleware('can:blog.write')->name('create');
    Route::get('/{postId}/edit', BlogPostEditor::class)->whereNumber('postId')->middleware('can:blog.write')->name('edit');
});
