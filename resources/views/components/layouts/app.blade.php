<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Elite MBOQ') · Elite Space Interiors</title>
    <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600&family=JetBrains+Mono:wght@400;500&family=Manrope:wght@600;700&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=block" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js']) @livewireStyles
</head>
<body class="app-body">
<div class="app-shell" x-data="{ compact: localStorage.getItem('elite.sidebar.compact') === 'true', mobileNav: false }">
    <aside class="sidebar" :class="{ 'sidebar-compact': compact, 'sidebar-mobile-open': mobileNav }" aria-label="Main navigation">
        <a class="brand" href="{{ route('dashboard') }}" aria-label="Elite MBOQ dashboard"><span class="brand-mark">E</span><span class="brand-name">ELITE <small>MBOQ WORKSPACE</small></span></a>
        <button class="sidebar-toggle" type="button" @click="compact = !compact; localStorage.setItem('elite.sidebar.compact', compact)" :aria-label="compact ? 'Expand navigation' : 'Collapse navigation'" :title="compact ? 'Expand navigation' : 'Collapse navigation'"><span class="material-symbols-outlined" aria-hidden="true" x-text="compact ? 'left_panel_open' : 'left_panel_close'">left_panel_close</span></button>
        <nav class="nav-list">
            @can('dashboard.view') <a class="nav-link {{ request()->routeIs('dashboard') ? 'is-active' : '' }}" href="{{ route('dashboard') }}"><span class="nav-icon material-symbols-outlined" aria-hidden="true">dashboard</span><span>Dashboard</span></a>@endcan
            @if(auth()->user()->can('mboq.items.view') || auth()->user()->can('mboq.rates.view'))
                <details class="nav-group" open><summary><span class="nav-icon material-symbols-outlined" aria-hidden="true">grid_view</span><span>MBOQ</span><span class="nav-chevron material-symbols-outlined" aria-hidden="true">expand_more</span></summary>
                    @can('mboq.items.view') <a class="nav-sub {{ request()->routeIs('mboq.items', 'mboq.details') ? 'is-active' : '' }}" href="{{ route('mboq.items') }}">Items</a>@endcan
                    @can('mboq.rates.view') <a class="nav-sub {{ request()->routeIs('mboq.rate-review') ? 'is-active' : '' }}" href="{{ route('mboq.rate-review') }}">Rate review</a>@endcan
                    @can('administration.system.manage') <a class="nav-sub {{ request()->routeIs('mboq.configuration') ? 'is-active' : '' }}" href="{{ route('mboq.configuration') }}">Categories & units</a>@endcan
                </details>
            @endif
            @if(auth()->user()->can('quotations.view_all') || auth()->user()->can('quotations.view_own') || auth()->user()->can('quotations.create') || auth()->user()->can('quotations.edit_own') || auth()->user()->can('quotations.edit_all') || auth()->user()->can('purchase_orders.view') || auth()->user()->can('resources.view'))
                <details class="nav-group" open><summary><span class="nav-icon material-symbols-outlined" aria-hidden="true">request_quote</span><span>Quotations</span><span class="nav-chevron material-symbols-outlined" aria-hidden="true">expand_more</span></summary>
                    @can('quotations.create') <a class="nav-sub {{ request()->routeIs('quotations.create') ? 'is-active' : '' }}" href="{{ route('quotations.create') }}">Prepare quotation</a>@endcan
                    @if(auth()->user()->can('quotations.view_all') || auth()->user()->can('quotations.view_own') || auth()->user()->can('quotations.edit_all') || auth()->user()->can('quotations.edit_own')) <a class="nav-sub" href="{{ route('quotations.drafts') }}">Working drafts</a>@endif
                    @if(auth()->user()->can('quotations.view_all') || auth()->user()->can('quotations.view_own')) <a class="nav-sub" href="{{ route('quotations.saved') }}">Saved quotations</a>@endif
                    @can('purchase_orders.view') <a class="nav-sub" href="{{ route('purchase-orders.index') }}">Purchase orders</a>@endcan
                    @can('resources.view') <a class="nav-sub {{ request()->routeIs('resources.library') ? 'is-active' : '' }}" href="{{ route('resources.library') }}">Resources</a>@endcan
                </details>
            @endif
            @can('clients.view') <a class="nav-link" href="{{ route('clients') }}"><span class="nav-icon material-symbols-outlined" aria-hidden="true">groups</span><span>Clients</span></a>@endcan
            @can('mboq.sources.review') <a class="nav-link" href="{{ route('sources') }}"><span class="nav-icon material-symbols-outlined" aria-hidden="true">source</span><span>Source management</span></a>@endcan
            @if(auth()->user()->can('administration.users-or-permissions.manage') || auth()->user()->can('administration.roles.manage') || auth()->user()->can('administration.system.manage') || auth()->user()->can('administration.smtp.manage') || auth()->user()->can('administration.redis.manage') || auth()->user()->can('administration.audit.view') || auth()->user()->can('mboq.items.view') || auth()->user()->can('clients.view'))
                <details class="nav-group" open><summary><span class="nav-icon material-symbols-outlined" aria-hidden="true">settings</span><span>Administration</span><span class="nav-chevron material-symbols-outlined" aria-hidden="true">expand_more</span></summary>
                    @if(auth()->user()->can('mboq.items.view') || auth()->user()->can('clients.view') || auth()->user()->can('administration.users-or-permissions.manage') || auth()->user()->can('administration.system.manage')) <a class="nav-sub {{ request()->routeIs('admin.data-management') ? 'is-active' : '' }}" href="{{ route('admin.data-management') }}">Data Management</a>@endif
                    @can('administration.users-or-permissions.manage') <a class="nav-sub {{ request()->routeIs('admin.users') ? 'is-active' : '' }}" href="{{ route('admin.users') }}">Users & permissions</a>@endcan
                    @can('administration.roles.manage') <a class="nav-sub {{ request()->routeIs('admin.roles') ? 'is-active' : '' }}" href="{{ route('admin.roles') }}">Roles</a>@endcan
                    @can('administration.system.manage') <a class="nav-sub {{ request()->routeIs('admin.commercial.templates') ? 'is-active' : '' }}" href="{{ route('admin.commercial.templates') }}">Commercial terms</a><a class="nav-sub {{ request()->routeIs('admin.commercial.quotation-series') ? 'is-active' : '' }}" href="{{ route('admin.commercial.quotation-series') }}">Quotation numbering</a>@endcan
                    @if(auth()->user()->can('administration.system.manage') || auth()->user()->can('administration.smtp.manage') || auth()->user()->can('administration.redis.manage')) <a class="nav-sub {{ request()->routeIs('admin.operations.settings') ? 'is-active' : '' }}" href="{{ route('admin.operations.settings') }}">Administration settings</a>@endif
                    @can('administration.system.manage') <a class="nav-sub {{ request()->routeIs('admin.health') ? 'is-active' : '' }}" href="{{ route('admin.health') }}">System health</a><a class="nav-sub {{ request()->routeIs('admin.backups') ? 'is-active' : '' }}" href="{{ route('admin.backups') }}">Backups</a><a class="nav-sub" href="{{ route('admin.queue') }}">Queue</a>@endcan
                    @can('administration.audit.view') <a class="nav-sub {{ request()->routeIs('admin.audit') ? 'is-active' : '' }}" href="{{ route('admin.audit') }}">Audit log</a>@endcan
                </details>
            @endif
            @if(config('app.ui_showcase_enabled') && auth()->user()->can('administration.system.manage')) <a class="nav-link" href="{{ route('dev.components') }}"><span class="nav-icon material-symbols-outlined" aria-hidden="true">palette</span><span>UI showcase</span></a>@endif
        </nav>
        <div class="sidebar-foot"><span class="private-dot"></span><span>PRIVATE WORKSPACE</span></div>
    </aside>
    <div class="app-main">
        <header class="topbar"><button class="mobile-menu" type="button" @click="mobileNav = !mobileNav" aria-label="Open navigation"><span class="material-symbols-outlined" aria-hidden="true">menu</span></button><div class="topbar-context">Elite Space Interiors <span>/</span> <strong>Workspace</strong></div>
            <div class="topbar-actions"><span class="user-name">{{ auth()->user()->name }}</span><span class="avatar" aria-hidden="true">{{ strtoupper(substr(auth()->user()->name, 0, 1)) }}</span><form method="POST" action="{{ route('logout') }}">@csrf<button class="button button-quiet button-sm" type="submit">Sign out</button></form></div>
        </header>
        <main class="workspace-main" id="main-content" data-table-user-id="{{ auth()->id() }}">{{ $slot }}</main>
    </div>
</div>
@livewireScripts
<x-app-version />
</body></html>
