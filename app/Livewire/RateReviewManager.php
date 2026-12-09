<?php

namespace App\Livewire;

use App\Models\ItemRateHistory;
use App\Models\ItemSource;
use App\Models\MboqItem;
use App\Services\MboqCatalogService;
use App\Support\TablePagination;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;

class RateReviewManager extends Component
{
    use WithPagination;

    public string $statusFilter = 'pending';
    public string $search = '';
    public ?int $selectedItemId = null;
    public string $rate = '';
    public string $sourceId = '';
    public string $effectiveDate = '';
    public string $reason = '';
    public string $historicalRate = '';
    public string $historicalSourceId = '';
    public string $historicalDate = '';
    public string $historicalReason = '';
    public string $notice = '';
    #[\Livewire\Attributes\Url(as: 'per_page', except: 10)]
    public int $perPage = 10;

    public function updatedPerPage(): void { $this->perPage = TablePagination::normalize($this->perPage); $this->resetPage(); }

    public function updatedSearch(): void { $this->resetPage(); }

    public function updatedStatusFilter(): void { $this->resetPage(); }

    public function submitReviewedRate(MboqCatalogService $service): void
    {
        Gate::authorize('mboq.rates.edit');
        $data = $this->validate([
            'selectedItemId' => ['required', 'integer', 'exists:mboq_items,id'],
            'rate' => ['required', 'numeric', 'min:0', 'decimal:0,2', 'max:99999999999999.99'],
            'sourceId' => ['nullable', 'integer', 'exists:item_sources,id'],
            'effectiveDate' => ['nullable', 'date'],
            'reason' => ['required', 'string', 'max:2000'],
        ]);
        $service->proposeReviewedRate(MboqItem::active()->findOrFail($data['selectedItemId']), $data['rate'], $data['sourceId'] ? (int) $data['sourceId'] : null, $data['effectiveDate'] ?: null, $data['reason']);
        $this->reset(['rate', 'sourceId', 'effectiveDate', 'reason']);
        $this->notice = 'Reviewed-rate proposal sent for approval. Historical rates were not changed.';
    }

    public function decide(int $historyId, bool $approve, MboqCatalogService $service): void
    {
        $history = ItemRateHistory::query()->where('rate_type', 'reviewed')->findOrFail($historyId);
        $this->validate(['reason' => ['nullable', 'string', 'max:2000']]);
        $service->decideReviewedRate($history, $approve, $this->reason ?: null);
        $this->reset('reason');
        $this->notice = $approve ? 'Reviewed selling rate approved.' : 'Reviewed selling rate rejected.';
    }

    public function recordHistorical(MboqCatalogService $service): void
    {
        Gate::authorize('mboq.rates.edit');
        $data = $this->validate([
            'selectedItemId' => ['required', 'integer', 'exists:mboq_items,id'],
            'historicalRate' => ['required', 'numeric', 'min:0', 'decimal:0,2', 'max:99999999999999.99'],
            'historicalSourceId' => ['nullable', 'integer', 'exists:item_sources,id'],
            'historicalDate' => ['nullable', 'date'],
            'historicalReason' => ['nullable', 'string', 'max:2000'],
        ]);
        $service->recordHistoricalRate(MboqItem::active()->findOrFail($data['selectedItemId']), $data['historicalRate'], $data['historicalSourceId'] ? (int) $data['historicalSourceId'] : null, $data['historicalDate'] ?: null, $data['historicalReason'] ?: null);
        $this->reset(['historicalRate', 'historicalSourceId', 'historicalDate', 'historicalReason']);
        $this->notice = 'Historical reference rate recorded. It is not an approved selling rate.';
    }

    public function toggleLock(int $itemId, bool $locked, MboqCatalogService $service): void
    {
        $item = MboqItem::active()->findOrFail($itemId);
        $service->setManualLock($item, $locked, $locked ? 'Manual lock from rate review' : 'Authorized unlock from rate review');
        $this->notice = $locked ? 'Rate manually locked.' : 'Rate lock removed.';
    }

    public function render(): mixed
    {
        Gate::authorize('mboq.rates.view');
        $rates = ItemRateHistory::query()->with(['item', 'source'])->where('rate_type', 'reviewed')
            ->when($this->statusFilter !== 'all', fn ($query) => $query->where('review_status', $this->statusFilter))
            ->when(trim($this->search) !== '', function ($query): void {
                $needle = '%'.trim($this->search).'%';
                $query->whereHas('item', fn ($items) => $items->where('item_code', 'like', $needle)->orWhere('title', 'like', $needle));
            })->latest()->paginate(TablePagination::normalize($this->perPage));
        return view('livewire.rate-review-manager', [
            'rates' => $rates,
            'items' => MboqItem::active()->orderBy('item_code')->limit(200)->get(['id', 'item_code', 'title', 'historical_rate', 'reviewed_rate', 'rate_locked']),
            'sources' => ItemSource::query()->whereNull('deleted_at')->orderBy('name')->limit(200)->get(['id', 'name', 'reference', 'review_status']),
        ])->layout('components.layouts.app', ['title' => 'Rate review']);
    }
}
