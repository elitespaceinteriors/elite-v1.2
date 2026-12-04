<div class="min-w-0 space-y-5">
    <header class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-xs uppercase tracking-wide text-slate-500">Quotations / Working draft</p>
            <h1 class="mt-1 text-xl font-semibold text-slate-900">Prepare quotation</h1>
            <p class="mt-1 text-sm text-slate-600">Build a quote from catalog snapshots, review it, and commit an immutable revision.</p>
        </div>
        <div class="flex items-center gap-3">
            <p role="status" aria-live="polite" class="text-sm {{ $saveState === 'Saved' ? 'text-emerald-700' : 'text-amber-700' }}"><strong>{{ $saveState }}</strong> <span>{{ $saveMessage }}</span></p>
            <x-ui-button wire:click="saveQuotation" wire:loading.attr="disabled">Save quotation</x-ui-button>
        </div>
    </header>

    @if ($hasUnapprovedRates)
        <div class="rounded-md border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">
            This draft includes custom or unapproved rates. The active commercial policy may require rate approvals before issue. The warning will be retained in the committed quotation and approval history.
        </div>
    @endif
    @if ($errors->any())
        <div class="rounded-md border border-rose-300 bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert">
            <p class="font-semibold">Some changes are not saved or the quotation is incomplete.</p>
            <ul class="mt-1 list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="grid min-w-0 grid-cols-1 gap-5 xl:grid-cols-[minmax(0,1fr)_minmax(280px,360px)]">
        <div class="min-w-0 space-y-5">
            <section class="rounded-md border border-slate-200 bg-white p-4">
                <h2 class="mb-3 text-base font-semibold text-slate-900">Quotation details</h2>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <label class="text-sm text-slate-700">Client
                        <select wire:model.live="payload.client_id" class="mt-1 block h-9 w-full rounded border-slate-300 text-sm focus:border-blue-600 focus:ring-blue-600">
                            <option value="">Select a client</option>
                            @foreach ($clients as $client)<option value="{{ $client->id }}">{{ $client->company_name }}</option>@endforeach
                        </select>
                    </label>
                    @if ($canCreateClient)
                        <div class="flex items-end"><button type="button" wire:click="$toggle('showNewClient')" class="h-9 rounded border border-slate-300 px-3 text-sm hover:bg-slate-50">{{ $showNewClient ? 'Close client form' : 'Create client' }}</button></div>
                    @endif
                    <label class="text-sm text-slate-700">Project name<input wire:model.live.debounce.700ms="payload.project_name" class="mt-1 block h-9 w-full rounded border-slate-300 text-sm" maxlength="180"></label>
                    <label class="text-sm text-slate-700">Location<input wire:model.live.debounce.700ms="payload.location" class="mt-1 block h-9 w-full rounded border-slate-300 text-sm" maxlength="180"></label>
                    <label class="text-sm text-slate-700">Subject<input wire:model.live.debounce.700ms="payload.subject" class="mt-1 block h-9 w-full rounded border-slate-300 text-sm" maxlength="240"></label>
                    <label class="text-sm text-slate-700">Reference<input wire:model.live.debounce.700ms="payload.reference" class="mt-1 block h-9 w-full rounded border-slate-300 text-sm" maxlength="120"></label>
                    <label class="text-sm text-slate-700">Tax %<input type="number" min="0" max="100" step="0.0001" wire:model.live.debounce.700ms="payload.tax_percent" class="mt-1 block h-9 w-full rounded border-slate-300 text-sm"></label>
                    <label class="text-sm text-slate-700">Number series<select wire:model.change="payload.series_name" class="mt-1 block h-9 w-full rounded border-slate-300 text-sm">@foreach ($numberSeries as $numberingSeries)<option value="{{ $numberingSeries->series_name }}">{{ $numberingSeries->display_prefix }} · {{ $numberingSeries->series_name }}</option>@endforeach</select></label>
                    <label class="text-sm text-slate-700">Commercial template<select wire:model.change="selectedTemplateId" class="mt-1 block h-9 w-full rounded border-slate-300 text-sm"><option value="">No template</option>@foreach ($commercialTemplates as $template)<option value="{{ $template->id }}">{{ $template->name }}{{ $template->is_default ? ' (default)' : '' }}</option>@endforeach</select></label>
                    <label class="text-sm text-slate-700 sm:col-span-2 lg:col-span-3">Terms<textarea wire:model.live.debounce.700ms="payload.terms" rows="3" class="mt-1 block w-full rounded border-slate-300 text-sm"></textarea></label>
                    <label class="text-sm text-slate-700 sm:col-span-2 lg:col-span-3">Inclusions / exclusions<textarea wire:model.live.debounce.700ms="payload.inclusions" rows="2" class="mt-1 block w-full rounded border-slate-300 text-sm"></textarea></label>
                    <label class="text-sm text-slate-700 sm:col-span-2 lg:col-span-3">Exclusions<textarea wire:model.live.debounce.700ms="payload.exclusions" rows="2" class="mt-1 block w-full rounded border-slate-300 text-sm"></textarea></label>
                    <label class="text-sm text-slate-700 sm:col-span-2 lg:col-span-3">Internal notes<textarea wire:model.live.debounce.700ms="payload.internal_notes" rows="2" class="mt-1 block w-full rounded border-slate-300 text-sm"></textarea></label>
                </div>
                @if ($existingDuplicateClient)
                    <div class="mt-3 rounded border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900">This client name already exists: <strong>{{ $existingDuplicateClient->company_name }}</strong>. <button type="button" wire:click="selectExistingClient({{ $existingDuplicateClient->id }})" class="font-semibold underline">Use existing client</button></div>
                @endif
                @if ($showNewClient)
                    <div class="mt-4 rounded border border-slate-200 bg-slate-50 p-4">
                        <h3 class="text-sm font-semibold text-slate-900">Create a client without leaving this draft</h3>
                        <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            <label class="text-sm">Company name<input wire:model="newClient.company_name" required maxlength="180" class="mt-1 h-9 w-full rounded border-slate-300 text-sm"></label>
                            <label class="text-sm">GSTIN<input wire:model="newClient.gstin" maxlength="15" class="mt-1 h-9 w-full rounded border-slate-300 text-sm"></label>
                            <label class="text-sm">Contact person<input wire:model="newClient.contact_name" maxlength="140" class="mt-1 h-9 w-full rounded border-slate-300 text-sm"></label>
                            <label class="text-sm">Contact email<input type="email" wire:model="newClient.contact_email" maxlength="255" class="mt-1 h-9 w-full rounded border-slate-300 text-sm"></label>
                            <label class="text-sm">Contact phone<input wire:model="newClient.contact_phone" maxlength="40" class="mt-1 h-9 w-full rounded border-slate-300 text-sm"></label>
                            <label class="text-sm sm:col-span-2">Billing address<textarea wire:model="newClient.billing_address" rows="2" class="mt-1 block w-full rounded border-slate-300 text-sm"></textarea></label>
                            <label class="text-sm sm:col-span-2">Project/site address<textarea wire:model="newClient.site_address" rows="2" class="mt-1 block w-full rounded border-slate-300 text-sm"></textarea></label>
                        </div>
                        @error('newClient.company_name')<p class="mt-2 text-sm text-rose-700">{{ $message }}</p>@enderror
                        <button type="button" wire:click="createClientFromDraft" class="mt-3 h-9 rounded bg-blue-700 px-3 text-sm font-semibold text-white">Create and select client</button>
                        <p class="mt-2 text-xs text-slate-500">Your draft autosaves before this client record is created and selected.</p>
                    </div>
                @endif
            </section>

            <section class="rounded-md border border-slate-200 bg-white">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 p-4">
                    <div><h2 class="text-base font-semibold text-slate-900">Quotation lines</h2><p class="mt-1 text-xs text-slate-500">Rates and amounts are recalculated on the server when saved.</p></div>
                    <button type="button" wire:click="addCustomLine" class="h-9 rounded border border-slate-300 px-3 text-sm font-medium text-slate-800 hover:bg-slate-50">Add custom line</button>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-[980px] w-full border-collapse text-sm">
                        <thead class="sticky top-0 bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-600">
                            <tr><th class="px-3 py-2">Item</th><th class="px-3 py-2">Description</th><th class="px-3 py-2">Unit</th><th class="px-3 py-2">Qty</th><th class="px-3 py-2">Rate</th><th class="px-3 py-2">Amount</th>@foreach ($payload['custom_columns'] as $column)<th class="px-3 py-2">{{ $column['label'] }}</th>@endforeach<th class="px-3 py-2">Actions</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @forelse ($payload['lines'] as $index => $line)
                                <tr wire:key="quote-line-{{ $index }}" class="align-top">
                                    <td class="w-48 px-3 py-2"><div class="font-medium text-slate-900">{{ $line['item_code'] ?? 'Custom' }}</div><input aria-label="Item title" wire:model.live.debounce.700ms="payload.lines.{{ $index }}.title" class="mt-1 block w-full rounded border-slate-300 text-sm" maxlength="240"><div class="mt-1 text-xs {{ ($line['rate_approval_status'] ?? 'custom') === 'approved' ? 'text-emerald-700' : 'text-amber-700' }}">{{ ucfirst($line['rate_approval_status'] ?? 'custom') }} rate</div></td>
                                    <td class="w-60 px-3 py-2"><textarea aria-label="Line description" wire:model.live.debounce.700ms="payload.lines.{{ $index }}.description" rows="2" class="block w-full rounded border-slate-300 text-sm"></textarea></td>
                                    <td class="w-24 px-3 py-2"><input aria-label="Unit" wire:model.live.debounce.700ms="payload.lines.{{ $index }}.unit_name" class="block w-full rounded border-slate-300 text-sm"></td>
                                    <td class="w-28 px-3 py-2"><input aria-label="Quantity" type="number" min="0.0001" step="0.0001" wire:model.live.debounce.700ms="payload.lines.{{ $index }}.quantity" class="block w-full rounded border-slate-300 text-right text-sm"></td>
                                    <td class="w-32 px-3 py-2"><input aria-label="Selling rate" type="number" min="0" step="0.0001" wire:model.live.debounce.700ms="payload.lines.{{ $index }}.selling_rate" class="block w-full rounded border-slate-300 text-right text-sm"></td>
                                    <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums">{{ $lineAmounts[$index] ?? '—' }}</td>
                                    @foreach ($payload['custom_columns'] as $colIndex => $column)
                                        <td class="min-w-40 px-3 py-2">
                                            @if ($column['value_type'] === 'text')
                                                <input aria-label="{{ $column['label'] }}" wire:model.live.debounce.700ms="payload.lines.{{ $index }}.custom_values.{{ $colIndex }}" class="block w-full rounded border-slate-300 text-sm">
                                            @else
                                                <input aria-label="Upload {{ $column['label'] }} image" type="file" wire:model="customImage" accept="image/jpeg,image/png,image/webp" class="block w-full text-xs">
                                                <button type="button" wire:click="uploadCustomImage({{ $index }}, {{ $colIndex }})" class="mt-1 text-xs text-blue-700 underline">Attach image</button>
                                                @if (! empty($line['custom_images'][$colIndex]))<span class="block text-xs text-emerald-700">Private image attached</span>@endif
                                            @endif
                                        </td>
                                    @endforeach
                                    <td class="whitespace-nowrap px-3 py-2">
                                        <div class="flex gap-1"><button type="button" wire:click="moveLine({{ $index }}, -1)" aria-label="Move line up" class="rounded px-2 py-1 text-slate-700 hover:bg-slate-100">↑</button><button type="button" wire:click="moveLine({{ $index }}, 1)" aria-label="Move line down" class="rounded px-2 py-1 text-slate-700 hover:bg-slate-100">↓</button><button type="button" wire:click="duplicateLine({{ $index }})" aria-label="Duplicate line" class="rounded px-2 py-1 text-blue-700 hover:bg-blue-50">Copy</button><button type="button" wire:click="removeLine({{ $index }})" aria-label="Remove line" class="rounded px-2 py-1 text-rose-700 hover:bg-rose-50">Remove</button></div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="{{ 7 + count($payload['custom_columns']) }}" class="px-4 py-12 text-center text-slate-500">Search the catalog or add a custom line to start this quotation.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="flex flex-wrap items-end gap-2 border-t border-slate-200 p-4">
                    <label class="text-sm text-slate-700">New custom column label<input id="new-column-label" class="mt-1 block h-9 rounded border-slate-300 text-sm"></label>
                    <label class="text-sm text-slate-700">Type<select id="new-column-type" class="mt-1 block h-9 rounded border-slate-300 text-sm"><option value="text">Text</option><option value="image">Image</option></select></label>
                    <button type="button" x-data @click="$wire.addCustomColumn(document.getElementById('new-column-label').value, document.getElementById('new-column-type').value)" class="h-9 rounded border border-slate-300 px-3 text-sm hover:bg-slate-50">Add column</button>
                </div>
                @if (count($payload['custom_columns']))
                    <div class="space-y-2 border-t border-slate-200 p-4"><h3 class="text-sm font-semibold">Custom columns</h3>@foreach ($payload['custom_columns'] as $colIndex => $column)<div wire:key="custom-column-{{ $colIndex }}" class="flex flex-wrap items-center gap-2"><input aria-label="Custom column label" wire:model.live.debounce.700ms="payload.custom_columns.{{ $colIndex }}.label" class="h-9 w-56 rounded border-slate-300 text-sm"><span class="text-xs text-slate-500">{{ ucfirst($column['value_type']) }}</span><button type="button" wire:click="moveCustomColumn({{ $colIndex }}, -1)" aria-label="Move custom column left" class="rounded border border-slate-300 px-2 py-1 text-sm">←</button><button type="button" wire:click="moveCustomColumn({{ $colIndex }}, 1)" aria-label="Move custom column right" class="rounded border border-slate-300 px-2 py-1 text-sm">→</button><button type="button" wire:click="removeCustomColumn({{ $colIndex }})" class="rounded px-2 py-1 text-sm text-rose-700">Remove column</button></div>@endforeach</div>
                @endif
            </section>

            <section class="rounded-md border border-slate-200 bg-white p-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div><h2 class="text-base font-semibold text-slate-900">Add catalog items</h2><p class="mt-1 text-xs text-slate-500">Only reviewed rates prefill. Historical rates are not treated as approved rates.</p></div>
                    <input wire:model.live.debounce.400ms="catalogSearch" aria-label="Search catalog" placeholder="Search code or description" class="h-9 w-72 rounded border-slate-300 text-sm">
                </div>
                <div class="mt-3 divide-y divide-slate-200">
                    @forelse ($catalogItems as $item)
                        <div wire:key="catalog-item-{{ $item->id }}" class="flex flex-wrap items-center justify-between gap-3 py-2 text-sm">
                            <div><span class="font-medium text-slate-900">{{ $item->item_code }}</span> · {{ $item->title }}<span class="ml-2 text-xs {{ $item->approval_status === 'approved' ? 'text-emerald-700' : 'text-amber-700' }}">{{ ucfirst($item->approval_status) }}</span></div>
                            <button type="button" wire:click="addCatalogItem({{ $item->id }})" class="rounded border border-slate-300 px-3 py-1.5 hover:bg-slate-50">Add</button>
                        </div>
                    @empty
                        <p class="py-5 text-sm text-slate-500">No catalog items found.</p>
                    @endforelse
                </div>
                <div class="mt-3">{{ $catalogItems->links() }}</div>
            </section>
        </div>

        <aside class="min-w-0 self-start rounded-md border border-slate-200 bg-white p-4 xl:sticky xl:top-4">
            <h2 class="text-base font-semibold text-slate-900">Live summary</h2>
            <dl class="mt-4 space-y-3 text-sm"><div class="flex justify-between gap-2"><dt class="text-slate-600">Subtotal</dt><dd class="font-medium tabular-nums">{{ $totals['subtotal'] ?? '—' }}</dd></div><div class="flex justify-between gap-2"><dt class="text-slate-600">Tax amount</dt><dd class="font-medium tabular-nums">{{ $totals['tax_amount'] ?? '—' }}</dd></div><div class="flex justify-between gap-2 border-t border-slate-200 pt-3"><dt class="font-semibold text-slate-900">Grand total</dt><dd class="font-semibold tabular-nums text-slate-900">{{ $totals['grand_total'] ?? '—' }}</dd></div></dl>
            <p class="mt-4 text-xs text-slate-500">This preview is recalculated on the server. Committing the quotation stores a separate immutable revision.</p>
            <button type="button" wire:click="saveQuotation" wire:loading.attr="disabled" class="mt-5 h-10 w-full rounded bg-blue-700 px-4 text-sm font-semibold text-white hover:bg-blue-800 disabled:opacity-60">Save quotation</button>
        </aside>
    </div>
</div>
