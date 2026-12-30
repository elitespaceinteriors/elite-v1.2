<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Printed invoice particulars for one purchase order. Billing-owned: PO and client records stay untouched.
        Schema::create('ra_billing_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purchase_order_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('project', 240)->nullable();
            $table->string('bill_to', 240)->nullable();
            $table->string('client_gstin', 15)->nullable();
            $table->string('client_address', 1000)->nullable();
            $table->string('client_contact', 240)->nullable();
            $table->string('vendor_code', 80)->nullable();
            $table->string('supplier_address', 1000)->nullable();
            $table->string('supplier_gstin', 15)->nullable();
            $table->string('supplier_contact', 240)->nullable();
            $table->string('bank_name', 160)->nullable();
            $table->string('bank_account', 40)->nullable();
            $table->string('bank_ifsc', 20)->nullable();
            $table->timestamps();
        });

        // Billable lines of a PO: frozen from its commercial snapshot, plus NT / extra items (approved quantity 0).
        Schema::create('ra_billing_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('quotation_line_id')->nullable()->constrained('quotation_lines')->nullOnDelete();
            $table->foreignId('mboq_item_id')->nullable()->constrained('mboq_items')->nullOnDelete();
            $table->unsignedInteger('display_order');
            $table->string('item_no', 20);
            $table->boolean('is_extra')->default(false);
            $table->string('section', 160)->nullable();
            $table->string('item_code', 80)->nullable();
            $table->string('title', 240);
            $table->text('description')->nullable();
            $table->string('uom', 40);
            $table->string('mode', 12); // area, length, volume, count
            $table->decimal('approved_quantity', 18, 4)->default(0);
            $table->decimal('rate', 18, 4)->default(0);
            $table->string('reference', 240)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['purchase_order_id', 'display_order'], 'ra_billing_items_po_order_unique');
        });

        // Site measurement lines. Dimensions are stored in millimetres and entered in metres.
        Schema::create('ra_measurements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ra_bill_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ra_billing_item_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->string('location', 240)->default('');
            $table->decimal('count', 14, 4)->default(0); // negative = opening / deduction
            $table->decimal('length_mm', 16, 4)->default(0);
            $table->decimal('width_mm', 16, 4)->default(0);
            $table->decimal('height_mm', 16, 4)->default(0);
            $table->string('basis', 8)->default('auto'); // auto, width, height
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['ra_bill_id', 'ra_billing_item_id', 'position'], 'ra_measurements_bill_item_idx');
        });

        // Additional approved quantity, claimable from the chosen RA bill onwards.
        Schema::create('ra_billing_amendments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ra_billing_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ra_bill_id')->constrained()->cascadeOnDelete();
            $table->decimal('quantity', 18, 4);
            $table->string('reference', 160);
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::table('ra_bills', function (Blueprint $table): void {
            $table->string('invoice_number', 64)->nullable()->unique();
            $table->date('invoice_date')->nullable();
            $table->boolean('is_final')->default(false);
        });

        Schema::table('ra_bill_items', function (Blueprint $table): void {
            $table->foreignId('ra_billing_item_id')->nullable()->constrained('ra_billing_items')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ra_bill_items', fn (Blueprint $table) => $table->dropConstrainedForeignId('ra_billing_item_id'));
        Schema::table('ra_bills', function (Blueprint $table): void {
            $table->dropUnique(['invoice_number']);
            $table->dropColumn(['invoice_number', 'invoice_date', 'is_final']);
        });
        Schema::dropIfExists('ra_billing_amendments');
        Schema::dropIfExists('ra_measurements');
        Schema::dropIfExists('ra_billing_items');
        Schema::dropIfExists('ra_billing_profiles');
    }
};
