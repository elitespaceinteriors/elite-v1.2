<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table): void {
            $table->decimal('po_value', 18, 2)->nullable();
            $table->decimal('gst_percentage', 5, 2)->nullable();
            $table->boolean('gst_included')->nullable();
            $table->decimal('po_subtotal', 18, 2)->nullable();
            $table->decimal('po_gst_amount', 18, 2)->nullable();
            $table->decimal('po_total_value', 18, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table): void {
            $table->dropColumn(['po_value', 'gst_percentage', 'gst_included', 'po_subtotal', 'po_gst_amount', 'po_total_value']);
        });
    }
};
