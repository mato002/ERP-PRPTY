<?php

namespace Database\Seeders;

use App\Models\SubscriptionPackage;
use Illuminate\Database\Seeder;

class SubscriptionPackageSeeder extends Seeder
{
    public function run(): void
    {
        $packages = [
            ['name' => 'Marketing & Listings', 'description' => 'A focused workspace for marketing and letting-only agents. No rent collection or accounting tools.', 'min_units' => 1, 'max_units' => null, 'included_units' => 1000, 'monthly_price_ksh' => 750, 'annual_price_ksh' => 7500, 'extra_unit_price_ksh' => 0, 'sort_order' => 0, 'workspace_mode' => 'listings_only', 'features' => ['Properties and units', 'Public listing website', 'Photo galleries and video tours', 'Viewing inquiry leads'] ],
            ['name' => 'Micro', 'description' => 'Core property operations for portfolios of 1–10 rentable units.', 'min_units' => 1, 'max_units' => 10, 'included_units' => 10, 'monthly_price_ksh' => 1000, 'annual_price_ksh' => 10000, 'extra_unit_price_ksh' => 50, 'sort_order' => 1, 'features' => ['Property and tenant records', 'Rent invoicing', 'Payment recording', 'Basic expenses', 'Tenant statements', 'Basic reports']],
            ['name' => 'Starter', 'description' => 'Essential tools for growing property managers with 11–50 units.', 'min_units' => 11, 'max_units' => 50, 'included_units' => 50, 'monthly_price_ksh' => 2500, 'annual_price_ksh' => 25000, 'extra_unit_price_ksh' => 35, 'sort_order' => 2, 'features' => ['All Micro features', 'Landlord statements', 'Utility billing', 'Arrears tracking', 'Maintenance requests', 'Tenant notifications']],
            ['name' => 'Business', 'description' => 'Portfolio operations and team tools for 51–250 units.', 'min_units' => 51, 'max_units' => 250, 'included_units' => 250, 'monthly_price_ksh' => 6000, 'annual_price_ksh' => 60000, 'extra_unit_price_ksh' => 25, 'sort_order' => 3, 'features' => ['All Starter features', 'Multiple properties', 'Staff accounts and permissions', 'Payment reconciliation', 'Advanced financial reports', 'Bulk communication tools', 'Property performance reports']],
            ['name' => 'Professional', 'description' => 'Advanced management for portfolios of 251–500 units.', 'min_units' => 251, 'max_units' => 500, 'included_units' => 500, 'monthly_price_ksh' => 12000, 'annual_price_ksh' => 120000, 'extra_unit_price_ksh' => 18, 'sort_order' => 4, 'features' => ['All Business features', 'Multiple branches', 'Advanced user management', 'Custom reports', 'Portfolio analytics', 'API access where available', 'Priority support']],
            ['name' => 'Enterprise', 'description' => 'Custom allowance, integrations and service levels for 501+ units.', 'min_units' => 501, 'max_units' => null, 'included_units' => 501, 'monthly_price_ksh' => 25000, 'annual_price_ksh' => null, 'extra_unit_price_ksh' => 12.5, 'sort_order' => 5, 'features' => ['Custom unit allowance', 'Multiple branches and teams', 'Custom integrations', 'Dedicated onboarding', 'Advanced reporting', 'Negotiated service-level agreement']],
        ];

        foreach ($packages as $package) {
            $package['workspace_mode'] ??= 'management';
            SubscriptionPackage::query()->updateOrCreate(
                ['name' => $package['name']],
                [...$package, 'is_active' => true],
            );
        }
    }
}
