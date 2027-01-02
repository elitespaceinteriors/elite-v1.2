<?php

namespace App\Livewire\Concerns;

use App\Models\MarketingCampaign;
use App\Services\MarketingCampaignService;

/** Campaign buttons shared by the campaign list and the campaign page. */
trait RunsMarketingCampaigns
{
    public function pause(int $id, MarketingCampaignService $campaigns): void
    {
        $this->attempt(fn () => $campaigns->pause(MarketingCampaign::query()->findOrFail($id)), 'Campaign paused.');
    }

    public function resume(int $id, MarketingCampaignService $campaigns): void
    {
        $this->attempt(fn () => $campaigns->resume(MarketingCampaign::query()->findOrFail($id)), 'Campaign is back in the queue.');
    }

    public function stop(int $id, MarketingCampaignService $campaigns): void
    {
        $this->attempt(fn () => $campaigns->stop(MarketingCampaign::query()->findOrFail($id)), 'Campaign stopped.');
    }

    public function retryFailed(int $id, MarketingCampaignService $campaigns): void
    {
        $child = null;
        if ($this->attempt(function () use ($id, $campaigns, &$child): void { $child = $campaigns->retryFailed(MarketingCampaign::query()->findOrFail($id)); }, 'Retry started.')) {
            $this->redirectRoute('marketing.campaigns.show', $child->id);
        }
    }
}
