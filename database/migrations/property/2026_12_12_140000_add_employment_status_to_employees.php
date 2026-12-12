<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('employees') || Schema::hasColumn('employees', 'employment_status')) {
            return;
        }

        Schema::table('employees', function (Blueprint $table): void {
            $table->string('employment_status', 40)->default('active')->after('job_title');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('employees') && Schema::hasColumn('employees', 'employment_status')) {
            Schema::table('employees', function (Blueprint $table): void {
                $table->dropColumn('employment_status');
            });
        }
    }
};
