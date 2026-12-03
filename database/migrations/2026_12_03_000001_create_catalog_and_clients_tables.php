<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mboq_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120)->unique();
            $table->string('slug', 140)->unique();
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('billing_units', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 24)->unique();
            $table->string('label', 80);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('clients', function (Blueprint $table): void {
            $table->id();
            $table->string('company_name', 180)->index();
            $table->string('legacy_identifier', 180)->nullable()->index();
            $table->text('billing_address')->nullable();
            $table->text('site_address')->nullable();
            $table->string('gstin', 15)->nullable()->unique();
            $table->text('internal_remarks')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('client_contacts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('name', 140);
            $table->string('email', 254)->nullable();
            $table->string('phone', 40)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['client_id', 'is_primary']);
        });

        Schema::create('item_sources', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 180)->index();
            $table->string('reference', 180)->nullable();
            $table->date('source_date')->nullable()->index();
            $table->text('notes')->nullable();
            $table->string('review_status', 24)->default('pending')->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('mboq_items', function (Blueprint $table): void {
            $table->id();
            $table->string('item_code', 80)->unique();
            $table->string('legacy_identifier', 180)->nullable()->index();
            $table->string('title', 240)->index();
            $table->longText('description')->nullable();
            $table->foreignId('category_id')->nullable()->constrained('mboq_categories')->nullOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('billing_units')->nullOnDelete();
            $table->decimal('historical_rate', 18, 4)->nullable();
            $table->decimal('reviewed_rate', 18, 4)->nullable();
            $table->foreignId('source_id')->nullable()->constrained('item_sources')->nullOnDelete();
            $table->string('approval_status', 24)->default('pending')->index();
            $table->boolean('rate_locked')->default(false)->index();
            $table->text('internal_notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('archived_at')->nullable()->index();
            $table->timestamps();
            $table->index(['category_id', 'unit_id', 'approval_status']);
            $table->index(['item_code', 'title']);
        });

        Schema::create('item_rate_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('mboq_item_id')->constrained()->cascadeOnDelete();
            $table->string('rate_type', 24)->index(); // historical or reviewed
            $table->decimal('previous_rate', 18, 4)->nullable();
            $table->decimal('new_rate', 18, 4);
            $table->foreignId('source_id')->nullable()->constrained('item_sources')->nullOnDelete();
            $table->date('effective_date')->nullable()->index();
            $table->string('review_status', 24)->default('recorded')->index();
            $table->text('reason')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['mboq_item_id', 'rate_type', 'created_at']);
        });

        Schema::create('source_review_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('source_id')->constrained('item_sources')->cascadeOnDelete();
            $table->foreignId('mboq_item_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('proposed_historical_rate', 18, 4)->nullable();
            $table->string('status', 24)->default('pending')->index();
            $table->text('review_notes')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['source_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('source_review_records');
        Schema::dropIfExists('item_rate_history');
        Schema::dropIfExists('mboq_items');
        Schema::dropIfExists('item_sources');
        Schema::dropIfExists('client_contacts');
        Schema::dropIfExists('clients');
        Schema::dropIfExists('billing_units');
        Schema::dropIfExists('mboq_categories');
    }
};
