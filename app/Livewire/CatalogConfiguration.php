<?php

namespace App\Livewire;

use App\Models\BillingUnit;
use App\Models\MboqCategory;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Component;

class CatalogConfiguration extends Component
{
    public string $categoryCode = '';
    public string $categoryName = '';
    public ?int $editingCategoryId = null;
    public string $unitCode = '';
    public string $unitLabel = '';
    public string $notice = '';

    public function saveCategory(): void
    {
        Gate::authorize('administration.system.manage');
        $this->categoryCode = mb_strtoupper(trim($this->categoryCode));
        $this->categoryName = trim($this->categoryName);
        $data = $this->validate([
            'categoryCode' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9][A-Z0-9_-]*$/', Rule::unique('mboq_categories', 'code')->ignore($this->editingCategoryId)],
            'categoryName' => ['required', 'string', 'max:120', Rule::unique('mboq_categories', 'name')->ignore($this->editingCategoryId)],
        ]);
        $category = $this->editingCategoryId ? MboqCategory::query()->findOrFail($this->editingCategoryId) : new MboqCategory();
        $before = $category->exists ? $category->only(['code', 'name', 'slug']) : [];
        $category->code = $data['categoryCode'];
        $category->name = $data['categoryName'];
        if (! $category->exists) {
            $slug = Str::slug($data['categoryName']);
            if ($slug === '' || MboqCategory::query()->where('slug', $slug)->exists()) $slug .= '-'.Str::lower(Str::random(5));
            $category->slug = $slug;
            $category->is_active = true;
        }
        $category->save();
        $action = $before === [] ? 'mboq.category.created' : 'mboq.category.updated';
        if (class_exists(\App\Services\AuditLogger::class)) app(\App\Services\AuditLogger::class)->record($action, $category, $before, $category->only(['code', 'name', 'slug']));
        $this->cancelCategoryEdit();
        $this->notice = $before === [] ? 'Category added.' : 'Category updated.';
    }

    public function startEditCategory(int $id): void
    {
        Gate::authorize('administration.system.manage');
        $category = MboqCategory::query()->findOrFail($id);
        $this->editingCategoryId = $category->id;
        $this->categoryCode = $category->code;
        $this->categoryName = $category->name;
        $this->resetValidation();
    }

    public function cancelCategoryEdit(): void
    {
        $this->reset(['categoryCode', 'categoryName', 'editingCategoryId']);
        $this->resetValidation();
    }

    public function saveUnit(): void
    {
        Gate::authorize('administration.system.manage');
        $this->unitCode = mb_strtoupper(trim($this->unitCode));
        $this->unitLabel = trim($this->unitLabel);
        $data = $this->validate([
            'unitCode' => ['required', 'string', 'max:24', Rule::unique('billing_units', 'code')],
            'unitLabel' => ['required', 'string', 'max:80'],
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
        Gate::authorize('administration.system.manage');
        return view('livewire.catalog-configuration', [
            'categories' => MboqCategory::query()->orderBy('sort_order')->orderBy('name')->get(),
            'units' => BillingUnit::query()->orderBy('code')->get(),
        ])->layout('components.layouts.app', ['title' => 'Categories & units']);
    }
}
