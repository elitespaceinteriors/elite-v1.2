<div x-data @input.debounce.2000ms="if ($event.target.type !== 'file') $wire.autosave()" @change.debounce.700ms="$wire.autosave()" class="min-w-0 space-y-5">
    <header class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-xs uppercase tracking-wide text-slate-500">Quotations / Working draft</p>
            <h1 class="mt-1 text-xl font-semibold text-slate-900">Prepare quotation</h1>
            <p class="mt-1 text-sm text-slate-600">Draft number: <strong class="font-semibold text-slate-800">{{ $draftNumber ?? 'Assigning…' }}</strong> · Changes save automatically after a short pause.</p>
        </div>
        <div class="flex items-center gap-3">
            <p role="status" aria-live="polite" class="text-sm {{ $saveState === 'Saved' ? 'text-emerald-700' : 'text-amber-700' }}"><strong>{{ $saveState }}</strong> <span>{{ $saveMessage }}</span></p>
            <div class="flex gap-2">@if(auth()->user()->hasPermission('quotations.create'))<button type="button" wire:click="createNewDraft" wire:loading.attr="disabled" class="ui-button h-9 rounded border border-slate-300 px-3 text-sm font-medium hover:bg-slate-50">Create new</button>@endif<x-ui-button wire:click="saveQuotation" wire:loading.attr="disabled">Save quotation</x-ui-button></div>
        </div>
    </header>

    @if ($hasUnapprovedRates)
        <div class="rounded-md border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">
            This draft includes custom or unapproved rates. The active commercial policy may require rate approvals before issue. The warning will be retained in the committed quotation and approval history.
        </div>
    @endif
    <div class="grid min-w-0 grid-cols-1 gap-5 xl:grid-cols-[minmax(0,1fr)_minmax(280px,360px)]">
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

            <section class="rounded-md border border-slate-200 bg-white">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 p-4">
                    <div><h2 class="text-base font-semibold text-slate-900">Quotation lines</h2><p class="mt-1 text-xs text-slate-500">Rates and amounts are recalculated on the server when saved.</p></div>
                    <div class="flex flex-wrap gap-2">@if(auth()->user()->hasPermission('quotations.override_rate') && auth()->user()->hasPermission('mboq.items.create'))<button type="button" wire:click="addCustomLine" class="ui-button h-9 rounded border border-slate-300 px-3 text-sm font-medium text-slate-800 hover:bg-slate-50">Add Line</button>@endif<button type="button" @click="$dispatch('open-custom-column-modal')" class="ui-button h-9 rounded border border-slate-300 px-3 text-sm font-medium text-slate-800 hover:bg-slate-50">Add column</button></div>
                </div>
                <div class="overflow-x-auto fit-workspace-scroll">
                    <table x-data="{ dragging: null, draggingColumn: null, editingColumn: null }" class="fit-workspace-table w-full border-collapse text-sm">
                        <thead class="sticky top-0 bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-600">
                            <tr><th class="w-10 px-2 py-2" aria-label="Reorder"></th><th class="px-3 py-2">Item</th><th class="px-3 py-2">Description</th><th class="px-3 py-2">Unit</th><th class="px-3 py-2">Qty</th><th class="px-3 py-2">Rate</th><th class="px-3 py-2">Amount</th>@foreach ($payload['custom_columns'] as $columnIndex => $column)<th draggable="true" x-on:dragstart.stop="draggingColumn={{ $columnIndex }}" x-on:dragend="draggingColumn=null" x-on:dragover.prevent x-on:drop.stop.prevent="if(draggingColumn !== null){$wire.reorderCustomColumn(draggingColumn, {{ $columnIndex }}); draggingColumn=null;}" class="cursor-grab px-3 py-2"><span x-show="editingColumn !== {{ $columnIndex }}" @dblclick.stop="editingColumn={{ $columnIndex }}" title="Double-click to rename">{{ $column['label'] }}</span><input x-cloak x-show="editingColumn === {{ $columnIndex }}" value="{{ $column['label'] }}" @keydown.enter.prevent="$wire.renameCustomColumn({{ $columnIndex }}, $event.target.value); editingColumn=null" @keydown.escape="editingColumn=null" @blur="$wire.renameCustomColumn({{ $columnIndex }}, $event.target.value); editingColumn=null" aria-label="Custom column title" class="w-28 rounded border-slate-300 text-xs uppercase"><button type="button" wire:click="removeCustomColumn({{ $columnIndex }})" aria-label="Remove {{ $column['label'] }} column" title="Remove column" class="ui-button material-symbols-outlined ml-1 rounded p-0.5 text-rose-700">close</button></th>@endforeach<th class="px-3 py-2">Actions</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @php($groupedLines = collect($payload['lines'])->map(fn ($line, $index) => ['line' => $line, 'index' => $index])->groupBy(fn ($entry) => $entry['line']['category_name'] ?: 'Uncategorized'))
                            @forelse ($groupedLines as $categoryName => $categoryLines)
                                <tr class="bg-slate-50"><td colspan="{{ 8 + count($payload['custom_columns']) }}" class="px-3 py-2 font-semibold text-slate-800">{{ $categoryName }}@if($categoryLines->first()['line']['category_description'] ?? null)<span class="ml-2 font-normal text-slate-500">{{ $categoryLines->first()['line']['category_description'] }}</span>@endif</td></tr>
                                @foreach($categoryLines as $entry)
                                @php($line = $entry['line']) @php($index = $entry['index'])
                                <tr wire:key="quote-line-{{ $index }}" class="align-top" x-on:dragover.prevent x-on:drop.prevent="if(dragging !== null){ $wire.reorderLines(dragging, {{ $index }}); dragging = null; }">
                                    <td class="w-10 px-2 py-2 text-center"><button type="button" draggable="true" x-on:dragstart.stop="dragging={{ $index }}" x-on:dragend="dragging=null" aria-label="Drag to reorder line" title="Drag to reorder" class="ui-button cursor-grab select-none rounded px-1 text-xl leading-none text-slate-400 hover:text-slate-700">⠿</button></td>
                                    <td class="w-48 px-3 py-2"><div class="font-medium text-slate-900">{{ $line['item_code'] ?? 'Custom' }}</div><input aria-label="Item title" wire:model="payload.lines.{{ $index }}.title" class="mt-1 block w-full rounded border-slate-300 text-sm" maxlength="240"><div class="mt-1 text-xs {{ ($line['rate_approval_status'] ?? 'custom') === 'approved' ? 'text-emerald-700' : 'text-amber-700' }}">{{ ucfirst($line['rate_approval_status'] ?? 'custom') }} rate</div></td>
                                    <td class="w-60 px-3 py-2"><textarea aria-label="Line description" wire:model="payload.lines.{{ $index }}.description" rows="2" class="block w-full rounded border-slate-300 text-sm"></textarea>@if(empty($line['mboq_item_id']))<label class="mt-2 block text-xs text-slate-600">Category<select aria-label="Line category" wire:model="payload.lines.{{ $index }}.category_id" class="mt-1 block h-9 w-full rounded border-slate-300 text-sm"><option value="">Choose category</option>@foreach($categories as $category)<option value="{{ $category->id }}">{{ $category->name }}</option>@endforeach</select></label>@endif</td>
                                    <td class="w-24 px-3 py-2"><select aria-label="Unit" wire:model="payload.lines.{{ $index }}.unit_id" class="block w-full rounded border-slate-300 text-sm"><option value="">—</option>@foreach($billingUnits as $unit)<option value="{{ $unit->id }}">{{ $unit->label }}</option>@endforeach</select></td>
                                    <td class="w-28 px-3 py-2"><input aria-label="Quantity" type="number" min="0.01" step="0.01" wire:model="payload.lines.{{ $index }}.quantity" class="block w-full rounded border-slate-300 text-right text-sm"></td>
                                    <td class="w-32 px-3 py-2"><input aria-label="Selling rate" type="number" min="0" step="0.01" wire:model="payload.lines.{{ $index }}.selling_rate" class="block w-full rounded border-slate-300 text-right text-sm"></td>
                                    <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums">{{ $lineAmounts[$index] ?? '—' }}</td>
                                    @foreach ($payload['custom_columns'] as $colIndex => $column)
                                        <td class="min-w-40 px-3 py-2">
                                            @if ($column['value_type'] === 'text')
                                                <input aria-label="{{ $column['label'] }}" wire:model="payload.lines.{{ $index }}.custom_values.{{ $colIndex }}" class="block w-full rounded border-slate-300 text-sm">
                                            @else
                                                <input aria-label="Upload {{ $column['label'] }} image" type="file" wire:model="customImage" accept="image/jpeg,image/png,image/webp" x-on:livewire-upload-finish="$wire.uploadCustomImage({{ $index }}, {{ $colIndex }})" class="block w-full text-xs">
                                                <span wire:loading wire:target="customImage" class="text-xs text-slate-500">Uploading…</span>
                                                @if (! empty($line['custom_images'][$colIndex]))<div x-data="{ preview: false }" class="relative mt-2 inline-block"><button type="button" @click="preview=true" aria-label="Preview {{ $column['label'] }} image" class="ui-button"><img src="{{ route('quotations.drafts.images.show', [$draftId, $index, $colIndex]) }}" alt="{{ $column['label'] }} image preview" class="h-14 w-14 rounded border border-slate-200 object-cover"></button><button type="button" wire:click="removeCustomImage({{ $index }}, {{ $colIndex }})" aria-label="Remove image" title="Remove image" class="ui-button absolute -right-2 -top-2 grid h-5 w-5 place-items-center rounded-full bg-rose-700 text-xs font-bold text-white">×</button><div x-show="preview" x-cloak @click="preview=false" @keydown.escape.window="preview=false" class="fixed inset-0 z-[60] grid place-items-center bg-slate-950/80 p-6"><img @click.stop src="{{ route('quotations.drafts.images.show', [$draftId, $index, $colIndex]) }}" alt="{{ $column['label'] }} full preview" class="max-h-[90vh] max-w-[90vw] rounded-lg bg-white object-contain shadow-2xl"><button type="button" @click="preview=false" aria-label="Close image preview" class="ui-button absolute right-6 top-6 rounded-full bg-white px-3 py-2 text-xl">×</button></div></div>@endif
                                            @endif
                                        </td>
                                    @endforeach
                                    <td class="whitespace-nowrap px-3 py-2">
                                        <div class="flex gap-1"><button type="button" wire:click="duplicateLine({{ $index }})" aria-label="Duplicate line" title="Duplicate line" class="ui-button material-symbols-outlined rounded p-1 text-brand hover:bg-[#f8eeee]">content_copy</button><button type="button" wire:click="removeLine({{ $index }})" aria-label="Remove line" title="Remove line" class="ui-button material-symbols-outlined rounded p-1 text-rose-700 hover:bg-rose-50">delete</button></div>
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

            <section class="rounded-md border border-slate-200 bg-white p-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div><h2 class="text-base font-semibold text-slate-900">Add catalog items</h2><p class="mt-1 text-xs text-slate-500">Only reviewed rates prefill. Historical rates are not treated as approved rates.</p></div>
                    <input wire:model.live.debounce.400ms="catalogSearch" aria-label="Search catalog" placeholder="Search code or description" class="h-9 w-72 rounded border-slate-300 text-sm">
                </div>
                <div class="mt-3 overflow-x-auto fit-workspace-scroll rounded border border-slate-200">
                    <table class="fit-workspace-table w-full border-collapse text-sm">
                        <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-600"><tr><th class="px-3 py-2">Code</th><th class="px-3 py-2">Item / specification</th><th class="px-3 py-2">Category</th><th class="px-3 py-2">Unit</th><th class="px-3 py-2 text-right">Rate</th><th class="px-3 py-2">State</th><th class="sticky right-0 z-20 bg-slate-50 px-3 py-2 text-right">Add</th></tr></thead>
                        <tbody class="divide-y divide-slate-200">
                            @forelse ($catalogItems as $item)
                                <tr wire:key="catalog-item-{{ $item->id }}" class="align-top hover:bg-slate-50/70">
                                    <td class="whitespace-nowrap px-3 py-3 font-medium text-slate-900">{{ $item->item_code }}</td>
                                    <td class="min-w-64 px-3 py-3"><button type="button" wire:click="toggleCatalogItemDetails({{ $item->id }})" aria-expanded="{{ $expandedCatalogItemId === $item->id ? 'true' : 'false' }}" class="ui-button block w-full text-left"><div class="font-medium text-slate-900">{{ $item->title }}</div><div class="mt-1 text-xs text-slate-600 {{ $expandedCatalogItemId === $item->id ? 'whitespace-pre-line' : 'line-clamp-2' }}">{{ $item->description ?: '—' }}</div><span class="mt-1 block text-[11px] text-brand">{{ $expandedCatalogItemId === $item->id ? 'Show less' : 'Show full specification' }}</span></button></td>
                                    <td class="px-3 py-3">{{ $item->category?->name ?? 'Uncategorized' }}</td>
                                    <td class="whitespace-nowrap px-3 py-3">{{ $item->unit?->symbol ?? $item->unit?->code ?? '—' }}</td>
                                    <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums">{{ $item->approvedSellingRate() !== null ? number_format((float) $item->approvedSellingRate(), 2) : '—' }}</td>
                                    <td class="px-3 py-3"><span class="inline-flex rounded-full px-2 py-1 text-xs {{ $item->approval_status === 'approved' ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-800' }}">{{ ucfirst($item->approval_status) }}</span></td>
                                    <td class="sticky right-0 z-10 bg-white px-3 py-3 text-right shadow-[-8px_0_10px_-10px_rgba(15,23,42,.5)]"><button type="button" wire:click="addCatalogItem({{ $item->id }})" aria-label="Add {{ $item->item_code }} to quotation" class="ui-button rounded border border-slate-300 px-3 py-1.5 font-medium hover:bg-slate-50">Add</button></td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="px-4 py-8 text-center text-sm text-slate-500">No catalog items found.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if($catalogItems->lastPage() > 1)@php($catalogVisiblePages = range(max(1, $catalogItems->currentPage() - 3), min($catalogItems->lastPage(), $catalogItems->currentPage() + 3)))<nav x-data="{ jumpOpen: false, page: '' }" aria-label="Catalog pagination" class="mt-3 flex flex-wrap items-center justify-center gap-1 text-sm"><button type="button" wire:click="goToCatalogPage({{ max(1, $catalogItems->currentPage() - 1) }})" @disabled($catalogItems->currentPage() === 1) class="ui-button rounded border px-2 py-1 disabled:opacity-40">Previous</button>@if($catalogVisiblePages[0] > 1)<button type="button" wire:click="goToCatalogPage(1)" class="ui-button rounded border px-2 py-1">1</button><button type="button" @click="jumpOpen = !jumpOpen" class="ui-button rounded border px-2 py-1" aria-label="Jump to page">…</button>@endif@foreach($catalogVisiblePages as $pageNumber)<button type="button" wire:click="goToCatalogPage({{ $pageNumber }})" aria-current="{{ $pageNumber === $catalogItems->currentPage() ? 'page' : 'false' }}" class="ui-button rounded border px-2 py-1 {{ $pageNumber === $catalogItems->currentPage() ? 'border-brand bg-[#f8eeee] font-semibold text-brand' : '' }}">{{ $pageNumber }}</button>@endforeach@if(end($catalogVisiblePages) < $catalogItems->lastPage())<button type="button" @click="jumpOpen = !jumpOpen" class="ui-button rounded border px-2 py-1" aria-label="Jump to page">…</button><button type="button" wire:click="goToCatalogPage({{ $catalogItems->lastPage() }})" class="ui-button rounded border px-2 py-1">{{ $catalogItems->lastPage() }}</button>@endif<button type="button" wire:click="goToCatalogPage({{ min($catalogItems->lastPage(), $catalogItems->currentPage() + 1) }})" @disabled($catalogItems->currentPage() === $catalogItems->lastPage()) class="ui-button rounded border px-2 py-1 disabled:opacity-40">Next</button><div x-show="jumpOpen" x-cloak class="flex items-center gap-1"><label class="sr-only" for="catalog-page-jump">Page number</label><input id="catalog-page-jump" type="number" min="1" max="{{ $catalogItems->lastPage() }}" x-model="page" @keydown.enter.prevent="$wire.goToCatalogPage(Number(page)); jumpOpen=false" class="h-8 w-20 rounded border-slate-300 text-sm" placeholder="Page"><button type="button" @click="$wire.goToCatalogPage(Number(page)); jumpOpen=false" class="ui-button rounded border px-2 py-1">Go</button></div></nav>@endif
            </section>
        </div>

        <aside class="min-w-0 self-start rounded-md border border-slate-200 bg-white p-4 xl:sticky xl:top-4">
            <h2 class="text-base font-semibold text-slate-900">Live summary</h2>
            <dl class="mt-4 space-y-3 text-sm"><div class="flex justify-between gap-2"><dt class="text-slate-600">Subtotal</dt><dd class="font-medium tabular-nums">{{ $totals['subtotal'] ?? '—' }}</dd></div><div class="flex justify-between gap-2"><dt class="text-slate-600">Tax amount</dt><dd class="font-medium tabular-nums">{{ $totals['tax_amount'] ?? '—' }}</dd></div><div class="flex justify-between gap-2 border-t border-slate-200 pt-3"><dt class="font-semibold text-slate-900">Grand total</dt><dd class="font-semibold tabular-nums text-slate-900">{{ $totals['grand_total'] ?? '—' }}</dd></div></dl>
            <p class="mt-4 text-xs text-slate-500">This preview is recalculated on the server. Committing the quotation stores a separate immutable revision.</p>
            <button type="button" wire:click="saveQuotation" wire:loading.attr="disabled" class="ui-button mt-5 h-10 w-full rounded bg-brand px-4 text-sm font-semibold text-white hover:bg-brand-dark disabled:opacity-60">Save quotation</button>
        </aside>
    </div>
</div>
