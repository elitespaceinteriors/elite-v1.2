<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="<?php echo e(csrf_token()); ?>">
    <title><?php echo $__env->yieldContent('title', 'Elite MBOQ'); ?> · Elite Space Interiors</title>
    <?php echo app('Illuminate\Foundation\Vite')(['resources/css/app.css', 'resources/js/app.js']); ?> <?php echo \Livewire\Mechanisms\FrontendAssets\FrontendAssets::styles(); ?>

</head>
<body class="app-body">
<div class="app-shell" x-data="{ compact: localStorage.getItem('elite.sidebar.compact') === 'true', mobileNav: false }">
    <aside class="sidebar" :class="{ 'sidebar-compact': compact, 'sidebar-mobile-open': mobileNav }" aria-label="Main navigation">
        <a class="brand" href="<?php echo e(route('dashboard')); ?>" aria-label="Elite MBOQ dashboard"><span class="brand-mark">E</span><span class="brand-name">ELITE <small>MBOQ WORKSPACE</small></span></a>
        <button class="sidebar-toggle" type="button" @click="compact = !compact; localStorage.setItem('elite.sidebar.compact', compact)" aria-label="Toggle compact sidebar"><span aria-hidden="true">⇔</span></button>
        <nav class="nav-list">
            <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('dashboard.view')): ?> <a class="nav-link <?php echo e(request()->routeIs('dashboard') ? 'is-active' : ''); ?>" href="<?php echo e(route('dashboard')); ?>"><span class="nav-icon">⌂</span><span>Dashboard</span></a><?php endif; ?>
            <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if(auth()->user()->can('mboq.items.view') || auth()->user()->can('mboq.rates.view')): ?>
                <details class="nav-group" open><summary><span class="nav-icon">▦</span><span>MBOQ</span><span class="nav-chevron">⌄</span></summary>
                    <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('mboq.items.view')): ?> <a class="nav-sub <?php echo e(request()->routeIs('mboq.items', 'mboq.details') ? 'is-active' : ''); ?>" href="<?php echo e(route('mboq.items')); ?>">Items</a><?php endif; ?>
                    <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('mboq.rates.view')): ?> <a class="nav-sub <?php echo e(request()->routeIs('mboq.rate-review') ? 'is-active' : ''); ?>" href="<?php echo e(route('mboq.rate-review')); ?>">Rate review</a><?php endif; ?>
                    <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('administration.system.manage')): ?> <a class="nav-sub <?php echo e(request()->routeIs('mboq.configuration') ? 'is-active' : ''); ?>" href="<?php echo e(route('mboq.configuration')); ?>">Categories & units</a><?php endif; ?>
                </details>
            <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
            <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if(auth()->user()->can('quotations.view_all') || auth()->user()->can('quotations.view_own') || auth()->user()->can('quotations.create') || auth()->user()->can('quotations.edit_own') || auth()->user()->can('quotations.edit_all') || auth()->user()->can('purchase_orders.view') || auth()->user()->can('resources.view')): ?>
                <details class="nav-group" open><summary><span class="nav-icon">▤</span><span>Quotations</span><span class="nav-chevron">⌄</span></summary>
                    <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('quotations.create')): ?> <a class="nav-sub <?php echo e(request()->routeIs('quotations.create') ? 'is-active' : ''); ?>" href="<?php echo e(route('quotations.create')); ?>">Prepare quotation</a><?php endif; ?>
                    <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if(auth()->user()->can('quotations.view_all') || auth()->user()->can('quotations.view_own') || auth()->user()->can('quotations.edit_all') || auth()->user()->can('quotations.edit_own')): ?> <a class="nav-sub" href="<?php echo e(route('quotations.drafts')); ?>">Working drafts</a><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
                    <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if(auth()->user()->can('quotations.view_all') || auth()->user()->can('quotations.view_own')): ?> <a class="nav-sub" href="<?php echo e(route('quotations.saved')); ?>">Saved quotations</a><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
                    <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('purchase_orders.view')): ?> <a class="nav-sub" href="<?php echo e(route('purchase-orders.index')); ?>">Purchase orders</a><?php endif; ?>
                    <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('resources.view')): ?> <a class="nav-sub <?php echo e(request()->routeIs('resources.library') ? 'is-active' : ''); ?>" href="<?php echo e(route('resources.library')); ?>">Resources</a><?php endif; ?>
                </details>
            <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
            <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('clients.view')): ?> <a class="nav-link" href="<?php echo e(route('clients')); ?>"><span class="nav-icon">♧</span><span>Clients</span></a><?php endif; ?>
            <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('mboq.sources.review')): ?> <a class="nav-link" href="<?php echo e(route('sources')); ?>"><span class="nav-icon">⇧</span><span>Source management</span></a><?php endif; ?>
            <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if(auth()->user()->can('administration.users-or-permissions.manage') || auth()->user()->can('administration.roles.manage') || auth()->user()->can('administration.system.manage') || auth()->user()->can('administration.smtp.manage') || auth()->user()->can('administration.redis.manage') || auth()->user()->can('administration.audit.view') || auth()->user()->can('mboq.items.view') || auth()->user()->can('clients.view')): ?>
                <details class="nav-group" open><summary><span class="nav-icon">⚙</span><span>Administration</span><span class="nav-chevron">⌄</span></summary>
                    <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if(auth()->user()->can('mboq.items.view') || auth()->user()->can('clients.view') || auth()->user()->can('administration.users-or-permissions.manage') || auth()->user()->can('administration.system.manage')): ?> <a class="nav-sub <?php echo e(request()->routeIs('admin.data-management') ? 'is-active' : ''); ?>" href="<?php echo e(route('admin.data-management')); ?>">Data Management</a><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
                    <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('administration.users-or-permissions.manage')): ?> <a class="nav-sub <?php echo e(request()->routeIs('admin.users') ? 'is-active' : ''); ?>" href="<?php echo e(route('admin.users')); ?>">Users & permissions</a><?php endif; ?>
                    <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('administration.roles.manage')): ?> <a class="nav-sub <?php echo e(request()->routeIs('admin.roles') ? 'is-active' : ''); ?>" href="<?php echo e(route('admin.roles')); ?>">Roles</a><?php endif; ?>
                    <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('administration.system.manage')): ?> <a class="nav-sub <?php echo e(request()->routeIs('admin.commercial.templates') ? 'is-active' : ''); ?>" href="<?php echo e(route('admin.commercial.templates')); ?>">Commercial terms</a><a class="nav-sub <?php echo e(request()->routeIs('admin.commercial.quotation-series') ? 'is-active' : ''); ?>" href="<?php echo e(route('admin.commercial.quotation-series')); ?>">Quotation numbering</a><?php endif; ?>
                    <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if(auth()->user()->can('administration.system.manage') || auth()->user()->can('administration.smtp.manage') || auth()->user()->can('administration.redis.manage')): ?> <a class="nav-sub <?php echo e(request()->routeIs('admin.operations.settings') ? 'is-active' : ''); ?>" href="<?php echo e(route('admin.operations.settings')); ?>">Administration settings</a><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
                    <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('administration.system.manage')): ?> <a class="nav-sub <?php echo e(request()->routeIs('admin.health') ? 'is-active' : ''); ?>" href="<?php echo e(route('admin.health')); ?>">System health</a><a class="nav-sub <?php echo e(request()->routeIs('admin.backups') ? 'is-active' : ''); ?>" href="<?php echo e(route('admin.backups')); ?>">Backups</a><a class="nav-sub" href="<?php echo e(route('admin.queue')); ?>">Queue</a><?php endif; ?>
                    <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('administration.audit.view')): ?> <a class="nav-sub <?php echo e(request()->routeIs('admin.audit') ? 'is-active' : ''); ?>" href="<?php echo e(route('admin.audit')); ?>">Audit log</a><?php endif; ?>
                </details>
            <?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
            <?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if BLOCK]><![endif]--><?php endif; ?><?php if(config('app.ui_showcase_enabled') && auth()->user()->can('administration.system.manage')): ?> <a class="nav-link" href="<?php echo e(route('dev.components')); ?>"><span class="nav-icon">◉</span><span>UI showcase</span></a><?php endif; ?><?php if(\Livewire\Mechanisms\ExtendBlade\ExtendBlade::isRenderingLivewireComponent()): ?><!--[if ENDBLOCK]><![endif]--><?php endif; ?>
        </nav>
        <div class="sidebar-foot"><span class="private-dot"></span><span>PRIVATE WORKSPACE</span></div>
    </aside>
    <div class="app-main">
        <header class="topbar"><button class="mobile-menu" type="button" @click="mobileNav = !mobileNav" aria-label="Open navigation">☰</button><div class="topbar-context">Elite Space Interiors <span>/</span> <strong>Workspace</strong></div>
            <div class="topbar-actions"><span class="user-name"><?php echo e(auth()->user()->name); ?></span><span class="avatar" aria-hidden="true"><?php echo e(strtoupper(substr(auth()->user()->name, 0, 1))); ?></span><form method="POST" action="<?php echo e(route('logout')); ?>"><?php echo csrf_field(); ?><button class="button button-quiet button-sm" type="submit">Sign out</button></form></div>
        </header>
        <main class="workspace-main" id="main-content" data-table-user-id="<?php echo e(auth()->id()); ?>"><?php echo e($slot); ?></main>
    </div>
</div>
<?php echo \Livewire\Mechanisms\FrontendAssets\FrontendAssets::scripts(); ?>

<?php if (isset($component)) { $__componentOriginalab52dc09296c9e42aa0a296be446d261 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalab52dc09296c9e42aa0a296be446d261 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.app-version','data' => []] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('app-version'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes([]); ?>
<?php \Livewire\Features\SupportCompiledWireKeys\SupportCompiledWireKeys::processComponentKey($component); ?>

<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalab52dc09296c9e42aa0a296be446d261)): ?>
<?php $attributes = $__attributesOriginalab52dc09296c9e42aa0a296be446d261; ?>
<?php unset($__attributesOriginalab52dc09296c9e42aa0a296be446d261); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalab52dc09296c9e42aa0a296be446d261)): ?>
<?php $component = $__componentOriginalab52dc09296c9e42aa0a296be446d261; ?>
<?php unset($__componentOriginalab52dc09296c9e42aa0a296be446d261); ?>
<?php endif; ?>
</body></html>
<?php /**PATH E:\Codex Applications\elite-v1.2\.tmp-v124-browser\resources\views/components/layouts/app.blade.php ENDPATH**/ ?>