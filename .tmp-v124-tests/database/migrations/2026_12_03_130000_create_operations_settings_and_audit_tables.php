<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('system_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 190)->unique();
            $table->longText('value')->nullable();
            $table->string('value_type', 24);
            $table->boolean('is_encrypted')->default(false);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('audit_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 150)->index();
            $table->string('subject_type', 190)->nullable()->index();
            $table->string('subject_id', 96)->nullable()->index();
            $table->json('before_values')->nullable();
            $table->json('after_values')->nullable();
            $table->json('metadata')->nullable();
            $table->uuid('correlation_id')->nullable()->index();
            $table->timestamp('created_at')->useCurrent()->index();
            $table->index(['action', 'created_at']);
        });

        Schema::create('operational_checks', function (Blueprint $table): void {
            $table->id();
            $table->string('service', 32)->index();
            $table->string('outcome', 16);
            $table->string('message', 240);
            $table->char('configuration_fingerprint', 64)->nullable();
            $table->string('resolved_address', 45)->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent()->index();
            $table->index(['service', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_events');
        Schema::dropIfExists('operational_checks');
        Schema::dropIfExists('system_settings');
    }
};
