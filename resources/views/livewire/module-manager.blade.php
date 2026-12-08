<div class="space-y-5">
    <header class="page-header">
        <div><div class="eyebrow">Administration</div><h1 class="page-title">Modules</h1><p class="page-description">Enable or disable application areas and add validated custom fields to supported forms.</p></div>
    </header>

    <div class="split-layout module-manager-layout">
        <section class="panel">
            <div class="panel-heading"><h2>Application modules</h2><span class="badge">{{ count($modules) }}</span></div>
            <div class="panel-content module-list">
                @foreach($modules as $key => $module)
                    <button type="button" class="ui-button list-choice {{ $selectedModuleKey === $key ? 'is-selected' : '' }}" wire:key="module-choice-{{ $key }}" wire:click="selectModule('{{ $key }}')">
                        <span class="module-choice-heading"><strong>{{ $module['label'] }}</strong><span class="badge {{ $module['is_enabled'] ? 'badge-success' : 'badge-warning' }}">{{ $module['is_enabled'] ? 'Enabled' : 'Disabled' }}</span></span>
                        <span class="help-text">{{ $module['description'] }}</span>
                    </button>
                @endforeach
            </div>
        </section>

        @if($selectedModuleKey)
            <section class="panel">
                <div class="panel-heading"><div><h2>Edit module</h2><span class="help-text">Changes are saved to the local application configuration and audit log.</span></div></div>
                <form class="panel-content module-editor" wire:submit="save">
                    <div class="grid-2">
                        <label class="field"><span class="field-label">Module name</span><input class="input" wire:model="form.label" maxlength="120">@error('form.label')<span class="field-error">{{ $message }}</span>@enderror</label>
                        <label class="field"><span class="field-label">Route prefix</span><input class="input" value="{{ $modules[$selectedModuleKey]['path'] }}" disabled></label>
                        <label class="field" style="grid-column:1/-1"><span class="field-label">Description</span><textarea class="textarea" wire:model="form.description" rows="2" maxlength="1000"></textarea></label>
                    </div>
                    <label class="module-enabled-toggle"><input type="checkbox" wire:model="form.is_enabled"><span><strong>Module enabled</strong><small>Disabled modules are blocked server-side. Existing records are retained.</small></span></label>

                    <div class="module-fields-heading"><div><h3>Built-in form fields</h3><p class="help-text">Edit field labels, visibility, required rules, and display order. Core fields stay visible and required for data integrity.</p></div></div>
                    @foreach($form['builtin_fields'] as $index => $field)
                        <div class="module-field-row module-builtin-field" wire:key="builtin-field-{{ $field['id'] }}">
                            <label class="field"><span class="field-label">Field label</span><input class="input" wire:model="form.builtin_fields.{{ $index }}.label" maxlength="120"></label>
                            <label class="module-required-toggle"><input type="checkbox" wire:model="form.builtin_fields.{{ $index }}.visible" @disabled($field['core'])> Visible</label>
                            <label class="module-required-toggle"><input type="checkbox" wire:model="form.builtin_fields.{{ $index }}.required" @disabled($field['core'])> Required</label>
                            <label class="field module-order-field"><span class="field-label">Order</span><input class="input" type="number" min="0" max="999" wire:model="form.builtin_fields.{{ $index }}.order"></label>
                        </div>
                    @endforeach

                    <div class="module-fields-heading"><div><h3>Custom form fields</h3><p class="help-text">These values are stored with the record. Quotation values are included in each saved revision snapshot.</p></div></div>
                    @if(! $modules[$selectedModuleKey]['custom_fields_supported'])
                        <p class="notice notice-info">Custom fields are not enabled for this module yet. No custom fields can be added until its forms support validation and persistence.</p>
                    @else
                    @error('form.custom_fields')<div class="field-error">{{ $message }}</div>@enderror
                    @forelse($form['custom_fields'] as $index => $field)
                        <div class="module-field-row" wire:key="custom-field-{{ $field['id'] }}">
                            <label class="field"><span class="field-label">Field label</span><input class="input" wire:model="form.custom_fields.{{ $index }}.label" maxlength="120">@error("form.custom_fields.$index.label")<span class="field-error">{{ $message }}</span>@enderror</label>
                            <label class="field"><span class="field-label">Input type</span><select class="select" wire:model="form.custom_fields.{{ $index }}.type"><option value="text">Text</option><option value="textarea">Long text</option><option value="number">Number</option><option value="date">Date</option><option value="select">Dropdown</option><option value="checkbox">Checkbox</option></select></label>
                            <label class="field"><span class="field-label">Dropdown options</span><textarea class="textarea" rows="2" wire:model="form.custom_fields.{{ $index }}.options_text" placeholder="One option per line" @disabled($field['type'] !== 'select')></textarea></label>
                            <label class="module-required-toggle"><input type="checkbox" wire:model="form.custom_fields.{{ $index }}.visible"> Visible</label>
                            <label class="module-required-toggle"><input type="checkbox" wire:model="form.custom_fields.{{ $index }}.required"> Required</label>
                            <label class="field module-order-field"><span class="field-label">Order</span><input class="input" type="number" min="0" max="999" wire:model="form.custom_fields.{{ $index }}.order"></label>
                            <button type="button" class="ui-button button button-quiet button-sm" wire:click="removeField({{ $index }})" wire:confirm="Remove this field from future edits? Existing saved values are retained.">Remove</button>
                        </div>
                    @empty
                        <p class="empty-state">No custom fields are configured for this form.</p>
                    @endforelse

                    <div class="module-add-field">
                        <label class="field"><span class="field-label">New field label</span><input class="input" wire:model="newFieldLabel" maxlength="120"></label>
                        <label class="field"><span class="field-label">Type</span><select class="select" wire:model="newFieldType"><option value="text">Text</option><option value="textarea">Long text</option><option value="number">Number</option><option value="date">Date</option><option value="select">Dropdown</option><option value="checkbox">Checkbox</option></select></label>
                        <label class="field"><span class="field-label">Options (one per line)</span><textarea class="textarea" wire:model="newFieldOptions" rows="2" placeholder="Required for dropdown"></textarea></label>
                        <label class="module-required-toggle"><input type="checkbox" wire:model="newFieldRequired"> Required</label>
                        <button type="button" class="ui-button button button-secondary" wire:click="addField">Add field</button>
                    </div>
                    @error('newFieldLabel')<span class="field-error">{{ $message }}</span>@enderror @error('newFieldType')<span class="field-error">{{ $message }}</span>@enderror @error('newFieldOptions')<span class="field-error">{{ $message }}</span>@enderror
                    @endif
                    <div class="module-editor-footer"><button class="ui-button button button-primary" type="submit">Save module and form</button></div>
                </form>
            </section>
        @endif
    </div>
</div>
