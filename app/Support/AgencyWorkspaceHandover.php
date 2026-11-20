<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/** Executes the declarative workspace export map without guessing ownership. */
class AgencyWorkspaceHandover
{
    public function manifest(int $agentId): array
    {
        $config = (array) config('property_workspace_export');
        if (($config['complete'] ?? false) !== true) {
            throw new RuntimeException('Workspace export map is incomplete. Classify every created table before exporting.');
        }
        if ($agentId < 1) {
            throw new RuntimeException('A positive agent_user_id is required.');
        }
        if (DB::connection()->getDriverName() !== 'mysql') {
            throw new RuntimeException('Agency handover currently supports MySQL only.');
        }
        foreach (array_keys((array) ($config['tables'] ?? [])) as $table) {
            if (! Schema::hasTable($table)) {
                throw new RuntimeException("Manifest table {$table} is missing from the database.");
            }
        }

        return $config;
    }

    /** Resolve the explicit workspace ownership graph in manifest order. */
    public function rows(array $config, int $agentId): array
    {
        $rowsByTable = [];
        foreach ((array) $config['tables'] as $table => $definition) {
            foreach ((array) ($definition['depends_on'] ?? []) as $dependency) {
                if (!array_key_exists($dependency, $rowsByTable)) {
                    throw new RuntimeException("Export map is not topological: {$table} depends on {$dependency}.");
                }
            }
            $scope = (array) ($definition['scope'] ?? []);
            $query = DB::table($table);
            $type = $scope['type'] ?? '';
            if ($type === 'owner_column') {
                $column = $scope['column'];
                if (! Schema::hasColumn($table, $column)) {
                    throw new RuntimeException("Manifest owner column {$table}.{$column} is missing.");
                }
                $query->where($column, $agentId);
            } elseif ($type === 'parent_ids') {
                $parentIds = $this->ids($rowsByTable[$scope['parent']] ?? []);
                $query->whereIn($scope['column'], $parentIds ?: [-1]);
            } elseif ($type === 'all_parent_ids') {
                foreach ((array) $scope['parents'] as $parent) {
                    $parentIds = $this->ids($rowsByTable[$parent['parent']] ?? []);
                    $query->whereIn($parent['column'], $parentIds ?: [-1]);
                }
            } elseif ($type === 'workspace_owner_and_staff') {
                $query->where(function ($q) use ($agentId) {
                    $q->where('id', $agentId);
                    if (Schema::hasTable('employees') && Schema::hasColumn('employees', 'user_id')) {
                        $staffIds = DB::table('employees')->where('agent_user_id', $agentId)->whereNotNull('user_id')->pluck('user_id');
                        if ($staffIds->isNotEmpty()) $q->orWhereIn('id', $staffIds);
                    }
                });
            } else {
                throw new RuntimeException("Unsupported or missing scope type for {$table}.");
            }

            $rows = $query->get()->map(fn ($row) => (array) $row)->all();
            $rowsByTable[$table] = $rows;
        }

        return $rowsByTable;
    }

    public function latestMigration(): ?array
    {
        if (! Schema::hasTable('migrations')) return null;
        $row = DB::table('migrations')->orderByDesc('batch')->orderByDesc('migration')->first();

        return $row ? ['migration' => $row->migration, 'batch' => (int) $row->batch] : null;
    }

    private function ids(array $rows): array
    {
        return array_values(array_filter(array_map(fn ($row) => $row['id'] ?? null, $rows), fn ($id) => $id !== null));
    }
}
