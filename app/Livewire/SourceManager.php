<?php

namespace App\Livewire;

use App\Models\ItemSource;
use App\Models\MboqItem;
use App\Models\SourceReviewRecord;
use App\Services\MboqCatalogService;
use App\Support\TablePagination;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;

class SourceManager extends Component
{
    use WithPagination;

    public string $name = '';
    public string $reference = '';
    public string $sourceDate = '';
    public string $notes = '';
    public string $itemId = '';
    public string $proposedRate = '';
    public string $reviewNotes = '';
    public string $statusFilter = 'pending';
    public string $search = '';
    public string $notice = '';
    #[\Livewire\Attributes\Url(as: 'per_page', except: 10)]
    public int $perPage = 10;

    public function updatedPerPage(): void { $this->perPage = TablePagination::normalize($this->perPage); $this->resetPage(); }

    public function updatedSearch(): void { $this->resetPage(); }

    public function updatedStatusFilter(): void { $this->resetPage(); }

    public function createSource(): void
    {
        Gate::authorize('mboq.sources.review');
        if (filled($this->proposedRate)) Gate::authorize('mboq.rates.edit');
        $data = $this->validate([
            'name' => ['required', 'string', 'max:180'],
            'reference' => ['nullable', 'string', 'max:180'],
            'sourceDate' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:4000'],
            'itemId' => ['required', 'integer', 'exists:mboq_items,id'],
            'proposedRate' => ['nullable', 'numeric', 'min:0', 'decimal:0,2', 'max:99999999999999.99'],
        ]);
        DB::transaction(function () use ($data): void {
            $source = ItemSource::query()->create([
                'name' => trim($data['name']), 'reference' => $data['reference'] ?: null,
                'source_date' => $data['sourceDate'] ?: null, 'notes' => $data['notes'] ?: null,
                'review_status' => 'pending', 'created_by' => auth()->id(),
            ]);
            $source->reviews()->create([
                'mboq_item_id' => (int) $data['itemId'],
                'proposed_historical_rate' => $data['proposedRate'] !== '' ? $data['proposedRate'] : null,
                'status' => 'pending', 'review_notes' => 'Source record created for review.',
            ]);
            if (class_exists(\App\Services\AuditLogger::class)) app(\App\Services\AuditLogger::class)->record('mboq.source.created', $source, [], ['name' => $source->name, 'reference' => $source->reference]);
        });
        $this->reset(['name', 'reference', 'sourceDate', 'notes', 'itemId', 'proposedRate']);
        $this->notice = 'Source reference submitted for review. No source data was imported.';
    }

    public function decide(int $reviewId, bool $approve, MboqCatalogService $catalog): void
    {
        Gate::authorize('mboq.sources.review');
        DB::transaction(function () use ($reviewId, $approve, $catalog): void {
            $record = SourceReviewRecord::query()->with(['source', 'item'])->lockForUpdate()->findOrFail($reviewId);
            if ($record->status !== 'pending') abort(409, 'This source is no longer pending review.');
            if ($approve && $record->proposed_historical_rate !== null) {
                Gate::authorize('mboq.rates.edit');
                if (! $record->item) abort(409, 'A catalog item is required before applying a historical rate.');
                $catalog->recordHistoricalRate($record->item, $record->proposed_historical_rate, $record->source_id, $record->source?->source_date?->format('Y-m-d'), $this->reviewNotes ?: 'Approved source review');
            }
            $record->forceFill(['status' => $approve ? 'approved' : 'rejected', 'review_notes' => $this->reviewNotes ?: $record->review_notes, 'reviewed_by' => auth()->id(), 'reviewed_at' => now()])->save();
            $record->source()->update(['review_status' => $approve ? 'approved' : 'rejected', 'reviewed_by' => auth()->id(), 'reviewed_at' => now()]);
            if (class_exists(\App\Services\AuditLogger::class)) app(\App\Services\AuditLogger::class)->record($approve ? 'mboq.source.approved' : 'mboq.source.rejected', $record->source, [], ['review_record_id' => $record->id, 'status' => $record->status]);
        });
        $this->reset('reviewNotes');
        $this->notice = $approve ? 'Source review approved.' : 'Source review rejected.';
    }

    public function render(): mixed
    {
        Gate::authorize('mboq.sources.review');
        $canViewRates = auth()->user()?->hasPermission('mboq.rates.view') ?? false;
        $query = SourceReviewRecord::query()
            ->select($canViewRates ? ['*'] : ['id', 'source_id', 'mboq_item_id', 'status', 'review_notes', 'reviewed_by', 'reviewed_at', 'created_at', 'updated_at'])
            ->with([
                'source' => fn ($source) => $source->select($canViewRates ? ['*'] : ['id', 'name', 'reference', 'source_date', 'notes', 'review_status', 'created_by', 'reviewed_by', 'reviewed_at', 'created_at', 'updated_at', 'deleted_at']),
                'item' => fn ($item) => $item->select($canViewRates ? ['*'] : ['id', 'item_code', 'title']),
            ]);
        $reviews = $query
            ->when($this->statusFilter !== 'all', fn ($query) => $query->where('status', $this->statusFilter))
            ->when(trim($this->search) !== '', function ($query): void {
                $needle = '%'.trim($this->search).'%';
                $query->where(function ($search) use ($needle): void {
                    $search->whereHas('source', fn ($sources) => $sources->where('name', 'like', $needle)->orWhere('reference', 'like', $needle))
                        ->orWhereHas('item', fn ($items) => $items->where('item_code', 'like', $needle)->orWhere('title', 'like', $needle));
                });
            })->latest()->paginate(TablePagination::normalize($this->perPage));
        return view('livewire.source-manager', [
            'reviews' => $reviews,
            'canViewRates' => $canViewRates,
            'items' => MboqItem::active()->orderBy('item_code')->limit(200)->get(['id', 'item_code', 'title']),
            'sources' => ItemSource::query()->whereNull('deleted_at')->orderByDesc('created_at')->limit(100)->get(),
        ])->layout('components.layouts.app', ['title' => 'Sources']);
    }
}
