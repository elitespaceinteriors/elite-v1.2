<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}">
    @php($launcherHoverAsset = asset('images/app-launcher-hover.png').'?v='.filemtime(public_path('images/app-launcher-hover.png')))
    <title>@yield('title', 'Elite MBOQ') · Elite Space Interiors</title>
    <link rel="preload" as="image" href="{{ $launcherHoverAsset }}">
    <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600&family=JetBrains+Mono:wght@400;500&family=Manrope:wght@600;700&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=block" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js']) @livewireStyles
</head>
<body class="app-body">
<div class="app-shell" x-data="{ compact: localStorage.getItem('elite.sidebar.compact') === 'true', mobileNav: false, menuSearch: '', menuLinkMatches(el) { const query = this.menuSearch.trim().toLowerCase(); if (!query) return true; const groupLabel = el.closest('.nav-group')?.querySelector('summary')?.innerText.toLowerCase() || ''; return el.innerText.toLowerCase().includes(query) || groupLabel.includes(query); }, menuGroupMatches(el) { const query = this.menuSearch.trim().toLowerCase(); return !query || el.querySelector('summary')?.innerText.toLowerCase().includes(query) || [...el.querySelectorAll('a')].some(link => link.innerText.toLowerCase().includes(query)); }, hasMenuSearchResults(el) { return [...el.querySelectorAll('a.nav-link, a.nav-sub')].some(link => this.menuLinkMatches(link)); } }">
    <aside class="sidebar" :class="{ 'sidebar-compact': compact, 'sidebar-mobile-open': mobileNav }" aria-label="Main navigation">
        <a class="brand" href="{{ route('dashboard') }}" aria-label="Elite Space Interiors dashboard"><img src="{{ asset('images/elite-space-interiors-logo.jpeg') }}" alt="Elite Space Interiors" class="brand-logo"></a>
        <button class="ui-button sidebar-toggle" type="button" @click="compact = !compact; localStorage.setItem('elite.sidebar.compact', compact)" :aria-label="compact ? 'Expand navigation' : 'Collapse navigation'" :title="compact ? 'Expand navigation' : 'Collapse navigation'"><span class="material-symbols-outlined" aria-hidden="true" x-text="compact ? 'left_panel_open' : 'left_panel_close'">left_panel_close</span></button>
        <nav class="nav-list" x-ref="menuItems">
            @php($moduleFlags = app(\App\Services\ModuleConfigurationService::class)->catalog())
            <label class="nav-search-box" @click="if (compact) { compact = false; localStorage.setItem('elite.sidebar.compact', compact); $nextTick(() => $refs.menuSearch.focus()) }"><span class="material-symbols-outlined" aria-hidden="true">search</span><input id="sidebar-menu-search" x-ref="menuSearch" type="search" x-model="menuSearch" placeholder="Search menu items" aria-label="Search menu items" @keydown.escape.stop="menuSearch = ''; $refs.menuSearch.blur()"></label>
            @can('dashboard.view') <a x-show="menuLinkMatches($el)" class="nav-link {{ request()->routeIs('dashboard') ? 'is-active' : '' }}" href="{{ route('dashboard') }}"><span class="nav-icon material-symbols-outlined" aria-hidden="true">dashboard</span><span>Dashboard</span></a>@endcan
            @if(($moduleFlags['mboq_items']['is_enabled'] && auth()->user()->can('mboq.items.view')) || ($moduleFlags['quotations']['is_enabled'] && (auth()->user()->can('quotations.access-register') || auth()->user()->can('quotations.members.manage') || auth()->user()->can('quotations.create') || auth()->user()->can('quotations.edit_own') || auth()->user()->can('quotations.edit_all'))) || ($moduleFlags['purchase_orders']['is_enabled'] && auth()->user()->can('purchase_orders.view')) || ($moduleFlags['resources']['is_enabled'] && auth()->user()->can('resources.view')))
                <details class="nav-group" open x-show="menuGroupMatches($el)" :open="menuSearch.trim() !== '' || $el.open">
                    <summary><span class="nav-icon material-symbols-outlined" aria-hidden="true">request_quote</span><span>MBOQ and Quotations</span><span class="nav-chevron material-symbols-outlined" aria-hidden="true">expand_more</span></summary>
                    @if($moduleFlags['mboq_items']['is_enabled'] && auth()->user()->can('mboq.items.view')) <a x-show="menuLinkMatches($el)" class="nav-sub {{ request()->routeIs('mboq.items', 'mboq.details') ? 'is-active' : '' }}" href="{{ route('mboq.items') }}">Items</a>@endif
                    @if($moduleFlags['quotations']['is_enabled'] && auth()->user()->can('quotations.create')) <a x-show="menuLinkMatches($el)" class="nav-sub {{ request()->routeIs('quotations.create') ? 'is-active' : '' }}" href="{{ route('quotations.create') }}">Prepare Quotation</a>@endif
                    @if($moduleFlags['quotations']['is_enabled'] && auth()->user()->can('quotations.access-register')) <a x-show="menuLinkMatches($el)" class="nav-sub {{ request()->routeIs('quotations.saved') ? 'is-active' : '' }}" href="{{ route('quotations.saved') }}">All Quotations</a>@endif
                    @if($moduleFlags['purchase_orders']['is_enabled'] && auth()->user()->can('purchase_orders.view')) <a x-show="menuLinkMatches($el)" class="nav-sub" href="{{ route('purchase-orders.index') }}">Purchase Orders</a>@endif
                    @if($moduleFlags['resources']['is_enabled'] && auth()->user()->can('resources.view')) <a x-show="menuLinkMatches($el)" class="nav-sub {{ request()->routeIs('resources.library') ? 'is-active' : '' }}" href="{{ route('resources.library') }}">Resources</a>@endif
                </details>
            @endif
            @if($moduleFlags['clients']['is_enabled']) @can('clients.view') <a x-show="menuLinkMatches($el)" class="nav-link" href="{{ route('clients') }}"><span class="nav-icon material-symbols-outlined" aria-hidden="true">groups</span><span>Clients</span></a>@endcan @endif
            @if($moduleFlags['sources']['is_enabled']) @can('mboq.sources.review') <a x-show="menuLinkMatches($el)" class="nav-link" href="{{ route('sources') }}"><span class="nav-icon material-symbols-outlined" aria-hidden="true">source</span><span>Source management</span></a>@endcan @endif
                    @if(auth()->user()->can('administration.users-or-permissions.manage') || auth()->user()->can('administration.roles.manage') || auth()->user()->can('administration.system.manage') || auth()->user()->can('administration.smtp.manage') || auth()->user()->can('administration.redis.manage') || auth()->user()->can('administration.audit.view') || auth()->user()->can('data.import') || auth()->user()->can('data.export'))
                <details class="nav-group" open x-show="menuGroupMatches($el)" :open="menuSearch.trim() !== '' || $el.open">
                    <summary><span class="nav-icon material-symbols-outlined" aria-hidden="true">settings</span><span>Administration</span><span class="nav-chevron material-symbols-outlined" aria-hidden="true">expand_more</span></summary>
                    @if($moduleFlags['data_management']['is_enabled'] && auth()->user()->can('administration.data.manage')) <a x-show="menuLinkMatches($el)" class="nav-sub {{ request()->routeIs('admin.data-management') ? 'is-active' : '' }}" href="{{ route('admin.data-management') }}">Data Management</a>@endif
                    @if(auth()->user()->can('administration.system.manage') || auth()->user()->can('manage_po_settings')) <a x-show="menuLinkMatches($el)" class="nav-sub {{ request()->routeIs('admin.modules') ? 'is-active' : '' }}" href="{{ route('admin.modules') }}">Modules</a>@endif
                    @can('administration.users-or-permissions.manage') <a x-show="menuLinkMatches($el)" class="nav-sub {{ request()->routeIs('admin.users') ? 'is-active' : '' }}" href="{{ route('admin.users') }}">Users & permissions</a>@endcan
                    @can('administration.roles.manage') <a x-show="menuLinkMatches($el)" class="nav-sub {{ request()->routeIs('admin.roles') ? 'is-active' : '' }}" href="{{ route('admin.roles') }}">Roles</a>@endcan
                    @can('administration.system.manage') <a x-show="menuLinkMatches($el)" class="nav-sub {{ request()->routeIs('admin.utility-tools') ? 'is-active' : '' }}" href="{{ route('admin.utility-tools') }}">Utility tools management</a>@endcan
                    @can('administration.system.manage') <a x-show="menuLinkMatches($el)" class="nav-sub {{ request()->routeIs('admin.commercial.templates') ? 'is-active' : '' }}" href="{{ route('admin.commercial.templates') }}">Commercial terms</a><a x-show="menuLinkMatches($el)" class="nav-sub {{ request()->routeIs('admin.commercial.quotation-series') ? 'is-active' : '' }}" href="{{ route('admin.commercial.quotation-series') }}">Quotation numbering</a>@endcan
                    @if(auth()->user()->can('administration.system.manage') || auth()->user()->can('administration.smtp.manage') || auth()->user()->can('administration.redis.manage')) <a x-show="menuLinkMatches($el)" class="nav-sub {{ request()->routeIs('admin.operations.settings') ? 'is-active' : '' }}" href="{{ route('admin.operations.settings') }}">Administration settings</a>@endif
                    @if(auth()->user()->isSuperAdministrator()) <a x-show="menuLinkMatches($el)" class="nav-sub {{ request()->routeIs('admin.my-company') ? 'is-active' : '' }}" href="{{ route('admin.my-company') }}">My Company</a>@endif
                    @can('administration.system.manage') <a x-show="menuLinkMatches($el)" class="nav-sub {{ request()->routeIs('admin.health') ? 'is-active' : '' }}" href="{{ route('admin.health') }}">System health</a><a x-show="menuLinkMatches($el)" class="nav-sub {{ request()->routeIs('admin.backups') ? 'is-active' : '' }}" href="{{ route('admin.backups') }}">Backups</a><a x-show="menuLinkMatches($el)" class="nav-sub" href="{{ route('admin.queue') }}">Queue</a>@endcan
                    @can('administration.audit.view') <a x-show="menuLinkMatches($el)" class="nav-sub {{ request()->routeIs('admin.audit') ? 'is-active' : '' }}" href="{{ route('admin.audit') }}">Audit log</a>@endcan
                </details>
            @endif
            @if(config('app.ui_showcase_enabled') && auth()->user()->can('administration.system.manage')) <a x-show="menuLinkMatches($el)" class="nav-link" href="{{ route('dev.components') }}"><span class="nav-icon material-symbols-outlined" aria-hidden="true">palette</span><span>UI showcase</span></a>@endif
            <p class="nav-search-empty" x-show="menuSearch.trim() !== '' && !hasMenuSearchResults($refs.menuItems)" x-cloak role="status">No menu items match that search.</p>
        </nav>
    </aside>
    <div class="app-main">
        <header class="topbar"><button class="ui-button mobile-menu" type="button" @click="mobileNav = !mobileNav" aria-label="Open navigation"><span class="material-symbols-outlined" aria-hidden="true">menu</span></button><div class="topbar-context">Elite Space Interiors <span>/</span> <strong>Workspace</strong></div>
            <div class="topbar-actions">
                <div class="app-launcher" x-data="{ open: false, hovering: false }" @click.outside="open = false" @keydown.escape.window="open = false">
                    <button type="button" class="app-launcher-trigger" @click="open = !open" @mouseenter="hovering = true" @mouseleave="hovering = false" @focus="hovering = true" @blur="hovering = false" :aria-expanded="open.toString()" aria-controls="internal-app-launcher" aria-label="Open utility tools" title="Utility tools">
                        <span class="app-launcher-icon" aria-hidden="true">
                            <img x-show="!hovering" src="https://img.icons8.com/?size=50&amp;id=7ug4Wa1wp9vf&amp;format=png" alt="" width="25" height="25">
                            <img x-show="hovering" src="{{ $launcherHoverAsset }}" alt="" width="25" height="25" decoding="async">
                        </span>
                    </button>
                    <section id="internal-app-launcher" class="app-launcher-popover" x-show="open" x-transition x-cloak aria-label="Utility tools">
                        <h2>Utility tools</h2>
                        <div class="app-launcher-grid">
                            @foreach(app(\App\Services\UtilityToolCatalog::class)->enabledForLauncher() as $tool)
                                <a href="{{ $tool['url'] }}" target="_blank" rel="noopener noreferrer"><span class="material-symbols-outlined" aria-hidden="true">{{ $tool['icon'] }}</span><span>{{ $tool['label'] }}</span></a>
                            @endforeach
                        </div>
                    </section>
                </div>
                <div class="account-menu" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false"><button type="button" class="account-menu-trigger" @click="open = !open" :aria-expanded="open.toString()" aria-label="Open account menu"><span class="user-name">{{ auth()->user()->name }}</span>@if(auth()->user()->profile_photo_path)<img class="avatar" src="{{ route('profile.photo') }}" alt="">@else<span class="avatar" aria-hidden="true">{{ strtoupper(substr(auth()->user()->name, 0, 1)) }}</span>@endif<span class="material-symbols-outlined account-chevron" aria-hidden="true">expand_more</span></button><div class="account-menu-popover" x-show="open" x-transition x-cloak><a href="{{ route('profile.show') }}">My profile</a>@if(auth()->user()->isSuperAdministrator())<a href="{{ route('admin.my-company') }}">My Company</a>@endif<form method="POST" action="{{ route('logout') }}">@csrf<button type="submit">Sign out</button></form></div></div>
            </div>
        </header>
        <main class="workspace-main" id="main-content" data-table-user-id="{{ auth()->id() }}">{{ $slot }}</main>
    </div>
</div>
@livewireScripts
<x-app-version />
</body></html>
