<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table): void {
            $table->string('status', 32)->default('approved')->index();
            $table->string('customer_attachment_name')->nullable();
            $table->string('customer_attachment_mime', 120)->nullable();
            $table->unsignedBigInteger('customer_attachment_size')->nullable();
            $table->timestamp('uploaded_at')->nullable();
            $table->foreignId('submitted_by')->nullable()->after('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('decided_by')->nullable()->after('submitted_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
        });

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
            DB::table('permissions')->updateOrInsert(['key' => $key], ['module' => 'Purchase orders', 'label' => $label, 'description' => $description, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        DB::table('permissions')->whereIn('key', ['add_po_details', 'view_po_details', 'edit_po_details', 'submit_po_for_approval', 'approve_po', 'reject_po', 'return_po_for_correction', 'self_approve_po', 'manage_po_settings'])->delete();
        Schema::table('purchase_orders', function (Blueprint $table): void {
            $table->dropForeign(['submitted_by']);
            $table->dropForeign(['decided_by']);
            $table->dropIndex(['status']);
            $table->dropColumn(['status', 'customer_attachment_name', 'customer_attachment_mime', 'customer_attachment_size', 'uploaded_at', 'submitted_by', 'submitted_at', 'decided_by', 'decided_at', 'decision_note']);
        });
    }
};
