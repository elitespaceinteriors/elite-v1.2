<?php

namespace App\Livewire;

use App\Models\CommercialTemplate;
use App\Services\CommercialTemplateService;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

class CommercialTemplateManager extends Component
{
    public ?int $editingId = null;
    public array $form = ['name' => '', 'terms' => '', 'inclusions' => '', 'exclusions' => '', 'is_default' => false, 'is_active' => true];

    public function mount(): void { Gate::authorize('administration.system.manage'); }

    public function edit(int $id): void
    {
        Gate::authorize('administration.system.manage');
        $template = CommercialTemplate::query()->findOrFail($id);
        $this->editingId = $template->id;
        $this->form = $template->only(['name', 'terms', 'inclusions', 'exclusions', 'is_default', 'is_active']);
    }

    public function resetForm(): void
    {
        Gate::authorize('administration.system.manage');
        $this->reset('editingId');
        $this->form = ['name' => '', 'terms' => '', 'inclusions' => '', 'exclusions' => '', 'is_default' => false, 'is_active' => true];
    }

    public function save(): void
    {
        Gate::authorize('administration.system.manage');
        $template = $this->editingId ? CommercialTemplate::query()->findOrFail($this->editingId) : null;
        app(CommercialTemplateService::class)->save(auth()->user(), $this->form, $template);
        $this->resetForm();
        session()->flash('status', 'Commercial template saved. Existing quotation snapshots are unchanged.');
    }

    public function setActive(int $id, bool $active): void
    {
        Gate::authorize('administration.system.manage');
        app(CommercialTemplateService::class)->setActive(auth()->user(), CommercialTemplate::query()->findOrFail($id), $active);
    }

    public function render(): mixed
    {
        Gate::authorize('administration.system.manage');
        return view('livewire.admin.commercial-template-manager', ['templates' => app(CommercialTemplateService::class)->list(auth()->user())])->layout('components.layouts.app');
    }
}
