<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('application_modules', function (Blueprint $table): void {
            $table->string('module_key', 64)->primary();
            $table->string('label', 120);
            $table->text('description')->nullable();
            $table->boolean('is_enabled')->default(true)->index();
            $table->json('field_settings')->nullable();
            $table->json('custom_fields')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('mboq_items', function (Blueprint $table): void {
            $table->json('custom_fields')->nullable();
        });

        Schema::table('clients', function (Blueprint $table): void {
            $table->json('custom_fields')->nullable();
        });

        Schema::table('quotation_revisions', function (Blueprint $table): void {
            $table->json('custom_fields')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('quotation_revisions', fn (Blueprint $table) => $table->dropColumn('custom_fields'));
        Schema::table('clients', fn (Blueprint $table) => $table->dropColumn('custom_fields'));
        Schema::table('mboq_items', fn (Blueprint $table) => $table->dropColumn('custom_fields'));
        Schema::dropIfExists('application_modules');
    }
};
