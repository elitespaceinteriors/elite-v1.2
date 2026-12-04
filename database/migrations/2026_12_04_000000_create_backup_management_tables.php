<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backup_destinations', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100);
            $table->string('disk', 64);
            $table->string('path_prefix', 500)->default('elite-backups');
            $table->boolean('enabled')->default(false)->index();
            $table->string('validation_status', 24)->default('pending');
            $table->string('validation_message', 240)->nullable();
            $table->timestamp('validated_at')->nullable();
            $table->foreignId('validated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('backup_runs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('run_uuid')->unique();
            $table->string('schedule_type', 16)->index();
            $table->date('backup_date')->index();
            $table->string('status', 24)->index();
            $table->string('failure_summary', 500)->nullable();
            $table->json('destination_results')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['schedule_type', 'backup_date']);
        });

        Schema::create('backup_artifacts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('backup_run_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 32);
            $table->string('local_path', 1000);
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->char('sha256', 64);
            $table->timestamps();
            $table->unique(['backup_run_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('backup_artifacts');
        Schema::dropIfExists('backup_runs');
        Schema::dropIfExists('backup_destinations');
    }
};
