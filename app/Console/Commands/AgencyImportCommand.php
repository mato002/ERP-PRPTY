<?php

namespace App\Console\Commands;

use App\Support\AgencyWorkspaceHandover;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class AgencyImportCommand extends Command
{
    protected $signature = 'agency:import {package : Directory containing manifest.json and data.json}';
    protected $description = 'Import a verified agency handover into an empty, schema-matched MySQL database.';

    public function handle(AgencyWorkspaceHandover $handover): int
    {
        $connection = DB::connection();
        $priorChecks = null;
        try {
            if ($connection->getDriverName() !== 'mysql') throw new RuntimeException('Agency handover currently supports MySQL only.');
            $package = realpath((string) $this->argument('package'));
            if (!$package || !is_dir($package)) throw new RuntimeException('Package directory does not exist.');
            $manifest = json_decode((string) file_get_contents($package.DIRECTORY_SEPARATOR.'manifest.json'), true, 512, JSON_THROW_ON_ERROR);
            if (($manifest['format_version'] ?? null) !== 1) throw new RuntimeException('Unsupported handover package format.');
            $config = $handover->manifest((int) ($manifest['agent_user_id'] ?? 0));
            $expectedLatest = $manifest['schema']['latest_migration'] ?? null;
            if ($expectedLatest !== $handover->latestMigration()) throw new RuntimeException('Target migration state does not match the export manifest.');
            $this->assertEmptyTarget();

            foreach ((array) ($manifest['artifacts'] ?? []) as $relative => $hash) {
                if (!$this->safeRelative((string) $relative)) throw new RuntimeException('Unsafe artifact path in manifest.');
                $path = $package.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
                if (!is_file($path) || !hash_equals((string) $hash, hash_file('sha256', $path))) {
                    throw new RuntimeException("Artifact missing or checksum mismatch: {$relative}");
                }
            }
            $data = json_decode((string) file_get_contents($package.DIRECTORY_SEPARATOR.'data.json'), true, 512, JSON_THROW_ON_ERROR);
            if (array_keys($data) !== array_values((array) ($manifest['table_order'] ?? []))) throw new RuntimeException('Data table order does not match the manifest.');
            foreach ((array) $config['tables'] as $table => $_) {
                if (!array_key_exists($table, $data) || count($data[$table]) !== (int) ($manifest['row_counts'][$table] ?? -1)) {
                    throw new RuntimeException("Export row count does not match manifest for {$table}.");
                }
            }

            $priorChecks = (int) $connection->selectOne('SELECT @@FOREIGN_KEY_CHECKS AS checks')->checks;
            $connection->statement('SET FOREIGN_KEY_CHECKS=0');
            $createdFiles = [];
            try {
                $connection->transaction(function () use ($connection, $manifest, $data, $package, &$createdFiles): void {
                    foreach ($manifest['table_order'] as $table) {
                        foreach (array_chunk((array) $data[$table], 250) as $batch) {
                            if ($batch !== []) $connection->table($table)->insert($batch);
                        }
                    }
                    $this->assertForeignKeysValid();
                    $this->copyFiles($package, (array) ($manifest['artifacts'] ?? []), $createdFiles);
                    foreach ((array) $manifest['row_counts'] as $table => $expected) {
                        $actual = (int) $connection->table($table)->count();
                        if ($actual !== (int) $expected) throw new RuntimeException("Post-import row count mismatch for {$table}: expected {$expected}, found {$actual}.");
                    }
                });
            } finally {
                $connection->statement('SET FOREIGN_KEY_CHECKS='.($priorChecks ? '1' : '0'));
            }
            $this->info('Agency handover imported and verified.');
            return self::SUCCESS;
        } catch (Throwable $e) {
            if (isset($createdFiles) && $createdFiles !== []) {
                try { Storage::disk(config('filesystems.default'))->delete($createdFiles); } catch (Throwable) { }
            }
            if ($priorChecks !== null) {
                try { $connection->statement('SET FOREIGN_KEY_CHECKS='.($priorChecks ? '1' : '0')); } catch (Throwable) { }
            }
            $this->error($e->getMessage());
            return self::FAILURE;
        }
    }

    private function assertEmptyTarget(): void
    {
        $database = DB::connection()->getDatabaseName();
        $tables = DB::select('SELECT TABLE_NAME AS name FROM information_schema.TABLES WHERE TABLE_SCHEMA = ?', [$database]);
        foreach ($tables as $row) {
            $table = $row->name;
            if ($table === 'migrations') continue;
            if ((int) DB::table($table)->count() > 0) throw new RuntimeException("Target database is not empty: {$table} contains rows.");
        }
    }

    private function copyFiles(string $package, array $artifacts, array &$createdFiles): void
    {
        $disk = Storage::disk(config('filesystems.default'));
        foreach ($artifacts as $relative => $_hash) {
            if (!str_starts_with($relative, 'files/')) continue;
            $storedPath = substr($relative, strlen('files/'));
            if (!$this->safeRelative($storedPath)) throw new RuntimeException('Unsafe workspace file path.');
            if ($disk->exists($storedPath)) throw new RuntimeException("Target storage already contains workspace file: {$storedPath}");
            $bytes = file_get_contents($package.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative));
            if (!$disk->put($storedPath, $bytes)) throw new RuntimeException("Unable to restore workspace file: {$storedPath}");
            $createdFiles[] = $storedPath;
            if (!hash_equals((string) $artifacts[$relative], hash('sha256', (string) $disk->get($storedPath)))) {
                throw new RuntimeException("Restored workspace file checksum mismatch: {$storedPath}");
            }
        }
    }

    /** MySQL does not retroactively validate rows inserted while checks are off. */
    private function assertForeignKeysValid(): void
    {
        $database = DB::connection()->getDatabaseName();
        $constraints = DB::select(
            'SELECT CONSTRAINT_NAME AS constraint_name, TABLE_NAME AS table_name, COLUMN_NAME AS column_name, '
            .'REFERENCED_TABLE_NAME AS referenced_table, REFERENCED_COLUMN_NAME AS referenced_column, ORDINAL_POSITION AS position '
            .'FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = ? AND REFERENCED_TABLE_NAME IS NOT NULL '
            .'ORDER BY TABLE_NAME, CONSTRAINT_NAME, ORDINAL_POSITION',
            [$database]
        );
        $groups = [];
        foreach ($constraints as $fk) {
            $key = $fk->table_name.'|'.$fk->constraint_name;
            $groups[$key]['table'] = $fk->table_name;
            $groups[$key]['referenced_table'] = $fk->referenced_table;
            $groups[$key]['local'][] = $fk->column_name;
            $groups[$key]['foreign'][] = $fk->referenced_column;
        }
        foreach ($groups as $fk) {
            $quote = fn (string $name): string => '`'.str_replace('`', '``', $name).'`';
            $local = array_map(fn ($column) => 'src.'.$quote($column), $fk['local']);
            $foreign = array_map(fn ($column) => 'dst.'.$quote($column), $fk['foreign']);
            $join = implode(' AND ', array_map(fn ($left, $right) => $left.' = '.$right, $local, $foreign));
            $notNull = implode(' AND ', array_map(fn ($column) => $column.' IS NOT NULL', $local));
            $sql = 'SELECT 1 FROM '.$quote($fk['table']).' src LEFT JOIN '.$quote($fk['referenced_table']).' dst ON '.$join
                .' WHERE '.$notNull.' AND dst.'.$quote($fk['foreign'][0]).' IS NULL LIMIT 1';
            if (DB::selectOne($sql)) throw new RuntimeException('Foreign key integrity check failed for '.$fk['table'].' -> '.$fk['referenced_table'].'.');
        }
    }

    private function safeRelative(string $path): bool
    {
        $path = str_replace('\\', '/', $path);
        return $path !== '' && !str_starts_with($path, '/') && !preg_match('/(^|\/)\.\.($|\/)/', $path);
    }
}
