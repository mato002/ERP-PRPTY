<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class CheckPropertyWorkspaceExportManifest extends Command
{
    protected $signature = 'property:workspace-export-manifest-check {migration : Migration file path relative to the project root}';

    protected $description = 'Require every newly created property table to be registered or explicitly classified in the workspace export manifest.';

    public function handle(): int
    {
        $relativePath = (string) $this->argument('migration');
        $migrationPath = base_path($relativePath);
        $rootPath = realpath(base_path());
        $resolvedPath = realpath($migrationPath);

        if (! $resolvedPath || ! $rootPath || ! str_starts_with($resolvedPath, $rootPath.DIRECTORY_SEPARATOR)) {
            $this->error('Migration file must exist inside the project.');

            return self::FAILURE;
        }

        $contents = file_get_contents($resolvedPath);
        if (! is_string($contents)) {
            $this->error('Could not read migration file.');

            return self::FAILURE;
        }

        preg_match_all('/Schema::create\s*\(\s*[\'\"]([^\'\"]+)[\'\"]/i', $contents, $matches);
        $createdTables = array_values(array_unique($matches[1] ?? []));
        if ($createdTables === []) {
            $this->info('No Schema::create tables found in this migration.');

            return self::SUCCESS;
        }

        $manifest = (array) config('property_workspace_export');
        $registered = array_keys((array) ($manifest['tables'] ?? []));
        $classified = (array) ($manifest['classifications'] ?? []);
        $missing = [];

        foreach ($createdTables as $table) {
            if (in_array($table, $registered, true)) {
                continue;
            }

            if (in_array($classified[$table] ?? null, ['platform_global', 'excluded'], true)) {
                continue;
            }

            $missing[] = $table;
        }

        if ($missing !== []) {
            $this->error('Register or explicitly classify these new tables in config/property_workspace_export.php: '.implode(', ', $missing));

            return self::FAILURE;
        }

        $this->info('All new tables are registered or explicitly classified.');

        return self::SUCCESS;
    }
}
