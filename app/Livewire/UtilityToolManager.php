<?php

namespace App\Livewire;

use App\Services\UtilityToolCatalog;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

final class UtilityToolManager extends Component
{
    public ?string $editingId = null;

    /** @var array{label:string,url:string,icon:string,is_enabled:bool,sort_order:int} */
    public array $form = [
        'label' => '',
        'url' => '',
        'icon' => '',
        'is_enabled' => true,
        'sort_order' => 10,
    ];

    public function mount(UtilityToolCatalog $catalog): void
    {
        Gate::authorize('administration.system.manage');
        $this->form['sort_order'] = (int) ($catalog->all()->max('sort_order') ?? 0) + 10;
    }

    public function edit(string $id, UtilityToolCatalog $catalog): void
    {
        Gate::authorize('administration.system.manage');
        $tool = $catalog->all()->firstWhere('id', $id);
        abort_if($tool === null, 404);
        $this->editingId = $tool['id'];
        $this->form = [
            'label' => $tool['label'],
            'url' => $tool['url'],
            'icon' => $tool['icon'],
            'is_enabled' => $tool['is_enabled'],
            'sort_order' => $tool['sort_order'],
        ];
        $this->resetValidation();
    }

    public function save(UtilityToolCatalog $catalog): void
    {
        Gate::authorize('administration.system.manage');
        $validated = $this->validate([
            'form.label' => ['required', 'string', 'min:2', 'max:100'],
            'form.url' => ['required', 'url:https', 'max:2048'],
            'form.icon' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{1,59}$/'],
            'form.is_enabled' => ['required', 'boolean'],
            'form.sort_order' => ['required', 'integer', 'between:0,9999'],
        ], [
            'form.url.url' => 'Enter a valid HTTPS link.',
            'form.icon.regex' => 'Use a Material Symbols icon name such as grid_view or android.',
        ]);

        $catalog->save($validated['form'], $this->editingId);

        $this->clearForm($catalog);
        $this->dispatch('application-toast', message: 'Utility tool saved.', tone: 'success');
    }

    public function delete(string $id, UtilityToolCatalog $catalog): void
    {
        Gate::authorize('administration.system.manage');
        $catalog->remove($id);

        if ($this->editingId === $id) {
            $this->clearForm($catalog);
        }
        $this->dispatch('application-toast', message: 'Utility tool removed.', tone: 'success');
    }

    public function resetForm(UtilityToolCatalog $catalog): void
    {
        Gate::authorize('administration.system.manage');
        $this->clearForm($catalog);
    }

    private function clearForm(UtilityToolCatalog $catalog): void
    {
        $this->editingId = null;
        $this->form = [
            'label' => '',
            'url' => '',
            'icon' => '',
            'is_enabled' => true,
            'sort_order' => (int) ($catalog->all()->max('sort_order') ?? 0) + 10,
        ];
        $this->resetValidation();
    }

    public function render(UtilityToolCatalog $catalog): mixed
    {
        Gate::authorize('administration.system.manage');

        return view('livewire.utility-tool-manager', [
            'tools' => $catalog->all()->sortBy([['sort_order', 'asc'], ['label', 'asc']])->values(),
        ])->layout('components.layouts.app');
    }
}
