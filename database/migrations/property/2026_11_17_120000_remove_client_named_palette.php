<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('property_portal_settings')) {
            return;
        }

        DB::table('property_portal_settings')
            ->whereIn('key', ['brand_palette', 'superadmin_property_brand_palette'])
            ->where('value', 'passion-homes')
            ->update(['value' => 'clean-light-monochrome']);
    }

    public function down(): void
    {
        // The removed client-specific palette should not be restored on rollback.
    }
};
