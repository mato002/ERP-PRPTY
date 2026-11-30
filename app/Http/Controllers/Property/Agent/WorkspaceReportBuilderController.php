<?php

namespace App\Http\Controllers\Property\Agent;

use App\Http\Controllers\Controller;
use App\Models\Concerns\AgentWorkspaceScope;
use App\Services\Property\WorkspaceReportCatalog;
use App\Services\Property\WorkspaceSettlementReportService;
use App\Services\Property\DefaultWorkspaceReportsSeeder;
use App\Support\TabularExport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WorkspaceReportBuilderController extends Controller
{
    public function index(Request $request, WorkspaceReportCatalog $catalog): View|StreamedResponse
    {
        abort_unless(! $request->user()->isFieldOfficerOrCaretakerStaff(), 403, 'The custom report builder is restricted to office staff.');
        abort_unless(Schema::hasTable('pm_saved_report_definitions') && Schema::hasTable('pm_report_builder_runs'), 503, 'Run the saved-report migration first.');
        $ownerId = AgentWorkspaceScope::ownerIdForNewRecord();
        app(DefaultWorkspaceReportsSeeder::class)->seedFor($ownerId, (int) $request->user()->id, $catalog);
        $savedReports = DB::table('pm_saved_report_definitions')->where('agent_user_id', $ownerId)->orderBy('name')->get();
        $saved = null;
        if ($request->filled('saved')) {
            $saved = DB::table('pm_saved_report_definitions')->where('agent_user_id', $ownerId)->where('id', (int) $request->query('saved'))->first();
            abort_unless($saved, 404);
        }
        $input = $saved && ! $request->has('dataset') ? (array) json_decode((string) $saved->definition, true) : $request->query();
        $definition = $catalog->normalize($input);
        $exportFormat = $request->filled('export') || $request->filled('format') ? TabularExport::requestedFormat($request->query('export'), $request->query('format')) : null;
        DB::table('pm_report_builder_runs')->insert([
            'agent_user_id' => $ownerId, 'user_id' => $request->user()->id, 'saved_report_id' => $saved?->id,
            'dataset' => $definition['dataset'], 'action' => $exportFormat ? 'export' : 'view', 'format' => $exportFormat,
            'definition_summary' => json_encode(['fields' => $definition['fields'], 'filter_fields' => array_map(fn ($filter) => ['field' => $filter['field'], 'operator' => $filter['operator']], $definition['filters']), 'group_by' => $definition['group_by'], 'aggregate' => $definition['aggregate'], 'measure' => $definition['measure']], JSON_THROW_ON_ERROR),
            'filters_summary' => json_encode($this->safeFilterSummary($definition), JSON_THROW_ON_ERROR),
            'ip_address' => $request->ip(), 'created_at' => now(),
        ]);
        $datasets = $catalog->datasets();
        $isSettlement = $definition['dataset'] === 'landlord_settlements';
        $query = $isSettlement ? null : $catalog->query($definition);
        $computedRows = $isSettlement ? app(WorkspaceSettlementReportService::class)->rows($definition, AgentWorkspaceScope::workspaceOwnerIds()) : null;
        $headers = $definition['aggregate'] !== ''
            ? [$datasets[$definition['dataset']]['fields'][$definition['group_by']]['label'], strtoupper($definition['aggregate']).($definition['aggregate'] === 'count' ? ' records' : ' '.$datasets[$definition['dataset']]['fields'][$definition['measure']]['label'])]
            : array_map(fn ($key) => $datasets[$definition['dataset']]['fields'][$key]['label'], $definition['fields']);
        if ($exportFormat) {
            return TabularExport::stream('custom-property-report', $headers, function () use ($query, $computedRows, $isSettlement, $definition): iterable {
                $rows = $isSettlement ? $computedRows : (clone $query)->cursor();
                foreach ($rows as $row) yield $definition['aggregate'] !== '' ? [$row['group_value'] ?? '', $row['aggregate_value'] ?? 0] : array_map(fn ($field) => is_array($row) ? ($row[$field] ?? null) : ($row->{$field} ?? null), $definition['fields']);
            }, $exportFormat, ['title' => $saved->name ?? 'Custom property report']);
        }
        if ($isSettlement) {
            $page = max(1, (int) $request->query('page', 1));
            $slice = $computedRows->forPage($page, 50)->values();
            $paginator = new LengthAwarePaginator($slice, $computedRows->count(), 50, $page, ['path' => $request->url(), 'query' => $request->query()]);
            $rows = $slice->map(fn (array $row) => $definition['aggregate'] !== '' ? [$row['group_value'], $row['aggregate_value']] : array_map(fn ($field) => $row[$field] ?? null, $definition['fields']))->all();
        } else {
            $paginator = $query->paginate(50)->withQueryString();
            $rows = collect($paginator->items())->map(fn ($row) => array_values((array) $row))->all();
        }
        $filterSlots = array_pad($definition['filters'], 3, ['field' => '', 'operator' => '=', 'value' => '']);
        return property_view('property.agent.reports.builder', compact('datasets', 'definition', 'savedReports', 'saved', 'headers', 'paginator', 'rows', 'filterSlots'));
    }

    public function store(Request $request, WorkspaceReportCatalog $catalog): RedirectResponse
    {
        abort_unless(! $request->user()->isFieldOfficerOrCaretakerStaff(), 403, 'The custom report builder is restricted to office staff.');
        abort_unless(Schema::hasTable('pm_saved_report_definitions') && Schema::hasTable('pm_report_builder_runs'), 503);
        $data = $request->validate(['name' => ['required','string','max:120'], 'definition' => ['required','json','max:12000'], 'saved_id' => ['nullable','integer']]);
        $definition = $catalog->normalize((array) json_decode($data['definition'], true));
        $ownerId = AgentWorkspaceScope::ownerIdForNewRecord();
        $payload = [
            'agent_user_id' => AgentWorkspaceScope::ownerIdForNewRecord(), 'user_id' => $request->user()->id,
            'name' => trim($data['name']), 'definition' => json_encode($definition, JSON_THROW_ON_ERROR),
            'updated_at' => now(),
        ];
        $savedId = (int) ($data['saved_id'] ?? 0);
        if ($savedId > 0) {
            $exists = DB::table('pm_saved_report_definitions')->where('agent_user_id', $ownerId)->where('id', $savedId)->exists();
            abort_unless($exists, 404);
            DB::table('pm_saved_report_definitions')->where('agent_user_id', $ownerId)->where('id', $savedId)->update($payload);
            $id = $savedId;
        } else {
            $id = DB::table('pm_saved_report_definitions')->insertGetId($payload + ['created_at' => now()]);
        }
        return redirect()->route('property.reports.builder', ['saved' => $id])->with('success', 'Report saved for this agency workspace.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        abort_unless(! $request->user()->isFieldOfficerOrCaretakerStaff(), 403, 'The custom report builder is restricted to office staff.');
        abort_unless(Schema::hasTable('pm_saved_report_definitions') && Schema::hasTable('pm_report_builder_runs'), 503);
        $data = $request->validate(['id' => ['required','integer']]);
        if (Schema::hasTable('pm_scheduled_reports')) {
            DB::table('pm_scheduled_reports')->where('agent_user_id', AgentWorkspaceScope::ownerIdForNewRecord())->where('saved_report_id', $data['id'])->delete();
        }
        $deleted = DB::table('pm_saved_report_definitions')->where('agent_user_id', AgentWorkspaceScope::ownerIdForNewRecord())->where('id', $data['id'])->delete();
        abort_unless($deleted, 404);
        return redirect()->route('property.reports.builder')->with('success', 'Saved report removed.');
    }

    public function history(Request $request): View
    {
        abort_unless(! $request->user()->isFieldOfficerOrCaretakerStaff(), 403);
        abort_unless(Schema::hasTable('pm_report_builder_runs'), 503, 'Run the saved-report migration first.');
        $runs = DB::table('pm_report_builder_runs as r')->leftJoin('users as u', 'u.id', '=', 'r.user_id')
            ->where('r.agent_user_id', AgentWorkspaceScope::ownerIdForNewRecord())
            ->orderByDesc('r.created_at')->select(['r.*', 'u.name as run_by'])->paginate(30)->withQueryString();
        $schedules = Schema::hasTable('pm_scheduled_reports')
            ? DB::table('pm_scheduled_reports as s')->join('pm_saved_report_definitions as d', function ($join): void { $join->on('d.id', '=', 's.saved_report_id')->on('d.agent_user_id', '=', 's.agent_user_id'); })
                ->where('s.agent_user_id', AgentWorkspaceScope::ownerIdForNewRecord())->orderBy('s.next_run_at')->get(['s.*', 'd.name as report_name'])
            : collect();
        return property_view('property.agent.reports.history', compact('runs', 'schedules'));
    }

    public function storeSchedule(Request $request): RedirectResponse
    {
        abort_unless(! $request->user()->isFieldOfficerOrCaretakerStaff(), 403);
        abort_unless(Schema::hasTable('pm_scheduled_reports') && Schema::hasTable('pm_saved_report_definitions'), 503, 'Scheduled report migration is not installed.');
        $data = $request->validate(['saved_report_id' => ['required','integer'], 'frequency' => ['required','in:daily,weekly,monthly']]);
        $ownerId = AgentWorkspaceScope::ownerIdForNewRecord();
        $saved = DB::table('pm_saved_report_definitions')->where('agent_user_id', $ownerId)->where('id', $data['saved_report_id'])->first();
        abort_unless($saved, 404);
        $email = strtolower(trim((string) $request->user()->email));
        abort_if($email === '', 422, 'Add an email address to your profile before scheduling report delivery.');
        $next = match ($data['frequency']) {
            'daily' => now()->addDay()->startOfHour(),
            'weekly' => now()->addWeek()->startOfHour(),
            default => now()->addMonth()->startOfHour(),
        };
        DB::table('pm_scheduled_reports')->updateOrInsert(
            ['agent_user_id' => $ownerId, 'saved_report_id' => (int) $saved->id, 'user_id' => (int) $request->user()->id],
            ['frequency' => $data['frequency'], 'recipient_email' => $email, 'active' => true, 'next_run_at' => $next, 'last_status' => null, 'last_error' => null, 'updated_at' => now(), 'created_at' => now()],
        );
        return redirect()->route('property.reports.history')->with('success', 'Scheduled report delivery to your profile email.');
    }

    public function destroySchedule(Request $request): RedirectResponse
    {
        abort_unless(! $request->user()->isFieldOfficerOrCaretakerStaff(), 403);
        abort_unless(Schema::hasTable('pm_scheduled_reports'), 503);
        $data = $request->validate(['id' => ['required','integer']]);
        $deleted = DB::table('pm_scheduled_reports')->where('agent_user_id', AgentWorkspaceScope::ownerIdForNewRecord())->where('id', $data['id'])->delete();
        abort_unless($deleted, 404);
        return redirect()->route('property.reports.history')->with('success', 'Scheduled report removed.');
    }

    /** Keep audit context useful without persisting arbitrary tenant or financial filter values. */
    private function safeFilterSummary(array $definition): array
    {
        $safe = ['dataset_key' => $definition['dataset']];
        foreach ($definition['filters'] as $filter) {
            if ($filter['field'] === 'property_id' && ctype_digit((string) $filter['value'])) {
                $propertyId = (int) $filter['value'];
                $owned = DB::table('properties')->where('id', $propertyId)->whereIn('agent_user_id', AgentWorkspaceScope::workspaceOwnerIds())->exists();
                if ($owned) $safe['property_id'] = $propertyId;
            }
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $filter['value']) && $filter['operator'] === '>=') $safe['date_from'] = $filter['value'];
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $filter['value']) && $filter['operator'] === '<=') $safe['date_to'] = $filter['value'];
        }
        return $safe;
    }
}
