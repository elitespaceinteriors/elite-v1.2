<section class="panel mboq-item-editor" style="margin:12px 0" aria-labelledby="mboq-item-editor-title">
    <div class="panel-heading">
        <h2 id="mboq-item-editor-title">{{ $editingId ? 'Edit catalog item' : 'New catalog item' }}</h2>
        <button type="button" class="button button-quiet button-sm" wire:click="$set('editing', false)">Close</button>
    </div>
    <form wire:submit="save" class="panel-content">
        <div class="grid-2">
            <label class="field"><span class="field-label">Item code *</span><input class="input" wire:model="item_code" maxlength="80" autocomplete="off">@error('item_code')<span class="field-error">{{ $message }}</span>@enderror</label>
            <label class="field"><span class="field-label">Legacy identifier</span><input class="input" wire:model="legacy_identifier" maxlength="180">@error('legacy_identifier')<span class="field-error">{{ $message }}</span>@enderror</label>
            <label class="field"><span class="field-label">Item title *</span><input class="input" wire:model="title" maxlength="240">@error('title')<span class="field-error">{{ $message }}</span>@enderror</label>
            <label class="field"><span class="field-label">Category</span><select class="filter-select" wire:model="category_id"><option value="">Uncategorized</option>@foreach($categories as $category)<option value="{{ $category->id }}">{{ $category->name }} · {{ $category->code }}</option>@endforeach</select>@error('category_id')<span class="field-error">{{ $message }}</span>@enderror</label>
            <label class="field"><span class="field-label">Billing unit</span><select class="filter-select" wire:model="unit_id"><option value="">Not set</option>@foreach($units as $unit)<option value="{{ $unit->id }}">{{ $unit->code }} · {{ $unit->label }}</option>@endforeach</select>@error('unit_id')<span class="field-error">{{ $message }}</span>@enderror</label>
            @if(! $editingId && auth()->user()->hasPermission('mboq.rates.edit'))
                <label class="field"><span class="field-label">Initial selling rate</span><input class="input" type="number" min="0" max="99999999999999.9999" step="0.0001" wire:model="initial_rate" inputmode="decimal" placeholder="Optional">@error('initial_rate')<span class="field-error">{{ $message }}</span>@enderror<span class="help-text">Submitted for rate review; it will not be approved automatically.</span></label>
            @endif
            <label class="field" style="grid-column:1/-1"><span class="field-label">Detailed specification</span><textarea class="textarea" wire:model="description" maxlength="10000" rows="3"></textarea>@error('description')<span class="field-error">{{ $message }}</span>@enderror</label>
            <label class="field" style="grid-column:1/-1"><span class="field-label">Internal notes</span><textarea class="textarea" wire:model="internal_notes" maxlength="5000" rows="2"></textarea>@error('internal_notes')<span class="field-error">{{ $message }}</span>@enderror</label>
            @foreach($customFields as $fieldId => $field)
                <label class="field" style="grid-column:{{ in_array($field['type'], ['textarea'], true) ? '1/-1' : 'auto' }}">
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
            @endforeach
        </div>
        <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:12px"><button type="button" class="button button-quiet" wire:click="$set('editing', false)">Cancel</button><button class="button button-primary" type="submit">Save item</button></div>
    </form>
</section>
