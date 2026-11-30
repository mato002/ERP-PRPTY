<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('subscription_packages')) {
            return;
        }

        $defaults = [
            1 => ['included' => 10, 'extra' => 50, 'features' => ['Property and tenant records', 'Rent invoicing', 'Payment recording', 'Basic expenses', 'Tenant statements', 'Basic reports']],
            11 => ['included' => 50, 'extra' => 35, 'features' => ['All Micro features', 'Landlord statements', 'Utility billing', 'Arrears tracking', 'Maintenance requests', 'Tenant notifications']],
            51 => ['included' => 150, 'extra' => 25, 'features' => ['All Starter features', 'Multiple properties', 'Staff accounts and permissions', 'Payment reconciliation', 'Advanced financial reports', 'Bulk communication tools', 'Property performance reports']],
            151 => ['included' => 500, 'extra' => 18, 'features' => ['All Business features', 'Multiple branches', 'Advanced user management', 'Custom reports', 'Portfolio analytics', 'API access where available', 'Priority support']],
            501 => ['included' => 501, 'extra' => 12.5, 'features' => ['Custom unit allowance', 'Multiple branches and teams', 'Custom integrations', 'Dedicated onboarding', 'Advanced reporting', 'Negotiated service-level agreement']],
        ];

        foreach (DB::table('subscription_packages')->orderBy('min_units')->get() as $package) {
            $minimum = (int) ($package->min_units ?? 0);
            $tier = $minimum >= 501 ? 501 : ($minimum >= 151 ? 151 : ($minimum >= 51 ? 51 : ($minimum >= 11 ? 11 : 1)));
            $default = $defaults[$tier];
            $updates = [];

            if (Schema::hasColumn('subscription_packages', 'included_units')
                && (int) ($package->included_units ?? 0) < $default['included']) {
                $updates['included_units'] = $default['included'];
            }

            if (Schema::hasColumn('subscription_packages', 'extra_unit_price_ksh')
                && (float) ($package->extra_unit_price_ksh ?? 0) <= 0) {
                $updates['extra_unit_price_ksh'] = $default['extra'];
            }

            if (Schema::hasColumn('subscription_packages', 'features')) {
                $features = is_array($package->features)
                    ? $package->features
                    : json_decode((string) ($package->features ?? '[]'), true);
                if (! is_array($features) || $features === []) {
                    $updates['features'] = json_encode($default['features'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                }
            }

            if ($updates !== []) {
                DB::table('subscription_packages')->where('id', $package->id)->update($updates);
            }
        }
    }

    public function down(): void
    {
        // Preserve corrected package catalog values; reversing them would restore
        // broken capacity, feature, or overage values for existing customers.
    }
};
