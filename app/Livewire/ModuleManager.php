<?php

namespace App\Livewire;

use App\Models\ApplicationModule;
use App\Services\ModuleConfigurationService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

final class ModuleManager extends Component
{
    public ?string $selectedModuleKey = null;
    /** @var array{label:string,description:string,is_enabled:bool,custom_fields:array<int,array<string,mixed>>} */
    public array $form = ['label' => '', 'description' => '', 'is_enabled' => true, 'custom_fields' => []];
    public string $newFieldLabel = '';
    public string $newFieldType = 'text';
    public string $newFieldOptions = '';
    public bool $newFieldRequired = false;

    public function mount(ModuleConfigurationService $configuration): void
    {
        Gate::authorize('administration.system.manage');
        $this->selectedModuleKey = array_key_first($configuration->catalog());
        $this->loadSelected($configuration);
    }

    public function selectModule(string $key, ModuleConfigurationService $configuration): void
    {
        Gate::authorize('administration.system.manage');
        abort_unless(array_key_exists($key, $configuration->catalog()), 404);
        $this->selectedModuleKey = $key;
        $this->loadSelected($configuration);
    }

    public function addField(): void
    {
        Gate::authorize('administration.system.manage');
        abort_unless(in_array($this->selectedModuleKey, ['mboq_items', 'clients', 'quotations'], true), 403);
        $validated = $this->validate([
            'newFieldLabel' => ['required', 'string', 'min:2', 'max:120'],
            'newFieldType' => ['required', 'in:text,textarea,number,date,select,checkbox'],
            'newFieldOptions' => ['nullable', 'string', 'max:3000'],
            'newFieldRequired' => ['boolean'],
        ]);
        $options = array_values(array_unique(array_filter(array_map('trim', preg_split('/\R/', $validated['newFieldOptions']) ?: []))));
        if ($validated['newFieldType'] === 'select' && $options === []) {
            throw ValidationException::withMessages(['newFieldOptions' => 'Add at least one option for a dropdown field.']);
        }

        $this->form['custom_fields'][] = [
            'id' => bin2hex(random_bytes(6)),
            'label' => trim($validated['newFieldLabel']),
            'type' => $validated['newFieldType'],
            'required' => (bool) $validated['newFieldRequired'],
            'options_text' => implode("\n", $options),
        ];
        $this->reset(['newFieldLabel', 'newFieldOptions', 'newFieldRequired']);
        $this->newFieldType = 'text';
    }

    public function removeField(int $index): void
    {
        Gate::authorize('administration.system.manage');
        abort_unless(in_array($this->selectedModuleKey, ['mboq_items', 'clients', 'quotations'], true), 403);
        abort_unless(isset($this->form['custom_fields'][$index]), 404);
        array_splice($this->form['custom_fields'], $index, 1);
    }

    public function save(ModuleConfigurationService $configuration): void
    {
        Gate::authorize('administration.system.manage');
        abort_unless(is_string($this->selectedModuleKey) && array_key_exists($this->selectedModuleKey, $configuration->catalog()), 404);
        $validated = $this->validate([
            'form.label' => ['required', 'string', 'min:2', 'max:120'],
            'form.description' => ['nullable', 'string', 'max:1000'],
            'form.is_enabled' => ['required', 'boolean'],
            'form.custom_fields' => ['present', 'array', 'max:30'],
            'form.custom_fields.*.id' => ['required', 'string', 'regex:/^[a-f0-9]{12}$/'],
            'form.custom_fields.*.label' => ['required', 'string', 'min:2', 'max:120'],
            'form.custom_fields.*.type' => ['required', 'in:text,textarea,number,date,select,checkbox'],
            'form.custom_fields.*.required' => ['required', 'boolean'],
            'form.custom_fields.*.options_text' => ['nullable', 'string', 'max:3000'],
        ]);
        $fields = [];
        foreach ($validated['form']['custom_fields'] as $field) {
            $options = array_values(array_unique(array_filter(array_map('trim', preg_split('/\R/', $field['options_text'] ?? '') ?: []))));
            if ($field['type'] === 'select' && $options === []) {
                throw ValidationException::withMessages(['form.custom_fields' => 'Dropdown fields need at least one option.']);
            }
            $fields[] = [
                'id' => $field['id'], 'label' => trim($field['label']), 'type' => $field['type'],
                'required' => (bool) $field['required'], 'options' => $field['type'] === 'select' ? $options : [],
            ];
        }

        $configuration->update($this->selectedModuleKey, [
            'label' => $validated['form']['label'], 'description' => $validated['form']['description'] ?? '',
            'is_enabled' => (bool) $validated['form']['is_enabled'], 'custom_fields' => $fields,
        ]);
        $this->dispatch('application-toast', message: 'Module and form fields saved.', tone: 'success');
        $this->loadSelected($configuration);
    }

    public function render(ModuleConfigurationService $configuration): mixed
    {
        Gate::authorize('administration.system.manage');
        return view('livewire.module-manager', ['modules' => $configuration->catalog()])
            ->layout('components.layouts.app', ['title' => 'Modules']);
    }

    private function loadSelected(ModuleConfigurationService $configuration): void
    {
        $catalog = $configuration->catalog();
        $module = $catalog[$this->selectedModuleKey] ?? reset($catalog);
        $stored = ApplicationModule::query()->find($this->selectedModuleKey);
        $fields = is_array($stored?->custom_fields) ? $stored->custom_fields : [];
        if (! in_array($this->selectedModuleKey, ['mboq_items', 'clients', 'quotations'], true)) $fields = [];
        $this->form = [
            'label' => $module['label'], 'description' => $module['description'],
            'is_enabled' => (bool) $module['is_enabled'],
            'custom_fields' => array_values(array_map(static fn (array $field): array => [
                'id' => $field['id'], 'label' => $field['label'], 'type' => $field['type'],
                'required' => (bool) $field['required'], 'options_text' => implode("\n", $field['options'] ?? []),
            ], $fields)),
        ];
    }
}
