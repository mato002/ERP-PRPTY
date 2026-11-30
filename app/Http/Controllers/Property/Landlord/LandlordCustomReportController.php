<?php

namespace App\Http\Controllers\Property\Landlord;

use App\Http\Controllers\Controller;
use App\Services\Property\LandlordPortalAccess;
use App\Services\Property\WorkspaceReportCatalog;
use App\Services\Property\WorkspaceSettlementReportService;
use App\Support\TabularExport;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class LandlordCustomReportController extends Controller
{
    private const ALLOWED_DATASETS = ['properties','units','tenants','leases','invoices','payments','water','maintenance','arrears_aging','landlord_settlements'];

    public function index(Request $request, WorkspaceReportCatalog $catalog, WorkspaceSettlementReportService $settlementReports): View|StreamedResponse
    {
        abort_unless(Schema::hasTable('pm_landlord_saved_reports') && Schema::hasTable('pm_landlord_report_runs'), 503, 'Run landlord report migrations first.');
        $user = $request->user();
        $propertyIds = LandlordPortalAccess::propertyIds($user)->map(fn ($id) => (int) $id)->all();
        $savedReports = DB::table('pm_landlord_saved_reports')->where('landlord_user_id', $user->id)->where('panel', 'custom')->orderBy('name')->get();
        $saved = null;
        if ($request->filled('saved_report')) {
            $saved = DB::table('pm_landlord_saved_reports')->where('id', (int) $request->query('saved_report'))->where('landlord_user_id', $user->id)->where('panel', 'custom')->first();
            abort_unless($saved, 404);
        }
        $input = $saved && ! $request->has('dataset') ? (array) json_decode((string) $saved->filters, true) : $request->query();
        if (! isset($input['dataset'])) $input = ['dataset' => 'units', 'fields' => ['property','unit','tenant','status','rent'], 'filters' => [], 'group_by' => '', 'measure' => '', 'aggregate' => ''];
        $definition = $catalog->normalize($input);
        abort_unless(in_array($definition['dataset'], self::ALLOWED_DATASETS, true), 403, 'This data source is not available in the landlord portal.');
        $datasets = array_intersect_key($catalog->datasets(), array_flip(self::ALLOWED_DATASETS));
        $exportFormat = $request->filled('export') || $request->filled('format') ? TabularExport::requestedFormat($request->query('export'), $request->query('format')) : null;
        $isSettlement = $definition['dataset'] === 'landlord_settlements';
        $query = $isSettlement ? null : $catalog->query($definition, null, $propertyIds);
        $computedRows = $isSettlement ? $settlementReports->rows($definition, null, $propertyIds, (int) $user->id) : null;
        $headers = $definition['aggregate'] !== ''
            ? [$datasets[$definition['dataset']]['fields'][$definition['group_by']]['label'], strtoupper($definition['aggregate']).($definition['aggregate'] === 'count' ? ' records' : ' '.$datasets[$definition['dataset']]['fields'][$definition['measure']]['label'])]
            : array_map(fn ($key) => $datasets[$definition['dataset']]['fields'][$key]['label'], $definition['fields']);

        DB::table('pm_landlord_report_runs')->insert([
            'landlord_user_id' => $user->id, 'saved_report_id' => $saved?->id, 'dataset' => $definition['dataset'],
            'action' => $exportFormat ? 'export' : 'view', 'format' => $exportFormat,
            'definition_summary' => json_encode(['fields' => $definition['fields'], 'group_by' => $definition['group_by'], 'aggregate' => $definition['aggregate'], 'measure' => $definition['measure']], JSON_THROW_ON_ERROR),
            'filters_summary' => json_encode(array_map(fn ($filter) => ['field' => $filter['field'], 'operator' => $filter['operator']], $definition['filters']), JSON_THROW_ON_ERROR),
            'ip_address' => $request->ip(), 'created_at' => now(),
        ]);

        if ($exportFormat) {
            return TabularExport::stream('landlord-custom-report', $headers, function () use ($query, $computedRows, $isSettlement, $definition): iterable {
                $rows = $isSettlement ? $computedRows : (clone $query)->cursor();
                foreach ($rows as $row) {
                    $row = (array) $row;
                    yield $definition['aggregate'] !== '' ? [$row['group_value'] ?? '', $row['aggregate_value'] ?? 0] : array_map(fn ($field) => $row[$field] ?? null, $definition['fields']);
                }
            }, $exportFormat, ['title' => $saved->name ?? 'Landlord custom report']);
        }

        $perPage = 50;
        if ($isSettlement) {
            $page = max(1, (int) $request->query('page', 1));
            $slice = $computedRows->forPage($page, $perPage)->values();
            $paginator = new LengthAwarePaginator($slice, $computedRows->count(), $perPage, $page, ['path' => $request->url(), 'query' => $request->query()]);
            $rows = $slice->map(fn ($row) => $definition['aggregate'] !== '' ? [$row['group_value'], $row['aggregate_value']] : array_map(fn ($field) => $row[$field] ?? null, $definition['fields']))->all();
        } else {
            $paginator = $query->paginate($perPage)->withQueryString();
            $rows = collect($paginator->items())->map(fn ($row) => array_values((array) $row))->all();
        }
        $filterSlots = array_pad($definition['filters'], 3, ['field' => '', 'operator' => '=', 'value' => '']);
        return property_view('property.landlord.reports.custom', compact('datasets','definition','savedReports','saved','headers','paginator','rows','filterSlots'));
    }

    public function store(Request $request, WorkspaceReportCatalog $catalog): \Illuminate\Http\RedirectResponse
    {
        $data = $request->validate(['name' => ['required','string','max:120'], 'definition' => ['required','json','max:12000'], 'saved_id' => ['nullable','integer']]);
        $definition = $catalog->normalize((array) json_decode($data['definition'], true));
        abort_unless(in_array($definition['dataset'], self::ALLOWED_DATASETS, true), 403);
        $userId = (int) $request->user()->id;
        $savedId = (int) ($data['saved_id'] ?? 0);
        if ($savedId > 0) {
            $exists = DB::table('pm_landlord_saved_reports')->where('id', $savedId)->where('landlord_user_id', $userId)->where('panel', 'custom')->exists();
            abort_unless($exists, 404);
            DB::table('pm_landlord_saved_reports')->where('id', $savedId)->where('landlord_user_id', $userId)->update(['name' => trim($data['name']), 'filters' => json_encode($definition, JSON_THROW_ON_ERROR), 'updated_at' => now()]);
        } else {
            $savedId = DB::table('pm_landlord_saved_reports')->insertGetId(['landlord_user_id' => $userId, 'name' => trim($data['name']), 'panel' => 'custom', 'filters' => json_encode($definition, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()]);
        }
        return redirect()->route('property.landlord.reports.custom', ['saved_report' => $savedId])->with('success', 'Custom report saved to your private landlord account.');
    }
}
