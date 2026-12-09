<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        $permissions = [
            ['key' => 'mboq.catalog_reference.view', 'module' => 'MBOQ', 'label' => 'View categories and billing units', 'description' => 'View category and billing unit reference data.'],
            ['key' => 'data.import', 'module' => 'Administration', 'label' => 'Import data', 'description' => 'Import supported data modules through the data transfer wizard.'],
            ['key' => 'data.export', 'module' => 'Administration', 'label' => 'Export data', 'description' => 'Export permission-scoped records through the data transfer wizard.'],
        ];

        foreach ($permissions as $permission) {
            DB::table('permissions')->updateOrInsert(
                ['key' => $permission['key']],
                $permission + ['created_at' => $now, 'updated_at' => $now],
            );
        }

        $superAdmin = DB::table('roles')->where('is_super_admin', true)->first();
        if ($superAdmin) {
            foreach (DB::table('permissions')->whereIn('key', array_column($permissions, 'key'))->pluck('id') as $permissionId) {
                DB::table('permission_role')->updateOrInsert(
                    ['permission_id' => $permissionId, 'role_id' => $superAdmin->id],
                    ['created_at' => $now, 'updated_at' => $now],
                );
            }
        }
    }

    public function down(): void
    {
        // Keep registry rows on rollback so any existing user overrides remain intact.
        // Older application versions ignore permission keys absent from PermissionCatalog.
    }
};
