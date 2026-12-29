<?php

use App\Livewire\AuditLogViewer;
use App\Livewire\BackupManager;
use App\Livewire\OperationsSettings;
use App\Livewire\QueueMonitor;
use App\Livewire\SystemHealth;
use App\Livewire\ModuleManager;
use App\Livewire\UtilityToolManager;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'approved'])->group(function (): void {
    Route::get('/admin/operations/settings', OperationsSettings::class)->name('admin.operations.settings');
    Route::get('/admin/my-company', OperationsSettings::class)->name('admin.my-company');
    Route::get('/admin/modules', ModuleManager::class)->middleware('can:module-configuration.manage')->name('admin.modules');
    Route::get('/admin/utility-tools', UtilityToolManager::class)->middleware('can:administration.system.manage')->name('admin.utility-tools');
    Route::get('/admin/audit', AuditLogViewer::class)->middleware('can:administration.audit.view')->name('admin.audit');
    Route::get('/admin/queue', QueueMonitor::class)->middleware('can:administration.system.manage')->name('admin.queue');
    Route::get('/admin/health', SystemHealth::class)->middleware('can:administration.system.manage')->name('admin.health');
    Route::get('/admin/backups', BackupManager::class)->middleware('can:administration.system.manage')->name('admin.backups');
});
