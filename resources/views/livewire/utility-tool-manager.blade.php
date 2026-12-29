<div class="space-y-5">
    <header class="page-header">
        <div><div class="eyebrow">Administration</div><h1 class="page-title">Utility tools</h1><p class="page-description">Manage the links shown in the workspace utility launcher.</p></div>
        <x-ui-button wire:click="resetForm">Add utility tool</x-ui-button>
    </header>

    <div class="utility-tools-layout">
        <section class="panel panel-padded space-y-3" aria-labelledby="utility-tools-list-heading">
            <div class="flex items-center justify-between gap-3"><h2 id="utility-tools-list-heading" class="section-title">Existing tools</h2><span class="badge">{{ $tools->count() }}</span></div>
            @forelse($tools as $tool)
                <article class="utility-tool-row" wire:key="utility-tool-{{ $tool['id'] }}">
                    <span class="material-symbols-outlined utility-tool-row-icon" aria-hidden="true">{{ $tool['icon'] }}</span>
                    <div class="min-w-0"><strong>{{ $tool['label'] }}</strong><a href="{{ $tool['url'] }}" target="_blank" rel="noopener noreferrer">{{ $tool['url'] }}</a></div>
                    <span class="badge {{ $tool['is_enabled'] ? 'badge-success' : 'badge-warning' }}">{{ $tool['is_enabled'] ? 'Enabled' : 'Hidden' }}</span>
                    <div class="row-actions"><button type="button" class="ui-button button button-secondary button-sm" wire:click="edit('{{ $tool['id'] }}')">Edit</button><button type="button" class="ui-button button button-quiet button-sm" wire:click="delete('{{ $tool['id'] }}')" wire:confirm="Remove {{ $tool['label'] }} from the utility launcher?">Remove</button></div>
                </article>
            @empty
                <p class="empty-state">No utility tools are configured. Add a tool to show it in the launcher.</p>
            @endforelse
        </section>

        <section class="panel panel-padded space-y-4" aria-labelledby="utility-tool-form-heading">
            <header><h2 id="utility-tool-form-heading" class="section-title">{{ $editingId ? 'Update utility tool' : 'Add utility tool' }}</h2><p class="text-sm text-muted">Only secure HTTPS destinations can be saved.</p></header>
            <form class="space-y-4" wire:submit="save">
                <label class="field-label">Tool name <input class="form-input mt-1 w-full" wire:model="form.label" maxlength="100" placeholder="For example, SiteSnap IOS" autocomplete="off">@error('form.label')<span class="field-error">{{ $message }}</span>@enderror</label>
                <label class="field-label">Destination URL <input class="form-input mt-1 w-full" type="url" wire:model="form.url" maxlength="2048" placeholder="https://example.com" autocomplete="url">@error('form.url')<span class="field-error">{{ $message }}</span>@enderror</label>
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="field-label">Material Symbols icon <input class="form-input mt-1 w-full" wire:model="form.icon" maxlength="60" placeholder="grid_view" autocomplete="off">@error('form.icon')<span class="field-error">{{ $message }}</span>@enderror</label>
                    <label class="field-label">Display order <input class="form-input mt-1 w-full" type="number" min="0" max="9999" wire:model="form.sort_order">@error('form.sort_order')<span class="field-error">{{ $message }}</span>@enderror</label>
                </div>
                <label class="utility-tool-toggle"><input type="checkbox" wire:model="form.is_enabled"><span><strong>Show in launcher</strong><small>Turn off to keep the tool saved but hidden from users.</small></span></label>
                <div class="flex flex-wrap justify-end gap-2 border-t border-slate-200 pt-4"><button type="button" class="ui-button button button-secondary" wire:click="resetForm">Clear form</button><button type="submit" class="ui-button button button-primary" wire:loading.attr="disabled">{{ $editingId ? 'Save changes' : 'Add tool' }}</button></div>
            </form>
        </section>
    </div>
</div>
