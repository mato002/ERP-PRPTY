<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('subscription_packages')) {
            return;
        }

        if (! Schema::hasColumn('subscription_packages', 'included_staff_users')) {
            Schema::table('subscription_packages', function (Blueprint $table): void {
                $table->unsignedInteger('included_staff_users')->nullable()->after('included_units');
            });
        }

        // A null value means unlimited. These are internal-login seats in
        // addition to the agency owner; add-on seats can be introduced later
        // without changing the enforcement contract.
        foreach (['Micro' => 1, 'Starter' => 3, 'Business' => 10, 'Professional' => 25, 'Enterprise' => null] as $name => $seats) {
            DB::table('subscription_packages')->where('name', $name)->update(['included_staff_users' => $seats]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('subscription_packages') && Schema::hasColumn('subscription_packages', 'included_staff_users')) {
            Schema::table('subscription_packages', function (Blueprint $table): void {
                $table->dropColumn('included_staff_users');
            });
        }
    }
};
