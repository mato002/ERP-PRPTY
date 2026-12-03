<?php

use Illuminate\Database\Migrations\Migration;
use App\Support\MigrationForeignKey;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pm_landlord_report_runs')) return;

        Schema::create('pm_landlord_report_runs', function (Blueprint $table): void {
            $table->id();
            MigrationForeignKey::idColumn($table, 'landlord_user_id', 'users');
            MigrationForeignKey::constrain($table, 'landlord_user_id', 'users', 'pm_landlord_runs_owner_fk');
            $table->unsignedBigInteger('saved_report_id')->nullable();
            $table->string('dataset', 50);
            $table->string('action', 20);
            $table->string('format', 10)->nullable();
            $table->json('definition_summary')->nullable();
            $table->json('filters_summary')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['landlord_user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pm_landlord_report_runs');
    }
};
