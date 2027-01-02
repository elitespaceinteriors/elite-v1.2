<?php

namespace App\Livewire;

use App\Livewire\Concerns\MarketingScreen;
use App\Models\MarketingApiLog;
use App\Models\MarketingCampaign;
use App\Services\AuditLogger;
use App\Services\CsvTransferService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class MarketingLogs extends Component
{
    use MarketingScreen, WithPagination;

    private const PERMISSION = 'marketing.logs.view';
    private const FILTERS = ['channel', 'campaign', 'status', 'code', 'recipient', 'from', 'to'];

    public string $channel = '';
    #[Url]
    public string $campaign = '';
    public string $status = '';
    public string $code = '';
    public string $recipient = '';
    public string $from = '';
    public string $to = '';
    public int|string $clearDays = 90;

    public function updated(string $property): void
    {
        if ($property !== 'clearDays') $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset(self::FILTERS);
        $this->resetPage();
    }

    public function export(CsvTransferService $csv, AuditLogger $audit)
    {
        $audit->record('marketing.logs_exported', null, [], [], array_filter($this->only(self::FILTERS)));
        $rows = (function () {
            foreach ($this->logs()->lazyById(500) as $log) {
                yield [$log->created_at->format('d/m/Y H:i:s'), MarketingCampaign::CHANNELS[$log->channel], $log->campaign?->name, $log->recipient, MarketingApiLog::STATUSES[$log->status], $log->http_code, $log->message_excerpt, $log->file_info, $log->response];
            }
        })();

        return $csv->download('marketing-logs.csv', ['Time', 'Channel', 'Campaign', 'Recipient', 'Answer', 'HTTP code', 'Message', 'Files', 'Response'], $rows);
    }

    public function clearOld(AuditLogger $audit): void
    {
        Gate::authorize('marketing.settings.manage');
        $this->validate(['clearDays' => ['required', 'integer', 'in:30,90,180,365']]);
        $count = MarketingApiLog::query()->where('created_at', '<', now()->subDays((int) $this->clearDays))->delete();
        $audit->record('marketing.logs_cleared', null, [], [], ['older_than_days' => (int) $this->clearDays, 'deleted' => $count]);
        $this->resetPage();
        $this->tell(number_format($count).' old log entries deleted.');
    }

    private function logs()
    {
        $date = fn (string $value): ?Carbon => preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? Carbon::parse($value) : null;

        return MarketingApiLog::query()->with('campaign:id,name')
            ->when($this->channel !== '', fn ($query) => $query->where('channel', $this->channel))
            ->when($this->campaign !== '', fn ($query) => $query->where('marketing_campaign_id', (int) $this->campaign))
            ->when($this->status !== '', fn ($query) => $query->where('status', $this->status))
            ->when($this->code !== '', fn ($query) => $query->where('http_code', (int) $this->code))
            ->when(trim($this->recipient) !== '', fn ($query) => $query->where('recipient', 'like', '%'.addcslashes(trim($this->recipient), '%_\\').'%'))
            ->when($date($this->from), fn ($query, $from) => $query->where('created_at', '>=', $from->startOfDay()))
            ->when($date($this->to), fn ($query, $to) => $query->where('created_at', '<=', $to->endOfDay()));
    }

    public function render()
    {
        return view('livewire.marketing-logs', [
            'logs' => $this->logs()->latest('id')->paginate(25), 'filtered' => array_filter($this->only(self::FILTERS)) !== [],
            'campaigns' => MarketingCampaign::query()->where('status', '!=', 'draft')->latest('id')->limit(200)->get(['id', 'name']),
        ])->layout('components.layouts.app', ['title' => 'Marketing logs']);
    }
}
