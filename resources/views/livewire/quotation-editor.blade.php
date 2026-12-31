<div x-data @focusout.debounce.800ms="if ($event.target.type !== 'file') $wire.autosave()" class="min-w-0 space-y-5">
    <header class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-xs uppercase tracking-wide text-slate-500">Quotations / Draft</p>
            <h1 class="mt-1 text-xl font-semibold text-slate-900">Prepare quotation</h1>
            <p class="mt-1 text-sm text-slate-600">Quotation number: <strong class="font-semibold text-slate-800">{{ $draftNumber ?? 'Assigning…' }}</strong> · Changes save after you leave a field.</p>
        </div>
        <div class="flex items-center gap-3">
            <p role="status" aria-live="polite" class="text-sm {{ $saveState === 'Saved' ? 'text-emerald-700' : 'text-amber-700' }}"><strong>{{ $saveState }}</strong> <span>{{ $saveMessage }}</span></p>
            <div class="flex gap-2">@if(auth()->user()->hasPermission('quotations.download'))<button type="button" wire:click="downloadDraftPdf" wire:loading.attr="disabled" class="ui-button h-9 rounded border border-slate-300 px-3 text-sm font-medium hover:bg-slate-50">Download Draft PDF</button>@endif @if(auth()->user()->hasPermission('quotations.create'))<button type="button" wire:click="createNewDraft" wire:loading.attr="disabled" class="ui-button h-9 rounded border border-slate-300 px-3 text-sm font-medium hover:bg-slate-50">Create new</button>@endif<x-ui-button wire:click="saveQuotation" wire:loading.attr="disabled">{{ $completionMode === 'completed' ? 'Submit for Review' : 'Save Draft' }}</x-ui-button></div>
        </div>
    </header>

    @if ($hasUnapprovedRates)
        <div class="rounded-md border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">
            This draft includes custom or unapproved rates. The active commercial policy may require rate approvals before issue. The warning will be retained in the committed quotation and approval history.
        </div>
    @endif
    <div class="grid min-w-0 grid-cols-1 gap-5 min-[1600px]:grid-cols-[minmax(0,1fr)_minmax(280px,360px)]">
        <div class="min-w-0 space-y-5">
            <section class="rounded-md border border-slate-200 bg-white p-4">
                <h2 class="mb-3 text-base font-semibold text-slate-900">Quotation details</h2>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($formFields as $fieldId => $field)
                        @if ($fieldId === 'client')
                            <div wire:key="quotation-field-{{ $fieldId }}" class="relative text-sm text-slate-700">
                                <label for="quotation-client-search">{{ $field['label'] }} *</label>
                                <input id="quotation-client-search" type="text" wire:model.live.debounce.250ms="clientSearch" wire:keydown.enter.prevent="createClientFromSearch" autocomplete="off" placeholder="Search or enter a client name" class="mt-1 block h-9 w-full rounded border-slate-300 text-sm focus:border-brand focus:ring-brand" maxlength="180" aria-describedby="quotation-client-help">
                                <p id="quotation-client-help" class="mt-1 text-xs text-slate-500">Type to find a client. A new client can be created from this field.</p>
                                @error('client_id')<span class="mt-1 block text-xs text-rose-700">{{ $message }}</span>@enderror
                                @if (filled($clientSearch) && ! $clientSelectionMatches)
                                    <div class="absolute z-20 mt-1 max-h-64 w-full overflow-y-auto rounded-md border border-slate-200 bg-white py-1 shadow-lg" role="listbox" aria-label="Client suggestions">
                                        @forelse ($clientSuggestions as $client)
                                            <button type="button" role="option" wire:key="client-suggestion-{{ $client->id }}" wire:click="selectExistingClient({{ $client->id }})" class="ui-button block w-full px-3 py-2 text-left text-sm hover:bg-slate-50">{{ $client->company_name }}</button>
                                        @empty
                                            @if (! auth()->user()->hasPermission('clients.view') && ! auth()->user()->hasPermission('clients.manage'))<p class="px-3 py-2 text-xs text-slate-500">You do not have permission to search client records.</p>@endif
                                        @endforelse
                                        @if ($canCreateClient && ! $clientExactMatch)<button type="button" wire:click="createClientFromSearch" class="ui-button block w-full border-t border-slate-100 px-3 py-2 text-left text-sm font-medium text-brand hover:bg-[#f8eeee]">Create new client “{{ trim($clientSearch) }}”</button>@endif
                                    </div>
                                @endif
                            </div>
                        @elseif (preg_match('/^[a-f0-9]{12}$/', (string) $fieldId))
                            <label wire:key="quotation-custom-field-{{ $fieldId }}" class="text-sm text-slate-700 {{ in_array($field['type'], ['textarea'], true) ? 'sm:col-span-2 lg:col-span-3' : '' }}">
                                {{ $field['label'] }}{{ $field['required'] ? ' *' : '' }}
                                @if ($field['type'] === 'textarea')
                                    <textarea wire:model="customValues.{{ $fieldId }}" rows="2" class="mt-1 block w-full rounded border-slate-300 text-sm"></textarea>
                                @elseif ($field['type'] === 'select')
                                    <select wire:model="customValues.{{ $fieldId }}" class="mt-1 block h-9 w-full rounded border-slate-300 text-sm"><option value="">Choose…</option>@foreach ($field['options'] as $option)<option value="{{ $option }}">{{ $option }}</option>@endforeach</select>
                                @elseif ($field['type'] === 'checkbox')
                                    <span class="mt-2 flex items-center gap-2"><input type="checkbox" wire:model="customValues.{{ $fieldId }}" class="rounded border-slate-300"><span class="text-xs">Yes</span></span>
                                @else
                                    <input type="{{ in_array($field['type'], ['number', 'date'], true) ? $field['type'] : 'text' }}" wire:model="customValues.{{ $fieldId }}" class="mt-1 block h-9 w-full rounded border-slate-300 text-sm">
                                @endif
                                @error('customValues.'.$fieldId)<span class="mt-1 block text-xs text-rose-700">{{ $message }}</span>@enderror
                            </label>
                        @else
                            @php
                                $property = match ($fieldId) {
                                    'project_name' => 'project_name', 'location' => 'location', 'subject' => 'subject',
                                    'reference' => 'reference', 'terms' => 'terms', 'internal_notes' => 'internal_notes', default => null,
                                };
                            @endphp
                            @if ($property)
                                <label wire:key="quotation-field-{{ $fieldId }}" class="text-sm text-slate-700 {{ $field['type'] === 'textarea' ? 'sm:col-span-2 lg:col-span-3' : '' }}">{{ $field['label'] }}{{ $field['required'] ? ' *' : '' }}
                                    @if ($field['type'] === 'textarea')
                                        <textarea wire:model="payload.{{ $property }}" rows="{{ $fieldId === 'terms' ? 3 : 2 }}" class="mt-1 block w-full rounded border-slate-300 text-sm"></textarea>
                                    @else
                                        <input type="text" wire:model="payload.{{ $property }}" maxlength="{{ $fieldId === 'project_name' || $fieldId === 'location' ? 180 : 240 }}" @required($field['required']) class="mt-1 block h-9 w-full rounded border-slate-300 text-sm">
                                    @endif
                                    @error($property)<span class="mt-1 block text-xs text-rose-700">{{ $message }}</span>@enderror
                                </label>
                            @endif
                        @endif
                    @endforeach
                    <label class="text-sm text-slate-700">Tax %<input type="number" min="0" max="100" step="0.01" wire:model="payload.tax_percent" class="mt-1 block h-9 w-full rounded border-slate-300 text-sm"></label>
                    <label class="text-sm text-slate-700">Number series<select wire:model.change="payload.series_name" class="mt-1 block h-9 w-full rounded border-slate-300 text-sm">@foreach ($numberSeries as $numberingSeries)<option value="{{ $numberingSeries->series_name }}">{{ $numberingSeries->display_prefix }} · {{ $numberingSeries->series_name }}</option>@endforeach</select></label>
                    <label class="text-sm text-slate-700">Commercial template<select wire:model.change="selectedTemplateId" class="mt-1 block h-9 w-full rounded border-slate-300 text-sm"><option value="">No template</option>@foreach ($commercialTemplates as $template)<option value="{{ $template->id }}">{{ $template->name }}{{ $template->is_default ? ' (default)' : '' }}</option>@endforeach</select></label>
                </div>
            </section>

            <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-4 border-b border-slate-200 bg-white px-5 py-4">
                    <div><h2 class="text-base font-bold leading-tight tracking-tight text-slate-900">Quotation lines</h2><p class="mt-1 text-xs text-slate-500">Rates and amounts are recalculated on the server when saved.</p></div>
                    <div class="flex flex-wrap items-center gap-2"><button type="button" @click="$dispatch('open-custom-column-modal')" class="ui-button inline-flex h-9 items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3.5 text-sm font-semibold text-slate-700 hover:border-slate-400 hover:bg-slate-50"><span class="material-symbols-outlined text-base" aria-hidden="true">view_column</span>Add column</button>@if(auth()->user()->hasPermission('quotations.override_rate') && auth()->user()->hasPermission('mboq.items.create'))<button type="button" wire:click="addCustomLine" class="ui-button button button-primary inline-flex h-9 items-center gap-1.5 rounded-lg px-3.5 text-sm font-semibold"><span class="material-symbols-outlined text-base" aria-hidden="true">add</span>Add Line</button>@endif</div>
                </div>
                <div class="overflow-x-auto fit-workspace-scroll">
                    <table x-data="{ dragging: null, draggingColumn: null, editingColumn: null, columnMenu: null }" style="--quotation-custom-columns: {{ count($payload['custom_columns']) }}" class="fit-workspace-table quotation-lines-table w-full border-collapse text-sm">
                        <thead class="sticky top-0 border-b border-slate-200 bg-slate-50 text-left text-[11px] font-bold uppercase tracking-wider text-slate-600">
                        <tr><th class="quotation-line-reorder px-2 py-2" data-min-width="40" aria-label="Reorder"></th><th class="px-3 py-2" data-min-width="210">Item / specification</th><th class="quotation-line-category px-3 py-2" data-min-width="120">Category</th><th class="quotation-line-unit px-3 py-2" data-min-width="104">Unit</th><th class="quotation-line-quantity px-3 py-2" data-min-width="104">Qty</th><th class="quotation-line-rate px-3 py-2" data-min-width="136">Rate</th><th class="quotation-line-amount px-3 py-2" data-min-width="112">Amount</th>
                            @foreach ($payload['custom_columns'] as $columnIndex => $column)
                                <th x-data="{ columnLabel: @js($column['label']) }" data-min-width="{{ $column['value_type'] === 'image' ? 160 : 72 }}" draggable="true" x-on:dragstart.stop="draggingColumn={{ $columnIndex }}" x-on:dragend="draggingColumn=null" x-on:dragover.prevent x-on:drop.stop.prevent="if(draggingColumn !== null){$wire.reorderCustomColumn(draggingColumn, {{ $columnIndex }}); draggingColumn=null;}" x-on:contextmenu.prevent.stop="columnMenu={index:{{ $columnIndex }},x:$event.clientX,y:$event.clientY}" class="quotation-line-custom cursor-grab px-3 py-2">
                                    <span x-show="editingColumn !== {{ $columnIndex }}" @dblclick.stop="editingColumn={{ $columnIndex }}; $nextTick(() => $el.nextElementSibling.focus())" title="Right-click for column actions; double-click to rename">{{ $column['label'] }}</span>
                                    <input x-cloak x-show="editingColumn === {{ $columnIndex }}" x-model="columnLabel" @keydown.enter.prevent="$el.blur()" @keydown.escape="editingColumn=null" @blur="if(editingColumn === {{ $columnIndex }}) { $wire.renameCustomColumn({{ $columnIndex }}, columnLabel); editingColumn=null }" aria-label="Custom column title" placeholder="Column title" class="w-28 rounded border-slate-300 text-xs uppercase">
                                    <div x-cloak x-show="columnMenu?.index === {{ $columnIndex }}" x-transition class="fixed z-[100] min-w-36 rounded-md border border-slate-200 bg-white py-1 text-left text-sm font-medium normal-case shadow-lg" :style="columnMenu ? `left:${columnMenu.x}px;top:${columnMenu.y}px` : ''" @click.outside="columnMenu=null">
                                        <button type="button" class="block w-full px-3 py-2 text-left hover:bg-slate-50" @click.stop="columnLabel=@js($column['label']); editingColumn={{ $columnIndex }}; columnMenu=null; $nextTick(() => $el.closest('th').querySelector('input').focus())">Edit column</button>
                                        <button type="button" class="block w-full px-3 py-2 text-left text-rose-700 hover:bg-rose-50" @click.stop="if(window.confirm('Delete this column and its values?')) $wire.removeCustomColumn({{ $columnIndex }}); columnMenu=null">Delete column</button>
                                    </div>
                                </th>
                            @endforeach
                            <th class="quotation-line-actions px-3 py-2" data-min-width="84">Actions</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @php($groupedLines = collect($payload['lines'])->map(fn ($line, $index) => ['line' => $line, 'index' => $index])->groupBy(fn ($entry) => $entry['line']['category_name'] ?: 'Uncategorized'))
                            @forelse ($groupedLines as $categoryName => $categoryLines)
                                @php($categorySubtotal = $categoryLines->sum(fn ($entry) => (float) ($lineAmounts[$entry['index']] ?? 0)))
                                @php($categoryDescription = $categoryLines->first()['line']['category_description'] ?? '')
                                @php($categoryDescriptionLineIndex = $categoryLines->first()['index'])
                                <tr class="border-y border-slate-200 bg-slate-100/80"><td colspan="{{ 8 + count($payload['custom_columns']) }}" class="px-5 py-3"><div class="flex flex-wrap items-start justify-between gap-3"><div class="flex min-w-0 flex-1 flex-col gap-1"><div class="flex min-w-0 items-center gap-2.5"><span class="h-4 w-[3px] shrink-0 rounded-full bg-brand"></span><span class="whitespace-nowrap text-sm font-bold text-slate-900">{{ $categoryName }}</span><span class="rounded-full border border-slate-200 bg-white px-2 py-0.5 text-[11px] font-semibold text-slate-500">{{ $categoryLines->count() }} {{ $categoryLines->count() === 1 ? 'item' : 'items' }}</span></div><div wire:key="quote-category-description-{{ $categoryDescriptionLineIndex }}" x-data="{ editing: false, description: @js($categoryDescription) }" class="ml-[13px] min-w-0 flex-1"><span x-show="!editing" @dblclick.stop="editing=true; $nextTick(() => $refs.categoryDescription.focus())" title="Double-click to edit category description" class="block whitespace-normal break-words text-xs leading-5 text-slate-600">{{ $categoryDescription ?: 'Double-click to add a category description' }}</span><textarea x-cloak x-show="editing" x-ref="categoryDescription" x-model="description" @keydown.ctrl.enter.prevent="editing=false; $wire.updateCategoryDescription({{ $categoryDescriptionLineIndex }}, description)" @keydown.escape="description=@js($categoryDescription); editing=false" @blur="if(editing) { editing=false; $wire.updateCategoryDescription({{ $categoryDescriptionLineIndex }}, description) }" aria-label="Category description" placeholder="Enter category description" rows="2" maxlength="10000" class="block w-full rounded border-slate-300 px-2 py-1 text-xs leading-5"></textarea></div></div><div class="flex shrink-0 items-center gap-2 text-xs"><span class="uppercase tracking-wide text-slate-500">Subtotal</span><span class="font-bold tabular-nums text-slate-800">₹ {{ number_format($categorySubtotal, 2) }}</span></div></div></td></tr>
                                @foreach($categoryLines as $entry)
                                @php($line = $entry['line']) @php($index = $entry['index'])
                                <tr wire:key="quote-line-{{ $index }}" class="align-top" x-on:dragover.prevent x-on:drop.prevent="if(dragging !== null){ $wire.reorderLines(dragging, {{ $index }}); dragging = null; }">
                                    <td class="w-10 px-2 py-4 text-center"><button type="button" draggable="true" x-on:dragstart.stop="dragging={{ $index }}" x-on:dragend="dragging=null" aria-label="Drag to reorder line" title="Drag to reorder" class="ui-button inline-flex h-8 w-6 cursor-grab items-center justify-center rounded-md text-slate-400 hover:bg-slate-100 hover:text-slate-700"><span class="material-symbols-outlined text-base" aria-hidden="true">drag_indicator</span></button></td>
                                    <td class="px-3 py-4"><div class="flex min-w-0 flex-col gap-2"><div class="flex items-center justify-between gap-2"><span class="inline-flex max-w-max items-center rounded border border-slate-200 bg-slate-100 px-2 py-0.5 font-mono text-[11px] font-bold tracking-wide text-slate-700 {{ empty($line['item_code']) ? 'bg-slate-50 text-slate-600' : '' }}">{{ $line['item_code'] ?? 'Custom' }}</span><span class="inline-flex items-center gap-1.5 rounded-full border px-2 py-0.5 text-[11px] font-semibold {{ ($line['rate_approval_status'] ?? 'custom') === 'approved' ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-amber-200 bg-amber-50 text-amber-800' }}"><span class="h-1.5 w-1.5 rounded-full {{ ($line['rate_approval_status'] ?? 'custom') === 'approved' ? 'bg-emerald-600' : 'bg-amber-600' }}"></span>{{ ucfirst($line['rate_approval_status'] ?? 'custom') }} rate</span></div><input aria-label="Item title" placeholder="Enter item title" wire:model="payload.lines.{{ $index }}.title" class="block w-full rounded-md border-slate-300 px-2.5 py-2 text-sm font-semibold text-slate-900 placeholder:font-normal placeholder:text-slate-400" maxlength="240"><textarea aria-label="Line description" placeholder="Enter item description or specification" wire:model="payload.lines.{{ $index }}.description" rows="3" class="block min-h-20 w-full rounded-md border-slate-300 px-2.5 py-2 text-xs leading-5 text-slate-700 placeholder:text-slate-400"></textarea></div></td>
                                    <td class="w-36 px-3 py-4"><select aria-label="Line category" wire:model.live="payload.lines.{{ $index }}.category_id" class="block w-full rounded-md border-slate-300 px-2.5 py-2 text-xs"><option value="">Choose category</option>@foreach($categories as $category)<option value="{{ $category->id }}">{{ $category->name }}</option>@endforeach</select></td>
                                    <td class="w-28 px-3 py-4"><select aria-label="Unit" wire:model="payload.lines.{{ $index }}.unit_id" class="block w-full rounded-md border-slate-300 px-2.5 py-2 text-xs"><option value="">Choose unit</option>@foreach($billingUnits as $unit)<option value="{{ $unit->id }}">{{ $unit->label }}</option>@endforeach</select></td>
                                    <td class="w-20 px-3 py-4"><input aria-label="Quantity" placeholder="0.00" type="number" min="0.01" step="0.01" wire:model="payload.lines.{{ $index }}.quantity" class="block w-full rounded-md border-slate-300 px-2 py-2 text-right text-xs tabular-nums"></td>
                                    <td class="w-32 px-3 py-4"><div class="relative flex items-center"><span class="pointer-events-none absolute left-2.5 text-xs font-semibold text-slate-500">₹</span><input aria-label="Selling rate" placeholder="0.00" type="number" min="0" step="0.01" wire:model="payload.lines.{{ $index }}.selling_rate" class="block w-full rounded-md border-slate-300 py-2 pl-7 pr-2 text-right text-xs tabular-nums"></div></td>
                                    <td class="whitespace-nowrap px-3 py-4 text-right text-sm font-bold tabular-nums text-slate-900">{{ isset($lineAmounts[$index]) ? '₹ '.number_format((float) $lineAmounts[$index], 2) : '—' }}</td>
                                    @foreach ($payload['custom_columns'] as $colIndex => $column)
                                        <td class="min-w-40 px-3 py-2 {{ $column['value_type'] === 'image' ? 'min-w-[160px]' : '' }}">
                                            @if ($column['value_type'] === 'text')
                                                <input aria-label="{{ $column['label'] }}" placeholder="Enter {{ strtolower($column['label']) }}" wire:model="payload.lines.{{ $index }}.custom_values.{{ $colIndex }}" class="block w-full rounded-md border-slate-300 px-2.5 py-2 text-xs">
                                            @else
                                                @php($storedImagePath = $line['custom_images'][$colIndex] ?? null)
                                                <div x-data="{ previewOpen: false, localPreview: null, uploading: false, uploadError: null }"
                                                    x-on:change="if ($event.target.type === 'file') { const file = $event.target.files?.[0]; if (file) { if (localPreview) URL.revokeObjectURL(localPreview); localPreview = URL.createObjectURL(file); uploadError = null; uploading = true; } }"
                                                    x-on:livewire-upload-finish="uploading = false"
                                                    x-on:livewire-upload-error="uploading = false; uploadError = 'Image upload failed. Please try a JPG, PNG, or WebP image under 5 MB.'"
                                                    x-on:quotation-custom-image-saved.window="if ($event.detail.lineIndex === {{ $index }} && $event.detail.columnIndex === {{ $colIndex }}) { if (localPreview) URL.revokeObjectURL(localPreview); localPreview = null; uploadError = null; uploading = false; }"
                                                    class="relative min-w-[136px]">
                                                    @if (! $storedImagePath)
                                                        <input x-ref="imageInput"
                                                            aria-label="Upload {{ $column['label'] }} image" type="file"
                                                            wire:model="customImages.{{ $index }}.{{ $colIndex }}"
                                                            accept="image/jpeg,image/png,image/webp"
                                                            class="block w-full max-w-none text-xs">
                                                    @endif
                                                    @error("customImages.$index.$colIndex") <p role="alert" class="mt-1 max-w-40 text-xs text-rose-700">{{ $message }}</p> @enderror
                                                    <span x-show="uploading" class="text-xs text-slate-500">Uploading image…</span>
                                                    <p x-show="uploadError" x-text="uploadError" role="alert" class="mt-1 max-w-40 text-xs text-rose-700"></p>

                                                    <template x-if="localPreview">
                                                        <div class="relative mt-2 inline-block">
                                                            <button type="button" @click="previewOpen=true" aria-label="Preview {{ $column['label'] }} image" class="ui-button block rounded">
                                                                <img :src="localPreview" alt="{{ $column['label'] }} image preview" class="h-14 w-14 rounded border border-slate-200 object-cover">
                                                            </button>
                                                            <button type="button" wire:click="removeCustomImage({{ $index }}, {{ $colIndex }})" x-bind:disabled="uploading" @click="if (localPreview) URL.revokeObjectURL(localPreview); localPreview=null; uploadError=null; if ($refs.imageInput) $refs.imageInput.value='';" aria-label="Remove image" title="Remove image" class="ui-button absolute -right-1 -top-1 grid h-5 w-5 place-items-center rounded-full bg-rose-700 text-sm font-bold leading-none text-white disabled:opacity-50">×</button>
                                                        </div>
                                                    </template>

                                                    @if ($storedImagePath)
                                                        <div x-show="!localPreview" class="relative mt-2 inline-block">
                                                            <button type="button" @click="previewOpen=true" aria-label="Preview {{ $column['label'] }} image" class="ui-button block rounded">
                                                                <img src="{{ route('quotations.drafts.images.show', [$draftId, $index, $colIndex]) }}" alt="{{ $column['label'] }} image preview" class="h-14 w-14 rounded border border-slate-200 object-cover">
                                                            </button>
                                                            <button type="button" wire:click="removeCustomImage({{ $index }}, {{ $colIndex }})" aria-label="Remove image" title="Remove image" class="ui-button absolute -right-1 -top-1 grid h-5 w-5 place-items-center rounded-full bg-rose-700 text-sm font-bold leading-none text-white">×</button>
                                                        </div>
                                                    @endif

                                                    <div x-show="previewOpen" x-cloak @click="previewOpen=false" @keydown.escape.window="previewOpen=false" class="fixed inset-0 z-[60] grid place-items-center bg-slate-950/80 p-6">
                                                        <template x-if="localPreview"><img @click.stop :src="localPreview" alt="{{ $column['label'] }} full preview" class="max-h-[90vh] max-w-[90vw] rounded-lg bg-white object-contain shadow-2xl"></template>
                                                        @if ($storedImagePath)<img x-show="!localPreview" @click.stop src="{{ route('quotations.drafts.images.show', [$draftId, $index, $colIndex]) }}" alt="{{ $column['label'] }} full preview" class="max-h-[90vh] max-w-[90vw] rounded-lg bg-white object-contain shadow-2xl">@endif
                                                        <button type="button" @click="previewOpen=false" aria-label="Close image preview" class="ui-button absolute right-6 top-6 rounded-full bg-white px-3 py-2 text-xl">×</button>
                                                    </div>
                                                </div>
                                            @endif
                                        </td>
                                    @endforeach
                                    <td class="whitespace-nowrap px-2 py-4">
                                        <div class="flex h-9 items-center justify-center gap-1"><button type="button" wire:click="duplicateLine({{ $index }})" aria-label="Duplicate line" title="Duplicate line" class="ui-button inline-flex h-8 w-8 items-center justify-center rounded-md text-slate-500 hover:bg-slate-100 hover:text-slate-900"><svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="14" height="14" x="8" y="8" rx="2"/><path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"/></svg></button><button type="button" wire:click="removeLine({{ $index }})" aria-label="Remove line" title="Remove line" class="ui-button inline-flex h-8 w-8 items-center justify-center rounded-md text-slate-500 hover:border hover:border-red-200 hover:bg-red-50 hover:text-red-700"><svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/></svg></button></div>
                                    </td>
                                </tr>
                                @endforeach
                            @empty
                                <tr><td colspan="{{ 8 + count($payload['custom_columns']) }}" class="px-4 py-12 text-center text-slate-500">Search the catalog or add a custom line to start this quotation.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div x-data="{open:false}" @open-custom-column-modal.window="open=true" x-show="open" x-cloak class="fixed inset-0 z-50 grid place-items-center bg-slate-900/40 p-4" @keydown.escape.window="open=false">
                    <div class="w-full max-w-md rounded-lg border border-slate-200 bg-white p-5 shadow-xl" @click.outside="open=false" role="dialog" aria-modal="true" aria-labelledby="custom-column-title">
                        <div class="flex items-center justify-between"><h3 id="custom-column-title" class="text-base font-semibold">Add quotation column</h3><button type="button" @click="open=false" aria-label="Close" class="ui-button rounded px-2 py-1 text-xl text-slate-500 hover:bg-slate-100">×</button></div>
                        <label class="mt-4 block text-sm text-slate-700">Column label<input id="new-column-label" class="mt-1 block h-10 w-full rounded border-slate-300 text-sm" maxlength="100" required></label>
                        <label class="mt-3 block text-sm text-slate-700">Column type<select id="new-column-type" class="mt-1 block h-10 w-full rounded border-slate-300 text-sm"><option value="text">Text</option><option value="image">Image</option></select></label>
                        <div class="mt-5 flex justify-end gap-2"><button type="button" @click="open=false" class="ui-button h-9 rounded border border-slate-300 px-3 text-sm">Cancel</button><button type="button" @click="const input=document.getElementById('new-column-label'); if(input.value.trim()){ $wire.addCustomColumn(input.value, document.getElementById('new-column-type').value); input.value=''; open=false; }" class="ui-button h-9 rounded bg-brand px-3 text-sm font-semibold text-white">Add column</button></div>
                    </div>
                </div>
            </section>

            <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <div><h2 class="text-base font-semibold text-slate-900">Add catalog items</h2><p class="mt-1 text-xs text-slate-500">Only reviewed rates prefill. Historical rates are not treated as approved rates.</p></div>
                <div class="mt-3 grid gap-2 lg:grid-cols-[minmax(190px,1.5fr)_repeat(3,minmax(120px,1fr))_auto]">
                    <input wire:model.live.debounce.400ms="catalogSearch" aria-label="Search catalog" placeholder="Search code, title, or specification" class="h-9 min-w-0 rounded-md border-slate-300 text-sm">
                    <select wire:model.live="catalogCategoryFilter" aria-label="Filter catalog by category" class="h-9 min-w-0 rounded-md border-slate-300 text-sm"><option value="">All categories</option>@foreach($categories as $category)<option value="{{ $category->id }}">{{ $category->name }}</option>@endforeach</select>
                    <select wire:model.live="catalogUnitFilter" aria-label="Filter catalog by unit" class="h-9 min-w-0 rounded-md border-slate-300 text-sm"><option value="">All units</option>@foreach($billingUnits as $unit)<option value="{{ $unit->id }}">{{ $unit->label }}</option>@endforeach</select>
                    <select wire:model.live="catalogRateState" aria-label="Filter catalog by rate state" class="h-9 min-w-0 rounded-md border-slate-300 text-sm"><option value="">All rate states</option><option value="approved">Approved</option><option value="pending">Pending</option><option value="rejected">Rejected</option></select>
                    @if(filled($catalogSearch) || filled($catalogCategoryFilter) || filled($catalogUnitFilter) || filled($catalogRateState))<button type="button" wire:click="clearCatalogFilters" class="ui-button h-9 rounded-md border border-slate-300 px-3 text-sm font-medium text-slate-700 hover:bg-slate-50">Clear filters</button>@endif
                </div>
                <p class="mt-2 text-xs text-slate-500" aria-live="polite">{{ number_format($catalogItems->total()) }} matching {{ $catalogItems->total() === 1 ? 'item' : 'items' }}</p>
                <div class="mt-3 overflow-x-auto fit-workspace-scroll rounded border border-slate-200">
                    <table class="fit-workspace-table quotation-catalog-table w-full border-collapse text-sm">
                        <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-600"><tr><th class="px-3 py-2">Code</th><th class="quotation-catalog-specification px-3 py-2">Item / specification</th><th class="px-3 py-2">Category</th><th class="px-3 py-2">Unit</th><th class="px-3 py-2 text-right">Rate</th><th class="quotation-catalog-state px-3 py-2" data-min-width="108">State</th><th class="quotation-catalog-add sticky right-0 z-20 bg-slate-50 px-3 py-2 text-right" data-min-width="116">Add</th></tr></thead>
                        <tbody class="divide-y divide-slate-200">
                            @forelse ($catalogItems as $item)
                                <tr wire:key="catalog-item-{{ $item->id }}" class="align-top hover:bg-slate-50/70">
                                    <td class="whitespace-nowrap px-3 py-3 font-medium text-slate-900">{{ $item->item_code }}</td>
                                    <td class="quotation-catalog-specification px-3 py-3"><button type="button" wire:click="toggleCatalogItemDetails({{ $item->id }})" aria-expanded="{{ $expandedCatalogItemId === $item->id ? 'true' : 'false' }}" class="ui-button block w-full text-left"><div class="font-medium text-slate-900">{{ $item->title }}</div><div class="mt-1 text-xs text-slate-600 {{ $expandedCatalogItemId === $item->id ? 'whitespace-pre-line' : 'line-clamp-2' }}">{{ $item->description ?: '—' }}</div><span class="mt-1 block text-[11px] text-brand">{{ $expandedCatalogItemId === $item->id ? 'Show less' : 'Show full specification' }}</span></button></td>
                                    <td class="px-3 py-3">{{ $item->category?->name ?? 'Uncategorized' }}</td>
                                    <td class="whitespace-nowrap px-3 py-3">{{ $item->unit?->symbol ?? $item->unit?->code ?? '—' }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums">{{ $item->approvedSellingRate() !== null ? number_format((float) $item->approvedSellingRate(), 2) : '—' }}</td>
                                    <td class="px-3 py-3"><span class="inline-flex rounded-full px-2 py-1 text-xs {{ $item->approval_status === 'approved' ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-800' }}">{{ ucfirst($item->approval_status) }}</span></td>
                                    <td class="sticky right-0 z-10 bg-white px-3 py-3 text-right shadow-[-8px_0_10px_-10px_rgba(15,23,42,.5)]"><button type="button" x-data="{ busy: false, added: false, timer: null, async add() { if (this.busy) return; this.busy = true; this.added = false; clearTimeout(this.timer); try { await $wire.addCatalogItem({{ $item->id }}); if ($wire.saveState === 'Saved') { this.added = true; this.timer = setTimeout(() => this.added = false, 2000); } } finally { this.busy = false; } } }" x-on:click="add()" x-bind:aria-busy="busy" x-bind:aria-label="added ? @js($item->item_code.' added to quotation') : @js('Add '.$item->item_code.' to quotation')" aria-label="Add {{ $item->item_code }} to quotation" class="ui-button whitespace-nowrap rounded border px-3 py-1.5 font-medium" x-bind:class="added ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-slate-300 hover:bg-slate-50'"><span x-text="added ? '✓ Added' : 'Add'">Add</span></button></td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="px-4 py-8 text-center text-sm text-slate-500">No catalog items found.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                {{ $catalogItems->links() }}
            </section>
        </div>

        <aside class="min-w-0 self-start rounded-md border border-slate-200 bg-white p-4 min-[1600px]:sticky min-[1600px]:top-4">
            <h2 class="text-base font-semibold text-slate-900">Live summary</h2>
            <dl class="mt-4 space-y-3 text-sm"><div class="flex justify-between gap-2"><dt class="text-slate-600">Subtotal</dt><dd class="font-medium tabular-nums">{{ $totals['subtotal'] ?? '—' }}</dd></div><div class="flex justify-between gap-2"><dt class="text-slate-600">Tax amount</dt><dd class="font-medium tabular-nums">{{ $totals['tax_amount'] ?? '—' }}</dd></div><div class="flex justify-between gap-2 border-t border-slate-200 pt-3"><dt class="font-semibold text-slate-900">Grand total</dt><dd class="font-semibold tabular-nums text-slate-900">{{ $totals['grand_total'] ?? '—' }}</dd></div></dl>
            <label for="quotation-completion-mode" class="mt-5 block text-sm font-medium text-slate-700">Quotation state</label>
            <select id="quotation-completion-mode" wire:model.change="completionMode" class="mt-1 block h-10 w-full rounded border-slate-300 text-sm">
                <option value="pending">Pending</option>
                <option value="completed">Completed</option>
            </select>
            <p class="mt-3 text-xs text-slate-500">Pending saves a Draft for later editing. Completed submits the quotation to the reviewer.</p>
            <button type="button" wire:click="saveQuotation" wire:loading.attr="disabled" class="ui-button mt-4 h-10 w-full rounded bg-brand px-4 text-sm font-semibold text-white hover:bg-brand-dark disabled:opacity-60">{{ $completionMode === 'completed' ? 'Submit for Review' : 'Save Draft' }}</button>
        </aside>
    </div>

    @if ($showSubmitConfirmation)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 px-4 py-6" role="presentation">
            <section role="dialog" aria-modal="true" aria-labelledby="submit-confirmation-title" class="w-full max-w-md rounded-lg bg-white p-6 shadow-xl">
                <h2 id="submit-confirmation-title" class="text-lg font-semibold text-slate-900">Submit quotation for review?</h2>
                <p class="mt-2 text-sm text-slate-600">Would you really like to submit for review?</p>
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="cancelSubmitConfirmation" class="ui-button h-9 rounded border border-slate-300 px-4 text-sm font-medium hover:bg-slate-50">Cancel</button>
                    <x-ui-button wire:click="confirmSubmitQuotation" wire:loading.attr="disabled">Confirm</x-ui-button>
                </div>
            </section>
        </div>
    @endif
</div>
