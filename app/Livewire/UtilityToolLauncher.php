<?php

namespace App\Livewire;

use App\Models\User;
use App\Services\UtilityToolCatalog;
use Livewire\Component;

final class UtilityToolLauncher extends Component
{
    public bool $open = false;
    public bool $showManager = false;
    public bool $showForm = false;
    public ?string $editingId = null;

    /** @var array{label:string,url:string,icon:string,is_enabled:bool} */
    public array $form = [
        'label' => '',
        'url' => '',
        'icon' => '',
        'is_enabled' => true,
    ];

    public function mount(UtilityToolCatalog $catalog): void
    {
        $this->resetPersonalForm($catalog, $this->currentUser());
    }

    public function openPersonalManager(UtilityToolCatalog $catalog): void
    {
        $this->open = false;
        $this->showManager = true;
        $this->resetPersonalForm($catalog, $this->currentUser());
    }

    public function beginAdd(UtilityToolCatalog $catalog): void
    {
        $this->resetPersonalForm($catalog, $this->currentUser());
        $this->showForm = true;
    }

    public function editPersonal(string $id, UtilityToolCatalog $catalog): void
    {
        $tool = $catalog->personalFor($this->currentUser())->firstWhere('id', $id);
        abort_if($tool === null, 404);
        $this->editingId = $tool['id'];
        $this->form = [
            'label' => $tool['label'],
            'url' => $tool['url'],
            'icon' => $tool['icon'],
            'is_enabled' => $tool['is_enabled'],
        ];
        $this->showForm = true;
        $this->resetValidation();
    }

    public function savePersonal(UtilityToolCatalog $catalog): void
    {
        $validated = $this->validate([
            'form.label' => ['required', 'string', 'min:2', 'max:100'],
            'form.url' => ['required', 'url:https', 'max:2048'],
            'form.icon' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{1,59}$/'],
            'form.is_enabled' => ['required', 'boolean'],
        ], [
            'form.url.url' => 'Enter a valid HTTPS link.',
            'form.icon.regex' => 'Use a Material Symbols icon name such as grid_view or android.',
        ]);

        $catalog->savePersonal($this->currentUser(), $validated['form'], $this->editingId);
        $this->resetPersonalForm($catalog, $this->currentUser());
        $this->showForm = false;
        $this->dispatch('application-toast', message: 'Your utility tool was saved.', tone: 'success');
    }

    public function removePersonal(string $id, UtilityToolCatalog $catalog): void
    {
        $catalog->removePersonal($this->currentUser(), $id);
        if ($this->editingId === $id) {
            $this->resetPersonalForm($catalog, $this->currentUser());
            $this->showForm = false;
        }
        $this->dispatch('application-toast', message: 'Your utility tool was removed.', tone: 'success');
    }

    public function cancelForm(): void
    {
        $this->showForm = false;
        $this->editingId = null;
        $this->resetValidation();
    }

    public function closeManager(): void
    {
        $this->showManager = false;
        $this->showForm = false;
        $this->editingId = null;
        $this->open = false;
    }

    private function resetPersonalForm(UtilityToolCatalog $catalog, User $user): void
    {
        $this->editingId = null;
        $this->form = [
            'label' => '',
            'url' => '',
            'icon' => '',
            'is_enabled' => true,
        ];
        $this->resetValidation();
    }

    private function currentUser(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->status === 'active', 403);

        return $user;
    }

    public function render(UtilityToolCatalog $catalog): mixed
    {
        $user = $this->currentUser();
        $personalTools = $catalog->personalFor($user)->sortBy([['sort_order', 'asc'], ['label', 'asc']])->values();

        return view('livewire.utility-tool-launcher', [
            'adminTools' => $catalog->enabledForLauncher(),
            'personalTools' => $personalTools,
            'visiblePersonalTools' => $personalTools->filter(fn (array $tool): bool => $tool['is_enabled'])->values(),
        ]);
    }
}
