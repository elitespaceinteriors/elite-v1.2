<?php

use App\Auth\PermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('marketing_lists', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150);
            $table->string('channel', 12); // whatsapp, email or combined
            $table->string('consent_source', 500);
            $table->json('columns')->nullable();
            $table->string('phone_column', 150)->nullable();
            $table->string('email_column', 150)->nullable();
            $table->json('import_errors')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('marketing_contacts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('marketing_list_id')->constrained()->cascadeOnDelete();
            $table->string('phone', 15)->nullable()->index();
            $table->string('email', 254)->nullable()->index();
            $table->json('fields');
            $table->timestamps();
            $table->unique(['marketing_list_id', 'phone']);
            $table->unique(['marketing_list_id', 'email']);
        });

        Schema::create('marketing_suppressions', function (Blueprint $table): void {
            $table->id();
            $table->string('channel', 12);
            $table->string('address', 254);
            $table->string('reason', 255);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['channel', 'address']);
        });

        Schema::create('marketing_campaigns', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150);
            $table->string('channel', 12);
            $table->foreignId('parent_id')->nullable()->constrained('marketing_campaigns')->nullOnDelete();
            $table->foreignId('marketing_list_id')->nullable()->constrained()->nullOnDelete();
            $table->string('subject', 200)->nullable();
            $table->longText('body')->nullable();
            $table->json('mappings')->nullable();
            $table->unsignedSmallInteger('min_gap_seconds')->default(5);
            $table->unsignedSmallInteger('max_gap_seconds')->default(30);
            $table->unsignedSmallInteger('batch_size')->default(0);
            $table->unsignedSmallInteger('batch_minutes')->default(0);
            $table->string('status', 12)->default('draft');
            $table->string('pause_reason', 300)->nullable();
            $table->dateTime('scheduled_at')->nullable();
            $table->dateTime('next_run_at')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->dateTime('hidden_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['channel', 'status', 'scheduled_at']);
        });

        Schema::create('marketing_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('marketing_campaign_id')->constrained()->cascadeOnDelete();
            $table->string('token', 40)->unique();
            $table->string('path', 255);
            $table->string('name', 180);
            $table->string('mime', 120);
            $table->unsignedInteger('size');
            $table->boolean('inline')->default(false);
            $table->timestamps();
        });

        Schema::create('marketing_recipients', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('marketing_campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('marketing_contact_id')->nullable()->constrained()->nullOnDelete();
            $table->string('address', 254);
            $table->json('fields');
            $table->string('token', 40)->unique();
            $table->string('status', 12)->default('pending');
            $table->unsignedTinyInteger('next_part')->default(0);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->uuid('attempt_id')->nullable();
            $table->dateTime('claimed_at')->nullable();
            $table->dateTime('processed_at')->nullable();
            $table->string('error_message', 500)->nullable();
            $table->timestamps();
            $table->unique(['marketing_campaign_id', 'address']);
            $table->index(['marketing_campaign_id', 'status']);
        });

        Schema::create('marketing_api_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('marketing_campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->string('channel', 12);
            $table->string('recipient', 254);
            $table->string('message_excerpt', 200)->nullable();
            $table->string('file_info', 255)->nullable();
            $table->unsignedSmallInteger('http_code')->nullable();
            $table->string('status', 12);
            $table->text('response')->nullable();
            $table->dateTime('created_at')->index();
            $table->index(['marketing_campaign_id', 'status']);
        });

        $now = now();
        $superAdminRoleId = DB::table('roles')->where('is_super_admin', true)->value('id');
        foreach (PermissionCatalog::all() as $key => $details) {
            if (! str_starts_with($key, 'marketing.')) {
                continue;
            }
            DB::table('permissions')->updateOrInsert(['key' => $key], $details + ['created_at' => $now, 'updated_at' => $now]);
            if ($superAdminRoleId !== null) {
                DB::table('permission_role')->updateOrInsert(
                    ['role_id' => $superAdminRoleId, 'permission_id' => DB::table('permissions')->where('key', $key)->value('id')],
                    ['created_at' => $now, 'updated_at' => $now],
                );
            }
        }

        // A module without a row counts as enabled, so this one is registered as off until an administrator turns it on.
        DB::table('application_modules')->insertOrIgnore([
            'module_key' => 'marketing', 'label' => 'Elite Marketing', 'is_enabled' => false, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        foreach (['api_logs', 'recipients', 'attachments', 'campaigns', 'suppressions', 'contacts', 'lists'] as $table) {
            Schema::dropIfExists('marketing_'.$table);
        }
        DB::table('application_modules')->where('module_key', 'marketing')->delete();
        // Permission definitions stay because roles may already reference them.
    }
};
