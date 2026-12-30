<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Per financial-year running number source for the RA document number (RA-<FY>-NNNN).
        Schema::create('ra_bill_number_sequences', function (Blueprint $table): void {
            $table->id();
            $table->string('financial_year', 5)->unique();
            $table->unsignedInteger('next_value')->default(1);
            $table->timestamps();
        });

        // RA (running-account) bill header. Bills are raised only against an approved purchase order;
        // project_name/location are snapshotted from the PO's quotation revision (no Project entity).
        Schema::create('ra_bills', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('quotation_revision_id')->constrained()->restrictOnDelete();
            $table->string('ra_number', 64);
            $table->string('normalized_ra_number', 64);
            $table->unsignedInteger('sequence'); // Running RA number within the purchase order (RA 1, 2, 3 ...).
            $table->string('status', 24)->default('draft'); // draft, submitted (full lifecycle added in later phases).
            $table->string('project_name', 240)->nullable();
            $table->string('location', 240)->nullable();
            $table->decimal('subtotal', 18, 2)->nullable();
            $table->decimal('tax_amount', 18, 2)->nullable();
            $table->decimal('total', 18, 2)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestamps();
            $table->unique(['client_id', 'normalized_ra_number'], 'ra_bills_client_number_unique');
            $table->unique(['purchase_order_id', 'sequence'], 'ra_bills_po_sequence_unique');
            $table->index(['status', 'created_at']);
        });

        // RA bill line. Binds to the live quotation line (read-only) and stores an immutable snapshot
        // of the approved billable line copied from the PO's commercial_snapshot at creation time.
        Schema::create('ra_bill_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ra_bill_id')->constrained()->cascadeOnDelete();
            $table->foreignId('quotation_line_id')->nullable()->constrained('quotation_lines')->nullOnDelete();
            $table->foreignId('mboq_item_id')->nullable()->constrained('mboq_items')->nullOnDelete();
            $table->unsignedInteger('display_order');
            $table->json('source_snapshot'); // {item_code, description, unit, approved_qty, rate, amount, source_revision}
            $table->decimal('this_bill_quantity', 18, 4)->nullable();
            $table->decimal('this_bill_amount', 18, 2)->nullable();
            $table->timestamps();
            $table->index(['ra_bill_id', 'display_order']);
        });

        Schema::create('ra_bill_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ra_bill_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('original_name')->nullable();
            $table->string('mime', 120)->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['ra_bill_id', 'created_at']);
        });

        Schema::create('ra_bill_status_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ra_bill_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->foreignId('changed_by')->constrained('users')->restrictOnDelete();
            $table->text('remark')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['ra_bill_id', 'created_at'], 'ra_bill_status_bill_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_bill_status_histories');
        Schema::dropIfExists('ra_bill_attachments');
        Schema::dropIfExists('ra_bill_items');
        Schema::dropIfExists('ra_bills');
        Schema::dropIfExists('ra_bill_number_sequences');
    }
};
