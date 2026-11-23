<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pm_maintenance_requests') || Schema::hasTable('pm_maintenance_request_units')) {
            return;
        }

        Schema::create('pm_maintenance_request_units', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pm_maintenance_request_id')->constrained('pm_maintenance_requests')->cascadeOnDelete();
            $table->foreignId('property_unit_id')->constrained('property_units')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['pm_maintenance_request_id', 'property_unit_id'], 'pm_maint_req_units_unique');
        });

        if (Schema::hasColumn('pm_maintenance_requests', 'property_unit_id')) {
            DB::table('pm_maintenance_requests')
                ->select(['id', 'property_unit_id'])
                ->whereNotNull('property_unit_id')
                ->orderBy('id')
                ->chunkById(500, function ($requests): void {
                    $now = now();
                    $links = $requests->map(fn ($request) => [
                        'pm_maintenance_request_id' => (int) $request->id,
                        'property_unit_id' => (int) $request->property_unit_id,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ])->all();

                    if ($links !== []) {
                        DB::table('pm_maintenance_request_units')->insertOrIgnore($links);
                    }
                });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pm_maintenance_request_units');
    }
};
