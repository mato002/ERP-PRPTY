<?php

namespace App\Console\Commands;

use App\Support\AgencyWorkspaceHandover;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class AgencyExportCommand extends Command
{
    protected $signature = 'agency:export {agent : Workspace agent_user_id} {--output= : Optional export directory}';
    protected $description = 'Create a manifest-driven MySQL handover package for one agency workspace.';

    public function handle(AgencyWorkspaceHandover $handover): int
    {
        try {
            $agentId = (int) $this->argument('agent');
            $config = $handover->manifest($agentId);
            $rows = $handover->rows($config, $agentId);
            $stamp = now()->format('Ymd_His');
            $directory = $this->option('output') ?: storage_path("app/exports/agency_{$agentId}_{$stamp}");
            if (file_exists($directory)) throw new RuntimeException('Output directory already exists.');
            if (! mkdir($directory, 0775, true) && ! is_dir($directory)) throw new RuntimeException('Unable to create export directory.');

            $files = [];
            foreach ((array) $config['tables'] as $table => $definition) {
                $file = $definition['files']['path_column'] ?? null;
                if (!$file) continue;
                foreach ($rows[$table] as $row) {
                    $sourcePath = trim((string) ($row[$file] ?? ''));
                    if ($sourcePath === '') continue;
                    $normalized = str_replace('\\', '/', $sourcePath);
                    if (str_starts_with($normalized, '/') || preg_match('/(^|\/)\.\.($|\/)/', $normalized)) {
                        throw new RuntimeException("Unsafe stored file path in {$table}: {$sourcePath}");
                    }
                    $disk = Storage::disk(config('filesystems.default'));
                    if (!$disk->exists($normalized)) throw new RuntimeException("Referenced workspace file is missing: {$normalized}");
                    $targetRelative = 'files/'.$normalized;
                    $target = $directory.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $targetRelative);
                    if (!is_dir(dirname($target))) mkdir(dirname($target), 0775, true);
                    file_put_contents($target, $disk->get($normalized));
                    $files[$targetRelative] = hash_file('sha256', $target);
                }
            }

            $dataPath = $directory.DIRECTORY_SEPARATOR.'data.json';
            file_put_contents($dataPath, json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
            $sqlPath = $directory.DIRECTORY_SEPARATOR.'dump.sql';
            file_put_contents($sqlPath, $this->sql($rows));
            $artifacts = [
                'data.json' => hash_file('sha256', $dataPath),
                'dump.sql' => hash_file('sha256', $sqlPath),
            ] + $files;
            $manifest = [
                'format_version' => 1,
                'agent_user_id' => $agentId,
                'created_at' => now()->toIso8601String(),
                'schema' => ['latest_migration' => $handover->latestMigration()],
                'table_order' => array_keys($rows),
                'classifications' => (array) ($config['classifications'] ?? []),
                'row_counts' => array_map('count', $rows),
                'artifacts' => $artifacts,
            ];
            file_put_contents($directory.DIRECTORY_SEPARATOR.'manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
            $this->info("Agency export created: {$directory}");
            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }
    }

    private function sql(array $rows): string
    {
        $pdo = \DB::connection()->getPdo();
        $sql = "-- Agency workspace handover; preserve explicit numeric IDs.\n";
        $sql .= "SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0;\nSET @OLD_SQL_MODE=@@SQL_MODE;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n";
        foreach ($rows as $table => $tableRows) {
            if ($tableRows === []) continue;
            $columns = array_keys($tableRows[0]);
            $quotedColumns = implode(', ', array_map(fn ($c) => '`'.str_replace('`', '``', $c).'`', $columns));
            foreach (array_chunk($tableRows, 250) as $chunk) {
                $values = [];
                foreach ($chunk as $row) {
                    $values[] = '('.implode(', ', array_map(function ($value) use ($pdo) {
                        if ($value === null) return 'NULL';
                        if (is_bool($value)) return $value ? '1' : '0';
                        return $pdo->quote((string) $value);
                    }, array_values($row))).')';
                }
                $sql .= 'INSERT INTO `'.str_replace('`', '``', $table).'` ('.$quotedColumns.") VALUES\n".implode(",\n", $values).";\n";
            }
        }
        $sql .= "SET SQL_MODE=@OLD_SQL_MODE;\nSET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS;\n";
        return $sql;
    }
}
