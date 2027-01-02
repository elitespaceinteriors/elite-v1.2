<?php

namespace App\Services;

use App\Models\ApplicationModule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;

final class ModuleConfigurationService
{
    private const CUSTOM_FIELD_MODULES = ['mboq_items', 'clients', 'quotations'];
    /** Request-local metadata cache; module configuration is shared by multiple Livewire render hooks. */
    private ?bool $moduleTableExists = null;
    /** @var array<string, ApplicationModule|null> */
    private array $moduleRows = [];
    /** @var array<string, array{label:string,description:string,path:string,fields:array<string,array{label:string,type:string,required?:bool,options?:array}>}> */
    private const MODULES = [
        'mboq_items' => ['label' => 'MBOQ Items', 'description' => 'Master item catalog, rates, and item forms.', 'path' => '/mboq', 'fields' => [
            'legacy_identifier' => ['label' => 'Legacy identifier', 'type' => 'text'], 'title' => ['label' => 'Item title', 'type' => 'text', 'required' => true], 'description' => ['label' => 'Detailed specification', 'type' => 'textarea'], 'category_id' => ['label' => 'Category', 'type' => 'select'], 'unit_id' => ['label' => 'Billing unit', 'type' => 'select'], 'internal_notes' => ['label' => 'Internal notes', 'type' => 'textarea'],
        ]],
        'clients' => ['label' => 'Clients', 'description' => 'Client directory and client forms.', 'path' => '/clients', 'fields' => [
            'company_name' => ['label' => 'Company name', 'type' => 'text', 'required' => true], 'billing_address' => ['label' => 'Billing address', 'type' => 'textarea'], 'site_address' => ['label' => 'Site address', 'type' => 'textarea'], 'gstin' => ['label' => 'GSTIN', 'type' => 'text'], 'internal_remarks' => ['label' => 'Internal remarks', 'type' => 'textarea'],
        ]],
        'quotations' => ['label' => 'Quotations', 'description' => 'Quotation drafts, reviews, and saved revisions.', 'path' => '/quotations', 'fields' => [
            'client' => ['label' => 'Client', 'type' => 'select', 'required' => true], 'project_name' => ['label' => 'Project name', 'type' => 'text'], 'location' => ['label' => 'Location', 'type' => 'text'], 'subject' => ['label' => 'Subject', 'type' => 'text'], 'reference' => ['label' => 'Reference', 'type' => 'text'], 'terms' => ['label' => 'Terms', 'type' => 'textarea'], 'internal_notes' => ['label' => 'Internal remarks', 'type' => 'textarea'],
        ]],
        'purchase_orders' => ['label' => 'Purchase Orders', 'description' => 'Received customer purchase orders and amendments.', 'path' => '/purchase-orders', 'fields' => []],
        'invoices' => ['label' => 'Invoices', 'description' => 'RA (running account) bills, certification, tax invoices, and receipts billed against approved purchase orders.', 'path' => '/invoices', 'fields' => []],
        'resources' => ['label' => 'Resources', 'description' => 'Internal reference documents.', 'path' => '/resources', 'fields' => []],
        'sources' => ['label' => 'Source Management', 'description' => 'Rate evidence and source review.', 'path' => '/sources', 'fields' => []],
        'blog' => ['label' => 'Blog', 'description' => 'Posts on the company website.', 'path' => '/blog', 'fields' => []],
        'marketing' => ['label' => 'Elite Marketing', 'description' => 'WhatsApp and email campaigns to contact lists. Turning it off pauses all sending.', 'path' => '/marketing', 'fields' => []],
        'catalog_reference' => ['label' => 'Catalog Categories & Units', 'description' => 'Catalog category and billing unit reference forms.', 'path' => '/admin/catalog-reference', 'fields' => [
            'category_name' => ['label' => 'Category name', 'type' => 'text', 'required' => true], 'unit_code' => ['label' => 'Unit code', 'type' => 'text', 'required' => true], 'unit_label' => ['label' => 'Unit label', 'type' => 'text', 'required' => true],
        ]],
        'data_management' => ['label' => 'Data Management', 'description' => 'Controlled data imports, exports, and transfer history.', 'path' => '/admin/data-management', 'fields' => []],
    ];

    /** @return array<string, array<string, mixed>> */
    public function catalog(): array
    {
        $stored = $this->hasModuleTable() ? ApplicationModule::query()->get()->keyBy('module_key') : collect();
        foreach ($stored as $row) {
            $this->moduleRows[$row->module_key] = $row;
        }
        $modules = [];
        foreach (self::MODULES as $key => $defaults) {
            $row = $stored->get($key);
            $custom = is_array($row?->custom_fields) ? $row->custom_fields : [];
            $modules[$key] = [
                'key' => $key,
                'label' => $row?->label ?: $defaults['label'],
                'description' => $row?->description ?: $defaults['description'],
                'path' => $defaults['path'],
                'is_enabled' => $row?->is_enabled ?? true,
                'fields' => [...$this->builtinFields($key, $defaults['fields'], $row?->field_settings ?? []), ...$this->normalizeFields($custom)],
                'custom_fields_supported' => in_array($key, self::CUSTOM_FIELD_MODULES, true),
            ];
        }
        return $modules;
    }

    public function isEnabled(string $module): bool
    {
        abort_unless(array_key_exists($module, self::MODULES), 404);
        return $this->storedModule($module)?->is_enabled ?? true;
    }

    public function moduleForPath(string $path): ?string
    {
        $path = '/'.ltrim($path, '/');
        foreach (self::MODULES as $key => $module) {
            if ($path === $module['path'] || str_starts_with($path, rtrim($module['path'], '/').'/')) {
                return $key;
            }
        }
        return null;
    }

    /** @return array<string, array{id:string,label:string,type:string,required:bool,options:array<string>}> */
    public function fields(string $module): array
    {
        abort_unless(array_key_exists($module, self::MODULES), 404);
        if (! in_array($module, self::CUSTOM_FIELD_MODULES, true)) return [];
        return array_filter($this->normalizeFields($this->storedModule($module)?->custom_fields ?? []), static fn (array $field): bool => $field['visible']);
    }

    /** Built-in and custom form fields in configured order; callers render only this allowlisted metadata. */
    public function formFields(string $module): array
    {
        $definition = self::MODULES[$module] ?? abort(404);
        $row = $this->storedModule($module);
        $fields = [...$this->builtinFields($module, $definition['fields'], $row?->field_settings ?? []), ...$this->normalizeFields($row?->custom_fields ?? [])];
        $fields = array_filter($fields, static fn (array $field): bool => $field['visible']);
        uasort($fields, static fn (array $left, array $right): int => $left['order'] <=> $right['order']);
        return $fields;
    }

    public function requiredBuiltinFields(string $module): array
    {
        $definition = self::MODULES[$module] ?? abort(404);
        $row = $this->storedModule($module);
        $fields = $this->builtinFields($module, $definition['fields'], $row?->field_settings ?? []);
        return array_keys(array_filter($fields, static fn (array $field): bool => $field['required']));
    }

    /** @return array<string, string|array<int, string>> */
    public function validationRules(string $module, bool $enforceRequired = true): array
    {
        $rules = [];
        foreach ($this->fields($module) as $field) {
            $key = 'customValues.'.$field['id'];
            $rules[$key] = match ($field['type']) {
                'textarea' => ['nullable', 'string', 'max:5000'],
                'number' => ['nullable', 'numeric', 'between:-999999999,999999999'],
                'date' => ['nullable', 'date_format:Y-m-d'],
                'select' => ['nullable', 'string', Rule::in($field['options'])],
                'checkbox' => ['nullable', 'boolean'],
                default => ['nullable', 'string', 'max:1000'],
            };
            if ($field['required'] && $enforceRequired && $field['visible']) {
                $rules[$key][0] = $field['type'] === 'checkbox' ? 'accepted' : 'required';
            }
        }
        return $rules;
    }

    /** @param array<string, mixed> $input @param array<string, mixed> $existing @return array<string, mixed> */
    public function validatedValues(string $module, array $input, array $existing = [], bool $enforceRequired = true): array
    {
        $fields = $this->fields($module);
        $allowed = array_keys($fields);
        $unknown = array_diff(array_keys($input), $allowed);
        if ($unknown !== []) {
            throw ValidationException::withMessages(['customValues' => 'One or more custom fields are no longer available. Refresh and try again.']);
        }

        $validated = Validator::make(['customValues' => $input], $this->validationRules($module, $enforceRequired))->validate()['customValues'] ?? [];
        $result = $existing;
        foreach ($fields as $id => $field) {
            if (array_key_exists($id, $validated)) {
                $result[$id] = $field['type'] === 'checkbox' ? (bool) $validated[$id] : $validated[$id];
            }
        }
        return $result;
    }

    /** @param array<string, mixed> $changes */
    public function update(string $module, array $changes): void
    {
        if ($module === 'purchase_orders') {
            abort_unless(auth()->user()?->hasPermission('manage_po_settings') || auth()->user()?->hasPermission('administration.system.manage'), 403);
        } else {
            Gate::authorize('administration.system.manage');
        }
        $catalog = self::MODULES[$module] ?? abort(404);
        Validator::make($changes, [
            'label' => ['required', 'string', 'min:2', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_enabled' => ['required', 'boolean'],
            'field_settings' => ['sometimes', 'array', 'max:60'],
            'field_settings.*.label' => ['required', 'string', 'min:1', 'max:120'],
            'field_settings.*.visible' => ['required', 'boolean'],
            'field_settings.*.required' => ['required', 'boolean'],
            'field_settings.*.order' => ['required', 'integer', 'between:0,999'],
            'custom_fields' => ['present', 'array', 'max:30'],
            'custom_fields.*.id' => ['required', 'string', 'regex:/^[a-f0-9]{12}$/'],
            'custom_fields.*.label' => ['required', 'string', 'min:2', 'max:120'],
            'custom_fields.*.type' => ['required', 'in:text,textarea,number,date,select,checkbox'],
            'custom_fields.*.required' => ['required', 'boolean'],
            'custom_fields.*.options' => ['nullable', 'array', 'max:30'],
            'custom_fields.*.options.*' => ['required', 'string', 'max:120'],
        ])->validate();
        if (! array_key_exists('field_settings', $changes)) {
            $changes['field_settings'] = $this->storedModule($module)?->field_settings ?? [];
        }

        if (! in_array($module, self::CUSTOM_FIELD_MODULES, true) && $changes['custom_fields'] !== []) {
            throw ValidationException::withMessages(['custom_fields' => 'Custom fields are not supported by this module yet.']);
        }

        $builtinDefinitions = $catalog['fields'];
        $fieldSettings = [];
        foreach ($changes['field_settings'] as $id => $settings) {
            if (! isset($builtinDefinitions[$id]) || preg_match('/^[a-f0-9]{12}$/', (string) $id)) {
                throw ValidationException::withMessages(['field_settings' => 'One or more selected form fields are unavailable.']);
            }
            $isCore = in_array($id, match ($module) {
                'mboq_items' => ['title'], 'clients' => ['company_name'], 'quotations' => ['client'],
                'catalog_reference' => ['category_name', 'unit_code', 'unit_label'], default => [],
            }, true);
            if ($isCore && (! $settings['visible'] || ! $settings['required'])) {
                throw ValidationException::withMessages(['field_settings' => 'Core fields required by the application cannot be hidden or made optional.']);
            }
            $fieldSettings[$id] = [
                'label' => trim($settings['label']), 'visible' => (bool) $settings['visible'],
                'required' => (bool) $settings['required'], 'order' => (int) $settings['order'],
            ];
        }

        $fields = [];
        foreach ($changes['custom_fields'] as $field) {
            $id = $field['id'];
            if (isset($catalog['fields'][$id])) {
                throw ValidationException::withMessages(['custom_fields' => 'A custom field identifier conflicts with a built-in form field.']);
            }
            if (isset($fields[$id])) {
                throw ValidationException::withMessages(['custom_fields' => 'Custom field identifiers must be unique.']);
            }
            $type = $field['type'];
            $options = array_values(array_unique(array_map('trim', $field['options'] ?? [])));
            if ($type === 'select' && (count($options) < 1 || in_array('', $options, true))) {
                throw ValidationException::withMessages(['custom_fields' => 'Select fields need at least one non-empty option.']);
            }
            if ($type !== 'select') $options = [];
            $fields[$id] = ['id' => $id, 'label' => trim($field['label']), 'type' => $type, 'required' => (bool) $field['required'], 'options' => $options, 'visible' => (bool) ($field['visible'] ?? true), 'order' => (int) ($field['order'] ?? (100 + count($fields)))];
        }

        DB::transaction(function () use ($module, $changes, $fields, $fieldSettings): void {
            $row = ApplicationModule::query()->lockForUpdate()->firstOrNew(['module_key' => $module]);
            $before = $row->exists ? $row->only(['label', 'description', 'is_enabled', 'field_settings', 'custom_fields']) : [];
            $row->fill([
                'label' => trim($changes['label']), 'description' => trim($changes['description'] ?? ''),
                'is_enabled' => (bool) $changes['is_enabled'], 'field_settings' => $fieldSettings, 'custom_fields' => $fields, 'updated_by' => auth()->id(),
            ])->save();
            app(AuditLogger::class)->record('application_module.updated', $row, $before, $row->only(['label', 'description', 'is_enabled', 'field_settings', 'custom_fields']), ['module_key' => $module]);
            $this->moduleRows[$module] = $row;
        });
    }

    /** @return array<string, array{id:string,label:string,type:string,required:bool,options:array<string>}> */
    private function builtinFields(string $module, array $defaults, array $settings = []): array
    {
        $fields = [];
        foreach ($defaults as $key => $field) {
            $override = $settings[$key] ?? [];
            $required = (bool) ($field['required'] ?? false) || (bool) ($override['required'] ?? false);
            $visible = (bool) ($override['visible'] ?? true);
            if (($field['required'] ?? false) === true || in_array($key, match ($module) { 'mboq_items' => ['title'], 'clients' => ['company_name'], 'quotations' => ['client'], 'catalog_reference' => ['category_name', 'unit_code', 'unit_label'], default => [] }, true)) {
                $required = true;
                $visible = true;
            }
            $fields[$key] = ['id' => $key, 'label' => (string) ($override['label'] ?? $field['label']), 'type' => $field['type'], 'required' => $required, 'visible' => $visible, 'order' => (int) ($override['order'] ?? count($fields)), 'options' => $field['options'] ?? []];
        }
        return $fields;
    }

    /** @return array<string, array{id:string,label:string,type:string,required:bool,options:array<string>}> */
    private function normalizeFields(mixed $fields): array
    {
        if (! is_array($fields)) return [];
        $normalized = [];
        foreach ($fields as $field) {
            if (! is_array($field) || ! preg_match('/^[a-f0-9]{12}$/', (string) ($field['id'] ?? ''))) continue;
            $normalized[$field['id']] = [
                'id' => $field['id'], 'label' => (string) ($field['label'] ?? ''), 'type' => (string) ($field['type'] ?? 'text'),
                'required' => (bool) ($field['required'] ?? false), 'options' => array_values(array_filter($field['options'] ?? [], 'is_string')),
                'visible' => (bool) ($field['visible'] ?? true), 'order' => (int) ($field['order'] ?? 100),
            ];
        }
        return $normalized;
    }

    private function storedModule(string $module): ?ApplicationModule
    {
        if (array_key_exists($module, $this->moduleRows)) {
            return $this->moduleRows[$module];
        }

        return $this->moduleRows[$module] = $this->hasModuleTable()
            ? ApplicationModule::query()->find($module)
            : null;
    }

    private function hasModuleTable(): bool
    {
        return $this->moduleTableExists ??= Schema::hasTable('application_modules');
    }
}
