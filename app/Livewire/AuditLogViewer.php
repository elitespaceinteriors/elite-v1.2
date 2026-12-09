<?php

namespace App\Livewire;

use App\Models\AuditEvent;
use App\Support\TablePagination;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;

class AuditLogViewer extends Component
{
    use WithPagination;

    public string $search = '';
    public string $action = '';
    public string $from = '';
    public string $to = '';
    #[\Livewire\Attributes\Url(as: 'per_page', except: 10)]
    public int $perPage = 10;

    public function updatedPerPage(): void { $this->perPage = TablePagination::normalize($this->perPage); $this->resetPage(); }

    public function updatedSearch(): void { $this->resetPage(); }
    public function updatedAction(): void { $this->resetPage(); }
    public function updatedFrom(): void { $this->resetPage(); }
    public function updatedTo(): void { $this->resetPage(); }

    public function render(): mixed
    {
        Gate::authorize('administration.audit.view');
        $events = AuditEvent::query()->with('actor:id,name,email')
            ->when(trim($this->search) !== '', fn ($query) => $query->where(function ($query): void {
                $needle = '%'.str_replace(['%', '_'], ['\\%', '\\_'], trim($this->search)).'%';
                $query->where('action', 'like', $needle)->orWhere('subject_type', 'like', $needle)->orWhere('subject_id', 'like', $needle)
                    ->orWhereHas('actor', fn ($actor) => $actor->where('name', 'like', $needle)->orWhere('email', 'like', $needle));
            }))
            ->when($this->action !== '', fn ($query) => $query->where('action', $this->action))
            ->when($this->from !== '', fn ($query) => $query->whereDate('created_at', '>=', $this->from))
            ->when($this->to !== '', fn ($query) => $query->whereDate('created_at', '<=', $this->to))
            ->latest('created_at')->latest('id')->paginate(TablePagination::normalize($this->perPage));

        return view('livewire.audit-log-viewer', [
            'events' => $events,
            'actions' => AuditEvent::query()->select('action')->distinct()->orderBy('action')->limit(100)->pluck('action'),
        ])->layout('components.layouts.app', ['title' => 'Audit and activity']);
    }
}
