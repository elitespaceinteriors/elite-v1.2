<?php

namespace App\Livewire;

use App\Livewire\Concerns\MarketingScreen;
use App\Livewire\Concerns\RunsMarketingCampaigns;
use App\Models\MarketingCampaign;
use App\Models\MarketingList;
use App\Services\MarketingCampaignService;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class MarketingDashboard extends Component
{
    use MarketingScreen, RunsMarketingCampaigns, WithPagination;

    private const PERMISSION = 'marketing.view';

    #[Url]
    public string $channel = '';
    #[Url]
    public string $status = '';
    public string $search = '';
    public bool $creating = false;
    public string $newName = '';
    public string $newChannel = 'email';
    public ?int $newList = null;

    public function updated(string $property): void
    {
        if (in_array($property, ['channel', 'status', 'search'], true)) $this->resetPage();
        if ($property === 'newChannel') $this->newList = null;
    }

    public function create(MarketingCampaignService $campaigns): void
    {
        $this->validate([
            'newName' => ['required', 'string', 'max:150'],
            'newChannel' => ['required', Rule::in(array_keys(MarketingCampaign::CHANNELS))],
            'newList' => ['required', Rule::exists('marketing_lists', 'id')->whereIn('channel', [$this->newChannel, 'combined'])],
        ], attributes: ['newName' => 'name', 'newList' => 'contact list']);
        $this->redirectRoute('marketing.campaigns.edit', $campaigns->create(trim($this->newName), $this->newChannel, $this->newList)->id);
    }

    public function clearFinished(MarketingCampaignService $campaigns): void
    {
        $finished = MarketingCampaign::query()->whereNull('hidden_at')->whereIn('status', ['completed', 'stopped', 'failed'])->get();
        $this->attempt(fn () => $finished->each(fn (MarketingCampaign $campaign) => $campaigns->hide($campaign)), 'Finished campaigns were cleared from this list. Choose "Cleared" to see them.');
    }

    public function deleteDraft(int $id, MarketingCampaignService $campaigns): void
    {
        $this->attempt(fn () => $campaigns->deleteDraft(MarketingCampaign::query()->findOrFail($id)), 'Draft deleted.');
    }

    public function render(MarketingCampaignService $service)
    {
        $counts = MarketingCampaign::recipientCounts();
        $campaigns = MarketingCampaign::query()->with('list:id,name')->withCount($counts)
            ->when($this->channel !== '', fn ($query) => $query->where('channel', $this->channel))
            ->when($this->status === 'cleared', fn ($query) => $query->whereNotNull('hidden_at'), fn ($query) => $query->whereNull('hidden_at')
                ->when($this->status !== '', fn ($query) => $query->where('status', $this->status)))
            ->when(trim($this->search) !== '', fn ($query) => $query->where('name', 'like', '%'.addcslashes(trim($this->search), '%_\\').'%'))
            ->orderByRaw("case status when 'running' then 0 when 'paused' then 1 when 'queued' then 2 when 'draft' then 3 else 4 end")->latest('id')->paginate(10);
        $cards = [];
        foreach (array_keys(MarketingCampaign::CHANNELS) as $channel) {
            $cards[$channel] = [
                'connected' => $service->client($channel)->isConfigured(),
                'current' => MarketingCampaign::query()->where('channel', $channel)->where('status', 'running')->withCount($counts)->first(),
                'waiting' => MarketingCampaign::query()->where('channel', $channel)->where('status', 'queued')->count(),
            ];
        }

        return view('livewire.marketing-dashboard', [
            'campaigns' => $campaigns, 'cards' => $cards, 'schedulerRunning' => MarketingCampaignService::schedulerIsRunning(),
            'live' => MarketingCampaign::query()->whereIn('status', ['queued', 'running'])->exists(),
            'lists' => $this->creating ? MarketingList::query()->whereIn('channel', [$this->newChannel, 'combined'])->orderBy('name')->get(['id', 'name']) : collect(),
        ])->layout('components.layouts.app', ['title' => 'Campaigns']);
    }
}
