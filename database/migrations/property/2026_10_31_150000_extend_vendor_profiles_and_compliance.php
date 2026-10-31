<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pm_vendors')) {
            return;
        }

        Schema::table('pm_vendors', function (Blueprint $table): void {
            foreach ([
                'address' => fn () => $table->text('address')->nullable(),
                'tax_pin' => fn () => $table->string('tax_pin', 100)->nullable(),
                'insurance_expires_at' => fn () => $table->date('insurance_expires_at')->nullable(),
                'insurance_document_path' => fn () => $table->string('insurance_document_path', 500)->nullable(),
            ] as $column => $addColumn) {
                if (! Schema::hasColumn('pm_vendors', $column)) {
                    $addColumn();
                }
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('pm_vendors')) {
            return;
        }

        Schema::table('pm_vendors', function (Blueprint $table): void {
            foreach (['address', 'tax_pin', 'insurance_expires_at', 'insurance_document_path'] as $column) {
                if (Schema::hasColumn('pm_vendors', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
