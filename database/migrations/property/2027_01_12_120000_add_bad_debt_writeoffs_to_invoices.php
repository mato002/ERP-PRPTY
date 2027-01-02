<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pm_invoices')) return;

        Schema::table('pm_invoices', function (Blueprint $table): void {
            if (! Schema::hasColumn('pm_invoices', 'written_off_amount')) $table->decimal('written_off_amount', 14, 2)->default(0);
            if (! Schema::hasColumn('pm_invoices', 'credited_amount')) $table->decimal('credited_amount', 14, 2)->default(0);
            if (! Schema::hasColumn('pm_invoices', 'written_off_at')) $table->timestamp('written_off_at')->nullable();
            if (! Schema::hasColumn('pm_invoices', 'written_off_by')) $table->unsignedBigInteger('written_off_by')->nullable();
            if (! Schema::hasColumn('pm_invoices', 'write_off_reason')) $table->string('write_off_reason', 500)->nullable();
        });
    }

    public function down(): void
    {
        // Preserve write-off history and invoice balances after migration rollback.
    }
};
