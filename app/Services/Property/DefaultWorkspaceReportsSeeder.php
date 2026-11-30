<?php

namespace App\Services\Property;

use Illuminate\Support\Facades\DB;

final class DefaultWorkspaceReportsSeeder
{
    public function seedFor(int $workspaceId, int $creatorId, ?WorkspaceReportCatalog $catalog = null): void
    {
        if ($workspaceId <= 0 || ! \Illuminate\Support\Facades\Schema::hasTable('pm_saved_report_definitions')) return;
        $catalog ??= app(WorkspaceReportCatalog::class);
        foreach ($catalog->starterTemplates() as $template) {
            if (! array_key_exists($template['dataset'], $catalog->datasets())) continue;
            $name = 'Starter · '.$template['name'];
            $existing = DB::table('pm_saved_report_definitions')->where('agent_user_id', $workspaceId)->where('name', $name)->first();
            $payload = [
                'agent_user_id' => $workspaceId,
                'user_id' => $creatorId,
                'name' => $name,
                'definition' => json_encode(['dataset' => $template['dataset'], 'fields' => $template['fields'], 'filters' => $template['filters'] ?? [], 'group_by' => '', 'measure' => '', 'aggregate' => ''], JSON_THROW_ON_ERROR),
                'updated_at' => now(),
            ];
            if ($existing) DB::table('pm_saved_report_definitions')->where('id', $existing->id)->update(['definition' => $payload['definition'], 'updated_at' => now()]);
            else DB::table('pm_saved_report_definitions')->insert($payload + ['created_at' => now()]);
        }
    }
}
