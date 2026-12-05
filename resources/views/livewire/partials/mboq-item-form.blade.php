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
            <label class="field" style="grid-column:1/-1"><span class="field-label">Detailed specification</span><textarea class="textarea" wire:model="description" maxlength="10000" rows="3"></textarea>@error('description')<span class="field-error">{{ $message }}</span>@enderror</label>
            <label class="field" style="grid-column:1/-1"><span class="field-label">Internal notes</span><textarea class="textarea" wire:model="internal_notes" maxlength="5000" rows="2"></textarea>@error('internal_notes')<span class="field-error">{{ $message }}</span>@enderror</label>
        </div>
        <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:12px"><button type="button" class="button button-quiet" wire:click="$set('editing', false)">Cancel</button><button class="button button-primary" type="submit">Save item</button></div>
    </form>
</section>
