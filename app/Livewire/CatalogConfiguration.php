<?php

namespace App\Livewire;

use App\Models\BillingUnit;
use App\Models\MboqCategory;
use App\Services\CatalogCodeGenerator;
use App\Services\ModuleConfigurationService;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Component;

class CatalogConfiguration extends Component
{
    public string $categoryName = '';
    public string $categoryDescription = '';
    public ?int $editingCategoryId = null;
    public string $unitCode = '';
    public string $unitLabel = '';
    public string $notice = '';

    public function saveCategory(ModuleConfigurationService $configuration, CatalogCodeGenerator $codes): void
    {
        Gate::authorize('administration.system.manage');
        $this->categoryName = trim($this->categoryName);
        $required = $configuration->requiredBuiltinFields('catalog_reference');
        $data = $this->validate([
            'categoryName' => [in_array('category_name', $required, true) ? 'required' : 'nullable', 'string', 'max:120', Rule::unique('mboq_categories', 'name')->ignore($this->editingCategoryId)],
            'categoryDescription' => ['nullable', 'string', 'max:10000'],
        ]);
        $generatedCode = $codes->categoryCode($data['categoryName']);
        if (MboqCategory::query()->where('code', $generatedCode)->when($this->editingCategoryId, fn ($query) => $query->where('id', '!=', $this->editingCategoryId))->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['categoryName' => "The name generates category code {$generatedCode}, which is already assigned. Choose a different name."]);
        }
        $category = $this->editingCategoryId ? MboqCategory::query()->findOrFail($this->editingCategoryId) : new MboqCategory();
        $before = $category->exists ? $category->only(['code', 'name', 'slug', 'description']) : [];
        $category->code = $generatedCode;
        $category->name = $data['categoryName'];
        $category->description = $data['categoryDescription'] ?? null;
        if (! $category->exists) {
            $slug = Str::slug($data['categoryName']);
            if ($slug === '' || MboqCategory::query()->where('slug', $slug)->exists()) $slug .= '-'.Str::lower(Str::random(5));
            $category->slug = $slug;
            $category->is_active = true;
        }
        $category->save();
        $action = $before === [] ? 'mboq.category.created' : 'mboq.category.updated';
        if (class_exists(\App\Services\AuditLogger::class)) app(\App\Services\AuditLogger::class)->record($action, $category, $before, $category->only(['code', 'name', 'slug', 'description']));
        $this->cancelCategoryEdit();
        $this->notice = $before === [] ? 'Category added.' : 'Category updated.';
    }

    public function startEditCategory(int $id): void
    {
        Gate::authorize('administration.system.manage');
        $category = MboqCategory::query()->findOrFail($id);
        $this->editingCategoryId = $category->id;
        $this->categoryName = $category->name;
        $this->categoryDescription = $category->description ?? '';
        $this->resetValidation();
    }

    public function cancelCategoryEdit(): void
    {
        $this->reset(['categoryName', 'categoryDescription', 'editingCategoryId']);
        $this->resetValidation();
    }

    public function saveUnit(ModuleConfigurationService $configuration): void
    {
        Gate::authorize('administration.system.manage');
        $this->unitCode = mb_strtoupper(trim($this->unitCode));
        $this->unitLabel = trim($this->unitLabel);
        $required = $configuration->requiredBuiltinFields('catalog_reference');
        $data = $this->validate([
            'unitCode' => [in_array('unit_code', $required, true) ? 'required' : 'nullable', 'string', 'max:24', Rule::unique('billing_units', 'code')],
            'unitLabel' => [in_array('unit_label', $required, true) ? 'required' : 'nullable', 'string', 'max:80'],
        ]);
        $unit = BillingUnit::query()->create(['code' => mb_strtoupper(trim($data['unitCode'])), 'label' => trim($data['unitLabel']), 'is_active' => true]);
        if (class_exists(\App\Services\AuditLogger::class)) app(\App\Services\AuditLogger::class)->record('mboq.billing_unit.created', $unit, [], ['code' => $unit->code, 'label' => $unit->label]);
        $this->reset(['unitCode', 'unitLabel']);
        $this->notice = 'Billing unit added.';
    }

    public function toggleCategory(int $id): void
    {
        Gate::authorize('administration.system.manage');
        $category = MboqCategory::query()->findOrFail($id);
        $before = $category->is_active;
        $category->update(['is_active' => ! $before]);
        if (class_exists(\App\Services\AuditLogger::class)) app(\App\Services\AuditLogger::class)->record('mboq.category.status_changed', $category, ['is_active' => $before], ['is_active' => $category->is_active]);
    }

    public function toggleUnit(int $id): void
    {
        Gate::authorize('administration.system.manage');
        $unit = BillingUnit::query()->findOrFail($id);
        $before = $unit->is_active;
        $unit->update(['is_active' => ! $before]);
        if (class_exists(\App\Services\AuditLogger::class)) app(\App\Services\AuditLogger::class)->record('mboq.billing_unit.status_changed', $unit, ['is_active' => $before], ['is_active' => $unit->is_active]);
    }

    public function render(): mixed
    {
        Gate::authorize('mboq.catalog_reference.access');
        $formFields = app(ModuleConfigurationService::class)->formFields('catalog_reference');
        return view('livewire.catalog-configuration', [
            'categories' => MboqCategory::query()->orderBy('sort_order')->orderBy('name')->get(),
            'units' => BillingUnit::query()->orderBy('code')->get(),
            'formFields' => $formFields,
            'canManageReference' => auth()->user()->hasPermission('administration.system.manage'),
        ])->layout('components.layouts.app', ['title' => 'Categories & units']);
    }
}
