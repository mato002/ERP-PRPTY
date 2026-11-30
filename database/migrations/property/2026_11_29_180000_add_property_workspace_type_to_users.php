<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'property_workspace_type')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->string('property_workspace_type', 32)->default('agency')->after('property_portal_role');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'property_workspace_type')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('property_workspace_type');
            });
        }
    }
};
