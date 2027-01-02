<?php

use App\Http\Controllers\MarketingPublicController;
use App\Livewire\MarketingCampaignBuilder;
use App\Livewire\MarketingCampaignDetails;
use App\Livewire\MarketingContactList;
use App\Livewire\MarketingContactLists;
use App\Livewire\MarketingDashboard;
use App\Livewire\MarketingLogs;
use App\Livewire\MarketingOptOuts;
use App\Livewire\MarketingSettings;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'approved'])->prefix('marketing')->name('marketing.')->group(function (): void {
    Route::get('/', MarketingDashboard::class)->middleware('can:marketing.view')->name('index');
    Route::get('/campaigns/{campaign}', MarketingCampaignDetails::class)->whereNumber('campaign')->middleware('can:marketing.view')->name('campaigns.show');
    Route::get('/campaigns/{campaign}/edit', MarketingCampaignBuilder::class)->whereNumber('campaign')->middleware('can:marketing.campaigns.edit')->name('campaigns.edit');
    Route::get('/lists', MarketingContactLists::class)->middleware('can:marketing.contacts.view')->name('lists');
    Route::get('/lists/{list}', MarketingContactList::class)->whereNumber('list')->middleware('can:marketing.contacts.view')->name('list');
    Route::get('/opt-outs', MarketingOptOuts::class)->middleware('can:marketing.contacts.view')->name('opt-outs');
    Route::get('/logs', MarketingLogs::class)->middleware('can:marketing.logs.view')->name('logs');
    Route::get('/settings', MarketingSettings::class)->middleware('can:marketing.settings.manage')->name('settings');
});

// Outside /marketing so that opting out keeps working when the module is off.
Route::name('marketing.')->group(function (): void {
    Route::get('/m/{token}/{name}', [MarketingPublicController::class, 'media'])->where('token', '[A-Za-z0-9]{40}')->name('media');
    Route::get('/unsubscribe/{token}', [MarketingPublicController::class, 'showUnsubscribe'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:60,1')->name('unsubscribe');
    Route::post('/unsubscribe/{token}', [MarketingPublicController::class, 'unsubscribe'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:60,1');
});
