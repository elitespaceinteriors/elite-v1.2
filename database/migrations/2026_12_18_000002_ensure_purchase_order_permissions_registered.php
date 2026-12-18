<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        $permissions = [
            'add_po_details' => ['Add PO details', 'Record customer PO information and upload its document.'],
            'view_po_details' => ['View PO details', 'View customer PO details and its private document.'],
            'edit_po_details' => ['Edit PO details', 'Edit PO details before approval.'],
            'submit_po_for_approval' => ['Submit PO for approval', 'Submit a recorded PO for approval.'],
            'approve_po' => ['Approve PO', 'Approve a submitted PO.'],
            'reject_po' => ['Reject PO', 'Reject a submitted PO.'],
            'return_po_for_correction' => ['Return PO for correction', 'Return a submitted PO for correction.'],
            'self_approve_po' => ['Self approve PO', 'Allow approval of a PO created or submitted by the same user.'],
            'manage_po_settings' => ['Manage PO settings', 'Configure purchase-order module settings.'],
        ];

        foreach ($permissions as $key => [$label, $description]) {
            DB::table('permissions')->updateOrInsert(
                ['key' => $key],
                [
                    'module' => 'Purchase orders',
                    'label' => $label,
                    'description' => $description,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            );
        }
    }

    public function down(): void
    {
        // Keep permission definitions on rollback because roles may already reference them.
    }
};
