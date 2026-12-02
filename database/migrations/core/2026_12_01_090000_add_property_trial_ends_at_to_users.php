<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'property_trial_ends_at')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->timestamp('property_trial_ends_at')->nullable()->index();
                $table->unsignedBigInteger('property_trial_package_id')->nullable();
                $table->unsignedInteger('property_trial_units')->nullable();
                $table->string('property_trial_billing_term', 16)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'property_trial_ends_at')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn(['property_trial_ends_at', 'property_trial_package_id', 'property_trial_units', 'property_trial_billing_term']);
            });
        }
    }
};
