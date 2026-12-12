<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('utility_meters')) Schema::create('utility_meters', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->cascadeOnDelete();
            $table->foreignId('parent_meter_id')->nullable()->constrained('utility_meters')->nullOnDelete();
            $table->string('serial_number', 100);
            $table->string('utility_type', 24);
            $table->string('meter_type', 24)->default('sub_meter');
            $table->string('status', 24)->default('active');
            $table->decimal('rate_per_unit', 14, 2)->nullable();
            $table->decimal('fixed_charge', 14, 2)->default(0);
            $table->decimal('opening_reading', 14, 3)->default(0);
            $table->string('unit_of_measure', 24)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['property_id', 'utility_type', 'serial_number'], 'utility_meter_property_type_serial_unique');
            $table->index(['property_id', 'utility_type', 'status']);
        });

        if (! Schema::hasTable('utility_meter_assignments')) Schema::create('utility_meter_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_unit_id')->constrained('property_units')->cascadeOnDelete();
            $table->foreignId('utility_meter_id')->constrained('utility_meters')->restrictOnDelete();
            $table->date('assigned_at');
            $table->date('unassigned_at')->nullable();
            $table->decimal('opening_reading', 14, 3)->default(0);
            $table->decimal('closing_reading', 14, 3)->nullable();
            $table->string('status', 24)->default('active');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['property_unit_id', 'unassigned_at'], 'meter_assignment_unit_active_idx');
            $table->index(['utility_meter_id', 'unassigned_at'], 'meter_assignment_meter_active_idx');
        });

        if (! Schema::hasTable('utility_meter_readings')) Schema::create('utility_meter_readings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('utility_meter_id')->constrained('utility_meters')->cascadeOnDelete();
            $table->date('reading_date');
            $table->string('billing_month', 7)->nullable();
            $table->decimal('reading', 14, 3);
            $table->string('source', 24)->default('manual');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['utility_meter_id', 'reading_date']);
            $table->unique(['utility_meter_id', 'reading_date'], 'utility_meter_reading_day_unique');
        });

        if (Schema::hasTable('pm_water_readings')) {
            if (! Schema::hasColumn('pm_water_readings', 'utility_meter_id')) {
                Schema::table('pm_water_readings', fn (Blueprint $table) => $table->foreignId('utility_meter_id')->nullable()->after('property_unit_id')->constrained('utility_meters')->nullOnDelete());
            }
            if (! Schema::hasColumn('pm_water_readings', 'utility_meter_assignment_id')) {
                Schema::table('pm_water_readings', fn (Blueprint $table) => $table->foreignId('utility_meter_assignment_id')->nullable()->after('utility_meter_id')->constrained('utility_meter_assignments')->nullOnDelete());
            }
            $indexNames = collect(Schema::getIndexes('pm_water_readings'))->pluck('name')->all();
            $legacyUnitMonthIndex = 'pm_water_readings_property_unit_id_billing_month_unique';
            if (in_array($legacyUnitMonthIndex, $indexNames, true)) {
                // MySQL may keep the legacy unique index attached to the unit
                // foreign key even after another supporting index is added.
                // Temporarily remove that FK, replace the unique index, then
                // restore the FK with its original cascade behavior.
                $unitForeignKey = collect(Schema::getForeignKeys('pm_water_readings'))
                    ->first(fn (array $foreignKey): bool => in_array('property_unit_id', $foreignKey['columns'] ?? [], true));
                if ($unitForeignKey) {
                    Schema::table('pm_water_readings', fn (Blueprint $table) => $table->dropForeign($unitForeignKey['name']));
                }
            }
            $indexNames = collect(Schema::getIndexes('pm_water_readings'))->pluck('name')->all();
            if (! in_array('water_readings_unit_fk_idx', $indexNames, true)) {
                Schema::table('pm_water_readings', fn (Blueprint $table) => $table->index('property_unit_id', 'water_readings_unit_fk_idx'));
            }
            if (in_array($legacyUnitMonthIndex, $indexNames, true)) {
                Schema::table('pm_water_readings', fn (Blueprint $table) => $table->dropUnique($legacyUnitMonthIndex));
            }
            $unitForeignKeyAfterIndexChange = collect(Schema::getForeignKeys('pm_water_readings'))
                ->first(fn (array $foreignKey): bool => in_array('property_unit_id', $foreignKey['columns'] ?? [], true));
            if (! $unitForeignKeyAfterIndexChange) {
                Schema::table('pm_water_readings', function (Blueprint $table): void {
                    $table->foreign('property_unit_id')->references('id')->on('property_units')->cascadeOnDelete();
                });
            }
            $indexNames = collect(Schema::getIndexes('pm_water_readings'))->pluck('name')->all();
            if (! in_array('water_readings_unit_month_idx', $indexNames, true)) {
                Schema::table('pm_water_readings', fn (Blueprint $table) => $table->index(['property_unit_id', 'billing_month'], 'water_readings_unit_month_idx'));
            }
            if (! in_array('water_reading_assignment_month_unique', $indexNames, true)) {
                Schema::table('pm_water_readings', fn (Blueprint $table) => $table->unique(['utility_meter_assignment_id', 'billing_month'], 'water_reading_assignment_month_unique'));
            }
        }

        $this->backfillLegacyMeters();
    }

    private function backfillLegacyMeters(): void
    {
        if (! Schema::hasTable('property_units')) return;
        $units = DB::table('property_units')->select('id', 'property_id', 'water_meter', 'electricity_meter')->get();
        foreach ($units as $unit) {
            foreach (['water' => $unit->water_meter ?? null, 'electricity' => $unit->electricity_meter ?? null] as $type => $serial) {
                $serial = trim((string) $serial);
                if ($serial === '') continue;
                $meterId = DB::table('utility_meters')->where('property_id', $unit->property_id)->where('utility_type', $type)->where('serial_number', $serial)->value('id');
                if (! $meterId) {
                    $meterId = DB::table('utility_meters')->insertGetId([
                        'property_id' => $unit->property_id,
                        'serial_number' => $serial,
                        'utility_type' => $type,
                        'meter_type' => 'sub_meter',
                        'status' => 'active',
                        'opening_reading' => 0,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
                $firstReadingDate = ($type === 'water' && Schema::hasTable('pm_water_readings'))
                    ? DB::table('pm_water_readings')->where('property_unit_id', $unit->id)->min('created_at')
                    : null;
                $assignmentId = DB::table('utility_meter_assignments')
                    ->where('property_unit_id', $unit->id)
                    ->where('utility_meter_id', $meterId)
                    ->whereNull('unassigned_at')
                    ->value('id');
                if (! $assignmentId) {
                    $assignmentId = DB::table('utility_meter_assignments')->insertGetId([
                        'property_unit_id' => $unit->id,
                        'utility_meter_id' => $meterId,
                        'assigned_at' => $firstReadingDate ? substr((string) $firstReadingDate, 0, 10) : now()->toDateString(),
                        'opening_reading' => 0,
                        'status' => 'active',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
                if ($type === 'water' && Schema::hasTable('pm_water_readings')) {
                    DB::table('pm_water_readings')->where('property_unit_id', $unit->id)->update([
                        'utility_meter_id' => $meterId,
                        'utility_meter_assignment_id' => $assignmentId,
                    ]);
                    foreach (DB::table('pm_water_readings')->where('property_unit_id', $unit->id)->get(['id', 'billing_month', 'current_reading', 'created_at', 'notes']) as $reading) {
                        $date = \Illuminate\Support\Carbon::createFromFormat('Y-m', $reading->billing_month)->endOfMonth()->toDateString();
                        DB::table('utility_meter_readings')->updateOrInsert(
                            ['utility_meter_id' => $meterId, 'reading_date' => $date],
                            ['billing_month' => $reading->billing_month, 'reading' => $reading->current_reading, 'source' => 'legacy_water_reading', 'notes' => $reading->notes, 'created_at' => $reading->created_at ?? now(), 'updated_at' => now()]
                        );
                    }
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('pm_water_readings')) {
            Schema::table('pm_water_readings', function (Blueprint $table): void {
                $table->dropIndex('water_readings_unit_month_idx');
                $table->dropIndex('water_readings_unit_fk_idx');
                $table->dropUnique('water_reading_assignment_month_unique');
                $table->dropConstrainedForeignId('utility_meter_assignment_id');
                $table->dropConstrainedForeignId('utility_meter_id');
                $table->unique(['property_unit_id', 'billing_month']);
            });
        }
        Schema::dropIfExists('utility_meter_readings');
        Schema::dropIfExists('utility_meter_assignments');
        Schema::dropIfExists('utility_meters');
    }
};
