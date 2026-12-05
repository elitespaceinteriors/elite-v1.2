<section class="panel mboq-item-editor" style="margin:12px 0" aria-labelledby="mboq-item-editor-title">
    <div class="panel-heading">
        <h2 id="mboq-item-editor-title">{{ $editingId ? 'Edit catalog item' : 'New catalog item' }}</h2>
        <button type="button" class="button button-quiet button-sm" wire:click="$set('editing', false)">Close</button>
    </div>
    <form wire:submit="save" class="panel-content">
        <div class="grid-2">
            @foreach($formFields as $fieldId => $field)
                @if($fieldId === 'item_code')
                    <label class="field"><span class="field-label">{{ $field['label'] }}@if($field['required']) *@endif</span><input class="input" wire:model="item_code" maxlength="80" autocomplete="off" @required($field['required'])>@error('item_code')<span class="field-error">{{ $message }}</span>@enderror</label>
                @elseif($fieldId === 'legacy_identifier')
                    <label class="field"><span class="field-label">{{ $field['label'] }}@if($field['required']) *@endif</span><input class="input" wire:model="legacy_identifier" maxlength="180" @required($field['required'])>@error('legacy_identifier')<span class="field-error">{{ $message }}</span>@enderror</label>
                @elseif($fieldId === 'title')
                    <label class="field"><span class="field-label">{{ $field['label'] }}@if($field['required']) *@endif</span><input class="input" wire:model="title" maxlength="240" @required($field['required'])>@error('title')<span class="field-error">{{ $message }}</span>@enderror</label>
                @elseif($fieldId === 'category_id')
                    <label class="field"><span class="field-label">{{ $field['label'] }}@if($field['required']) *@endif</span><select class="filter-select" wire:model="category_id" @required($field['required'])><option value="">Uncategorized</option>@foreach($categories as $category)<option value="{{ $category->id }}">{{ $category->name }} · {{ $category->code }}</option>@endforeach</select>@error('category_id')<span class="field-error">{{ $message }}</span>@enderror</label>
                @elseif($fieldId === 'unit_id')
                    <label class="field"><span class="field-label">{{ $field['label'] }}@if($field['required']) *@endif</span><select class="filter-select" wire:model="unit_id" @required($field['required'])><option value="">Not set</option>@foreach($units as $unit)<option value="{{ $unit->id }}">{{ $unit->code }} · {{ $unit->label }}</option>@endforeach</select>@error('unit_id')<span class="field-error">{{ $message }}</span>@enderror</label>
                @elseif($fieldId === 'description')
                    <label class="field" style="grid-column:1/-1"><span class="field-label">{{ $field['label'] }}@if($field['required']) *@endif</span><textarea class="textarea" wire:model="description" maxlength="10000" rows="3" @required($field['required'])></textarea>@error('description')<span class="field-error">{{ $message }}</span>@enderror</label>
                @elseif($fieldId === 'internal_notes')
                    <label class="field" style="grid-column:1/-1"><span class="field-label">{{ $field['label'] }}@if($field['required']) *@endif</span><textarea class="textarea" wire:model="internal_notes" maxlength="5000" rows="2" @required($field['required'])></textarea>@error('internal_notes')<span class="field-error">{{ $message }}</span>@enderror</label>
                @elseif(array_key_exists($fieldId, $customFields))
                    <label class="field" style="grid-column:{{ $field['type'] === 'textarea' ? '1/-1' : 'auto' }}">
                        <span class="field-label">{{ $field['label'] }}@if($field['required']) *@endif</span>
                        @if($field['type'] === 'textarea')
                            <textarea class="textarea" wire:model="customValues.{{ $fieldId }}" rows="3" @required($field['required'])></textarea>
                        @elseif($field['type'] === 'select')
                            <select class="filter-select" wire:model="customValues.{{ $fieldId }}" @required($field['required'])><option value="">Choose…</option>@foreach($field['options'] as $option)<option value="{{ $option }}">{{ $option }}</option>@endforeach</select>
                        @elseif($field['type'] === 'checkbox')
                            <span><input type="checkbox" wire:model="customValues.{{ $fieldId }}"> Enabled</span>
                        @else
                            <input class="input" type="{{ in_array($field['type'], ['number', 'date'], true) ? $field['type'] : 'text' }}" wire:model="customValues.{{ $fieldId }}" @required($field['required']) @if($field['type'] === 'number') step="any" @endif>
                        @endif
                        @error('customValues.'.$fieldId)<span class="field-error">{{ $message }}</span>@enderror
                    </label>
                @endif
            @endforeach
            @if(! $editingId && auth()->user()->hasPermission('mboq.rates.edit'))
                <label class="field"><span class="field-label">Initial selling rate</span><input class="input" type="number" min="0" max="99999999999999.9999" step="0.0001" wire:model="initial_rate" inputmode="decimal" placeholder="Optional">@error('initial_rate')<span class="field-error">{{ $message }}</span>@enderror<span class="help-text">Submitted for rate review; it will not be approved automatically.</span></label>
            @endif
        </div>
        <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:12px"><button type="button" class="button button-quiet" wire:click="$set('editing', false)">Cancel</button><button class="button button-primary" type="submit">Save item</button></div>
    </form>
</section>
