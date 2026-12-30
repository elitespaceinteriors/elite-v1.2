<?php

namespace Database\Seeders;

use App\Auth\PermissionCatalog;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class PermissionRoleSeeder extends Seeder
{
    public function run(): void
    {
        foreach (PermissionCatalog::all() as $key => $details) {
            Permission::query()->updateOrCreate(['key' => $key], $details);
        }

        foreach ([
            ['slug' => 'super-administrator', 'name' => 'Super Administrator', 'is_super_admin' => true],
            ['slug' => 'administrator', 'name' => 'Administrator', 'is_super_admin' => false],
            ['slug' => 'manager', 'name' => 'Manager', 'is_super_admin' => false],
            ['slug' => 'estimator', 'name' => 'Estimator', 'is_super_admin' => false],
            ['slug' => 'reviewer', 'name' => 'Reviewer', 'is_super_admin' => false],
            ['slug' => 'member', 'name' => 'Member', 'is_super_admin' => false],
            ['slug' => 'viewer', 'name' => 'Viewer', 'is_super_admin' => false],
        ] as $attributes) {
            $role = Role::query()->firstOrCreate(['slug' => $attributes['slug']], $attributes + ['description' => 'Initial configurable role.']);

            if ($role->is_super_admin) {
                $granularPoKeys = ['add_po_details', 'view_po_details', 'edit_po_details', 'submit_po_for_approval', 'approve_po', 'reject_po', 'return_po_for_correction', 'self_approve_po', 'manage_po_settings'];
                // Separation-of-duties and later-phase billing keys are assigned to real staff explicitly,
                // not auto-granted to the Super Administrator (mirrors the purchase-order granular keys).
                $granularInvoiceKeys = ['invoices.approve', 'invoices.self_approve', 'invoices.certify', 'invoices.invoice_issue', 'invoices.receipt_entry', 'invoices.manage_settings'];
                $role->permissions()->syncWithoutDetaching(Permission::query()->whereNotIn('key', [...$granularPoKeys, ...$granularInvoiceKeys])->pluck('id'));
            }
        }
    }
}
