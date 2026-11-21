<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pm_permissions')) {
            return;
        }

        $now = now();
        foreach ([
            ['name' => 'Export workspace reports', 'key' => 'reports.export', 'group' => 'reports'],
            ['name' => 'Change landlord payout details (director only)', 'key' => 'payout.details.manage', 'group' => 'accounting'],
            ['name' => 'Approve payment reversals', 'key' => 'payments.reversal.approve', 'group' => 'payments'],
            ['name' => 'Approve financial adjustments (director only)', 'key' => 'financial.adjustments.manage', 'group' => 'accounting'],
        ] as $permission) {
            DB::table('pm_permissions')->updateOrInsert(
                ['key' => $permission['key']],
                [...$permission, 'updated_at' => $now, 'created_at' => $now],
            );
        }

        if (Schema::hasTable('pm_roles') && Schema::hasTable('pm_role_permission')) {
            $exportPermissionId = DB::table('pm_permissions')->where('key', 'reports.export')->value('id');
            foreach (['property_manager', 'accountant'] as $slug) {
                $roleId = DB::table('pm_roles')->where('slug', $slug)->value('id');
                if ($roleId && $exportPermissionId) {
                    DB::table('pm_role_permission')->updateOrInsert(
                ['pm_role_id' => $roleId, 'pm_permission_id' => $exportPermissionId],
                ['created_at' => $now, 'updated_at' => $now],
                    );
                }
            }

            $reversalPermissionId = DB::table('pm_permissions')->where('key', 'payments.reversal.approve')->value('id');
            foreach (['property_manager', 'accountant'] as $slug) {
                $roleId = DB::table('pm_roles')->where('slug', $slug)->value('id');
                if ($roleId && $reversalPermissionId) {
                    DB::table('pm_role_permission')->updateOrInsert(
                        ['pm_role_id' => $roleId, 'pm_permission_id' => $reversalPermissionId],
                        ['created_at' => $now, 'updated_at' => $now],
                    );
                }
            }

            // Field officers retain field readings and maintenance access, but
            // do not receive general tenant-admin or payment-recording rights.
            $fieldOfficerId = DB::table('pm_roles')->where('slug', 'field_officer')->value('id');
            $restrictedPermissionIds = DB::table('pm_permissions')
                ->whereIn('key', ['tenants.manage', 'leases.manage', 'payments.record'])
                ->pluck('id');
            if ($fieldOfficerId && $restrictedPermissionIds->isNotEmpty()) {
                DB::table('pm_role_permission')
                    ->where('pm_role_id', $fieldOfficerId)
                    ->whereIn('pm_permission_id', $restrictedPermissionIds)
                    ->delete();
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('pm_permissions')) {
            return;
        }

        $keys = ['reports.export', 'payout.details.manage', 'payments.reversal.approve', 'financial.adjustments.manage'];
        $permissionIds = DB::table('pm_permissions')->whereIn('key', $keys)->pluck('id');
        if (Schema::hasTable('pm_role_permission') && $permissionIds->isNotEmpty()) {
            DB::table('pm_role_permission')->whereIn('pm_permission_id', $permissionIds)->delete();
        }
        DB::table('pm_permissions')->whereIn('key', $keys)->delete();
    }
};
