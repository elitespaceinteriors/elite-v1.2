<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mboq_categories', function (Blueprint $table): void {
            $table->text('description')->nullable()->after('name');
        });
        Schema::table('quotation_lines', function (Blueprint $table): void {
            $table->text('category_description')->nullable()->after('category_name');
        });

        $now = now();
        $permissions = [
            ['key' => 'quotations.approve_own', 'module' => 'Quotations', 'label' => 'Approve own quotations', 'description' => 'Allow the quotation creator to approve their own quotations.'],
            ['key' => 'quotations.drafts.delete', 'module' => 'Quotations', 'label' => 'Delete working drafts', 'description' => 'Delete uncommitted quotation drafts.'],
        ];
        foreach ($permissions as $permission) {
            DB::table('permissions')->updateOrInsert(['key' => $permission['key']], $permission + ['created_at' => $now, 'updated_at' => $now]);
        }
        $superAdmin = DB::table('roles')->where('is_super_admin', true)->first();
        if ($superAdmin) {
            $permissionIds = DB::table('permissions')->whereIn('key', array_column($permissions, 'key'))->pluck('id');
            foreach ($permissionIds as $permissionId) {
                DB::table('permission_role')->updateOrInsert(
                    ['permission_id' => $permissionId, 'role_id' => $superAdmin->id],
                    ['created_at' => $now, 'updated_at' => $now],
                );
            }
        }
    }

    public function down(): void
    {
        $permissionIds = DB::table('permissions')->whereIn('key', ['quotations.approve_own', 'quotations.drafts.delete'])->pluck('id');
        DB::table('permission_role')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permissions')->whereIn('id', $permissionIds)->delete();
        Schema::table('quotation_lines', function (Blueprint $table): void {
            $table->dropColumn('category_description');
        });
        Schema::table('mboq_categories', function (Blueprint $table): void {
            $table->dropColumn('description');
        });
    }
};
