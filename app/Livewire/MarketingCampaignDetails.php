<?php

namespace App\Livewire;

use App\Livewire\Concerns\MarketingScreen;
use App\Livewire\Concerns\RunsMarketingCampaigns;
use App\Models\MarketingCampaign;
use App\Models\MarketingRecipient;
use App\Services\AuditLogger;
use App\Services\CsvTransferService;
use App\Services\MarketingCampaignService;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class MarketingCampaignDetails extends Component
{
    use MarketingScreen, RunsMarketingCampaigns, WithPagination;

    private const PERMISSION = 'marketing.view';

    #[Locked]
    public int $campaignId;
    public string $status = '';
    public string $search = '';

    public function mount(int $campaign): void
    {
        $this->campaignId = MarketingCampaign::query()->findOrFail($campaign)->id;
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function resolve(int $recipientId, bool $sent, MarketingCampaignService $campaigns): void
    {
        $campaigns->resolve(MarketingCampaign::query()->findOrFail($this->campaignId), $recipientId, $sent);
        $this->tell($sent ? 'Marked as sent.' : 'Marked as not sent.');
    }

    public function export(CsvTransferService $csv, AuditLogger $audit)
    {
        Gate::authorize('marketing.contacts.export');
        $campaign = MarketingCampaign::query()->findOrFail($this->campaignId);
        $audit->record('marketing.results_exported', $campaign, [], [], ['status' => $this->status ?: 'all']);
        $rows = (function () {
            foreach ($this->recipients()->lazyById(500) as $row) {
                yield [$row->address, MarketingRecipient::STATUSES[$row->status], $row->error_message, $row->processed_at?->format('d/m/Y H:i')];
            }
        })();

        return $csv->download($campaign->code.'-results.csv', ['Recipient', 'Result', 'Details', 'Time'], $rows);
    }

    private function recipients()
    {
        return MarketingRecipient::query()->where('marketing_campaign_id', $this->campaignId)
            ->when($this->status !== '', fn ($query) => $query->where('status', $this->status))
            ->when(trim($this->search) !== '', fn ($query) => $query->where('address', 'like', '%'.addcslashes(trim($this->search), '%_\\').'%'));
    }

    public function render()
    {
        $campaign = MarketingCampaign::query()->with(['list:id,name', 'parent', 'attachments'])->withCount(MarketingCampaign::recipientCounts())->findOrFail($this->campaignId);

        return view('livewire.marketing-campaign-details', [
            'campaign' => $campaign, 'recipients' => $this->recipients()->orderBy('id')->paginate(25),
            'retried' => MarketingCampaign::query()->where('parent_id', $campaign->id)->first(),
        ])->layout('components.layouts.app', ['title' => $campaign->name]);
    }
}
