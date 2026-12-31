<div>
    <div class="page-header"><div><div class="eyebrow">MBOQ / Administration</div><h1 class="page-title">Categories &amp; billing units</h1><p class="page-description">View the classification and billing references used by catalog items.</p></div><div class="page-actions"><a class="ui-button button button-quiet" href="{{ route('mboq.items') }}">Back to catalog</a></div></div>
    @if($notice)<div class="notice notice-success" role="status">{{ $notice }}</div>@endif
    <div class="grid-2 grid-2-wide" style="margin-top:14px">
        @php($categoryFields = array_filter($formFields, static fn (array $field, string $key): bool => $key === 'category_name' && $field['visible'], ARRAY_FILTER_USE_BOTH))
        @php($unitFields = array_filter($formFields, static fn (array $field, string $key): bool => in_array($key, ['unit_code', 'unit_label'], true) && $field['visible'], ARRAY_FILTER_USE_BOTH))
        <section class="panel">
            <div class="panel-heading"><h2>Categories</h2><span class="badge">{{ $categories->count() }}</span></div>
            @if($canManageReference)
                <form class="toolbar" wire:submit="saveCategory">
                    @foreach($categoryFields as $fieldId => $field)
                        <label class="field" style="flex:1"><span class="field-label">{{ $field['label'] }}@if($field['required']) * @endif</span><input class="input" wire:model="categoryName" maxlength="120" autocomplete="off">@error('categoryName')<span class="field-error">{{ $message }}</span>@enderror</label>
                    @endforeach
                    <label class="field" style="flex-basis:100%"><span class="field-label">Category description</span><textarea class="input" wire:model="categoryDescription" rows="3" maxlength="10000"></textarea>@error('categoryDescription')<span class="field-error">{{ $message }}</span>@enderror</label>
                    <button class="ui-button button button-primary" type="submit">{{ $editingCategoryId ? 'Save changes' : 'Add category' }}</button>@if($editingCategoryId)<button class="ui-button button button-quiet" type="button" wire:click="cancelCategoryEdit">Cancel</button>@endif
                </form>
            @endif
            <div class="table-wrap"><table class="data-table @if($canManageReference) has-pinned-actions @endif"><thead><tr><th>Code</th><th>Category</th><th>Description</th><th>Status</th>@if($canManageReference)<th class="text-right">Actions</th>@endif</tr></thead><tbody>
                @forelse($categories as $category)
                    <tr><td class="mono">{{ $category->code }}</td><td>{{ $category->name }}</td><td><div class="cell-clamp" title="{{ $category->description }}">{{ $category->description ?: '—' }}</div></td><td><x-ui-status :status="$category->is_active ? 'active' : 'inactive'" /></td>@if($canManageReference)<td><div class="row-actions"><button class="ui-button button button-quiet button-sm" type="button" wire:click="startEditCategory({{ $category->id }})">Edit</button><button class="ui-button button button-quiet button-sm" type="button" wire:click="toggleCategory({{ $category->id }})">{{ $category->is_active ? 'Deactivate' : 'Activate' }}</button></div></td>@endif</tr>
                @empty<tr><td colspan="{{ $canManageReference ? 5 : 4 }}" class="empty-state">No categories configured.</td></tr>@endforelse
            </tbody></table></div>
        </section>
        <section class="panel">
            <div class="panel-heading"><h2>Billing units</h2><span class="badge">{{ $units->count() }}</span></div>
            @if($canManageReference)
                <form class="toolbar" wire:submit="saveUnit">
                    @foreach($unitFields as $fieldId => $field)
                        @php($property = $fieldId === 'unit_code' ? 'unitCode' : 'unitLabel')
                        <label class="field" style="{{ $fieldId === 'unit_code' ? 'width:105px' : 'flex:1' }}"><span class="field-label">{{ $field['label'] }}@if($field['required']) * @endif</span><input class="input" wire:model="{{ $property }}" maxlength="{{ $fieldId === 'unit_code' ? 24 : 80 }}">@error($property)<span class="field-error">{{ $message }}</span>@enderror</label>
                    @endforeach
                    <button class="ui-button button button-primary" type="submit">Add</button>
                </form>
            @endif
            <div class="table-wrap"><table class="data-table @if($canManageReference) has-pinned-actions @endif"><thead><tr><th>Code</th><th>Label</th><th>Status</th>@if($canManageReference)<th class="text-right">Actions</th>@endif</tr></thead><tbody>
                @forelse($units as $unit)
                    <tr><td class="mono">{{ $unit->code }}</td><td>{{ $unit->label }}</td><td><x-ui-status :status="$unit->is_active ? 'active' : 'inactive'" /></td>@if($canManageReference)<td class="text-right"><button class="ui-button button button-quiet button-sm" type="button" wire:click="toggleUnit({{ $unit->id }})">{{ $unit->is_active ? 'Deactivate' : 'Activate' }}</button></td>@endif</tr>
                @empty<tr><td colspan="{{ $canManageReference ? 4 : 3 }}" class="empty-state">No billing units configured.</td></tr>@endforelse
            </tbody></table></div>
        </section>
    </div>
</div>
