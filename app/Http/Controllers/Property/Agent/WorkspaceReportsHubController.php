<?php

namespace App\Http\Controllers\Property\Agent;

use App\Http\Controllers\Controller;
use App\Models\PmFieldOfficer;
use App\Services\Property\WorkspaceReportCatalog;
use App\Support\TabularExport;
use App\Services\Property\DefaultWorkspaceReportsSeeder;
use App\Models\Concerns\AgentWorkspaceScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WorkspaceReportsHubController extends Controller
{
    public function index(Request $request, WorkspaceReportCatalog $catalog): View
    {
        if ($request->user()->isFieldOfficerOrCaretakerStaff()) {
            return property_view('property.agent.reports.field_hub', [
                'reports' => [
                    ['key' => 'collections', 'title' => 'Shift collection & handover', 'description' => 'Today or this week, grouped by M-Pesa and cash, with the staff recorder.'],
                    ['key' => 'water', 'title' => 'Water meter readings', 'description' => 'Previous and current readings, consumption, estimates, resets and anomalies.'],
                    ['key' => 'daily-ops', 'title' => 'Daily arrears & move-out checklist', 'description' => 'Overdue tenant balances and open repair work for assigned properties.'],
                ],
            ]);
        }

        $templates = collect($catalog->starterTemplates())->filter(fn (array $template) => array_key_exists($template['dataset'], $catalog->datasets()))->map(function (array $template): array {
            $query = http_build_query(['dataset' => $template['dataset'], 'fields' => $template['fields'], 'filters' => $template['filters'] ?? []]);
            return $template + ['run_url' => route('property.reports.builder').'?'.$query, 'csv_url' => route('property.reports.builder').'?'.$query.'&export=csv'];
        });
        if (Schema::hasTable('pm_saved_report_definitions')) {
            app(DefaultWorkspaceReportsSeeder::class)->seedFor(AgentWorkspaceScope::ownerIdForNewRecord(), (int) $request->user()->id, $catalog);
        }

        return property_view('property.agent.reports.hub', [
            'templates' => $templates,
            'standardReports' => [
                ['label' => 'Monthly owner settlement & net payout', 'route' => 'property.accounting.payables.landlord_settlements'],
                ['label' => 'Tenant statements', 'route' => 'property.reports.tenant.statements'],
                ['label' => 'Lease expiry', 'route' => 'property.reports.leases.expiry'],
                ['label' => 'General ledger', 'route' => 'property.accounting.reports.general_ledger'],
                ['label' => 'Service charge budget', 'route' => 'property.accounting.reports.service_charge_budget'],
            ],
        ]);
    }

    public function fieldReport(Request $request, ?string $report = null): View|StreamedResponse
    {
        abort_unless($request->user()->isFieldOfficerOrCaretakerStaff(), 403);
        $officerIds = PmFieldOfficer::query()->where('user_id', $request->user()->id)->where('portal_access', true)->pluck('id');
        $propertyIds = $officerIds->isEmpty() ? collect() : DB::table('properties')->whereIn('field_officer_id', $officerIds)->pluck('id');
        $report = in_array($report, ['collections', 'water', 'daily-ops'], true) ? $report : 'collections';
        $period = $request->query('period', 'today') === 'week' ? 'week' : 'today';
        $from = $period === 'week' ? now()->startOfWeek() : now()->startOfDay();
        $to = now()->endOfDay();
        $format = $request->filled('export') ? TabularExport::requestedFormat($request->query('export')) : null;
        $rows = collect();
        $arrears = collect();
        $jobs = collect();
        $moveouts = collect();
        $totals = ['mpesa' => 0.0, 'cash' => 0.0, 'other' => 0.0];

        if ($propertyIds->isNotEmpty() && $report === 'collections' && Schema::hasTable('pm_payments')) {
            $query = DB::table('pm_payments as pay')
                ->join('pm_tenants as t', 't.id', '=', 'pay.pm_tenant_id')
                ->leftJoin('users as actor', function ($join): void {
                    $join->on('actor.id', '=', DB::raw("COALESCE(JSON_UNQUOTE(JSON_EXTRACT(pay.meta, '$.recorded_by_user_id')), JSON_UNQUOTE(JSON_EXTRACT(pay.meta, '$.created_by_user_id')))"));
                })
                ->where('pay.status', 'completed')->whereBetween('pay.paid_at', [$from, $to])
                ->whereExists(function ($sub) use ($propertyIds): void {
                    $sub->selectRaw('1')->from('pm_payment_allocations as a')->join('pm_invoices as i', 'i.id', '=', 'a.pm_invoice_id')->join('property_units as u', 'u.id', '=', 'i.property_unit_id')->whereColumn('a.pm_payment_id', 'pay.id')->whereIn('u.property_id', $propertyIds);
                })
                ->select(['pay.id', 'pay.paid_at', 'pay.created_at', 'pay.channel', 'pay.amount', 'pay.external_ref', 'pay.meta as payment_meta', 't.name as tenant', 'actor.name as recorded_by'])
                ->orderByDesc('pay.paid_at');
            $rows = $query->get();
            foreach ($rows as $row) {
                $paymentMeta = is_array($row->payment_meta) ? $row->payment_meta : (array) json_decode((string) $row->payment_meta, true);
                $channel = strtolower((string) $row->channel);
                $key = str_contains($channel, 'mpesa') || str_contains($channel, 'm-pesa') ? 'mpesa' : (str_contains($channel, 'cash') ? 'cash' : 'other');
                $totals[$key] += (float) $row->amount;
                $row->channel_group = strtoupper($key === 'mpesa' ? 'M-PESA' : $key);
                $row->recorded_by = $row->recorded_by ?: ($paymentMeta['recorded_by_name'] ?? null) ?: (match ((string) ($paymentMeta['recorded_by_status'] ?? '')) {
                    'legacy_unattributed' => 'Legacy record — recorder was not captured',
                    'unattributed' => 'Recorder not captured',
                    default => ! empty($paymentMeta['source']) ? 'Imported from '.(string) $paymentMeta['source'].' — original recorder unavailable' : 'Recorder not captured',
                });
            }
        } elseif ($propertyIds->isNotEmpty() && $report === 'water' && Schema::hasTable('pm_water_readings')) {
            $rows = DB::table('pm_water_readings as wr')->join('property_units as u', 'u.id', '=', 'wr.property_unit_id')->join('properties as p', 'p.id', '=', 'u.property_id')
                ->whereIn('p.id', $propertyIds)->whereBetween('wr.billing_month', [$from->format('Y-m'), $to->format('Y-m')])
                ->select(['wr.property_unit_id', 'wr.billing_month', 'p.name as property', 'u.label as unit', 'wr.previous_reading', 'wr.current_reading', 'wr.units_used', 'wr.is_estimated', 'wr.is_meter_reset', 'wr.notes'])
                ->orderByDesc('wr.billing_month')->orderBy('p.name')->orderBy('u.label')->get();
            $unitIds = DB::table('property_units as u')->join('properties as p', 'p.id', '=', 'u.property_id')->whereIn('p.id', $propertyIds)->pluck('u.id');
            $history = Schema::hasColumn('pm_water_readings', 'is_estimated') && Schema::hasColumn('pm_water_readings', 'is_meter_reset')
                ? DB::table('pm_water_readings')->whereIn('property_unit_id', $unitIds)->where('billing_month', '<', $from->format('Y-m'))->where('is_estimated', false)->where('is_meter_reset', false)->where('units_used', '>=', 0)->orderByDesc('billing_month')->get(['property_unit_id', 'units_used', 'billing_month'])->groupBy('property_unit_id')
                : collect();
            $rows = $rows->map(function ($row) use ($history) {
                    $baselineReadings = $history->get((int) $row->property_unit_id, collect())->take(6);
                    $baseline = (float) $baselineReadings->avg('units_used');
                    $row->baseline_count = $baselineReadings->count();
                    $row->baseline_usage = $baselineReadings->isNotEmpty() ? round($baseline, 2) : null;
                    $row->anomaly = $row->is_meter_reset ? 'Meter reset' : ($row->is_estimated ? 'Estimated reading' : ($row->baseline_count >= 3 && $baseline > 0 && (float) $row->units_used >= max($baseline * 2, $baseline + 10) ? 'Usage above 2× unit baseline' : '—'));
                    return $row;
                });
        } elseif ($propertyIds->isNotEmpty() && $report === 'daily-ops') {
            $arrears = DB::table('pm_invoices as i')->join('property_units as u', 'u.id', '=', 'i.property_unit_id')->join('properties as p', 'p.id', '=', 'u.property_id')->join('pm_tenants as t', 't.id', '=', 'i.pm_tenant_id')
                ->whereIn('p.id', $propertyIds)->whereDate('i.due_date', '<', today())->whereRaw('GREATEST(COALESCE(i.balance_due, i.amount - i.amount_paid - COALESCE(i.written_off_amount, 0) - COALESCE(i.credited_amount, 0)), 0) > 0')->whereNotIn('i.status', ['void', 'cancelled', 'draft'])
                ->select(['p.name as property', 'u.label as unit', 't.name as tenant', 't.phone', 'i.invoice_no', 'i.due_date'])->selectRaw('GREATEST(COALESCE(i.balance_due, i.amount - i.amount_paid - COALESCE(i.written_off_amount, 0) - COALESCE(i.credited_amount, 0)), 0) as balance')->selectRaw('DATEDIFF(CURDATE(), i.due_date) as days_overdue')->orderByDesc('days_overdue')->get();
            $jobs = DB::table('pm_maintenance_requests as r')->join('property_units as u', 'u.id', '=', 'r.property_unit_id')->join('properties as p', 'p.id', '=', 'u.property_id')->leftJoin('pm_maintenance_jobs as j', 'j.pm_maintenance_request_id', '=', 'r.id')
                ->whereIn('p.id', $propertyIds)->whereNotIn('r.status', ['completed', 'closed', 'cancelled'])
                ->select(['p.name as property', 'u.label as unit', 'r.category', 'r.urgency', 'r.status', 'r.created_at', 'j.status as job_status'])->orderBy('r.created_at')->get();
            if (Schema::hasTable('pm_tenant_moveout_cases')) {
                $moveouts = DB::table('pm_tenant_moveout_cases as m')->join('pm_leases as l', 'l.id', '=', 'm.pm_lease_id')->join('pm_tenants as t', 't.id', '=', 'm.pm_tenant_id')->leftJoin('property_units as u', 'u.id', '=', 'm.property_unit_id')->join('pm_lease_unit as lu', 'lu.pm_lease_id', '=', 'm.pm_lease_id')->join('property_units as lease_unit', 'lease_unit.id', '=', 'lu.property_unit_id')->join('properties as p', 'p.id', '=', 'lease_unit.property_id')
                    ->whereIn('p.id', $propertyIds)->whereIn('m.status', ['open', 'in_progress', 'pending'])->whereDate('m.vacate_on', '<=', now()->addDays(30)->toDateString())
                    ->select(['p.name as property', 'u.label as unit', 't.name as tenant', 'm.notice_received_on', 'm.vacate_on', 'm.status'])->distinct()->orderBy('m.vacate_on')->get();
            }
        }

        if ($format) {
            $headers = match ($report) { 'water' => ['Billing month','Property','Unit','Previous','Current','Usage','Prior average','Anomaly'], 'daily-ops' => ['Work type','Property','Unit','Tenant / issue','Due date / status','Balance / detail'], default => ['Paid at','Tenant','Channel','Amount','Reference','Recorded by'] };
            return TabularExport::stream('caretaker-'.$report, $headers, function () use ($rows, $arrears, $jobs, $moveouts, $report): iterable {
                if ($report === 'water') foreach ($rows as $row) yield [$row->billing_month,$row->property,$row->unit,$row->previous_reading,$row->current_reading,$row->units_used,$row->baseline_usage,$row->anomaly];
                elseif ($report === 'daily-ops') { foreach ($arrears as $row) yield ['Arrears',$row->property,$row->unit,$row->tenant,$row->due_date,$row->balance]; foreach ($jobs as $row) yield ['Maintenance',$row->property,$row->unit,$row->category,$row->job_status ?: $row->status,$row->urgency]; foreach ($moveouts as $row) yield ['Move-out',$row->property,$row->unit ?: 'Multiple units',$row->tenant,$row->vacate_on,$row->status]; }
                elseif ($report === 'daily-ops') { foreach ($moveouts as $row) yield [$row->property,$row->unit ?: 'Multiple units',$row->tenant,$row->vacate_on,'Move-out: '.$row->status]; }
                else foreach ($rows as $row) yield [$row->paid_at,$row->tenant,$row->channel_group,$row->amount,$row->external_ref,$row->recorded_by];
            }, $format, ['title' => 'Caretaker '.$report.' report']);
        }

        return property_view('property.agent.reports.field_report', compact('report', 'period', 'rows', 'arrears', 'jobs', 'moveouts', 'totals', 'propertyIds'));
    }
}
