<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('subscription_packages') && ! Schema::hasColumn('subscription_packages', 'workspace_mode')) {
            Schema::table('subscription_packages', function (Blueprint $table): void {
                $table->string('workspace_mode', 32)->default('management')->after('features')->index();
            });
        }

        if (Schema::hasTable('property_units')) {
            Schema::table('property_units', function (Blueprint $table): void {
                if (! Schema::hasColumn('property_units', 'listing_purpose')) $table->string('listing_purpose', 16)->default('rent')->after('public_listing_description');
                if (! Schema::hasColumn('property_units', 'sale_price')) $table->decimal('sale_price', 14, 2)->nullable()->after('listing_purpose');
                if (! Schema::hasColumn('property_units', 'public_video_url')) $table->string('public_video_url', 1000)->nullable()->after('sale_price');
            });
        }
        if (Schema::hasTable('pm_amenities')) {
            foreach ([
                ['Borehole', 'Utilities'], ['KPLC Tokens', 'Utilities'], ['Cabro Parking', 'Parking'],
                ['CCTV', 'Safety'], ['Perimeter Wall', 'Safety'],
            ] as [$name, $category]) {
                if (! DB::table('pm_amenities')->where('name', $name)->exists()) {
                    DB::table('pm_amenities')->insert(['name' => $name, 'category' => $category, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('property_units')) {
            Schema::table('property_units', function (Blueprint $table): void {
                foreach (['public_video_url', 'sale_price', 'listing_purpose'] as $column) if (Schema::hasColumn('property_units', $column)) $table->dropColumn($column);
            });
        }
        if (Schema::hasTable('subscription_packages') && Schema::hasColumn('subscription_packages', 'workspace_mode')) {
            Schema::table('subscription_packages', fn (Blueprint $table) => $table->dropColumn('workspace_mode'));
        }
    }
};
