<?php

namespace Database\Seeders;

use App\Models\Property;
use App\Models\PropertyPortalSetting;
use App\Models\PropertyUnit;
use App\Models\User;
use App\Models\UserModuleAccess;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class SelfManagedLandlordDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('Demo landlord accounts can only be seeded in local or testing environments.');
        }

        $landlord = User::query()->updateOrCreate(
            ['email' => 'selfmanaged@property.demo'],
            [
                'name' => 'Demo Self-managed Landlord',
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
                'property_portal_role' => 'agent',
                'property_workspace_type' => 'self_managed_landlord',
                'property_trial_ends_at' => now()->addYears(5),
            ],
        );
        $landlord->forceFill(['property_trial_ends_at' => now()->addYears(5)])->save();

        if (Schema::hasTable('user_module_accesses')) {
            UserModuleAccess::query()->updateOrCreate(
                ['user_id' => $landlord->id, 'module' => 'property'],
                ['status' => UserModuleAccess::STATUS_APPROVED, 'approved_at' => now()],
            );
        }

        if (Schema::hasTable('property_portal_settings')) {
            PropertyPortalSetting::query()->updateOrCreate(
                ['agent_user_id' => $landlord->id, 'key' => 'company_name'],
                ['value' => 'Demo Self-managed Properties'],
            );
        }

        $property = Property::query()->withoutGlobalScopes()->updateOrCreate(
            ['code' => 'SML-DEMO-001'],
            [
                'name' => 'Demo Self-managed Apartments',
                'address_line' => '12 Sample Road',
                'city' => 'Nairobi',
                'agent_user_id' => $landlord->id,
                'management_mode' => 'managing',
            ],
        );

        $property->landlords()->sync([$landlord->id => ['ownership_percent' => 100.00]]);

        foreach ([
            ['A1', 42000, PropertyUnit::STATUS_OCCUPIED, 2],
            ['A2', 35000, PropertyUnit::STATUS_VACANT, 1],
            ['B1', 58000, PropertyUnit::STATUS_NOTICE, 3],
        ] as [$label, $rent, $status, $bedrooms]) {
            PropertyUnit::query()->withoutGlobalScopes()->updateOrCreate(
                ['property_id' => $property->id, 'label' => $label],
                [
                    'unit_type' => PropertyUnit::TYPE_APARTMENT,
                    'bedrooms' => $bedrooms,
                    'rent_amount' => $rent,
                    'status' => $status,
                    'vacant_since' => $status === PropertyUnit::STATUS_VACANT ? now()->subDays(12)->toDateString() : null,
                    'public_listing_published' => false,
                ],
            );
        }
    }
}
