<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        $now = now();
        $permissions = [
            'invoices.view' => ['View RA bills', 'View running-account bills and the billing workspace.'],
            'invoices.create' => ['Create RA bills', 'Create running-account bill drafts against an approved purchase order.'],
            'invoices.edit' => ['Edit own RA bills', 'Edit own or assigned running-account bill drafts.'],
            'invoices.edit_all' => ['Edit all RA bills', 'Edit all permitted running-account bill drafts.'],
            'invoices.submit' => ['Submit RA bills', 'Submit a running-account bill for review.'],
            'invoices.review' => ['Review RA bills', 'Review submitted running-account bills.'],
            'invoices.approve' => ['Approve RA bills', 'Approve reviewed running-account bills.'],
            'invoices.self_approve' => ['Self approve RA bills', 'Allow approval of a running-account bill created or submitted by the same user.'],
            'invoices.certify' => ['Certify RA bills', 'Record certified quantities and deductions on a running-account bill.'],
            'invoices.invoice_issue' => ['Issue tax invoices', 'Issue tax invoices against certified billing.'],
            'invoices.receipt_entry' => ['Record receipts', 'Record customer receipts and allocations.'],
            'invoices.download' => ['Download RA documents', 'Download permitted running-account bill and invoice documents.'],
            'invoices.manage_settings' => ['Manage invoice settings', 'Configure invoice and RA-billing module settings.'],
        ];

        foreach ($permissions as $key => [$label, $description]) {
            DB::table('permissions')->updateOrInsert(
                ['key' => $key],
                [
                    'module' => 'Invoices',
                    'label' => $label,
                    'description' => $description,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            );
        }

        // Grant the Super Administrator the base (non separation-of-duties) keys, mirroring how the
        // purchase-order module leaves granular approval keys for explicit assignment to real staff.
        $superAdminRoleId = DB::table('roles')->where('is_super_admin', true)->value('id');
        if ($superAdminRoleId !== null) {
            $baseKeys = ['invoices.view', 'invoices.create', 'invoices.edit', 'invoices.edit_all', 'invoices.submit', 'invoices.review', 'invoices.download'];
            $permissionIds = DB::table('permissions')->whereIn('key', $baseKeys)->pluck('id');
            foreach ($permissionIds as $permissionId) {
                DB::table('permission_role')->updateOrInsert(
                    ['role_id' => $superAdminRoleId, 'permission_id' => $permissionId],
                    ['created_at' => $now, 'updated_at' => $now],
                );
            }
        }
    }

    public function down(): void
    {
        // Keep permission definitions on rollback because roles may already reference them.
    }
};
