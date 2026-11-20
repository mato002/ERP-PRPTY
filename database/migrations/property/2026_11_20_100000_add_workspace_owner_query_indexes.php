<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var array<string, list<string>> */
    private array $indexes = [
        'properties' => ['agent_user_id', 'management_status', 'id'],
        // Leases inherit workspace ownership through their tenant record.
        'pm_leases' => ['pm_tenant_id', 'status', 'start_date'],
        'pm_invoices' => ['agent_user_id', 'due_date', 'status'],
        'pm_payments' => ['agent_user_id', 'status', 'paid_at'],
    ];

    /** @var array<string, string> */
    private array $indexNames = [
        'properties' => 'properties_workspace_status_id_idx',
        'pm_leases' => 'pm_leases_tenant_status_start_idx',
        'pm_invoices' => 'pm_invoices_workspace_due_status_idx',
        'pm_payments' => 'pm_payments_workspace_status_paid_idx',
    ];

    public function up(): void
    {
        foreach ($this->indexes as $tableName => $columns) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            foreach ($columns as $column) {
                if (! Schema::hasColumn($tableName, $column)) {
                    continue 2;
                }
            }

            $indexName = $this->indexNames[$tableName];
            $exists = collect(Schema::getIndexes($tableName))
                ->contains(fn (array $index): bool => ($index['name'] ?? '') === $indexName);

            if (! $exists) {
                Schema::table($tableName, fn (Blueprint $table) => $table->index($columns, $indexName));
            }
        }
    }

    public function down(): void
    {
        foreach ($this->indexNames as $tableName => $indexName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            $exists = collect(Schema::getIndexes($tableName))
                ->contains(fn (array $index): bool => ($index['name'] ?? '') === $indexName);

            if ($exists) {
                Schema::table($tableName, fn (Blueprint $table) => $table->dropIndex($indexName));
            }
        }
    }
};
