@php($launcherHoverAsset = asset('images/app-launcher-hover.png').'?v='.filemtime(public_path('images/app-launcher-hover.png')))
@php($utilityIconChoices = ['dashboard', 'grid_view', 'apps', 'home', 'search', 'settings', 'build', 'construction', 'architecture', 'design_services', 'draw', 'edit', 'description', 'folder', 'folder_open', 'image', 'photo_camera', 'map', 'location_on', 'calendar_month', 'event', 'task_alt', 'checklist', 'engineering', 'calculate', 'request_quote', 'receipt_long', 'inventory_2', 'shopping_cart', 'business', 'groups', 'person', 'support_agent', 'phone_iphone', 'android', 'language', 'open_in_new', 'link', 'cloud', 'analytics', 'bar_chart', 'table_chart', 'download', 'upload_file', 'mail', 'chat', 'videocam', 'school', 'help', 'favorite', 'star', 'bolt'])
<div class="app-launcher" x-data="{ hovering: false, iconPickerOpen: false, iconSearch: '' }" @click.outside="$wire.set('open', false)" @keydown.escape.window="if (iconPickerOpen) { iconPickerOpen = false; iconSearch = ''; } else { $wire.closeManager(); }">
    <button type="button" class="app-launcher-trigger" wire:click="$toggle('open')" wire:loading.attr="disabled" aria-expanded="{{ $open ? 'true' : 'false' }}" aria-controls="internal-app-launcher" aria-label="Open utility tools" title="Utility tools" @mouseenter="hovering = true" @mouseleave="hovering = false">
        <span class="app-launcher-icon" aria-hidden="true">
            <img x-show="!hovering" src="https://img.icons8.com/?size=50&amp;id=7ug4Wa1wp9vf&amp;format=png" alt="" width="25" height="25">
            <img x-cloak x-show="hovering" src="{{ $launcherHoverAsset }}" alt="" width="25" height="25">
        </span>
    </button>
    <section id="internal-app-launcher" class="app-launcher-popover" x-show="$wire.open" x-transition x-cloak aria-label="Utility tools">
        <h2>Utility tools</h2>
        <div class="utility-launcher-group">
            <h3>Admin managed</h3>
            <div class="app-launcher-grid">
                @foreach($adminTools as $tool)
                    <a href="{{ $tool['url'] }}" target="_blank" rel="noopener noreferrer" title="Admin managed: {{ $tool['label'] }}"><span class="material-symbols-outlined" aria-hidden="true">{{ $tool['icon'] }}</span><span>{{ $tool['label'] }}</span></a>
                @endforeach
            </div>
        </div>
        <div class="utility-launcher-group">
            <h3>Your tools</h3>
            @if($visiblePersonalTools->isNotEmpty())
                <div class="app-launcher-grid">
                    @foreach($visiblePersonalTools as $tool)
                        <a href="{{ $tool['url'] }}" target="_blank" rel="noopener noreferrer" title="Your utility tool: {{ $tool['label'] }}"><span class="material-symbols-outlined" aria-hidden="true">{{ $tool['icon'] }}</span><span>{{ $tool['label'] }}</span></a>
                    @endforeach
                </div>
            @else
                <p class="utility-launcher-empty">Add personal links here. Only you can manage them.</p>
            @endif
        </div>
        <button type="button" class="ui-button button button-secondary button-sm utility-launcher-manage" wire:click="openPersonalManager">Add or manage my tools</button>
    </section>

    @if($showManager)
        <div class="utility-tools-modal-backdrop" role="presentation" wire:click.self="closeManager">
            <section class="panel panel-padded utility-tools-modal" role="dialog" aria-modal="true" aria-labelledby="personal-tools-heading">
                <header class="utility-tools-modal-heading"><div><h2 id="personal-tools-heading">Your utility tools</h2><p class="text-sm text-muted">These tools are private to your account. Admin-managed tools are read-only here.</p></div><button type="button" class="ui-button button button-secondary button-sm" wire:click="closeManager" aria-label="Close your utility tools">Close</button></header>
                <section class="utility-personal-list" aria-label="Your personal tools">
                    @forelse($personalTools as $tool)
                        <article class="utility-personal-row" wire:key="personal-tool-{{ $tool['id'] }}">
                            <span class="material-symbols-outlined utility-tool-row-icon" aria-hidden="true">{{ $tool['icon'] }}</span>
                            <div class="min-w-0"><strong>{{ $tool['label'] }}</strong><a href="{{ $tool['url'] }}" target="_blank" rel="noopener noreferrer">{{ $tool['url'] }}</a></div>
                            <span class="badge {{ $tool['is_enabled'] ? 'badge-success' : 'badge-warning' }}">{{ $tool['is_enabled'] ? 'Shown' : 'Hidden' }}</span>
                            <div class="row-actions"><button type="button" class="ui-button button button-secondary button-sm" wire:click="editPersonal('{{ $tool['id'] }}')">Edit</button><button type="button" class="ui-button button button-quiet button-sm" wire:click="removePersonal('{{ $tool['id'] }}')" wire:confirm="Remove your personal tool {{ $tool['label'] }}?">Remove</button></div>
                        </article>
                    @empty
                        <p class="empty-state">You have not added any personal tools yet.</p>
                    @endforelse
                </section>

                @if($showForm)
                    <form class="utility-personal-form" wire:submit="savePersonal">
                        <h3>{{ $editingId ? 'Edit your tool' : 'Add your tool' }}</h3>
                        <label class="field-label">Tool name <input class="form-input mt-1 w-full" wire:model="form.label" maxlength="100" placeholder="For example, Project portal" autocomplete="off">@error('form.label')<span class="field-error">{{ $message }}</span>@enderror</label>
                        <label class="field-label">Destination URL <input class="form-input mt-1 w-full" type="url" wire:model="form.url" maxlength="2048" placeholder="https://example.com" autocomplete="url">@error('form.url')<span class="field-error">{{ $message }}</span>@enderror</label>
                        <div class="utility-icon-field">
                            <div class="flex flex-wrap items-center justify-between gap-2"><span class="field-label">Icon</span><a href="https://fonts.google.com/icons" target="_blank" rel="noopener noreferrer" class="text-link text-sm">View all Material Symbols</a></div>
                            <button type="button" class="utility-icon-picker-trigger" @click="iconPickerOpen = true; iconSearch = ''" aria-haspopup="dialog" aria-label="Choose a Material Symbol icon"><span class="material-symbols-outlined" aria-hidden="true">{{ $form['icon'] ?: 'apps' }}</span><span>{{ $form['icon'] ?: 'Choose an icon' }}</span><span class="material-symbols-outlined utility-icon-picker-chevron" aria-hidden="true">expand_more</span></button>
                            @error('form.icon')<span class="field-error">{{ $message }}</span>@enderror
                        </div>
                        @if($editingId)
                            <label class="utility-tool-toggle"><input type="checkbox" wire:model="form.is_enabled"><span><strong>Show in my launcher</strong><small>Turn off to hide only your personal tool. Admin-managed tools are unaffected.</small></span></label>
                        @endif
                        <div class="flex justify-end gap-2 border-t border-slate-200 pt-4"><button type="button" class="ui-button button button-secondary" wire:click="cancelForm">Cancel</button><button type="submit" class="ui-button button button-primary" wire:loading.attr="disabled">{{ $editingId ? 'Save changes' : 'Add tool' }}</button></div>
                    </form>
                @else
                    <div class="utility-personal-actions"><button type="button" class="ui-button button button-primary" wire:click="beginAdd">Add personal tool</button></div>
                @endif
            </section>
        </div>
    @endif

    <div class="utility-icon-modal-backdrop" x-show="iconPickerOpen" x-transition.opacity x-cloak @click.self="iconPickerOpen = false" role="presentation">
        <section class="utility-icon-modal" role="dialog" aria-modal="true" aria-labelledby="utility-icon-modal-title">
            <header class="utility-icon-modal-header"><div><h2 id="utility-icon-modal-title">Choose an icon</h2><p>Select a Material Symbols icon for your tool.</p></div><button type="button" class="ui-button button button-secondary button-sm" @click="iconPickerOpen = false" aria-label="Close icon picker">Close</button></header>
            <label class="field-label utility-icon-search">Search icons<input class="form-input mt-1 w-full" type="search" x-model="iconSearch" placeholder="Search by icon name" autocomplete="off"></label>
            <div class="utility-icon-grid" role="listbox" aria-label="Available icons" data-icons="{{ implode('|', $utilityIconChoices) }}">
                @foreach($utilityIconChoices as $icon)
                    <button type="button" class="utility-icon-choice" role="option" aria-label="Select {{ str_replace('_', ' ', $icon) }} icon" @click="$wire.set('form.icon', '{{ $icon }}'); iconPickerOpen = false; iconSearch = ''" x-show="iconSearch.trim() === '' || '{{ $icon }}'.includes(iconSearch.trim().toLowerCase())" wire:key="utility-icon-{{ $icon }}"><span class="material-symbols-outlined" aria-hidden="true">{{ $icon }}</span><span>{{ str_replace('_', ' ', $icon) }}</span></button>
                @endforeach
            </div>
            <p class="utility-icon-empty" x-show="!$el.previousElementSibling.dataset.icons.split('|').some((icon) => icon.includes(iconSearch.trim().toLowerCase()))">No icons match that search.</p>
        </section>
    </div>
</div>
