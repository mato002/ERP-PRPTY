<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\AgentSubscription;
use App\Models\AgentSubscriptionCheckout;
use App\Models\AccountingCompanyExpense;
use App\Models\PmPermission;
use App\Models\PmPortalAction;
use App\Models\PmMessageLog;
use App\Models\PmRole;
use App\Models\PmTenant;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Models\SubscriptionPackage;
use App\Models\UnassignedPayment;
use App\Models\User;
use App\Models\UserModuleAccess;
use App\Services\Subscriptions\HybridPricing;
use App\Services\Payments\PaystackSubscriptionService;
use App\Services\Payments\SubscriptionGatewayManager;
use App\Support\Payments\KenyanCommercialBanks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use App\Support\TabularExport;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SuperAdminConsoleController extends Controller
{
    public function dashboard(): View
    {
        $agentsQuery = User::query()->where('property_portal_role', 'agent');
        $stats = [
            'users' => (int) User::query()->count(),
            'agents' => (int) (clone $agentsQuery)->count(),
            'properties' => Schema::hasTable('properties') ? (int) Property::query()->count() : 0,
            'units' => Schema::hasTable('property_units') ? (int) PropertyUnit::query()->count() : 0,
            'tenants' => Schema::hasTable('pm_tenants') ? (int) PmTenant::query()->count() : 0,
            'unmatched_payments' => Schema::hasTable('unassigned_payments') ? (int) UnassignedPayment::query()->count() : 0,
            'pending_access' => Schema::hasTable('user_module_accesses')
                ? (int) UserModuleAccess::query()->where('status', UserModuleAccess::STATUS_PENDING)->count()
                : 0,
        ];
        $subscriptionMetrics = $this->subscriptionMetrics();
        $activeSubscriptions = $subscriptionMetrics['active_subscriptions'];
        $activeAgentIds = $activeSubscriptions->pluck('user_id')->unique();
        $stats['active_subscriptions'] = $activeSubscriptions->count();
        $stats['agents_without_active_plan'] = max(0, $stats['agents'] - $activeAgentIds->count());
        $stats['mrr_estimate'] = $subscriptionMetrics['mrr'];
        $stats['arr_estimate'] = $subscriptionMetrics['arr'];
        $stats['capacity_overruns'] = count($subscriptionMetrics['capacity_overruns']);
        $stats['new_agents_month'] = (clone $agentsQuery)->where('created_at', '>=', now()->startOfMonth())->count();
        $stats['expiring_soon'] = $activeSubscriptions->filter(fn ($subscription) => $subscription->ends_at && $subscription->ends_at->between(today(), today()->addDays(30)))->count();

        $paymentsAvailable = Schema::hasTable('agent_subscription_checkouts');
        $paidCheckouts = $paymentsAvailable
            ? AgentSubscriptionCheckout::query()->with(['user:id,name,email', 'package:id,name'])->where('status', 'paid')->whereNotNull('paid_at')
            : collect();
        $stats['collected_this_month'] = $this->collectedPlatformRevenueBetween(now()->startOfMonth(), now()->endOfMonth());
        $stats['pending_checkouts'] = $paymentsAvailable ? AgentSubscriptionCheckout::query()->whereIn('status', ['pending', 'initiating'])->count() : 0;
        $stats['failed_checkouts'] = $paymentsAvailable ? AgentSubscriptionCheckout::query()->where('status', 'failed')->where('updated_at', '>=', now()->subDays(30))->count() : 0;
        $recentPayments = $paymentsAvailable
            ? (clone $paidCheckouts)->latest('paid_at')->limit(8)->get()
            : collect();
        $stalePendingCheckouts = $paymentsAvailable
            ? AgentSubscriptionCheckout::query()->with(['user:id,name,email', 'package:id,name'])
                ->whereIn('status', ['pending', 'initiating'])
                ->where('created_at', '<=', now()->subHours(24))
                ->oldest('created_at')->limit(6)->get()
            : collect();
        $recentFailedCheckouts = $paymentsAvailable
            ? AgentSubscriptionCheckout::query()->with(['user:id,name,email', 'package:id,name'])
                ->where('status', 'failed')->where('updated_at', '>=', now()->subDays(30))
                ->latest('updated_at')->limit(6)->get()
            : collect();
        $revenueTrend = collect(range(5, 0))->map(function (int $monthsAgo): array {
            $month = now()->startOfMonth()->subMonths($monthsAgo);
            $amount = $this->collectedPlatformRevenueBetween($month, $month->copy()->endOfMonth());
            return ['label' => $month->format('M'), 'amount' => $amount];
        });
        $agentGrowth = collect(range(5, 0))->map(function (int $monthsAgo): array {
            $month = now()->startOfMonth()->subMonths($monthsAgo);
            return [
                'label' => $month->format('M'),
                'agents' => (int) User::query()->where('property_portal_role', 'agent')
                    ->whereBetween('created_at', [$month, $month->copy()->endOfMonth()])->count(),
            ];
        });
        $trendMax = max(1.0, (float) $revenueTrend->max('amount'));
        $planDistribution = $activeSubscriptions->groupBy(fn ($subscription) => $subscription->subscriptionPackage?->name ?: 'Unassigned')
            ->map(fn ($subscriptions, $name) => ['name' => $name, 'count' => $subscriptions->count()])->sortByDesc('count')->values();
        $expiringSubscriptions = $activeSubscriptions->filter(fn ($subscription) => $subscription->ends_at && $subscription->ends_at->between(today(), today()->addDays(30)))->sortBy('ends_at')->take(6)->values();
        $recentActivities = Schema::hasTable('pm_portal_actions') 
            ? PmPortalAction::query()->with('user:id,name,email')->latest('id')->limit(5)->get() 
            : collect();

        return view('superadmin.console.dashboard', compact('stats', 'recentActivities', 'recentPayments', 'revenueTrend', 'agentGrowth', 'planDistribution', 'expiringSubscriptions', 'stalePendingCheckouts', 'recentFailedCheckouts', 'subscriptionMetrics'));
    }

    private function collectedPlatformRevenueBetween(\Illuminate\Support\Carbon $from, \Illuminate\Support\Carbon $to): float
    {
        $total = 0.0;
        if (Schema::hasTable('agent_subscription_checkouts')) {
            $total += (float) AgentSubscriptionCheckout::query()->where('status', 'paid')->whereNotNull('paid_at')->whereBetween('paid_at', [$from, $to])->sum('amount');
        }
        if (Schema::hasTable('subscription_payments')) {
            $total += (float) DB::table('subscription_payments')->where('status', 'succeeded')->where('currency', 'KES')->whereNotNull('paid_at')->whereBetween('paid_at', [$from, $to])->sum('amount_ksh');
        }

        return round($total, 2);
    }

    /** @return array{active_subscriptions: \Illuminate\Support\Collection, mrr: float, arr: float, capacity_overruns: array<int, array{user_id:int,name:string,email:string,units:int,allowance:int,package:string}>} */
    private function subscriptionMetrics(): array
    {
        if (! Schema::hasTable('agent_subscriptions') || ! Schema::hasTable('subscription_packages')) {
            return ['active_subscriptions' => collect(), 'mrr' => 0.0, 'arr' => 0.0, 'capacity_overruns' => []];
        }

        $active = AgentSubscription::query()->with([
            'user:id,name,email',
            'subscriptionPackage:id,name,included_units,max_units,monthly_price_ksh,annual_price_ksh,extra_unit_price_ksh',
        ])->active()->latest('ends_at')->get();
        $ids = $active->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $usageBySubscription = Schema::hasTable('subscription_usage') && $ids !== []
            ? DB::table('subscription_usage')->whereIn('agent_subscription_id', $ids)->where('metric', 'rentable_units')->orderByDesc('period_end')->get()->unique('agent_subscription_id')->keyBy('agent_subscription_id')
            : collect();
        $unitCounts = collect();
        if ($active->isNotEmpty() && Schema::hasTable('properties') && Schema::hasTable('property_units') && Schema::hasColumn('properties', 'agent_user_id')) {
            $unitCounts = DB::table('properties')->join('property_units', 'property_units.property_id', '=', 'properties.id')
                ->whereIn('properties.agent_user_id', $active->pluck('user_id')->unique()->all())
                ->groupBy('properties.agent_user_id')->select('properties.agent_user_id', DB::raw('COUNT(property_units.id) as units_count'))
                ->pluck('units_count', 'agent_user_id');
        }

        $mrr = 0.0;
        $capacityOverruns = [];
        foreach ($active as $subscription) {
            $package = $subscription->subscriptionPackage;
            if (! $package) continue;
            $included = (int) ($package->included_units ?? $package->max_units ?? 0);
            $usage = $usageBySubscription->get((int) $subscription->id);
            $allowance = $usage ? (int) $usage->quantity : $included;
            $extraUnits = max(0, $allowance - $included);
            $isAnnual = $subscription->starts_at && $subscription->ends_at
                && $subscription->starts_at->diffInDays($subscription->ends_at) >= 300;
            $baseMonthly = $isAnnual
                ? (float) ($package->annual_price_ksh ?? ((float) $package->monthly_price_ksh * 10)) / 12
                : (float) $package->monthly_price_ksh;
            $extraMonthly = $extraUnits * (float) ($package->extra_unit_price_ksh ?? 0) * ($isAnnual ? 10 / 12 : 1);
            $mrr += $baseMonthly + $extraMonthly;

            $actualUnits = (int) ($unitCounts[(int) $subscription->user_id] ?? 0);
            if ($actualUnits > $allowance) {
                $capacityOverruns[] = [
                    'user_id' => (int) $subscription->user_id,
                    'name' => (string) ($subscription->user?->name ?? 'Agent account'),
                    'email' => (string) ($subscription->user?->email ?? ''),
                    'units' => $actualUnits,
                    'allowance' => $allowance,
                    'package' => (string) $package->name,
                ];
            }
        }

        return [
            'active_subscriptions' => $active,
            'mrr' => round($mrr, 2),
            'arr' => round($mrr * 12, 2),
            'capacity_overruns' => $capacityOverruns,
        ];
    }

    public function financialOverview(Request $request): View
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $periodStart = \Illuminate\Support\Carbon::parse($validated['from'] ?? now()->startOfMonth()->toDateString())->startOfDay();
        $periodEnd = \Illuminate\Support\Carbon::parse($validated['to'] ?? now()->toDateString())->endOfDay();
        $subscriptionMetrics = $this->subscriptionMetrics();
        $chartStart = $periodEnd->copy()->subMonths(5)->startOfMonth();
        $incomeStart = $periodStart->lt($chartStart) ? $periodStart : $chartStart;
        $income = collect();
        $duplicateIncomeRows = 0;
        $unreferencedPaidCheckouts = 0;

        if (Schema::hasTable('subscription_payments')) {
            $paymentColumns = ['amount_ksh as amount', 'provider', 'paid_at', 'metadata'];
            if (Schema::hasColumn('subscription_payments', 'provider_reference')) $paymentColumns[] = 'provider_reference';
            $income = $income->concat(DB::table('subscription_payments')
                ->where('status', 'succeeded')->where('currency', 'KES')->whereNotNull('paid_at')
                ->whereBetween('paid_at', [$incomeStart, $periodEnd])
                ->get($paymentColumns)
                ->map(fn ($row) => (object) ['amount' => (float) $row->amount, 'method' => $row->provider, 'reference' => trim((string) ($row->provider_reference ?? data_get(json_decode((string) $row->metadata, true), 'reference', ''))), 'paid_at' => \Illuminate\Support\Carbon::parse($row->paid_at), 'source' => 'Recorded subscription payment']));
        }
        if (Schema::hasTable('agent_subscription_checkouts')) {
            $checkoutColumns = ['amount', 'payment_method', 'paid_at'];
            if (Schema::hasColumn('agent_subscription_checkouts', 'mpesa_receipt')) $checkoutColumns[] = 'mpesa_receipt';
            if (Schema::hasColumn('agent_subscription_checkouts', 'paystack_reference')) $checkoutColumns[] = 'paystack_reference';
            $income = $income->concat(DB::table('agent_subscription_checkouts')
                ->where('status', 'paid')->whereNotNull('paid_at')
                ->whereBetween('paid_at', [$incomeStart, $periodEnd])
                ->get($checkoutColumns)
                ->map(function ($row) use (&$unreferencedPaidCheckouts) {
                    $reference = trim((string) ($row->mpesa_receipt ?: $row->paystack_reference ?: ''));
                    if ($reference === '' && ! in_array(strtolower((string) $row->payment_method), ['cash', 'manual', 'bank'], true)) $unreferencedPaidCheckouts++;
                    return (object) ['amount' => (float) $row->amount, 'method' => $row->payment_method ?: 'online', 'reference' => $reference, 'paid_at' => \Illuminate\Support\Carbon::parse($row->paid_at), 'source' => 'Online subscription checkout'];
                }));
        }

        $seenPaymentReferences = [];
        $income = $income->filter(function ($row) use (&$seenPaymentReferences, &$duplicateIncomeRows) {
            $reference = strtoupper(trim((string) ($row->reference ?? '')));
            if ($reference === '') return true;
            if (isset($seenPaymentReferences[$reference])) { $duplicateIncomeRows++; return false; }
            $seenPaymentReferences[$reference] = true;
            return true;
        })->values();

        $periodIncome = $income->filter(fn ($row) => $row->paid_at->between($periodStart, $periodEnd))->values();
        $expensesAvailable = Schema::hasTable('accounting_company_expenses');
        $periodExpenses = $expensesAvailable
            ? AccountingCompanyExpense::query()->where('currency', 'KES')->whereBetween('expense_date', [$periodStart->toDateString(), $periodEnd->toDateString()])->get()
            : collect();
        $revenueTotal = round((float) $periodIncome->sum('amount'), 2);
        $expenseTotal = round((float) $periodExpenses->sum(fn ($expense) => (float) $expense->amount), 2);

        $months = collect(range(0, 5))->map(function (int $offset) use ($chartStart, $income, $periodEnd, $expensesAvailable): array {
            $month = $chartStart->copy()->addMonths($offset);
            $monthEnd = $month->copy()->endOfMonth()->min($periodEnd);
            $revenue = $income->filter(fn ($row) => $row->paid_at->between($month, $monthEnd))->sum('amount');
            $expenses = $expensesAvailable
                ? (float) AccountingCompanyExpense::query()->where('currency', 'KES')->whereBetween('expense_date', [$month->toDateString(), $monthEnd->toDateString()])->sum('amount')
                : 0.0;
            return ['label' => $month->format('M Y'), 'revenue' => (float) $revenue, 'expenses' => $expenses, 'net' => $expensesAvailable ? (float) $revenue - $expenses : null];
        });

        $recentIncome = $periodIncome->sortByDesc(fn ($row) => $row->paid_at->timestamp)->take(10)->values();
        $recentExpenses = $expensesAvailable
            ? AccountingCompanyExpense::query()->where('currency', 'KES')->whereBetween('expense_date', [$periodStart->toDateString(), $periodEnd->toDateString()])->latest('expense_date')->latest('id')->limit(10)->get()
            : collect();

        return view('superadmin.console.financial_overview', [
            'periodStart' => $periodStart,
            'periodEnd' => $periodEnd,
            'revenueTotal' => $revenueTotal,
            'expenseTotal' => $expenseTotal,
            'netTotal' => $expensesAvailable ? round($revenueTotal - $expenseTotal, 2) : null,
            'incomeCount' => $periodIncome->count(),
            'expenseCount' => $periodExpenses->count(),
            'incomeByMethod' => $periodIncome->groupBy('method')->map(fn ($rows) => (float) $rows->sum('amount'))->sortDesc(),
            'months' => $months,
            'recentIncome' => $recentIncome,
            'recentExpenses' => $recentExpenses,
            'expensesAvailable' => $expensesAvailable,
            'subscriptionMetrics' => $subscriptionMetrics,
            'duplicateIncomeRows' => $duplicateIncomeRows,
            'unreferencedPaidCheckouts' => $unreferencedPaidCheckouts,
        ]);
    }

    public function storePlatformExpense(Request $request): RedirectResponse
    {
        if (! Schema::hasTable('accounting_company_expenses')) {
            return back()->withErrors(['expense' => 'Company expense records are unavailable. Apply the accounting migrations first.'])->withInput();
        }

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:120'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'expense_date' => ['required', 'date'],
            'payment_method' => ['required', Rule::in(['cash', 'mpesa', 'bank', 'card', 'other'])],
            'reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        AccountingCompanyExpense::query()->create($data + [
            'currency' => 'KES',
            'recorded_by' => auth()->id(),
        ]);

        return redirect()->route('superadmin.financials', ['from' => $request->input('from'), 'to' => $request->input('to')])
            ->with('success', 'Platform expense recorded.');
    }

    public function accessApprovals(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $module = strtolower(trim((string) $request->query('module', '')));
        if (! in_array($module, ['', 'property', 'property_agent', 'property_self_managed_landlord', 'property_landlord', 'property_tenant'], true)) {
            $module = '';
        }
        $perPage = \App\Support\ListPageSize::resolve($request->query('per_page'), 25);
        $status = strtolower(trim((string) $request->query('status', '')));
        if (! in_array($status, ['', 'pending', 'approved', 'revoked'], true)) {
            $status = '';
        }
        $query = Schema::hasTable('user_module_accesses')
            ? UserModuleAccess::query()
                ->where('module', 'property')
                ->with('user:id,name,email,property_portal_role,property_workspace_type')
                ->when($status !== '', fn ($builder) => $builder->where('status', $status))
                ->when($module !== '', fn (EloquentBuilder $builder) => $this->filterAccessModule($builder, $module))
                ->when($q !== '', function ($builder) use ($q) {
                    $builder->whereHas('user', function ($userQuery) use ($q) {
                        $userQuery->where('name', 'like', '%'.$q.'%')
                            ->orWhere('email', 'like', '%'.$q.'%');
                    });
                })
            : null;

        if ($query) {
            $query->latest('id');
        }
        $export = strtolower((string) $request->query('export', ''));
        if ($query && in_array($export, ['csv', 'xls', 'pdf', 'word'], true)) {
            $rows = (clone $query)->limit(5000)->get();

            return TabularExport::stream(
                'superadmin-access-approvals-'.now()->format('Ymd_His'),
                ['User', 'Email', 'Module / portal', 'Status', 'Requested at', 'Approved at'],
                function () use ($rows) {
                    foreach ($rows as $item) {
                        $portalRole = strtolower((string) ($item->user?->property_portal_role ?? ''));
                        $moduleLabel = match ((string) $item->module) {
                            'property' => 'Property — '.match ($portalRole) {
                                'landlord' => 'Landlord portal',
                                'tenant' => 'Tenant portal',
                                'agent' => $item->user?->isSelfManagedLandlordWorkspace() ? 'Self-managed landlord workspace' : 'Agent workspace',
                                default => 'Workspace role not set',
                            },
                            default => strtoupper((string) $item->module),
                        };

                        yield [
                            (string) ($item->user?->name ?? '—'),
                            (string) ($item->user?->email ?? '—'),
                            $moduleLabel,
                            ucfirst((string) $item->status),
                            optional($item->created_at)->format('Y-m-d H:i:s') ?? '',
                            optional($item->approved_at)->format('Y-m-d H:i:s') ?? '',
                        ];
                    }
                },
                $export
            );
        }

        $items = $query ? $query->paginate($perPage)->withQueryString() : collect();

        return view('superadmin.console.access_approvals', [
            'items' => $items,
            'tablesReady' => Schema::hasTable('user_module_accesses'),
            'q' => $q,
            'module' => $module,
            'status' => $status,
            'perPage' => $perPage,
        ]);
    }

    public function updateAccessApproval(Request $request, UserModuleAccess $access): RedirectResponse
    {
        abort_unless($access->module === 'property', 404);

        $data = $request->validate([
            'status' => ['required', 'in:approved,revoked,pending'],
        ]);

        $payload = [
            'status' => $data['status'],
        ];

        if ($data['status'] === UserModuleAccess::STATUS_APPROVED) {
            $payload['approved_by'] = $request->user()?->id;
            $payload['approved_at'] = now();
        } else {
            $payload['approved_by'] = null;
            $payload['approved_at'] = null;
        }

        $access->update($payload);

        return back()->with('success', 'Module access updated.');
    }

    public function bulkAccessApprovals(Request $request): RedirectResponse
    {
        if (! Schema::hasTable('user_module_accesses')) {
            return back()->withErrors(['access' => 'Module access table is not ready.']);
        }

        $data = $request->validate([
            'bulk_mode' => ['required', 'in:filter,selected'],
            'action' => ['required', 'in:approve,revoke,pending'],
            'q' => ['nullable', 'string', 'max:255'],
            'module' => ['nullable', 'string', 'max:32'],
            'ids' => ['required_if:bulk_mode,selected', 'array', 'max:500'],
            'ids.*' => ['integer', 'min:1'],
        ]);

        if ($data['bulk_mode'] === 'selected') {
            $selectedIds = array_values(array_unique(array_filter(
                array_map('intval', $data['ids'] ?? []),
                fn (int $id) => $id > 0
            )));

            return $this->bulkAccessApprovalsForSelectedIds($request, $data['action'], $selectedIds);
        }

        if ($data['action'] === 'pending') {
            return back()->withErrors(['access' => 'Use row actions or “selected rows” bulk actions to set records back to pending.']);
        }

        $status = $data['action'] === 'approve'
            ? UserModuleAccess::STATUS_APPROVED
            : UserModuleAccess::STATUS_REVOKED;
        $q = trim((string) ($data['q'] ?? ''));
        $module = strtolower(trim((string) ($data['module'] ?? '')));
        if (! in_array($module, ['', 'property', 'property_agent', 'property_self_managed_landlord', 'property_landlord', 'property_tenant'], true)) {
            $module = '';
        }

        $query = UserModuleAccess::query()
            ->where('module', 'property')
            ->where('status', UserModuleAccess::STATUS_PENDING)
            ->when($module !== '', fn (EloquentBuilder $builder) => $this->filterAccessModule($builder, $module))
            ->when($q !== '', function ($builder) use ($q) {
                $builder->whereHas('user', function ($userQuery) use ($q) {
                    $userQuery->where('name', 'like', '%'.$q.'%')
                        ->orWhere('email', 'like', '%'.$q.'%');
                });
            });

        $ids = $query->pluck('id')->all();
        if ($ids === []) {
            return back()->with('success', 'No pending approvals matched your current filter.');
        }

        $payload = [
            'status' => $status,
            'approved_by' => $status === UserModuleAccess::STATUS_APPROVED ? $request->user()?->id : null,
            'approved_at' => $status === UserModuleAccess::STATUS_APPROVED ? now() : null,
        ];

        UserModuleAccess::query()->whereIn('id', $ids)->update($payload);

        return back()->with('success', 'Updated '.count($ids).' access request(s).');
    }

    /** Apply a module or Property portal-specific filter to access records. */
    private function filterAccessModule(EloquentBuilder $query, string $module): EloquentBuilder
    {
        if (! str_starts_with($module, 'property')) {
            return $query->where('module', 'property');
        }

        $query->where('module', 'property');

        $portalRole = match ($module) {
            'property_agent' => 'agent',
            'property_self_managed_landlord' => 'agent',
            'property_landlord' => 'landlord',
            'property_tenant' => 'tenant',
            default => null,
        };

        if ($portalRole !== null) {
            $query->whereHas('user', fn (EloquentBuilder $userQuery) => $userQuery->where('property_portal_role', $portalRole));
        }

        if ($module === 'property_agent') {
            $query->whereHas('user', fn (EloquentBuilder $userQuery) => $userQuery
                ->where(function (EloquentBuilder $workspaceQuery) {
                    $workspaceQuery->whereNull('property_workspace_type')->orWhere('property_workspace_type', 'agency');
                }));
        } elseif ($module === 'property_self_managed_landlord') {
            $query->whereHas('user', fn (EloquentBuilder $userQuery) => $userQuery->where('property_workspace_type', 'self_managed_landlord'));
        }

        return $query;
    }

    /**
     * Bulk update for explicitly selected rows (same transition rules as single-row actions).
     *
     * @param  list<int>  $ids
     */
    private function bulkAccessApprovalsForSelectedIds(Request $request, string $action, array $ids): RedirectResponse
    {
        $userId = $request->user()?->id;

        if ($action === 'approve') {
            $affected = UserModuleAccess::query()
                ->whereIn('id', $ids)
                ->where('module', 'property')
                ->whereIn('status', [UserModuleAccess::STATUS_PENDING, UserModuleAccess::STATUS_REVOKED])
                ->update([
                    'status' => UserModuleAccess::STATUS_APPROVED,
                    'approved_by' => $userId,
                    'approved_at' => now(),
                ]);
        } elseif ($action === 'revoke') {
            $affected = UserModuleAccess::query()
                ->whereIn('id', $ids)
                ->where('module', 'property')
                ->whereIn('status', [UserModuleAccess::STATUS_PENDING, UserModuleAccess::STATUS_APPROVED])
                ->update([
                    'status' => UserModuleAccess::STATUS_REVOKED,
                    'approved_by' => null,
                    'approved_at' => null,
                ]);
        } else {
            $affected = UserModuleAccess::query()
                ->whereIn('id', $ids)
                ->where('module', 'property')
                ->whereIn('status', [UserModuleAccess::STATUS_APPROVED, UserModuleAccess::STATUS_REVOKED])
                ->update([
                    'status' => UserModuleAccess::STATUS_PENDING,
                    'approved_by' => null,
                    'approved_at' => null,
                ]);
        }

        if ($affected === 0) {
            return back()->with('success', 'No selected rows were eligible for that action (status may not allow it).');
        }

        return back()->with('success', 'Updated '.$affected.' access record(s).');
    }

    public function rolesPermissions(Request $request): View
    {
        $tablesReady = Schema::hasTable('pm_roles') && Schema::hasTable('pm_permissions');
        $roles = $tablesReady ? PmRole::query()->with('permissions:id,name,key,group')->withCount('permissions')->orderBy('portal_scope')->orderBy('name')->get() : collect();
        $selectedRoleId = (int) $request->query('role_id', 0);
        $selectedRole = $roles->firstWhere('id', $selectedRoleId) ?? $roles->first();
        $permissionsByGroup = $tablesReady
            ? PmPermission::query()->orderBy('group')->orderBy('name')->get()->groupBy('group')
            : collect();

        return view('superadmin.console.roles_permissions', compact('tablesReady', 'roles', 'selectedRole', 'permissionsByGroup'));
    }

    public function updateRolePermissions(Request $request, PmRole $role): RedirectResponse
    {
        if ($role->portal_scope === 'super_admin' || in_array($role->slug, ['super_admin', 'super-administrator'], true)) {
            abort(403, 'The platform administrator role is protected.');
        }

        $data = $request->validate([
            'permission_ids' => ['nullable', 'array'],
            'permission_ids.*' => ['integer', 'distinct', 'exists:pm_permissions,id'],
        ]);
        $permissionIds = array_map('intval', $data['permission_ids'] ?? []);
        $protected = PmPermission::query()->whereIn('id', $permissionIds)->where('key', 'like', 'super_admin.%')->exists();
        if ($protected) {
            return back()->withErrors(['permission_ids' => 'Platform administrator permissions cannot be assigned to property roles.']);
        }

        DB::transaction(fn () => $role->permissions()->sync($permissionIds));
        if (Schema::hasTable('pm_portal_actions')) {
            PmPortalAction::query()->create([
                'user_id' => (int) $request->user()->id,
                'portal_role' => 'super_admin',
                'action_key' => 'superadmin.role_permissions.updated',
                'notes' => 'Updated permissions for '.$role->name,
                'context' => ['role_id' => $role->id, 'permission_ids' => $permissionIds],
            ]);
        }

        return back()->with('success', 'Permissions saved for '.$role->name.'.');
    }

    public function auditTrail(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $role = strtolower(trim((string) $request->query('role', '')));
        if (! in_array($role, ['', 'super_admin', 'agent', 'landlord', 'tenant'], true)) {
            $role = '';
        }
        $perPage = \App\Support\ListPageSize::resolve($request->query('per_page'), 30);
        $items = Schema::hasTable('pm_portal_actions')
            ? PmPortalAction::query()
                ->with('user:id,name,email')
                ->when($role !== '', fn ($query) => $query->where('portal_role', $role))
                ->when($q !== '', function ($query) use ($q) {
                    $like = '%'.$q.'%';
                    $query->where(function ($sub) use ($like) {
                        $sub->where('action_key', 'like', $like)
                            ->orWhere('notes', 'like', $like)
                            ->orWhere('portal_role', 'like', $like);
                    });
                })
                ->latest('id')
                ->paginate($perPage)
                ->withQueryString()
            : collect();

        // LoginActivityLogger has recorded authentication events in the message
        // log since before the audit feed included sign-ins. Show that history
        // immediately while new events also enter pm_portal_actions.
        $loginEvents = Schema::hasTable('pm_message_logs')
            ? PmMessageLog::withoutGlobalScopes()->with('user:id,name,email,property_portal_role,is_super_admin')
                ->where('channel', 'system')->where('subject', 'like', '%[LOGIN]%')
                ->when($role === 'super_admin', fn ($query) => $query->whereHas('user', fn ($user) => $user->where('is_super_admin', true)))
                ->when(in_array($role, ['agent', 'landlord', 'tenant'], true), fn ($query) => $query->whereHas('user', fn ($user) => $user->where('property_portal_role', $role)))
                ->when($q !== '', function ($query) use ($q) {
                    $like = '%'.$q.'%';
                    $query->where(fn ($sub) => $sub->where('subject', 'like', $like)->orWhere('body', 'like', $like)->orWhere('to_address', 'like', $like));
                })
                ->latest('id')->limit(25)->get()
            : collect();

        $export = strtolower((string) $request->query('export', ''));
        if (Schema::hasTable('pm_portal_actions') && in_array($export, ['csv', 'xls', 'pdf', 'word'], true)) {
            $rows = PmPortalAction::query()
                ->with('user:id,name,email')
                ->when($role !== '', fn ($query) => $query->where('portal_role', $role))
                ->when($q !== '', function ($query) use ($q) {
                    $like = '%'.$q.'%';
                    $query->where(function ($sub) use ($like) {
                        $sub->where('action_key', 'like', $like)
                            ->orWhere('notes', 'like', $like)
                            ->orWhere('portal_role', 'like', $like);
                    });
                })
                ->latest('id')
                ->limit(5000)
                ->get();

            return TabularExport::stream(
                'superadmin-audit-trail-'.now()->format('Ymd_His'),
                ['When', 'User', 'Email', 'Role', 'Action key', 'Notes'],
                function () use ($rows) {
                    foreach ($rows as $item) {
                        yield [
                            optional($item->created_at)->format('Y-m-d H:i:s') ?? '',
                            (string) ($item->user?->name ?? '—'),
                            (string) ($item->user?->email ?? ''),
                            (string) ($item->portal_role ?? ''),
                            (string) ($item->action_key ?? ''),
                            (string) ($item->notes ?? ''),
                        ];
                    }
                },
                $export
            );
        }

        return view('superadmin.console.audit_trail', [
            'items' => $items,
            'loginEvents' => $loginEvents,
            'q' => $q,
            'role' => $role,
            'perPage' => $perPage,
            'tablesReady' => Schema::hasTable('pm_portal_actions'),
        ]);
    }

    public function paymentGateways(SubscriptionGatewayManager $gateways): View
    {
        return view('superadmin.console.payment_gateways', ['catalog' => $gateways->catalog(), 'selectedGateway' => $gateways->selected()]);
    }

    public function updatePaymentGateway(Request $request, SubscriptionGatewayManager $gateways): RedirectResponse
    {
        $data = $request->validate(['gateway' => ['required', Rule::in(['daraja', 'paystack', 'pesapal', 'intasend', 'flutterwave', 'tingg', 'dpo'])]]);
        if (! $gateways->isReady($data['gateway'])) return back()->withErrors(['gateway' => 'Configure this gateway’s credentials and callback before selecting it.']);
        $gateways->setSelected($data['gateway']);
        return back()->with('success', 'Subscription payment gateway switched to '.$gateways->catalog()[$data['gateway']]['label'].'.');
    }

    public function subscriptionPackages(Request $request)
    {
        $packages = Schema::hasTable('subscription_packages')
            ? SubscriptionPackage::query()->ordered()->get()
            : collect();

        return view('superadmin.console.subscription_packages', [
            'packages' => $packages,
            'tablesReady' => Schema::hasTable('subscription_packages'),
        ]);
    }

    public function storeSubscriptionPackage(Request $request): RedirectResponse
    {
        if (! Schema::hasTable('subscription_packages')) {
            return redirect()->route('superadmin.console.packages')
                ->withErrors(['error' => 'Subscription packages table is not ready.']);
        }

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'min_units' => ['required', 'integer', 'min:1'],
            'unlimited_units' => ['required', 'boolean'],
            'max_units' => ['exclude_if:unlimited_units,1', 'required', 'integer', 'min:1'],
            'monthly_price_ksh' => ['required', 'numeric', 'min:0'],
            'annual_price_ksh' => ['nullable', 'numeric', 'min:0'],
            'included_units' => ['required', 'integer', 'min:1'],
            'extra_unit_price_ksh' => ['required', 'numeric', 'min:0'],
            'is_active' => ['required', 'boolean'],
            'features' => ['nullable', 'array'],
            'workspace_mode' => ['nullable', 'in:management,listings_only'],
        ]);
        if ($validator->fails()) {
            return redirect()->route('superadmin.console.packages')
                ->withErrors($validator)
                ->withInput();
        }
        $data = $validator->validated();

        if (isset($data['max_units']) && $data['max_units'] < $data['min_units']) {
            return redirect()->route('superadmin.console.packages')
                ->withErrors(['max_units' => 'Maximum units must be greater than or equal to minimum units.'])
                ->withInput();
        }

        $data['max_units'] = ($data['unlimited_units'] ?? false) ? null : $data['max_units'];
        unset($data['unlimited_units']);
        $data['workspace_mode'] = $data['workspace_mode'] ?? 'management';
        $data['sort_order'] = 0;
        SubscriptionPackage::create($data);

        return redirect()->route('superadmin.console.packages')
            ->with('success', 'Subscription package created successfully.');
    }

    public function updateSubscriptionPackage(Request $request, SubscriptionPackage $package): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'min_units' => ['required', 'integer', 'min:1'],
            'unlimited_units' => ['required', 'boolean'],
            'max_units' => ['exclude_if:unlimited_units,1', 'required', 'integer', 'min:1'],
            'monthly_price_ksh' => ['required', 'numeric', 'min:0'],
            'annual_price_ksh' => ['nullable', 'numeric', 'min:0'],
            'included_units' => ['required', 'integer', 'min:1'],
            'extra_unit_price_ksh' => ['required', 'numeric', 'min:0'],
            'is_active' => ['required', 'boolean'],
            'features' => ['nullable', 'array'],
            'workspace_mode' => ['nullable', 'in:management,listings_only'],
        ]);
        if ($validator->fails()) {
            return redirect()->route('superadmin.console.packages', ['edit_package' => $package->id])
                ->withErrors($validator)
                ->withInput();
        }
        $data = $validator->validated();

        if (isset($data['max_units']) && $data['max_units'] < $data['min_units']) {
            return redirect()->route('superadmin.console.packages', ['edit_package' => $package->id])
                ->withErrors(['max_units' => 'Maximum units must be greater than or equal to minimum units.'])
                ->withInput();
        }

        $data['max_units'] = ($data['unlimited_units'] ?? false) ? null : $data['max_units'];
        unset($data['unlimited_units']);
        $data['workspace_mode'] = $data['workspace_mode'] ?? 'management';
        $package->update($data);

        return redirect()->route('superadmin.console.packages')
            ->with('success', 'Subscription package updated successfully.');
    }

    public function deleteSubscriptionPackage(SubscriptionPackage $package): RedirectResponse
    {
        if ($package->agentSubscriptions()->exists()) {
            return redirect()->route('superadmin.console.packages')
                ->withErrors(['error' => 'Cannot delete package with existing subscriptions.']);
        }

        $package->delete();

        return redirect()->route('superadmin.console.packages')
            ->with('success', 'Subscription package deleted successfully.');
    }

    public function agentSubscriptions(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $status = $request->query('status', '');
        $package = $request->query('package', '');
        $workspaceType = in_array($request->query('workspace_type'), ['agency', 'self_managed_landlord'], true)
            ? (string) $request->query('workspace_type')
            : '';
        $perPage = \App\Support\ListPageSize::resolve($request->query('per_page'), 25);

        $query = Schema::hasTable('agent_subscriptions')
            ? AgentSubscription::query()
                ->with(['user:id,name,email,property_workspace_type', 'subscriptionPackage:id,name,monthly_price_ksh'])
                ->when($q !== '', function ($builder) use ($q) {
                    $builder->whereHas('user', function ($userQuery) use ($q) {
                        $userQuery->where('name', 'like', '%'.$q.'%')
                            ->orWhere('email', 'like', '%'.$q.'%');
                    });
                })
                ->when($workspaceType !== '' && Schema::hasColumn('users', 'property_workspace_type'), fn ($builder) => $builder->whereHas('user', fn ($userQuery) => $userQuery->where('property_workspace_type', $workspaceType)))
                ->when($status !== '', fn ($builder) => $builder->where('status', $status))
                ->when($package !== '', fn ($builder) => $builder->where('subscription_package_id', $package))
                ->latest('id')
            : null;

        // Keep workspace owners visible even before their first paid/complimentary
        // subscription row exists (for example, during a trial or pending checkout).
        $workspaceQuery = Schema::hasTable('users')
            ? User::query()->where('property_portal_role', 'agent')
                ->when($q !== '', fn ($builder) => $builder->where(fn ($userQuery) => $userQuery->where('name', 'like', '%'.$q.'%')->orWhere('email', 'like', '%'.$q.'%')))
                ->when($workspaceType !== '' && Schema::hasColumn('users', 'property_workspace_type'), fn ($builder) => $builder->where('property_workspace_type', $workspaceType))
                ->latest('id')
            : null;
        $workspaceAccounts = $workspaceQuery ? $workspaceQuery->paginate(15, ['*'], 'workspaces_page')->withQueryString() : collect();
        $workspaceSubscriptions = Schema::hasTable('agent_subscriptions') && $workspaceAccounts->isNotEmpty()
            ? AgentSubscription::query()->with('subscriptionPackage:id,name')->whereIn('user_id', $workspaceAccounts->pluck('id'))->latest('id')->get()->unique('user_id')->keyBy('user_id')
            : collect();
        $workspaceCheckouts = Schema::hasTable('agent_subscription_checkouts') && $workspaceAccounts->isNotEmpty()
            ? AgentSubscriptionCheckout::query()->whereIn('user_id', $workspaceAccounts->pluck('id'))->latest('id')->get()->unique('user_id')->keyBy('user_id')
            : collect();

        $export = strtolower((string) $request->query('export', ''));
        if ($query && in_array($export, ['csv', 'xls', 'pdf', 'word'], true)) {
            $rows = (clone $query)->limit(5000)->get();

            return TabularExport::stream(
                'superadmin-agent-subscriptions-'.now()->format('Ymd_His'),
                ['Workspace owner', 'Email', 'Workspace type', 'Package', 'Status', 'Start Date', 'End Date', 'Price Paid', 'Payment Method'],
                function () use ($rows) {
                    foreach ($rows as $item) {
                        yield [
                            (string) ($item->user?->name ?? '—'),
                            (string) ($item->user?->email ?? '—'),
                            (string) ($item->user?->propertyWorkspaceTypeLabel() ?? 'Property workspace'),
                            (string) ($item->subscriptionPackage?->name ?? '—'),
                            ucfirst((string) $item->status),
                            $item->starts_at?->format('Y-m-d') ?? '',
                            $item->ends_at?->format('Y-m-d') ?? '',
                            (string) ($item->price_paid ?? ''),
                            (string) ($item->payment_method ?? ''),
                        ];
                    }
                },
                $export
            );
        }

        $items = $query ? $query->paginate($perPage)->withQueryString() : collect();

        $packages = Schema::hasTable('subscription_packages')
            ? SubscriptionPackage::active()->ordered()->pluck('name', 'id')
            : collect();
        $cashPackages = Schema::hasTable('subscription_packages')
            ? SubscriptionPackage::active()->ordered()->get(['id', 'name', 'included_units', 'max_units', 'monthly_price_ksh', 'annual_price_ksh', 'extra_unit_price_ksh'])
            : collect();
        $cashPayments = Schema::hasTable('subscription_payments') && Schema::hasTable('subscription_invoices')
            ? DB::table('subscription_payments as payments')
                ->join('subscription_invoices as invoices', 'invoices.id', '=', 'payments.subscription_invoice_id')
                ->join('users', 'users.id', '=', 'payments.user_id')
                ->whereIn('payments.provider', ['cash', 'mpesa_manual', 'bank_transfer'])
                ->orderByDesc('payments.paid_at')
                ->limit(30)
                ->get(['payments.id', 'payments.subscription_invoice_id', 'payments.amount_ksh', 'payments.provider', 'payments.provider_reference', 'payments.status as payment_status', 'payments.metadata', 'payments.paid_at', 'users.name as agent_name', 'users.email as agent_email', 'users.property_workspace_type', 'invoices.invoice_number', 'invoices.items_snapshot'])
            : collect();
        $checkouts = Schema::hasTable('agent_subscription_checkouts')
            ? AgentSubscriptionCheckout::query()->with(['user:id,name,email,property_workspace_type', 'package:id,name'])->latest('id')->limit(40)->get()
            : collect();
        
        $agents = Schema::hasTable('users')
            ? User::where('property_portal_role', 'agent')->orderBy('name')->get(['id', 'name', 'email', 'property_workspace_type'])
            : collect();
        $applicantUnitCounts = collect();
        if (Schema::hasTable('agent_subscription_checkouts')) {
            $latestCheckoutIds = DB::table('agent_subscription_checkouts')
                ->selectRaw('MAX(id) as id')
                ->groupBy('user_id');
            $applicantUnitCounts = DB::table('agent_subscription_checkouts')
                ->whereIn('id', $latestCheckoutIds)
                ->pluck('units_count', 'user_id');
        }

        return view('superadmin.console.agent_subscriptions', [
            'items' => $items,
            'workspaceAccounts' => $workspaceAccounts,
            'workspaceSubscriptions' => $workspaceSubscriptions,
            'workspaceCheckouts' => $workspaceCheckouts,
            'packages' => $packages,
            'cashPackages' => $cashPackages,
            'agents' => $agents,
            'applicantUnitCounts' => $applicantUnitCounts,
            'q' => $q,
            'status' => $status,
            'package' => $package,
            'workspaceType' => $workspaceType,
            'perPage' => $perPage,
            'tablesReady' => Schema::hasTable('agent_subscriptions'),
            'cashPayments' => $cashPayments,
            'cashPaymentTablesReady' => Schema::hasTable('subscription_invoices') && Schema::hasTable('subscription_payments') && Schema::hasTable('subscription_usage') && Schema::hasTable('subscription_events'),
            'checkouts' => $checkouts,
            'checkoutTablesReady' => Schema::hasTable('agent_subscription_checkouts'),
        ]);
    }

    public function recordManualSubscriptionPayment(Request $request, HybridPricing $pricing): RedirectResponse
    {
        $tables = ['agent_subscriptions', 'subscription_packages', 'subscription_invoices', 'subscription_payments', 'subscription_usage', 'subscription_events'];
        foreach ($tables as $table) {
            if (! Schema::hasTable($table)) {
                return back()->withErrors(['cash_payment' => 'Billing tables are not ready. Apply the subscription billing migration before recording cash payments.']);
            }
        }

        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'subscription_package_id' => ['required', 'integer', 'exists:subscription_packages,id'],
            'units_count' => ['required', 'integer', 'min:1'],
            'billing_term' => ['required', Rule::in(['monthly', 'annual'])],
            'payment_method' => ['required', Rule::in(['cash', 'mpesa', 'bank_transfer'])],
            'onboarding' => ['nullable', 'boolean'],
            'amount_ksh' => ['required', 'numeric', 'min:0.01'],
            'discount_ksh' => ['nullable', 'numeric', 'min:0'],
            'discount_reason' => ['nullable', 'string', 'max:500', Rule::requiredIf((float) $request->input('discount_ksh', 0) > 0)],
            'paid_at' => ['required', 'date'],
            'bank_name' => ['nullable', 'string', 'max:120', Rule::requiredIf($request->input('payment_method') === 'bank_transfer'), Rule::in(array_keys(KenyanCommercialBanks::options()))],
            'payment_phone' => ['nullable', 'string', 'max:32'],
            'payment_reference' => ['nullable', 'required_if:payment_method,mpesa,bank_transfer', 'string', 'max:120', Rule::unique('subscription_payments', 'provider_reference')],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $agent = User::query()->whereKey($data['user_id'])->where('property_portal_role', 'agent')->firstOrFail();
        $package = SubscriptionPackage::query()->active()->findOrFail($data['subscription_package_id']);
        $quote = $pricing->quote($package, (int) $data['units_count'], $data['billing_term'], (bool) ($data['onboarding'] ?? false));
        $discount = round((float) ($data['discount_ksh'] ?? 0), 2);
        if ($discount >= $quote['first_payment']) {
            return back()->withErrors(['discount_ksh' => 'Discount must be less than the quoted amount; a zero-value waiver needs a separate grant workflow.'])->withInput();
        }
        $expectedAmount = round($quote['first_payment'] - $discount, 2);
        if (round((float) $data['amount_ksh'] * 100) !== round($expectedAmount * 100)) {
            return back()->withErrors(['amount_ksh' => 'Payment must equal the quote less the recorded discount: KSh '.number_format($expectedAmount, 2).'.'])->withInput();
        }

        DB::transaction(function () use ($agent, $package, $data, $quote, $discount): void {
            $paidAt = \Illuminate\Support\Carbon::parse($data['paid_at'])->startOfDay();
            $start = $paidAt->copy();
            $existing = AgentSubscription::query()->forUser($agent->id)->where('status', AgentSubscription::STATUS_ACTIVE)
                ->where(function ($query) use ($start): void { $query->whereNull('ends_at')->orWhereDate('ends_at', '>=', $start->toDateString()); })
                ->orderByDesc('ends_at')->first();
            if ($existing?->ends_at && $existing->ends_at->gte($start)) {
                $start = $existing->ends_at->copy()->addDay()->startOfDay();
            }
            $periodEnd = $data['billing_term'] === 'annual'
                ? $start->copy()->addYear()->subDay()
                : $start->copy()->addMonth()->subDay();
            $amount = round((float) $data['amount_ksh'], 2);
            $reference = trim((string) ($data['payment_reference'] ?? ''));
            if ($reference === '') $reference = 'CASH-'.now()->format('Ymd').'-'.strtoupper(\Illuminate\Support\Str::random(8));
            $bankName = ($data['payment_method'] ?? '') === 'bank_transfer'
                ? KenyanCommercialBanks::options()[$data['bank_name']]
                : null;
            $provider = match ($data['payment_method']) {
                'mpesa' => 'mpesa_manual',
                'bank_transfer' => 'bank_transfer',
                default => 'cash',
            };
            $now = now();

            $subscription = AgentSubscription::query()->create([
                'user_id' => $agent->id,
                'subscription_package_id' => $package->id,
                'status' => AgentSubscription::STATUS_ACTIVE,
                'starts_at' => $start->toDateString(),
                'ends_at' => $periodEnd->toDateString(),
                'price_paid' => $amount,
                'payment_method' => $data['payment_method'],
                'payment_reference' => $reference,
                'notes' => trim(ucfirst(str_replace('_', ' ', $data['payment_method'])).' subscription payment. '.($bankName ? 'Bank: '.$bankName.'. ' : '').(string) ($data['notes'] ?? '')),
            ]);

            $items = [
                ['description' => $package->name.' subscription ('.$data['billing_term'].')', 'quantity' => 1, 'unit_price_ksh' => $data['billing_term'] === 'annual' ? (float) ($package->annual_price_ksh ?? ($quote['base_monthly'] * 10)) : $quote['base_monthly'], 'amount_ksh' => $data['billing_term'] === 'annual' ? (float) ($package->annual_price_ksh ?? ($quote['base_monthly'] * 10)) : $quote['base_monthly']],
                ['description' => 'Additional units', 'quantity' => $quote['extra_units'], 'unit_price_ksh' => (float) $package->extra_unit_price_ksh * ($data['billing_term'] === 'annual' ? 10 : 1), 'amount_ksh' => $quote['extra_monthly'] * ($data['billing_term'] === 'annual' ? 10 : 1)],
            ];
            if ($quote['onboarding'] > 0) $items[] = ['description' => 'One-time onboarding', 'quantity' => 1, 'unit_price_ksh' => $quote['onboarding'], 'amount_ksh' => $quote['onboarding']];
            if ($discount > 0) $items[] = ['description' => 'Approved discount: '.$data['discount_reason'], 'quantity' => 1, 'unit_price_ksh' => -$discount, 'amount_ksh' => -$discount];
            $snapshot = ['package_name' => $package->name, 'package_id' => $package->id, 'units' => $quote['units'], 'included_units' => $quote['included_units'], 'extra_units' => $quote['extra_units'], 'billing_term' => $data['billing_term'], 'items' => $items, 'subtotal_ksh' => $quote['first_payment'], 'discount_ksh' => $discount, 'discount_reason' => $data['discount_reason'] ?? null, 'total_ksh' => $amount, 'currency' => 'KES', 'payment_method' => $data['payment_method'], 'bank_name' => $bankName, 'payment_phone' => $data['payment_phone'] ?? null, 'recorded_by' => auth()->id(), 'notes' => $data['notes'] ?? null];

            $invoiceId = DB::table('subscription_invoices')->insertGetId([
                'user_id' => $agent->id,
                'agent_subscription_id' => $subscription->id,
                'invoice_number' => 'CASH-'.now()->format('Ymd').'-'.strtoupper(\Illuminate\Support\Str::random(8)),
                'status' => 'paid', 'currency' => 'KES',
                'period_start' => $start->toDateString(), 'period_end' => $periodEnd->toDateString(),
                'due_at' => $paidAt->toDateString(), 'subtotal_ksh' => $quote['first_payment'], 'total_ksh' => $amount,
                'items_snapshot' => json_encode($snapshot), 'issued_at' => $now, 'paid_at' => $paidAt,
                'created_at' => $now, 'updated_at' => $now,
            ]);

            DB::table('subscription_payments')->insert([
                'subscription_invoice_id' => $invoiceId, 'user_id' => $agent->id,
                'provider' => $provider, 'provider_reference' => $reference,
                'amount_ksh' => $amount, 'currency' => 'KES', 'status' => 'succeeded',
                'metadata' => json_encode(['recorded_by' => auth()->id(), 'payment_method' => $data['payment_method'], 'bank_code' => $data['bank_name'] ?? null, 'bank_name' => $bankName, 'payer_phone' => $data['payment_phone'] ?? null, 'discount_ksh' => $discount, 'discount_reason' => $data['discount_reason'] ?? null, 'notes' => $data['notes'] ?? null]),
                'paid_at' => $paidAt, 'created_at' => $now, 'updated_at' => $now,
            ]);

            DB::table('subscription_usage')->updateOrInsert(
                ['agent_subscription_id' => $subscription->id, 'metric' => 'rentable_units', 'period_start' => $start->toDateString(), 'period_end' => $periodEnd->toDateString()],
                ['quantity' => (int) $data['units_count'], 'metadata' => json_encode(['occupied_and_vacant_billable' => true]), 'created_at' => $now, 'updated_at' => $now]
            );
            DB::table('subscription_events')->insert([
                'user_id' => $agent->id, 'agent_subscription_id' => $subscription->id,
                'event_type' => 'manual_payment_recorded', 'payload' => json_encode(['invoice_id' => $invoiceId, 'payment_method' => $data['payment_method'], 'bank_name' => $bankName, 'payment_reference' => $reference, 'amount_ksh' => $amount, 'discount_ksh' => $discount, 'discount_reason' => $data['discount_reason'] ?? null, 'recorded_by' => auth()->id()]),
                'occurred_at' => $now, 'created_at' => $now, 'updated_at' => $now,
            ]);
            if (Schema::hasTable('user_module_accesses')) {
                UserModuleAccess::query()->where('user_id', $agent->id)->where('module', 'property')->where('status', UserModuleAccess::STATUS_PENDING)->update([
                    'status' => UserModuleAccess::STATUS_APPROVED, 'approved_by' => auth()->id(), 'approved_at' => $now, 'updated_at' => $now,
                ]);
            }
        });

        return redirect()->route('superadmin.console.subscriptions')->with('success', 'Payment recorded and subscription activated.');
    }

    public function grantComplimentarySubscription(Request $request, HybridPricing $pricing): RedirectResponse
    {
        foreach (['agent_subscriptions', 'subscription_packages', 'subscription_invoices', 'subscription_usage', 'subscription_events'] as $table) {
            if (! Schema::hasTable($table)) return back()->withErrors(['grant' => 'Subscription billing tables are not ready.']);
        }
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'subscription_package_id' => ['required', 'integer', Rule::exists('subscription_packages', 'id')->where('is_active', true)],
            'units_count' => ['required', 'integer', 'min:1'],
            'billing_term' => ['required', Rule::in(['monthly', 'annual'])],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ]);
        $agent = User::query()->whereKey($data['user_id'])->where('property_portal_role', 'agent')->firstOrFail();
        $package = SubscriptionPackage::query()->active()->findOrFail($data['subscription_package_id']);
        $quote = $pricing->quote($package, (int) $data['units_count'], $data['billing_term']);
        DB::transaction(function () use ($agent, $package, $data, $quote): void {
            $start = now()->startOfDay();
            $existing = AgentSubscription::query()->forUser($agent->id)->where('status', AgentSubscription::STATUS_ACTIVE)->where(fn ($q) => $q->whereNull('ends_at')->orWhereDate('ends_at', '>=', $start->toDateString()))->orderByDesc('ends_at')->first();
            if ($existing?->ends_at && $existing->ends_at->gte($start)) $start = $existing->ends_at->copy()->addDay()->startOfDay();
            $end = $data['billing_term'] === 'annual' ? $start->copy()->addYear()->subDay() : $start->copy()->addMonth()->subDay();
            $subscription = AgentSubscription::query()->create([
                'user_id' => $agent->id, 'subscription_package_id' => $package->id, 'status' => AgentSubscription::STATUS_ACTIVE,
                'starts_at' => $start->toDateString(), 'ends_at' => $end->toDateString(), 'price_paid' => 0,
                'payment_method' => 'complimentary', 'payment_reference' => null,
                'notes' => 'Complimentary access granted by Super Admin: '.trim($data['reason']),
            ]);
            $now = now();
            $snapshot = ['package_name' => $package->name, 'package_id' => $package->id, 'units' => $quote['units'], 'billing_term' => $data['billing_term'], 'items' => [['description' => $package->name.' subscription · complimentary grant', 'quantity' => 1, 'amount_ksh' => $quote['first_payment']]], 'subtotal_ksh' => $quote['first_payment'], 'total_ksh' => 0, 'waived_ksh' => $quote['first_payment'], 'waiver_reason' => trim($data['reason']), 'currency' => 'KES'];
            $invoiceId = DB::table('subscription_invoices')->insertGetId([
                'user_id' => $agent->id, 'agent_subscription_id' => $subscription->id, 'invoice_number' => 'COMP-'.now()->format('Ymd').'-'.strtoupper(\Illuminate\Support\Str::random(8)),
                'status' => 'waived', 'currency' => 'KES', 'period_start' => $start->toDateString(), 'period_end' => $end->toDateString(), 'due_at' => $start->toDateString(),
                'subtotal_ksh' => $quote['first_payment'], 'total_ksh' => 0, 'items_snapshot' => json_encode($snapshot), 'issued_at' => $now, 'paid_at' => null, 'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('subscription_usage')->insert([
                'agent_subscription_id' => $subscription->id, 'metric' => 'rentable_units', 'quantity' => (int) $data['units_count'],
                'period_start' => $start->toDateString(), 'period_end' => $end->toDateString(), 'metadata' => json_encode(['occupied_and_vacant_billable' => true, 'complimentary' => true]), 'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('subscription_events')->insert([
                'user_id' => $agent->id, 'agent_subscription_id' => $subscription->id, 'event_type' => 'complimentary_subscription_granted',
                'payload' => json_encode(['invoice_id' => $invoiceId, 'package_id' => $package->id, 'units' => (int) $data['units_count'], 'billing_term' => $data['billing_term'], 'waived_ksh' => $quote['first_payment'], 'reason' => trim($data['reason']), 'recorded_by' => auth()->id()]),
                'occurred_at' => $now, 'created_at' => $now, 'updated_at' => $now,
            ]);
            if (Schema::hasTable('user_module_accesses')) UserModuleAccess::query()->where('user_id', $agent->id)->where('module', 'property')->where('status', UserModuleAccess::STATUS_PENDING)->update(['status' => UserModuleAccess::STATUS_APPROVED, 'approved_by' => auth()->id(), 'approved_at' => $now, 'updated_at' => $now]);
        });
        return redirect()->route('superadmin.console.subscriptions')->with('success', 'Complimentary subscription granted and waiver recorded; no payment was collected.');
    }

    public function updateAgentSubscription(Request $request, AgentSubscription $subscription): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:active,inactive,suspended,cancelled'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'notes' => ['required', 'string', 'min:5', 'max:1000'],
        ]);
        DB::transaction(function () use ($subscription, $data): void {
            $before = ['status' => $subscription->status, 'starts_at' => $subscription->starts_at?->toDateString(), 'ends_at' => $subscription->ends_at?->toDateString()];
            $subscription->update(['status' => $data['status'], 'starts_at' => $data['starts_at'], 'ends_at' => $data['ends_at'], 'notes' => trim($data['notes'])]);
            if (Schema::hasTable('subscription_usage') && $before['starts_at'] && $before['ends_at']) {
                DB::table('subscription_usage')->where('agent_subscription_id', $subscription->id)->where('metric', 'rentable_units')
                    ->where('period_start', $before['starts_at'])->where('period_end', $before['ends_at'])
                    ->update(['period_start' => $data['starts_at'], 'period_end' => $data['ends_at'] ?: $before['ends_at'], 'updated_at' => now()]);
            }
            if (Schema::hasTable('subscription_events')) DB::table('subscription_events')->insert([
                'user_id' => $subscription->user_id, 'agent_subscription_id' => $subscription->id, 'event_type' => 'admin_subscription_adjusted',
                'payload' => json_encode(['before' => $before, 'after' => ['status' => $data['status'], 'starts_at' => $data['starts_at'], 'ends_at' => $data['ends_at']], 'reason' => trim($data['notes']), 'recorded_by' => auth()->id(), 'ledger_note' => 'Paid invoices and payment records were not changed.']),
                'occurred_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        return back()->with('success', 'Agent subscription updated successfully.');
    }

    public function deleteAgentSubscription(AgentSubscription $subscription): RedirectResponse
    {
        $this->cancelSubscriptionRecord($subscription, 'Cancelled by Super Admin');

        return back()->with('success', 'Subscription cancelled. Its invoice and payment history were retained.');
    }

    public function bulkAgentSubscriptions(Request $request): RedirectResponse
    {
        if (! Schema::hasTable('agent_subscriptions')) {
            return back()->withErrors(['error' => 'Agent subscriptions table is not ready.']);
        }

        $data = $request->validate([
            'bulk_action' => ['required', Rule::in(['cancel', 'set_status'])],
            'status' => ['required_if:bulk_action,set_status', 'nullable', Rule::in(['active', 'inactive', 'suspended', 'cancelled'])],
            'reason' => ['required_if:bulk_action,set_status', 'nullable', 'string', 'min:5', 'max:1000'],
            'ids' => ['required', 'array', 'max:300'],
            'ids.*' => ['integer', 'exists:agent_subscriptions,id'],
        ]);

        $ids = array_values(array_unique(array_map('intval', $data['ids'])));

        if ($data['bulk_action'] === 'cancel') {
            $subscriptions = AgentSubscription::query()->whereIn('id', $ids)->get();
            foreach ($subscriptions as $subscription) $this->cancelSubscriptionRecord($subscription, 'Bulk cancelled by Super Admin');
            return back()->with('success', 'Cancelled '.$subscriptions->count().' subscription(s); billing history was retained.');
        }

        $status = (string) $data['status'];
        $subscriptions = AgentSubscription::query()->whereIn('id', $ids)->get();
        foreach ($subscriptions as $subscription) {
            $previous = $subscription->status;
            $subscription->update(['status' => $status]);
            if (Schema::hasTable('subscription_events')) DB::table('subscription_events')->insert([
                'user_id' => $subscription->user_id, 'agent_subscription_id' => $subscription->id, 'event_type' => 'admin_subscription_adjusted',
                'payload' => json_encode(['previous_status' => $previous, 'status' => $status, 'reason' => trim((string) $data['reason']), 'recorded_by' => auth()->id(), 'billing_history_retained' => true]),
                'occurred_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return back()->with('success', 'Updated '.$subscriptions->count().' subscription(s) to '.ucfirst($status).'; billing history was retained.');
    }

    public function verifySubscriptionCheckout(AgentSubscriptionCheckout $checkout, PaystackSubscriptionService $paystack): RedirectResponse
    {
        if ($checkout->status === 'paid') return back()->with('success', 'This checkout is already marked paid.');
        if (! filled($checkout->paystack_reference)) return back()->withErrors(['checkout' => 'This attempt has no Paystack reference to verify. Generate a retry link first.']);
        $verified = $paystack->verify((string) $checkout->paystack_reference);
        if (! $verified) return back()->withErrors(['checkout' => 'Paystack could not verify this reference. No subscription or payment record was changed.']);
        if (($verified['status'] ?? null) === 'success') {
            if (! $paystack->activateFromVerifiedData($verified)) return back()->withErrors(['checkout' => 'Paystack returned success, but the amount, currency, or customer did not match this checkout. Please reconcile manually.']);
            return back()->with('success', 'Paystack confirmed payment and the subscription was activated.');
        }
        if (in_array(($verified['status'] ?? ''), ['failed', 'abandoned'], true)) {
            $checkout->update(['status' => ($verified['status'] === 'abandoned' ? 'abandoned' : 'failed')]);
            if (Schema::hasTable('subscription_events')) DB::table('subscription_events')->insert([
                'user_id' => $checkout->user_id, 'agent_subscription_id' => null, 'event_type' => 'checkout_verified_unpaid',
                'payload' => json_encode(['checkout_id' => $checkout->id, 'reference' => $checkout->paystack_reference, 'provider_status' => $verified['status'], 'recorded_by' => auth()->id()]),
                'occurred_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            return back()->with('success', 'Paystack confirmed this checkout was '.$verified['status'].'. A new attempt can now be initialized.');
        }
        return back()->with('success', 'Paystack reports this attempt as '.($verified['status'] ?? 'pending').'; no access was granted.');
    }

    public function retrySubscriptionCheckout(AgentSubscriptionCheckout $checkout, PaystackSubscriptionService $paystack, \App\Services\Integrations\MpesaDarajaService $daraja, SubscriptionGatewayManager $gateways): RedirectResponse
    {
        if (in_array($checkout->status, ['paid', 'reconciliation_required'], true)) return back()->withErrors(['checkout' => $checkout->status === 'paid' ? 'Paid checkouts cannot be retried.' : 'This payment needs reconciliation before another attempt can be made.']);
        $checkout->loadMissing('user');
        $meta = is_array($checkout->meta) ? $checkout->meta : [];
        $supportedGateways = ['daraja', 'paystack', 'pesapal', 'intasend', 'flutterwave', 'tingg', 'dpo'];
        $gateway = in_array($checkout->payment_method, $supportedGateways, true) ? $checkout->payment_method : $gateways->selected();
        if (! $gateways->isReady($gateway)) return back()->withErrors(['checkout' => 'The payment provider is not configured.']);
        if ($gateway === 'daraja') {
            if (! $checkout->phone) return back()->withErrors(['checkout' => 'This checkout has no M-Pesa phone. The agent must create a new checkout with a valid number.']);
            $config = $gateways->darajaConfiguration();
            $daraja = new \App\Services\Integrations\MpesaDarajaService($config);
            $phone = $daraja->normalizeMsisdn((string) $checkout->phone);
            $shortcode = trim((string) ($config['stk_shortcode'] ?? ''));
            $attempt = $daraja->stkPush(['BusinessShortCode' => $shortcode, 'TransactionType' => 'CustomerPayBillOnline', 'Amount' => (int) round((float) $checkout->amount), 'PartyA' => $phone, 'PartyB' => $shortcode, 'PhoneNumber' => $phone, 'AccountReference' => 'SUB-'.$checkout->id, 'TransactionDesc' => 'Property ERP subscription']);
            $body = $attempt['body'] ?? [];
            $requestId = (string) ($body['CheckoutRequestID'] ?? '');
            if (! $attempt['ok'] || $requestId === '') return back()->withErrors(['checkout' => $attempt['message'] ?: 'Daraja did not accept the STK request.']);
            $meta['daraja'] = ['checkout_request_id' => $requestId, 'merchant_request_id' => $body['MerchantRequestID'] ?? null, 'initialized_at' => now()->toIso8601String()];
            $checkout->update(['status' => 'pending', 'payment_method' => 'daraja', 'checkout_request_id' => $requestId, 'merchant_request_id' => $body['MerchantRequestID'] ?? null, 'meta' => $meta]);
            if (Schema::hasTable('subscription_events')) DB::table('subscription_events')->insert([
                'user_id' => $checkout->user_id, 'agent_subscription_id' => null, 'event_type' => 'checkout_retry_initialized',
                'payload' => json_encode(['checkout_id' => $checkout->id, 'provider' => 'daraja', 'checkout_request_id' => $requestId, 'recorded_by' => auth()->id()]),
                'occurred_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            return back()->with('success', 'A new Daraja STK prompt was sent to '.$phone.'.');
        }
        if ($gateway !== 'paystack') {
            if ($gateway === 'tingg' && ! $checkout->phone) return back()->withErrors(['checkout' => 'This checkout has no mobile number. The agent must create a new checkout with a valid number.']);
            $attempt = app(\App\Services\Payments\HostedSubscriptionGatewayService::class)->initiate($checkout, $gateway);
            if (! $attempt['ok'] || ! filled($attempt['url'] ?? null)) return back()->withErrors(['checkout' => $attempt['message'] ?: 'The provider could not initialize a new attempt.']);
            $meta = array_replace_recursive($meta, $attempt['meta'] ?? []);
            $meta['authorization_url'] = $attempt['url'];
            $meta['admin_retry'] = ['url' => $attempt['url'], 'reference' => $attempt['reference'] ?? null, 'created_at' => now()->toIso8601String(), 'created_by' => auth()->id()];
            $checkout->update(['status' => 'pending', 'payment_method' => $gateway, 'paystack_reference' => $attempt['reference'] ?? null, 'meta' => $meta]);
            if (Schema::hasTable('subscription_events')) DB::table('subscription_events')->insert([
                'user_id' => $checkout->user_id, 'agent_subscription_id' => null, 'event_type' => 'checkout_retry_initialized',
                'payload' => json_encode(['checkout_id' => $checkout->id, 'provider' => $gateway, 'reference' => $attempt['reference'] ?? null, 'recorded_by' => auth()->id()]),
                'occurred_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            return back()->with('success', 'A new '.$gateway.' secure payment link was created. Share the checkout link with the agent.');
        }
        $attempt = $paystack->initialize($checkout);
        if (! $attempt['ok'] || ! filled($attempt['url'])) return back()->withErrors(['checkout' => $attempt['message'] ?: 'Paystack could not initialize a new attempt.']);
        $meta['admin_retry'] = ['url' => $attempt['url'], 'reference' => $attempt['reference'], 'created_at' => now()->toIso8601String(), 'created_by' => auth()->id()];
        $meta['authorization_url'] = $attempt['url'];
        $meta['access_code'] = $attempt['access_code'];
        $checkout->update(['status' => 'pending', 'payment_method' => 'paystack', 'paystack_reference' => $attempt['reference'], 'meta' => $meta]);
        if (Schema::hasTable('subscription_events')) DB::table('subscription_events')->insert([
            'user_id' => $checkout->user_id, 'agent_subscription_id' => null, 'event_type' => 'checkout_retry_initialized',
            'payload' => json_encode(['checkout_id' => $checkout->id, 'reference' => $attempt['reference'], 'recorded_by' => auth()->id()]),
            'occurred_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        return back()->with('success', 'A new secure payment link was created. Share the checkout link with the agent.');
    }

    public function recordExternalSubscriptionRefund(Request $request, int $payment): RedirectResponse
    {
        $data = $request->validate([
            'refund_reference' => ['required', 'string', 'max:120'],
            'refunded_at' => ['required', 'date'],
            'reason' => ['required', 'string', 'min:8', 'max:1000'],
        ]);
        if (! Schema::hasTable('subscription_payments') || ! Schema::hasTable('subscription_invoices')) return back()->withErrors(['refund' => 'Billing tables are unavailable.']);
        DB::transaction(function () use ($payment, $data): void {
            $row = DB::table('subscription_payments')->lockForUpdate()->find($payment);
            abort_unless($row, 404);
            if (! in_array($row->provider, ['cash', 'mpesa_manual', 'bank_transfer'], true)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['refund' => 'Gateway refunds must be issued in Paystack first; this screen records confirmed off-platform refunds only.']);
            }
            if ($row->status !== 'succeeded') throw \Illuminate\Validation\ValidationException::withMessages(['refund' => 'Only a successful payment can be refunded, and it may only be refunded once.']);
            $metadata = is_string($row->metadata) ? (json_decode($row->metadata, true) ?: []) : [];
            $metadata['external_refund'] = ['reference' => trim($data['refund_reference']), 'refunded_at' => $data['refunded_at'], 'reason' => trim($data['reason']), 'recorded_by' => auth()->id(), 'recorded_at' => now()->toIso8601String()];
            DB::table('subscription_payments')->where('id', $row->id)->update(['status' => 'refunded', 'metadata' => json_encode($metadata), 'updated_at' => now()]);
            $remainingPaid = (float) DB::table('subscription_payments')->where('subscription_invoice_id', $row->subscription_invoice_id)->where('status', 'succeeded')->sum('amount_ksh');
            DB::table('subscription_invoices')->where('id', $row->subscription_invoice_id)->update(['status' => $remainingPaid > 0 ? 'partially_refunded' : 'refunded', 'updated_at' => now()]);
            $subscriptionId = DB::table('subscription_invoices')->where('id', $row->subscription_invoice_id)->value('agent_subscription_id');
            if ($subscriptionId && $remainingPaid <= 0) {
                $subscription = AgentSubscription::query()->whereKey($subscriptionId)->lockForUpdate()->first();
                if ($subscription && $subscription->status === AgentSubscription::STATUS_ACTIVE) $subscription->update(['status' => AgentSubscription::STATUS_CANCELLED, 'notes' => trim((string) $subscription->notes.' Cancelled after confirmed full external refund.')]);
            }
            if (Schema::hasTable('subscription_events')) DB::table('subscription_events')->insert([
                'user_id' => $row->user_id, 'agent_subscription_id' => $subscriptionId,
                'event_type' => 'manual_subscription_payment_refunded', 'payload' => json_encode(['payment_id' => $row->id, 'invoice_id' => $row->subscription_invoice_id, 'amount_ksh' => $row->amount_ksh, 'refund_reference' => trim($data['refund_reference']), 'refunded_at' => $data['refunded_at'], 'reason' => trim($data['reason']), 'recorded_by' => auth()->id()]),
                'occurred_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        });
        return back()->with('success', 'Confirmed external refund recorded against the original payment and invoice.');
    }

    private function cancelSubscriptionRecord(AgentSubscription $subscription, string $reason): void
    {
        DB::transaction(function () use ($subscription, $reason): void {
            $before = $subscription->status;
            $subscription->update(['status' => AgentSubscription::STATUS_CANCELLED, 'notes' => trim((string) $subscription->notes.' '.$reason)]);
            if (Schema::hasTable('subscription_events')) DB::table('subscription_events')->insert([
                'user_id' => $subscription->user_id, 'agent_subscription_id' => $subscription->id, 'event_type' => 'admin_subscription_cancelled',
                'payload' => json_encode(['previous_status' => $before, 'reason' => $reason, 'recorded_by' => auth()->id(), 'billing_history_retained' => true]),
                'occurred_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        });
    }

    public function bulkSubscriptionPackages(Request $request): RedirectResponse
    {
        if (! Schema::hasTable('subscription_packages')) {
            return redirect()->route('superadmin.console.packages')
                ->withErrors(['error' => 'Subscription packages table is not ready.']);
        }

        $validator = Validator::make($request->all(), [
            'bulk_action' => ['required', Rule::in(['delete', 'set_active'])],
            'is_active' => ['required_if:bulk_action,set_active', 'nullable', 'boolean'],
            'ids' => ['required', 'array', 'max:200'],
            'ids.*' => ['integer', 'exists:subscription_packages,id'],
        ]);
        if ($validator->fails()) {
            return redirect()->route('superadmin.console.packages')->withErrors($validator);
        }
        $data = $validator->validated();

        $ids = array_values(array_unique(array_map('intval', $data['ids'])));

        if ($data['bulk_action'] === 'set_active') {
            $flag = (bool) $data['is_active'];
            $updated = SubscriptionPackage::query()->whereIn('id', $ids)->update(['is_active' => $flag]);

            return redirect()->route('superadmin.console.packages')
                ->with('success', 'Updated '.(int) $updated.' package(s) to '.($flag ? 'active' : 'inactive').'.');
        }

        $deleted = 0;
        $skipped = 0;
        $packages = SubscriptionPackage::query()->whereIn('id', $ids)->get();
        foreach ($packages as $package) {
            if ($package->agentSubscriptions()->exists()) {
                $skipped++;

                continue;
            }
            $package->delete();
            $deleted++;
        }

        $msg = 'Deleted '.$deleted.' package(s).';
        if ($skipped > 0) {
            $msg .= ' Skipped '.$skipped.' in-use package(s).';
        }

        return redirect()->route('superadmin.console.packages')->with('success', $msg);
    }

    public function auditTrailExportSelected(Request $request): RedirectResponse|StreamedResponse
    {
        if (! Schema::hasTable('pm_portal_actions')) {
            return back()->withErrors(['error' => 'Audit table is not ready.']);
        }

        $data = $request->validate([
            'ids' => ['required', 'array', 'max:2000'],
            'ids.*' => ['integer', 'min:1'],
            'format' => ['nullable', Rule::in(['csv', 'xls', 'pdf'])],
        ]);

        $format = $data['format'] ?? 'csv';
        $ids = array_values(array_unique(array_map('intval', $data['ids'])));

        $rows = PmPortalAction::query()
            ->whereIn('id', $ids)
            ->with('user:id,name,email')
            ->latest('id')
            ->get();

        if ($rows->isEmpty()) {
            return back()->withErrors(['export' => 'No matching audit rows found for the selection.']);
        }

        return TabularExport::stream(
            'superadmin-audit-selected-'.now()->format('Ymd_His'),
            ['When', 'User', 'Email', 'Role', 'Action key', 'Notes'],
            function () use ($rows) {
                foreach ($rows as $item) {
                    yield [
                        optional($item->created_at)->format('Y-m-d H:i:s') ?? '',
                        (string) ($item->user?->name ?? '—'),
                        (string) ($item->user?->email ?? ''),
                        (string) ($item->portal_role ?? ''),
                        (string) ($item->action_key ?? ''),
                        (string) ($item->notes ?? ''),
                    ];
                }
            },
            $format
        );
    }

}

