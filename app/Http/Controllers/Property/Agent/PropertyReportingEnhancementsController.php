<?php

namespace App\Http\Controllers\Property\Agent;

use App\Http\Controllers\Controller;
use App\Models\AccountingChartAccount;
use App\Models\Concerns\AgentWorkspaceScope;
use App\Models\PmLease;
use App\Models\Property;
use App\Services\Property\PropertyMoney;
use App\Support\TabularExport;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\Http\RedirectResponse;

class PropertyReportingEnhancementsController extends Controller
{
    public function serviceChargeBudget(Request $request): View|StreamedResponse
    {
        abort_unless(Schema::hasTable('pm_property_service_charge_budgets') && Schema::hasTable('pm_property_reserve_transactions'), 503, 'Run the service-charge budget migration first.');
        $ownerIds = AgentWorkspaceScope::workspaceOwnerIds();
        $propertyId = max(0, (int) $request->query('property_id', 0));
        $year = (int) $request->query('year', now()->year);
        abort_if($year < 2000 || $year > 2200, 422, 'Choose a valid fiscal year.');
        $properties = Property::query()->orderBy('name')->get(['id', 'name']);
        abort_if($propertyId > 0 && ! $properties->contains('id', $propertyId), 404);
        $propertyIds = $propertyId > 0 ? [$propertyId] : $properties->pluck('id')->map(fn ($id) => (int) $id)->all();

        $budgets = DB::table('pm_property_service_charge_budgets as b')->join('properties as p', 'p.id', '=', 'b.property_id')
            ->where('b.fiscal_year', $year)->whereIn('b.property_id', $propertyIds)->when($ownerIds !== [], fn ($q) => $q->whereIn('p.agent_user_id', $ownerIds))
            ->select('b.*', 'p.name as property_name')->orderBy('p.name')->orderBy('b.category')->get();
        $reserve = DB::table('pm_property_reserve_transactions as r')->join('properties as p', 'p.id', '=', 'r.property_id')
            ->whereIn('r.property_id', $propertyIds)->when($ownerIds !== [], fn ($q) => $q->whereIn('p.agent_user_id', $ownerIds))
            ->select('r.*', 'p.name as property_name')->orderByDesc('r.transacted_at')->orderByDesc('r.id')->get();
        $invoices = DB::table('pm_invoices as i')->join('property_units as u', 'u.id', '=', 'i.property_unit_id')
            ->join('properties as p', 'p.id', '=', 'u.property_id')->whereIn('u.property_id', $propertyIds)
            ->where('i.invoice_type', 'service')->whereNotIn('i.status', ['draft', 'cancelled'])->whereBetween('i.issue_date', [$year.'-01-01', $year.'-12-31'])
            ->when($ownerIds !== [], fn ($q) => $q->whereIn('p.agent_user_id', $ownerIds))
            ->select('u.property_id', DB::raw('SUM(i.amount) as billed'), DB::raw('SUM(LEAST(i.amount_paid, i.amount)) as collected'))->groupBy('u.property_id')->get()->keyBy('property_id');
        $maintenance = DB::table('pm_maintenance_jobs as j')->join('pm_maintenance_requests as r', 'r.id', '=', 'j.pm_maintenance_request_id')
            ->join('property_units as u', 'u.id', '=', 'r.property_unit_id')->join('properties as p', 'p.id', '=', 'u.property_id')
            ->whereIn('u.property_id', $propertyIds)->where('j.expense_borne_by', 'agency')->whereYear('j.completed_at', $year)
            ->when($ownerIds !== [], fn ($q) => $q->whereIn('p.agent_user_id', $ownerIds))
            ->select('u.property_id', DB::raw('SUM(COALESCE(j.actual_amount, 0)) as actual_cost'))->groupBy('u.property_id')->get()->keyBy('property_id');

        $rows = $properties->when($propertyId > 0, fn ($collection) => $collection->where('id', $propertyId))->map(function ($property) use ($budgets, $invoices, $maintenance, $reserve): array {
            $propertyBudgets = $budgets->where('property_id', $property->id);
            $reserveRows = $reserve->where('property_id', $property->id);
            $billed = (float) ($invoices->get($property->id)->billed ?? 0);
            $collected = (float) ($invoices->get($property->id)->collected ?? 0);
            $actual = (float) ($maintenance->get($property->id)->actual_cost ?? 0);
            $budget = (float) $propertyBudgets->sum('budget_amount');
            $reserveBalance = (float) $reserveRows->sum(fn ($row) => $row->transaction_type === 'withdrawal' ? -$row->amount : $row->amount);
            return [(string) $property->name, PropertyMoney::kes($budget), PropertyMoney::kes($billed), PropertyMoney::kes($collected), PropertyMoney::kes($actual), PropertyMoney::kes($budget - $actual), PropertyMoney::kes($reserveBalance)];
        })->values()->all();

        if ($request->filled('export') || $request->filled('format')) {
            $exportRows = array_map(static fn (array $row): array => array_merge([$row[0]], array_map(static fn ($amount) => preg_replace('/[^0-9.\-]/', '', (string) $amount), array_slice($row, 1))), $rows);
            return TabularExport::stream('property-service-charge-budget-'.$year, ['Property','Annual budget','Service charge billed','Collected','Actual maintenance cost','Budget remaining','Reserve balance'], $exportRows, TabularExport::requestedFormat($request->query('export'), $request->query('format')), ['title' => 'Service charge budget and reserve']);
        }
        return property_view('property.agent.accounting.reports.service_charge_budget', compact('year', 'propertyId', 'properties', 'budgets', 'reserve', 'rows'));
    }

    public function storeServiceChargeBudget(Request $request): RedirectResponse
    {
        $data = $request->validate(['property_id' => ['required','integer','exists:properties,id'], 'fiscal_year' => ['required','integer','between:2000,2200'], 'category' => ['required','string','max:100'], 'budget_amount' => ['required','numeric','min:0','max:9999999999.99'], 'notes' => ['nullable','string','max:500']]);
        $property = Property::query()->findOrFail($data['property_id']);
        DB::table('pm_property_service_charge_budgets')->updateOrInsert(
            ['property_id' => $property->id, 'fiscal_year' => $data['fiscal_year'], 'category' => trim($data['category'])],
            ['agent_user_id' => $property->agent_user_id ?: AgentWorkspaceScope::ownerIdForNewRecord(), 'budget_amount' => $data['budget_amount'], 'notes' => $data['notes'] ?? null, 'created_by' => Auth::id(), 'updated_at' => now(), 'created_at' => now()]
        );
        return redirect()->route('property.accounting.reports.service_charge_budget', ['property_id' => $property->id, 'year' => $data['fiscal_year']])->with('success', 'Service-charge budget saved.');
    }

    public function storeReserveTransaction(Request $request): RedirectResponse
    {
        $data = $request->validate(['property_id' => ['required','integer','exists:properties,id'], 'transacted_at' => ['required','date'], 'transaction_type' => ['required','in:opening,contribution,withdrawal'], 'amount' => ['required','numeric','gt:0','max:9999999999.99'], 'reference' => ['nullable','string','max:191'], 'description' => ['nullable','string','max:500']]);
        $property = Property::query()->findOrFail($data['property_id']);
        DB::transaction(function () use ($data, $property): void {
            Property::query()->whereKey($property->id)->lockForUpdate()->firstOrFail();
            if ($data['transaction_type'] === 'withdrawal') {
                $balance = (float) DB::table('pm_property_reserve_transactions')->where('property_id', $property->id)->sum(DB::raw("CASE WHEN transaction_type = 'withdrawal' THEN -amount ELSE amount END"));
                throw_if((float) $data['amount'] > $balance, ValidationException::withMessages(['amount' => 'Withdrawal exceeds the available reserve balance. Record opening balance or contribution first.']));
            }
            DB::table('pm_property_reserve_transactions')->insert($data + ['agent_user_id' => $property->agent_user_id ?: AgentWorkspaceScope::ownerIdForNewRecord(), 'created_by' => Auth::id(), 'created_at' => now(), 'updated_at' => now()]);
        });
        return redirect()->route('property.accounting.reports.service_charge_budget', ['property_id' => $property->id, 'year' => (int) substr($data['transacted_at'], 0, 4)])->with('success', 'Reserve transaction recorded.');
    }

    public function generalLedger(Request $request): View|StreamedResponse
    {
        abort_unless(Schema::hasTable('accounting_journal_batches') && Schema::hasTable('accounting_journal_lines'), 503, 'The journal ledger is not available until the accounting migrations are applied.');

        $filters = [
            'account_id' => max(0, (int) $request->query('account_id', 0)),
            'property_id' => max(0, (int) $request->query('property_id', 0)),
            'from' => $request->date('from')?->toDateString() ?? now()->startOfYear()->toDateString(),
            'to' => $request->date('to')?->toDateString() ?? now()->toDateString(),
            'q' => trim((string) $request->query('q', '')),
        ];
        abort_if($filters['from'] > $filters['to'], 422, 'The start date must be before the end date.');

        $base = fn (bool $withDate = true) => $this->journalLinesQuery($filters, $withDate);
        $format = TabularExport::requestedFormat($request->query('export'), $request->query('format'));
        if ($request->filled('export') || $request->filled('format')) {
            $opening = $filters['account_id'] > 0 ? $this->openingBalance($filters, $base) : 0.0;
            $rows = function () use ($base, $filters, &$opening): iterable {
                foreach ($base()->orderBy('b.date')->orderBy('l.id')->cursor() as $line) {
                    $opening += (float) $line->debit - (float) $line->credit;
                    yield [
                        Carbon::parse($line->journal_date)->toDateString(),
                        (string) ($line->account_code ?? ''),
                        (string) ($line->account_name ?? 'Unmapped account'),
                        (string) ($line->property_name ?? ''),
                        (string) ($line->memo ?? $line->batch_description ?? ''),
                        (string) ($line->reference ?? ''),
                        (string) $line->debit,
                        (string) $line->credit,
                        $filters['account_id'] > 0 ? (string) $opening : '',
                    ];
                }
            };

            return TabularExport::stream('property-general-ledger', ['Date', 'Account code', 'Account', 'Property', 'Description', 'Reference', 'Debit (KES)', 'Credit (KES)', 'Running balance (KES)'], $rows, $format, ['title' => 'General ledger']);
        }

        $paginator = $base()->orderBy('b.date')->orderBy('l.id')->paginate(50)->withQueryString();
        $openingBalance = 0.0;
        if ($filters['account_id'] > 0 && $paginator->count() > 0) {
            $first = $paginator->items()[0];
            $openingBalance = (float) $base(false)
                ->where(function (Builder $query) use ($first): void {
                    $query->where('b.date', '<', $first->journal_date)
                        ->orWhere(function (Builder $sameDay) use ($first): void {
                            $sameDay->where('b.date', '=', $first->journal_date)->where('l.id', '<', (int) $first->line_id);
                        });
                })->sum(DB::raw('l.debit - l.credit'));
        }
        $running = $openingBalance;
        $rows = collect($paginator->items())->map(function ($line) use (&$running, $filters): array {
            $running += (float) $line->debit - (float) $line->credit;
            return [
                Carbon::parse($line->journal_date)->toDateString(),
                (string) ($line->account_code ?? ''),
                (string) ($line->account_name ?? 'Unmapped account'),
                (string) ($line->property_name ?? '—'),
                (string) ($line->memo ?? $line->batch_description ?? '—'),
                (string) ($line->reference ?? '—'),
                PropertyMoney::kes((float) $line->debit),
                PropertyMoney::kes((float) $line->credit),
                $filters['account_id'] > 0 ? PropertyMoney::kes($running) : '—',
            ];
        })->all();

        $ownerIds = AgentWorkspaceScope::workspaceOwnerIds();
        return property_view('property.agent.accounting.reports.general_ledger', [
            'filters' => $filters,
            'rows' => $rows,
            'paginator' => $paginator,
            'accounts' => AccountingChartAccount::query()->where(fn ($q) => $q->whereNull('agent_user_id')->orWhereIn('agent_user_id', $ownerIds))->orderBy('code')->orderBy('name')->get(['id', 'code', 'name']),
            'properties' => Property::query()->orderBy('name')->get(['id', 'name']),
            'openingBalance' => $openingBalance,
        ]);
    }

    private function journalLinesQuery(array $filters, bool $withDate = true): Builder
    {
        $ownerIds = AgentWorkspaceScope::workspaceOwnerIds();
        $query = DB::table('accounting_journal_lines as l')
            ->join('accounting_journal_batches as b', 'b.id', '=', 'l.batch_id')
            ->leftJoin('accounting_chart_accounts as ca', 'ca.id', '=', DB::raw('COALESCE(l.account_id, l.accounting_chart_account_id)'))
            ->leftJoin('properties as p', 'p.id', '=', 'l.property_id')
            ->where('b.status', 'posted')
            ->where(function (Builder $scope) use ($ownerIds): void {
                if ($ownerIds === []) {
                    $scope->whereRaw('1 = 0');
                    return;
                }
                $scope->whereIn('b.agent_user_id', $ownerIds)
                    ->orWhere(function (Builder $legacy) use ($ownerIds): void {
                        $legacy->whereNull('b.agent_user_id')->whereIn('l.agent_user_id', $ownerIds);
                    });
            })
            ->when($filters['account_id'] > 0, fn (Builder $q) => $q->whereRaw('COALESCE(l.account_id, l.accounting_chart_account_id) = ?', [$filters['account_id']]))
            ->when($filters['property_id'] > 0, fn (Builder $q) => $q->where('l.property_id', $filters['property_id']))
            ->when(($filters['q'] ?? '') !== '', fn (Builder $q) => $q->where(function (Builder $search) use ($filters): void {
                $needle = '%'.$filters['q'].'%';
                $search->where('ca.name', 'like', $needle)->orWhere('ca.code', 'like', $needle)
                    ->orWhere('l.memo', 'like', $needle)->orWhere('l.reference', 'like', $needle)
                    ->orWhere('b.description', 'like', $needle);
            }))
            ->when($withDate, fn (Builder $q) => $q->whereDate('b.date', '>=', $filters['from'])->whereDate('b.date', '<=', $filters['to']))
            ->select([
                'l.id as line_id', 'l.debit', 'l.credit', 'l.memo', 'l.reference',
                'b.date as journal_date', 'b.description as batch_description',
                'ca.id as account_id', 'ca.code as account_code', 'ca.name as account_name',
                'p.name as property_name',
            ]);

        return $query;
    }

    private function openingBalance(array $filters, callable $base): float
    {
        return (float) $base(false)->whereDate('b.date', '<', $filters['from'])->sum(DB::raw('l.debit - l.credit'));
    }

    public function leaseExpiry(Request $request): View|StreamedResponse
    {
        $days = (int) $request->query('days', 90);
        abort_unless(in_array($days, [30, 60, 90, 180], true), 422, 'Choose a lease expiry window of 30, 60, 90, or 180 days.');
        $propertyId = max(0, (int) $request->query('property_id', 0));
        $asAt = $request->date('as_at')?->toDateString() ?? now()->toDateString();
        $query = PmLease::query()->with(['pmTenant:id,name,phone,email', 'units.property'])
            ->where('status', PmLease::STATUS_ACTIVE)
            ->whereNotNull('end_date')
            ->whereDate('end_date', '>=', $asAt)
            ->whereDate('end_date', '<=', Carbon::parse($asAt)->addDays($days)->toDateString())
            ->when($propertyId > 0, fn ($q) => $q->whereHas('units', fn ($units) => $units->where('property_id', $propertyId)))
            ->orderBy('end_date')->orderBy('id');

        $format = TabularExport::requestedFormat($request->query('export'), $request->query('format'));
        if ($request->filled('export') || $request->filled('format')) {
            return TabularExport::stream('lease-expiry-'.$days.'-days', ['Lease', 'Tenant', 'Phone', 'Property / unit', 'End date', 'Days remaining', 'Monthly rent', 'Renewal status'], function () use ($query, $asAt): iterable {
                foreach ((clone $query)->lazyById(300, 'pm_leases.id') as $lease) {
                    $unitLabels = $lease->units->map(fn ($unit) => trim(($unit->property?->name ?? '—').' / '.($unit->label ?? '—')))->implode('; ');
                    yield [
                        (string) $lease->id, (string) ($lease->pmTenant?->name ?? ''), (string) ($lease->pmTenant?->phone ?? ''),
                        $unitLabels, $lease->end_date?->toDateString() ?? '',
                        (string) max(0, Carbon::parse($asAt)->diffInDays($lease->end_date, false)), (string) $lease->monthly_rent,
                        (string) ($lease->renewal_status ?? 'Needs review'),
                    ];
                }
            }, $format, ['title' => 'Lease expiry report']);
        }

        $paginator = $query->paginate(50)->withQueryString();
        $rows = collect($paginator->items())->map(function (PmLease $lease) use ($asAt): array {
            return [
                '#'.$lease->id,
                (string) ($lease->pmTenant?->name ?? '—'),
                (string) ($lease->pmTenant?->phone ?? '—'),
                $lease->units->map(fn ($unit) => trim(($unit->property?->name ?? '—').' / '.($unit->label ?? '—')))->implode('; '),
                $lease->end_date?->format('d M Y') ?? '—',
                (string) max(0, Carbon::parse($asAt)->diffInDays($lease->end_date, false)),
                PropertyMoney::kes((float) $lease->monthly_rent),
                (string) ($lease->renewal_status ?? 'Needs review'),
            ];
        })->all();
        return property_view('property.agent.reports.lease_expiry', [
            'leases' => $paginator, 'rows' => $rows, 'days' => $days, 'asAt' => $asAt, 'propertyId' => $propertyId,
            'properties' => Property::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
