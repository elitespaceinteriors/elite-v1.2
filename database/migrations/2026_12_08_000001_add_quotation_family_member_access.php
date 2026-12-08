<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotation_family_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('quotation_family_id')->constrained('quotation_families')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('access_level', 8);
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['quotation_family_id', 'user_id']);
            $table->index(['user_id', 'access_level']);
        });

        $now = now();
        DB::table('permissions')->updateOrInsert(
            ['key' => 'quotations.members.manage'],
            ['module' => 'Quotations', 'label' => 'Manage quotation members', 'description' => 'Grant and revoke quotation access for team members.', 'created_at' => $now, 'updated_at' => $now],
        );
        $superAdmin = DB::table('roles')->where('is_super_admin', true)->first();
        if ($superAdmin) {
            $permissionId = DB::table('permissions')->where('key', 'quotations.members.manage')->value('id');
            DB::table('permission_role')->updateOrInsert(
                ['permission_id' => $permissionId, 'role_id' => $superAdmin->id],
                ['created_at' => $now, 'updated_at' => $now],
            );
        }
    }

    public function down(): void
    {
        $permissionId = DB::table('permissions')->where('key', 'quotations.members.manage')->value('id');
        if ($permissionId) {
            DB::table('permission_role')->where('permission_id', $permissionId)->delete();
            DB::table('permissions')->where('id', $permissionId)->delete();
        }
        Schema::dropIfExists('quotation_family_members');
    }
};
