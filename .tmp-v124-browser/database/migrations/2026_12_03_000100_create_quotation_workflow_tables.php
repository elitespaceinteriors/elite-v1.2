<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotation_number_series', function (Blueprint $table): void {
            $table->id();
            $table->string('series_name', 64)->unique();
            $table->string('display_prefix', 32)->unique();
            $table->unsignedInteger('start_sequence')->default(1);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamp('first_allocated_at')->nullable();
            $table->timestamps();
        });
        DB::table('quotation_number_series')->insert([
            'series_name' => 'standard', 'display_prefix' => 'QT', 'start_sequence' => 1,
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        Schema::create('commercial_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120)->unique();
            $table->text('terms')->nullable();
            $table->text('inclusions')->nullable();
            $table->text('exclusions')->nullable();
            $table->boolean('is_default')->default(false)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('quotation_sequences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('quotation_number_series_id')->constrained('quotation_number_series')->restrictOnDelete();
            $table->string('financial_year', 5);
            $table->unsignedInteger('next_value');
            $table->timestamps();
            $table->unique(['quotation_number_series_id', 'financial_year'], 'quotation_sequence_series_year_unique');
        });

        Schema::create('quotation_families', function (Blueprint $table): void {
            $table->id();
            $table->string('quotation_number', 64)->nullable()->unique();
            $table->string('legacy_identifier', 180)->nullable()->index();
            $table->foreignId('quotation_number_series_id')->nullable()->constrained('quotation_number_series')->nullOnDelete();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['client_id', 'created_at']);
        });

        Schema::create('quotation_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('quotation_family_id')->constrained('quotation_families')->cascadeOnDelete();
            $table->unsignedInteger('revision_number');
            $table->string('legacy_identifier', 180)->nullable()->index();
            $table->foreignId('source_revision_id')->nullable()->constrained('quotation_revisions')->nullOnDelete();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('commercial_template_id')->nullable()->constrained('commercial_templates')->nullOnDelete();
            $table->json('client_snapshot')->nullable();
            $table->json('commercial_template_snapshot')->nullable();
            $table->string('project_name', 180)->nullable();
            $table->string('location', 180)->nullable();
            $table->string('subject', 240)->nullable();
            $table->string('reference', 120)->nullable();
            $table->date('quotation_date')->nullable();
            $table->decimal('tax_percent', 7, 4)->default(0);
            $table->string('commercial_status', 24)->default('Prepared')->index();
            $table->string('review_status', 24)->default('draft')->index();
            $table->text('terms')->nullable();
            $table->text('inclusions')->nullable();
            $table->text('exclusions')->nullable();
            $table->text('internal_notes')->nullable();
            $table->foreignId('prepared_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('reviewer_comment')->nullable();
            $table->string('revision_reason', 500)->nullable();
            $table->decimal('subtotal', 18, 2)->default(0);
            $table->decimal('tax_amount', 18, 2)->default(0);
            $table->decimal('grand_total', 18, 2)->default(0);
            $table->boolean('has_unapproved_rates')->default(false);
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestamp('committed_at')->nullable();
            $table->timestamps();
            $table->unique(['quotation_family_id', 'revision_number']);
            $table->index(['review_status', 'commercial_status', 'updated_at'], 'quotation_rev_status_commercial_updated_idx');
        });

        Schema::create('quotation_drafts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('source_revision_id')->nullable()->constrained('quotation_revisions')->nullOnDelete();
            $table->foreignId('committed_revision_id')->nullable()->unique()->constrained('quotation_revisions')->nullOnDelete();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->json('payload');
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestamp('last_saved_at')->nullable();
            $table->timestamps();
            $table->index(['created_by', 'updated_at']);
        });

        Schema::create('quotation_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('quotation_revision_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('display_order');
            $table->foreignId('mboq_item_id')->nullable()->constrained('mboq_items')->nullOnDelete();
            $table->string('item_code', 80)->nullable();
            $table->string('title', 240);
            $table->text('description')->nullable();
            $table->string('category_name', 120)->nullable();
            $table->string('unit_name', 40)->nullable();
            $table->string('rate_approval_status', 24)->default('custom');
            $table->decimal('quantity', 18, 4);
            $table->decimal('selling_rate', 18, 4);
            $table->decimal('amount', 18, 2);
            $table->timestamps();
            $table->index(['quotation_revision_id', 'display_order']);
        });

        Schema::create('quotation_custom_columns', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('quotation_revision_id')->constrained()->cascadeOnDelete();
            $table->string('label', 100);
            $table->string('value_type', 16)->default('text');
            $table->unsignedInteger('display_order');
            $table->timestamps();
        });

        Schema::create('quotation_custom_values', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('quotation_line_id')->constrained()->cascadeOnDelete();
            $table->foreignId('quotation_custom_column_id')->constrained()->cascadeOnDelete();
            $table->text('text_value')->nullable();
            $table->string('private_image_path')->nullable();
            $table->timestamps();
            $table->unique(['quotation_line_id', 'quotation_custom_column_id'], 'quotation_custom_value_unique');
        });

        Schema::create('quotation_status_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('quotation_revision_id')->constrained()->cascadeOnDelete();
            $table->string('status_type', 24);
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->foreignId('changed_by')->constrained('users')->restrictOnDelete();
            $table->text('remark')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['quotation_revision_id', 'created_at'], 'quotation_status_revision_created_idx');
        });

        Schema::create('purchase_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('quotation_revision_id')->constrained()->restrictOnDelete();
            $table->string('po_number', 100);
            $table->string('legacy_identifier', 180)->nullable()->index();
            $table->string('normalized_po_number', 100);
            $table->date('received_date');
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->string('customer_attachment_path')->nullable();
            $table->json('commercial_snapshot');
            $table->timestamps();
            $table->unique(['client_id', 'normalized_po_number'], 'purchase_orders_client_number_unique');
            $table->index(['received_date', 'created_at']);
        });

        Schema::create('purchase_order_amendments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('amendment_number');
            $table->foreignId('amended_by')->constrained('users')->restrictOnDelete();
            $table->string('reason', 500);
            $table->json('before_snapshot');
            $table->json('after_snapshot');
            $table->timestamps();
            $table->unique(['purchase_order_id', 'amendment_number'], 'po_amendment_number_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_order_amendments');
        Schema::dropIfExists('purchase_orders');
        Schema::dropIfExists('quotation_status_histories');
        Schema::dropIfExists('quotation_custom_values');
        Schema::dropIfExists('quotation_custom_columns');
        Schema::dropIfExists('quotation_lines');
        Schema::dropIfExists('quotation_drafts');
        Schema::dropIfExists('quotation_revisions');
        Schema::dropIfExists('quotation_families');
        Schema::dropIfExists('quotation_sequences');
        Schema::dropIfExists('commercial_templates');
        Schema::dropIfExists('quotation_number_series');
    }
};
