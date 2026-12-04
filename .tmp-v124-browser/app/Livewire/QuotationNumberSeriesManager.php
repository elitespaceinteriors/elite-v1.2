<?php

namespace App\Livewire;

use App\Models\QuotationNumberSeries;
use App\Services\QuotationNumberingService;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

class QuotationNumberSeriesManager extends Component
{
    public string $seriesName = '';
    public string $prefix = 'QT';
    public int $startSequence = 1;
    public ?int $editingId = null;
    public bool $active = true;

    public function mount(): void { Gate::authorize('administration.system.manage'); }

    public function create(): void
    {
        Gate::authorize('administration.system.manage');
        app(QuotationNumberingService::class)->createSeries(auth()->user(), $this->seriesName, $this->prefix, $this->startSequence);
        $this->reset(['seriesName']);
        $this->prefix = 'QT';
        $this->startSequence = 1;
        session()->flash('status', 'Quotation number series created.');
    }

    public function edit(int $id): void
    {
        Gate::authorize('administration.system.manage');
        $series = QuotationNumberSeries::query()->findOrFail($id);
        $this->editingId = $series->id;
        $this->seriesName = $series->series_name;
        $this->prefix = $series->display_prefix;
        $this->startSequence = $series->start_sequence;
        $this->active = $series->is_active;
    }

    public function update(): void
    {
        Gate::authorize('administration.system.manage');
        $series = QuotationNumberSeries::query()->findOrFail($this->editingId);
        app(QuotationNumberingService::class)->updateSeries(auth()->user(), $series, $this->prefix, $this->startSequence, $this->active);
        $this->editingId = null;
        session()->flash('status', 'Quotation number series updated.');
    }

    public function render(): mixed
    {
        Gate::authorize('administration.system.manage');
        return view('livewire.admin.quotation-number-series-manager', ['series' => app(QuotationNumberingService::class)->seriesForAdministrator(auth()->user())])->layout('components.layouts.app');
    }
}
