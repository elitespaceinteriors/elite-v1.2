<?php

namespace App\Livewire;

use Illuminate\View\View;
use Livewire\Component;

final class DataManagement extends Component
{
    /** @var list<array{key: string, name: string, description: string, sample: string, export: string, import: string, can_import: bool}> */
    private const MODULES = [
        'mboq_items' => [
            'name' => 'MBOQ items',
            'description' => 'Transfer catalog item details. Imported items enter rate review; rates and approval state are not imported.',
            'sample' => 'mboq.items.csv-sample', 'export' => 'mboq.items.csv-export', 'import' => 'mboq.items.csv-import',
            'view_permission' => 'mboq.items.view', 'import_permission' => 'mboq.items.create',
        ],
        'catalog_categories' => [
            'name' => 'Catalog categories',
            'description' => 'Transfer category names, slugs, active state, and sort order. Existing duplicates are skipped.',
            'sample' => 'catalog.categories.csv-sample', 'export' => 'catalog.categories.csv-export', 'import' => 'catalog.categories.csv-import',
            'view_permission' => 'administration.system.manage', 'import_permission' => 'administration.system.manage',
        ],
        'catalog_units' => [
            'name' => 'Billing units',
            'description' => 'Transfer billing unit codes, labels, and active state. Existing codes are skipped.',
            'sample' => 'catalog.units.csv-sample', 'export' => 'catalog.units.csv-export', 'import' => 'catalog.units.csv-import',
            'view_permission' => 'administration.system.manage', 'import_permission' => 'administration.system.manage',
        ],
        'clients' => [
            'name' => 'Clients',
            'description' => 'Transfer client and contact details. Existing clients matching a GSTIN are skipped.',
            'sample' => 'clients.csv-sample', 'export' => 'clients.csv-export', 'import' => 'clients.csv-import',
            'view_permission' => 'clients.view', 'import_permission' => 'clients.manage',
        ],
        'users' => [
            'name' => 'Users',
            'description' => 'Transfer names and email addresses. Imported accounts remain pending and receive no roles or permissions.',
            'sample' => 'admin.users.csv-sample', 'export' => 'admin.users.csv-export', 'import' => 'admin.users.csv-import',
            'view_permission' => 'administration.users-or-permissions.manage', 'import_permission' => 'administration.users.manage',
        ],
    ];

    public function render(): View
    {
        $user = auth()->user();
        $modules = [];

        foreach (self::MODULES as $key => $module) {
            if (! $user->hasPermission($module['view_permission'])) {
                continue;
            }

            $modules[] = [
                ...$module,
                'key' => $key,
                'can_import' => $user->hasPermission($module['import_permission']),
            ];
        }

        abort_if($modules === [], 403);

        return view('livewire.admin.data-management', ['modules' => $modules])
            ->layout('components.layouts.app', ['title' => 'Data management']);
    }
}
