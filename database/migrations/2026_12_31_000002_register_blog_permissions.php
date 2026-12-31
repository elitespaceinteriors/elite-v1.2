<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        $now = now();
        $permissions = [
            'blog.view' => ['View blog posts', 'View posts on the company website, including drafts.'],
            'blog.write' => ['Write blog posts', 'Create and edit drafts for the company website.'],
            'blog.publish' => ['Publish blog posts', 'Publish posts on the company website and change posts that are already public.'],
            'blog.delete' => ['Delete blog posts', 'Move posts on the company website to Trash.'],
        ];
        foreach ($permissions as $key => [$label, $description]) {
            DB::table('permissions')->updateOrInsert(
                ['key' => $key],
                ['module' => 'Blog', 'label' => $label, 'description' => $description, 'created_at' => $now, 'updated_at' => $now],
            );
        }

        $superAdminRoleId = DB::table('roles')->where('is_super_admin', true)->value('id');
        if ($superAdminRoleId !== null) {
            foreach (DB::table('permissions')->whereIn('key', array_keys($permissions))->pluck('id') as $permissionId) {
                DB::table('permission_role')->updateOrInsert(
                    ['role_id' => $superAdminRoleId, 'permission_id' => $permissionId],
                    ['created_at' => $now, 'updated_at' => $now],
                );
            }
        }
    }

    public function down(): void
    {
        // Keep permission definitions on rollback because roles may already reference them.
    }
};
