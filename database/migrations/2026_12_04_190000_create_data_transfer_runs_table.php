<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('data_transfer_runs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('run_token')->unique();
            $table->foreignId('performed_by')->constrained('users')->restrictOnDelete();
            $table->string('module_key', 48)->index();
            $table->string('direction', 12)->index();
            $table->string('format', 12)->default('csv');
            $table->string('file_name', 255);
            $table->string('private_file_path', 500)->nullable();
            $table->string('status', 32)->index();
            $table->unsignedInteger('total_records')->default(0);
            $table->unsignedInteger('successful_records')->default(0);
            $table->unsignedInteger('skipped_records')->default(0);
            $table->unsignedInteger('failed_records')->default(0);
            $table->json('selected_fields')->nullable();
            $table->json('filters')->nullable();
            $table->json('report')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['module_key', 'created_at']);
            $table->index(['direction', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('data_transfer_runs');
    }
};
