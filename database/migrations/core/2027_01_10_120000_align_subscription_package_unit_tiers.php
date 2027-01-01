<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('subscription_packages')) return;
        foreach ([
            'Business' => ['min_units' => 51, 'max_units' => 250, 'included_units' => 250, 'description' => 'Portfolio operations and team tools for 51–250 units.'],
            'Professional' => ['min_units' => 251, 'max_units' => 500, 'included_units' => 500, 'description' => 'Advanced management for portfolios of 251–500 units.'],
        ] as $name => $values) {
            DB::table('subscription_packages')->where('name', $name)->update($values + ['updated_at' => now()]);
        }
    }

    public function down(): void {}
};
