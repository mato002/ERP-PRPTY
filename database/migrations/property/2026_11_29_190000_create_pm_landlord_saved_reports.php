<?php

use Illuminate\Database\Migrations\Migration;
use App\Support\MigrationForeignKey;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pm_landlord_saved_reports')) {
            Schema::create('pm_landlord_saved_reports', function (Blueprint $table): void {
                $table->id();
                MigrationForeignKey::idColumn($table, 'landlord_user_id', 'users');
                MigrationForeignKey::constrain($table, 'landlord_user_id', 'users', 'pm_landlord_reports_owner_fk');
                $table->string('name', 120);
                $table->string('panel', 40);
                $table->json('filters')->nullable();
                $table->timestamps();
                $table->index(['landlord_user_id', 'name']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pm_landlord_saved_reports');
    }
};
