<?php

namespace App\Support\Property;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Route;

/**
 * Phase 2 — contextual workspace tab definitions and route matching.
 */
final class PropertyWorkspaceTabs
{
    /** Routes that belong to Settings (admin) rather than Collections operational tabs. */
    public static function settingsAdminRoutePatterns(): array
    {
        return [
            'property.revenue.utilities.periods.overrides.*',
            'property.revenue.utilities.period-overrides.*',
            'property.revenue.utilities.period_overrides.*',
        ];
    }

    /**
     * @return list<string>
     */
    public static function implementedWorkspaceKeys(): array
    {
        return [
            'portfolio',
            'tenants',
            'collections',
            'payments',
            'maintenance',
            'hr',
            'vendors',
            'listings',
            'communications',
            'financials',
            'reports',
            'analytics',
            'accounting',
            'settings',
        ];
    }

    /**
     * Card-grid landing routes — navigation should skip these and open the first workspace tab.
     *
     * @return list<string>
     */
    public static function hubShellRoutes(): array
    {
        return [
            'property.properties.index',
            'property.tenants.index',
            'property.maintenance.index',
            'property.listings.index',
            'property.communications.index',
            'property.performance.index',
            'property.hr.index',
        ];
    }

    public static function isHubShellRoute(?string $routeName): bool
    {
        $routeName = trim((string) $routeName);

        return $routeName !== '' && in_array($routeName, self::hubShellRoutes(), true);
    }

    /**
     * @return array{route: string, route_params?: array<string, mixed>, query?: array<string, mixed>}|null
     */
    public static function defaultEntryTab(string $workspaceKey): ?array
    {
        $tabs = self::tabsFor($workspaceKey);
        if ($tabs === []) {
            return null;
        }

        foreach ($tabs as $tab) {
            $route = (string) ($tab['route'] ?? '');
            if ($route !== '' && ! self::isHubShellRoute($route)) {
                return $tab;
            }
        }

        return $tabs[0];
    }

    public static function defaultEntryUrl(string $workspaceKey): ?string
    {
        $entry = self::defaultEntryTab($workspaceKey);
        if ($entry === null) {
            return null;
        }

        return self::tabUrl($entry);
    }

    /**
     * Carry bound route parameters (e.g. {property}) into generated URLs when omitted.
     *
     * @param  array<string, mixed>  $routeParams
     * @return array<string, mixed>
     */
    public static function routeParamsWithContext(array $routeParams, string $routeName): array
    {
        try {
            $route = Route::getRoutes()->getByName($routeName);
            if ($route === null) {
                return $routeParams;
            }

            foreach ($route->parameterNames() as $name) {
                if (array_key_exists($name, $routeParams) && $routeParams[$name] !== null && $routeParams[$name] !== '') {
                    continue;
                }

                $bound = request()->route($name);
                if ($bound === null) {
                    continue;
                }

                $routeParams[$name] = is_object($bound) && method_exists($bound, 'getKey')
                    ? $bound->getKey()
                    : $bound;
            }
        } catch (\Throwable) {
            // Best-effort only — caller may still fail with UrlGenerationException.
        }

        return $routeParams;
    }

    /**
     * @param  array{route: string, route_params?: array<string, mixed>, query?: array<string, mixed>}  $tab
     */
    public static function tabUrl(array $tab): string
    {
        $routeName = (string) $tab['route'];
        $routeParams = self::routeParamsWithContext($tab['route_params'] ?? [], $routeName);
        $url = route($routeName, $routeParams, false);
        $query = $tab['query'] ?? [];
        if ($query !== []) {
            $url .= (str_contains($url, '?') ? '&' : '?').http_build_query($query);
        }

        return $url;
    }

    public static function redirectToDefaultEntry(string $workspaceKey): RedirectResponse
    {
        $url = self::defaultEntryUrl($workspaceKey);
        abort_if($url === null, 404);

        return redirect()->to($url);
    }

    public static function resolveWorkspaceKey(?string $routeName): ?string
    {
        $routeName = trim((string) $routeName);
        if ($routeName === '') {
            return null;
        }

        if (PropertyNavigation::routeIsActive($routeName, self::settingsAdminRoutePatterns())) {
            return 'settings';
        }

        $workspace = PropertyNavigation::workspaceForRoute($routeName);

        return is_array($workspace) ? (string) ($workspace['key'] ?? '') : null;
    }

    public static function shouldShow(?string $routeName): bool
    {
        $routeName = trim((string) $routeName);
        if ($routeName === '') {
            return false;
        }

        if (! PropertyNavMode::showShellWorkspaceTabs()) {
            return false;
        }

        $workspaceKey = self::resolveWorkspaceKey($routeName);
        if ($workspaceKey === null || ! in_array($workspaceKey, self::implementedWorkspaceKeys(), true)) {
            return false;
        }

        // Keep Collections tabs on statement line review — it is a register view, not an entity form.
        $keepWorkspaceTabs = [
            'property.revenue.statements.show',
            'property.payments.receipt.show',
            'property.revenue.utilities.periods.show',
            'property.listings.create',
        ];

        if (! in_array($routeName, $keepWorkspaceTabs, true)) {
            foreach (['.show', '.edit', '.create', '.print', '.pdf', '.download'] as $suffix) {
                if (str_ends_with($routeName, $suffix)) {
                    return false;
                }
            }
        }

        $hiddenRoutes = [
            'property.invoices.lease_info',
            'property.payments.receipt.show',
            'property.payments.receipt.download',
            'property.revenue.invoices.edit',
            'property.accounting.entries.show',
            'property.accounting.audit_trail.show',
            'property.accounting.payroll.show',
            'property.listings.applications.show',
            'property.properties.offboarding',
        ];

        if (str_contains($routeName, '.offboarding')) {
            return false;
        }

        return ! in_array($routeName, $hiddenRoutes, true);
    }

    /**
     * @return list<array{
     *     key: string,
     *     label: string,
     *     route: string,
     *     route_params?: array<string, mixed>,
     *     active: list<string>,
     *     query?: array<string, mixed>|null,
     *     query_exclude?: array<string, mixed>|null,
     *     requires_any_pm_permission?: list<string>,
     *     hub_title?: string,
     *     hub_description?: string,
     * }>
     */
    public static function tabsFor(string $workspaceKey, ?User $user = null): array
    {
        $tabs = self::filterTabsForUser(self::configurationTabsFor($workspaceKey), $user);
        $tabs = self::filterTabsForWorkspaceType($workspaceKey, $tabs, $user);

        if ($workspaceKey !== 'settings') {
            return $tabs;
        }

        foreach ($tabs as &$tab) {
            if (($tab['key'] ?? null) === 'system') {
                // System setup is a real workspace with its own clear second-level
                // navigation. Open it directly instead of leaving users on a category card page.
                $tab['route'] = 'property.settings.system_setup';
                unset($tab['query'], $tab['query_exclude'], $tab['query_default']);
                continue;
            }

            $tab['route'] = 'property.settings.index';
            $tab['query'] = ['section' => (string) ($tab['key'] ?? 'people')];
            // The section query selects this category only on the Settings
            // landing route. Detail routes (for example Branding) should use
            // their active route patterns without requiring a section query.
            $tab['query_route'] = 'property.settings.index';
        }
        unset($tab);

        return $tabs;
    }

    /**
     * Tab definitions available to Super Admin's mobile navigation editor.
     *
     * @return list<array<string, mixed>>
     */
    public static function configurationTabsFor(string $workspaceKey): array
    {
        $tabs = match ($workspaceKey) {
            'portfolio' => [
                ['key' => 'properties', 'label' => 'Properties', 'route' => 'property.properties.list', 'active' => ['property.properties.list', 'property.properties.store', 'property.properties.store_json', 'property.properties.update', 'property.properties.destroy', 'property.properties.offboarding', 'property.properties.offboarding.*']],
                ['key' => 'units', 'label' => 'Units', 'route' => 'property.properties.units', 'active' => ['property.properties.units', 'property.units.*']],
                ['key' => 'occupancy', 'label' => 'Occupancy', 'route' => 'property.properties.occupancy', 'active' => ['property.properties.occupancy', 'property.properties.occupancy.*']],
                ['key' => 'landlords', 'label' => 'Landlords', 'route' => 'property.landlords.index', 'active' => ['property.landlords.*'], 'query_exclude' => ['manage_links' => '1']],
                ['key' => 'landlord_links', 'label' => 'Landlord links', 'route' => 'property.landlords.index', 'query' => ['manage_links' => '1'], 'active' => ['property.landlords.*']],
                ['key' => 'amenities', 'label' => 'Amenities', 'route' => 'property.properties.amenities', 'active' => ['property.properties.amenities', 'property.properties.amenities.*']],
                ['key' => 'performance', 'label' => 'Performance', 'route' => 'property.properties.performance', 'active' => ['property.properties.performance']],
            ],
            'tenants' => [
                ['key' => 'directory', 'label' => 'Tenants', 'route' => 'property.tenants.directory', 'active' => ['property.tenants.directory', 'property.tenants.directory.*', 'property.tenants.store', 'property.tenants.store_json', 'property.tenants.update', 'property.tenants.destroy']],
                ['key' => 'leases', 'label' => 'Leases', 'route' => 'property.tenants.leases', 'active' => ['property.tenants.leases', 'property.leases.*'], 'query_exclude' => ['tab' => 'expiry']],
                ['key' => 'notices', 'label' => 'Notices', 'route' => 'property.tenants.notices', 'active' => ['property.tenants.notices', 'property.tenants.notices.*']],
                ['key' => 'movements', 'label' => 'Move-ins/out', 'route' => 'property.tenants.movements', 'active' => ['property.tenants.movements', 'property.tenants.movements.*']],
                ['key' => 'compliance', 'label' => 'Compliance', 'route' => 'property.tenants.profiles', 'active' => ['property.tenants.profiles', 'property.tenants.import', 'property.tenants.import.*']],
                ['key' => 'listings', 'label' => 'Listings', 'route' => 'property.listings.vacant', 'active' => ['property.listings.*']],
            ],
            'collections' => [
                ['key' => 'overview', 'label' => 'Overview', 'route' => 'property.revenue.overview', 'active' => ['property.revenue.overview', 'property.revenue.index']],
                ['key' => 'rent_roll', 'label' => 'Rent roll', 'route' => 'property.revenue.rent_roll', 'active' => ['property.revenue.rent_roll']],
                ['key' => 'arrears', 'label' => 'Arrears', 'route' => 'property.revenue.arrears', 'active' => ['property.revenue.arrears', 'property.revenue.arrears.*']],
                ['key' => 'invoices', 'label' => 'Invoices', 'route' => 'property.revenue.invoices', 'active' => ['property.revenue.invoices', 'property.revenue.invoices.*', 'property.invoices.*']],
                ['key' => 'uninvoiced', 'label' => 'Uninvoiced leases', 'route' => 'property.revenue.uninvoiced_leases', 'active' => ['property.revenue.uninvoiced_leases', 'property.revenue.uninvoiced_leases.*']],
                ['key' => 'tenant_credits', 'label' => 'Tenant credits', 'route' => 'property.revenue.tenant_credits', 'active' => ['property.revenue.tenant_credits', 'property.tenants.credit.*']],
                ['key' => 'utilities', 'label' => 'Utilities', 'route' => 'property.revenue.utilities', 'active' => ['property.revenue.utilities', 'property.revenue.utilities.*', 'property.revenue.meters', 'property.tenants.utility.statement']],
                ['key' => 'penalties', 'label' => 'Penalties', 'route' => 'property.revenue.penalties', 'active' => ['property.revenue.penalties', 'property.revenue.penalties.*']],
            ],
            'payments' => [
                ['key' => 'payments', 'label' => 'Payment activity', 'route' => 'property.revenue.payments', 'active' => ['property.revenue.payments', 'property.revenue.payments.*', 'property.payments.*']],
                ['key' => 'reconciliation', 'label' => 'Reconciliation', 'route' => 'property.revenue.reconciliation', 'active' => ['property.revenue.reconciliation']],
                ['key' => 'receipts', 'label' => 'Receipts', 'route' => 'property.revenue.receipts', 'active' => ['property.revenue.receipts']],
                ['key' => 'etims', 'label' => 'eTIMS', 'route' => 'property.revenue.etims', 'active' => ['property.revenue.etims', 'property.revenue.etims.*']],
                ['key' => 'matched', 'label' => 'Matched', 'route' => 'property.equity.matched', 'active' => ['property.equity.matched', 'property.equity.matched.*']],
                ['key' => 'unmatched', 'label' => 'Unmatched', 'route' => 'property.equity.unmatched', 'active' => ['property.equity.unmatched', 'property.equity.unmatched.*', 'property.equity.all']],
                ['key' => 'mpesa_inbox', 'label' => 'M-Pesa inbox', 'route' => 'property.revenue.mpesa_inbox', 'active' => ['property.revenue.mpesa_inbox', 'property.revenue.mpesa_inbox.*']],
                ['key' => 'statements', 'label' => 'Statement uploads', 'route' => 'property.revenue.statements.index', 'active' => ['property.revenue.statements.*']],
            ],
            'maintenance' => [
                ['key' => 'requests', 'label' => 'Requests', 'route' => 'property.maintenance.requests', 'active' => ['property.maintenance.requests', 'property.maintenance.requests.*']],
                ['key' => 'jobs', 'label' => 'Jobs', 'route' => 'property.maintenance.jobs', 'active' => ['property.maintenance.jobs', 'property.maintenance.jobs.*']],
                ['key' => 'history', 'label' => 'History', 'route' => 'property.maintenance.history', 'active' => ['property.maintenance.history']],
                ['key' => 'costs', 'label' => 'Costs', 'route' => 'property.maintenance.costs', 'active' => ['property.maintenance.costs']],
                ['key' => 'frequency', 'label' => 'Issue frequency', 'route' => 'property.maintenance.frequency', 'active' => ['property.maintenance.frequency']],
                ['key' => 'vendors', 'label' => 'Suppliers', 'route' => 'property.vendors.directory', 'active' => ['property.vendors.*']],
            ],
            'hr' => [
                ['key' => 'my_hr', 'label' => 'My HR', 'route' => 'property.hr.me', 'active' => ['property.hr.me']],
                ['key' => 'employees', 'label' => 'Employees', 'route' => 'property.hr.employees.index', 'active' => ['property.hr.employees.*']],
                ['key' => 'leaves', 'label' => 'Leave', 'route' => 'property.hr.leaves.index', 'active' => ['property.hr.leaves.*']],
                ['key' => 'attendance', 'label' => 'Attendance', 'route' => 'property.hr.attendance.index', 'active' => ['property.hr.attendance.*']],
                ['key' => 'recruitment', 'label' => 'Recruitment', 'route' => 'property.hr.recruitment.index', 'active' => ['property.hr.recruitment.*']],
                ['key' => 'calendar', 'label' => 'Holiday calendar', 'route' => 'property.hr.calendar.index', 'active' => ['property.hr.calendar.*']],
                ['key' => 'reports', 'label' => 'HR reports', 'route' => 'property.hr.reports.index', 'active' => ['property.hr.reports.*']],
                ['key' => 'claims', 'label' => 'Expense claims', 'route' => 'property.hr.claims', 'active' => ['property.hr.claims*']],
                ['key' => 'payroll', 'label' => 'Payroll', 'route' => 'property.accounting.payroll', 'active' => ['property.accounting.payroll', 'property.accounting.payroll.*']],
            ],
            'vendors' => [
                ['key' => 'hub', 'label' => 'Hub', 'route' => 'property.vendors.index', 'active' => ['property.vendors.index']],
                ['key' => 'directory', 'label' => 'Directory', 'route' => 'property.vendors.directory', 'active' => ['property.vendors.directory', 'property.vendors.store', 'property.vendors.show', 'property.vendors.edit', 'property.vendors.update', 'property.vendors.destroy']],
                ['key' => 'bills', 'label' => 'Bills listing', 'route' => 'property.vendors.bills', 'active' => ['property.vendors.bills', 'property.vendors.bills.*']],
                ['key' => 'expense_requisitions', 'label' => 'Expense requisitions', 'route' => 'property.vendors.expense_requisitions', 'active' => ['property.vendors.expense_requisitions', 'property.vendors.expense_requisitions.*']],
                ['key' => 'bidding', 'label' => 'RFQ & bidding', 'route' => 'property.vendors.bidding', 'active' => ['property.vendors.bidding', 'property.vendors.bidding.*']],
                ['key' => 'quotes', 'label' => 'Quotes', 'route' => 'property.vendors.quotes', 'active' => ['property.vendors.quotes']],
                ['key' => 'work_records', 'label' => 'Work records', 'route' => 'property.vendors.work_records', 'active' => ['property.vendors.work_records']],
                ['key' => 'performance', 'label' => 'Performance', 'route' => 'property.vendors.performance', 'active' => ['property.vendors.performance']],
            ],
            'listings' => [
                ['key' => 'setup', 'label' => 'Setup', 'route' => 'property.listings.create', 'active' => ['property.listings.create']],
                ['key' => 'vacant', 'label' => 'Vacant units', 'route' => 'property.listings.vacant', 'active' => ['property.listings.vacant', 'property.listings.vacant.*']],
                ['key' => 'ads', 'label' => 'Live ads', 'route' => 'property.listings.ads', 'active' => ['property.listings.ads']],
                ['key' => 'leads', 'label' => 'Leads', 'route' => 'property.listings.leads', 'active' => ['property.listings.leads', 'property.listings.leads.*']],
                ['key' => 'applications', 'label' => 'Applications', 'route' => 'property.listings.applications', 'active' => ['property.listings.applications', 'property.listings.applications.*']],
            ],
            'communications' => [
                ['key' => 'hub', 'label' => 'Hub', 'route' => 'property.communications.index', 'active' => ['property.communications.index']],
                ['key' => 'notifications', 'label' => 'Notifications', 'route' => 'property.notifications', 'active' => ['property.notifications', 'property.notifications.*']],
                ['key' => 'sms', 'label' => 'SMS', 'route' => 'property.communications.messages', 'query' => ['channel' => 'sms'], 'active' => ['property.communications.messages', 'property.communications.messages.*']],
                ['key' => 'emails', 'label' => 'Emails', 'route' => 'property.communications.messages', 'query' => ['channel' => 'email'], 'active' => ['property.communications.messages', 'property.communications.messages.*']],
                ['key' => 'provider_sms', 'label' => 'Provider SMS', 'route' => 'property.communications.sms_provider', 'active' => ['property.communications.sms_provider']],
                ['key' => 'bulk', 'label' => 'Bulk messaging', 'route' => 'property.communications.bulk', 'active' => ['property.communications.bulk', 'property.communications.bulk.*', 'property.communications.recipients']],
                ['key' => 'templates', 'label' => 'Message templates', 'route' => 'property.communications.templates', 'active' => ['property.communications.templates', 'property.communications.templates.*']],
                ['key' => 'rent_templates', 'label' => 'Rent reminder stages', 'route' => 'property.communications.rent_templates', 'active' => ['property.communications.rent_templates', 'property.communications.rent_templates.*']],
                ['key' => 'schedules', 'label' => 'Schedules', 'route' => 'property.communications.schedules', 'active' => ['property.communications.schedules', 'property.communications.schedules.*']],
                ['key' => 'conversations', 'label' => 'Conversations', 'route' => 'property.communications.conversations', 'active' => ['property.communications.conversations', 'property.communications.conversations.*']],
            ],
            'financials' => [
                ['key' => 'overview', 'label' => 'Overview', 'route' => 'property.financials.index', 'active' => ['property.financials.index']],
                ['key' => 'income_expenses', 'label' => 'Income & expenses', 'route' => 'property.financials.income_expenses', 'active' => ['property.financials.income_expenses']],
                ['key' => 'cash_flow', 'label' => 'Cash flow', 'route' => 'property.financials.cash_flow', 'active' => ['property.financials.cash_flow']],
                ['key' => 'owner_balances', 'label' => 'Owner balances', 'route' => 'property.financials.owner_balances', 'active' => ['property.financials.owner_balances']],
                ['key' => 'commission', 'label' => 'Earnings & commission', 'route' => 'property.financials.commission', 'active' => ['property.financials.commission']],
            ],
            'reports' => [
                ['key' => 'tenant', 'label' => 'Tenant', 'route' => 'property.reports.tenant.statements', 'active' => ['property.reports.tenant', 'property.reports.tenant.*']],
                ['key' => 'landlord', 'label' => 'Landlord', 'route' => 'property.reports.landlord.statements', 'active' => ['property.reports.landlord', 'property.reports.landlord.*']],
                ['key' => 'expense', 'label' => 'Expense', 'route' => 'property.reports.expense.income_expenses_summary', 'active' => ['property.reports.expense.income_expenses_summary', 'property.reports.expense.maintenance_expense', 'property.reports.expense.utility_aging', 'property.reports.expense.vendor_expense_work', 'property.reports.expense.cash_book']],
                ['key' => 'meters', 'label' => 'Meters', 'route' => 'property.reports.expense.utility_billing', 'active' => ['property.reports.expense.utility_billing']],
                ['key' => 'maintenance', 'label' => 'Maintenance', 'route' => 'property.reports.maintenance.history', 'active' => ['property.reports.maintenance', 'property.reports.maintenance.*']],
                ['key' => 'financial', 'label' => 'Financial', 'route' => 'property.reports.financial.profit_loss_summary', 'active' => ['property.reports.financial', 'property.reports.financial.*']],
                ['key' => 'analytics', 'label' => 'Analytics', 'route' => 'property.performance.index', 'active' => ['property.performance.*']],
            ],
            'analytics' => [
                ['key' => 'overview', 'label' => 'Overview', 'route' => 'property.performance.index', 'active' => ['property.performance.index']],
                ['key' => 'collection_rate', 'label' => 'Collection rate', 'route' => 'property.performance.collection_rate', 'active' => ['property.performance.collection_rate']],
                ['key' => 'vacancy', 'label' => 'Vacancy', 'route' => 'property.performance.vacancy', 'active' => ['property.performance.vacancy']],
                ['key' => 'arrears_trends', 'label' => 'Arrears trends', 'route' => 'property.performance.arrears_trends', 'active' => ['property.performance.arrears_trends']],
                ['key' => 'maintenance_trends', 'label' => 'Maintenance trends', 'route' => 'property.performance.maintenance_trends', 'active' => ['property.performance.maintenance_trends']],
                ['key' => 'tenant_reliability', 'label' => 'Tenant reliability', 'route' => 'property.performance.tenant_reliability', 'active' => ['property.performance.tenant_reliability']],
            ],
            'accounting' => [
                ['key' => 'overview', 'label' => 'Overview', 'route' => 'property.accounting.index', 'active' => ['property.accounting.index']],
                ['key' => 'financial_overview', 'label' => 'Financial overview', 'route' => 'property.financials.index', 'active' => ['property.financials.*']],
                ['key' => 'gl', 'label' => 'GL', 'route' => 'property.accounting.entries', 'active' => ['property.accounting.entries', 'property.accounting.entries.*', 'property.accounting.gl.*']],
                ['key' => 'receivables', 'label' => 'Receivables', 'route' => 'property.accounting.receivables.accounts', 'active' => ['property.accounting.receivables.*']],
                ['key' => 'payables', 'label' => 'Payables', 'route' => 'property.accounting.payables.landlord_payment_fees', 'active' => ['property.accounting.payables.*']],
                ['key' => 'cash_bank', 'label' => 'Cash & Bank', 'route' => 'property.accounting.cash_bank.reconciliation', 'active' => ['property.accounting.cash_bank.*', 'property.accounting.reports.cash_book', 'property.accounting.reports.cash_book.*']],
                ['key' => 'reports', 'label' => 'Reports', 'route' => 'property.accounting.reports.trial_balance', 'active' => ['property.accounting.reports.trial_balance', 'property.accounting.reports.trial_balance.*', 'property.accounting.reports.income_statement', 'property.accounting.reports.income_statement.*', 'property.accounting.reports.balance_sheet', 'property.accounting.reports.aged_receivables', 'property.accounting.reports.aged_payables', 'property.accounting.reports.deposit_liability']],
                ['key' => 'controls', 'label' => 'Controls', 'route' => 'property.accounting.audit_trail', 'active' => ['property.accounting.audit_trail', 'property.accounting.audit_trail.*', 'property.accounting.controls.*']],
                ['key' => 'payroll', 'label' => 'Payroll', 'route' => 'property.accounting.payroll', 'active' => ['property.accounting.payroll', 'property.accounting.payroll.*']],
                ['key' => 'setup', 'label' => 'Setup', 'route' => 'property.accounting.settings.account_mapping', 'active' => ['property.accounting.settings.*', 'property.accounting.payroll.settings', 'property.accounting.payroll.settings.*']],
            ],
            'settings' => self::settingsPrimaryTabsCatalog(),
            default => [],
        };

        return $tabs;
    }

    /**
     * Sidebar flyout items — same destinations as workspace tabs.
     *
     * @return list<array{label: string, route: string, active: list<string>, route_params?: array<string, mixed>, query?: array<string, mixed>}>
     */
    public static function flyoutFor(string $workspaceKey, ?User $user = null): array
    {
        $items = [];
        foreach (self::tabsFor($workspaceKey, $user) as $tab) {
            $item = [
                'label' => (string) ($tab['label'] ?? ''),
                'route' => (string) ($tab['route'] ?? ''),
                'active' => $tab['active'] ?? [],
            ];
            if (! empty($tab['route_params']) && is_array($tab['route_params'])) {
                $item['route_params'] = $tab['route_params'];
            }
            if (! empty($tab['query']) && is_array($tab['query'])) {
                $item['query'] = $tab['query'];
            }
            $items[] = $item;
        }

        if ($workspaceKey === 'listings' && $user && ! $user->is_super_admin) {
            $items[] = [
                'key' => 'public_website',
                'label' => 'Open public website ↗',
                'route' => 'property.listings.ads',
                'url' => PropertyWorkspaceBranding::publicUrlForAgent((int) $user->subscriptionOwnerId(), '/properties'),
                'active' => ['property.listings.public_website'],
                'external' => true,
            ];
        }

        return $items;
    }

    /**
     * Settings overview cards — derived from the same tab catalog.
     *
     * @return list<array{route: string, title: string, description: string}>
     */
    public static function settingsHubItems(?User $user = null): array
    {
        $items = [];
        foreach (self::filterTabsForUser(self::settingsDetailCatalog(), $user) as $tab) {
            $description = trim((string) ($tab['hub_description'] ?? ''));
            if ($description === '') {
                continue;
            }
            $items[] = [
                'route' => (string) ($tab['route'] ?? ''),
                'title' => (string) ($tab['hub_title'] ?? $tab['label'] ?? ''),
                'description' => $description,
            ];
        }

        return $items;
    }

    /** @return list<array{key: string, title: string, description: string, items: list<array{route: string, title: string, description: string}>}> */
    public static function settingsHubSections(?User $user = null): array
    {
        $titles = [
            'people' => ['People & access', 'Staff accounts, roles, access rules, and API credentials.'],
            'payments' => ['Payments & imports', 'M-Pesa and bank connections, tax setup, data imports, and SMS payment forwarding.'],
            'billing' => ['Fees & billing rules', 'Commission, deposits, expenses, and automated billing rules.'],
            'workspace' => ['Workspace & communications', 'Regional defaults, company identity, and SMS/email provider settings.'],
            'system' => ['System setup', 'Customize navigation, forms, workflows, templates, and fields.'],
            'accounting' => ['Accounting controls', 'Ledger mappings, payroll posting, and accounting periods.'],
            'audit' => ['Activity & audit', 'Review changes made across the workspace.'],
        ];
        $keys = [
            'people' => ['roles', 'permissions', 'access_control', 'api_tokens'],
            'payments' => ['payments', 'bank', 'bank_api', 'etims', 'register_imports', 'forwarder'],
            'billing' => ['commission', 'deposits', 'expenses', 'rules', 'invoice_types'],
            'workspace' => ['branding', 'region', 'sms', 'email'],
            'system' => ['onboarding', 'system_setup', 'catalogs'],
            'accounting' => ['account_mapping', 'financial_settings', 'periods', 'payroll_settings', 'chart_accounts'],
            'audit' => ['activity'],
        ];
        $tabs = self::filterTabsForWorkspaceType(
            'settings',
            self::filterTabsForUser(self::settingsDetailCatalog(), $user),
            $user,
        );
        $byKey = [];
        foreach ($tabs as $tab) {
            $byKey[(string) ($tab['key'] ?? '')] = $tab;
        }

        $sections = [];
        foreach ($keys as $key => $sectionKeys) {
            $items = [];
            foreach ($sectionKeys as $sectionKey) {
                $tab = $byKey[$sectionKey] ?? null;
                if (! is_array($tab)) continue;
                $items[] = [
                    'route' => (string) $tab['route'],
                    'title' => (string) ($tab['hub_title'] ?? $tab['label']),
                    'description' => (string) ($tab['hub_description'] ?? ''),
                ];
            }
            if ($items === []) continue;
            [$title, $description] = $titles[$key];
            $sections[] = compact('key', 'title', 'description', 'items');
        }

        return $sections;
    }

    /**
     * True when the workspace tab strip already renders Settings destinations.
     * Page-level copies (subnav, hub_nav, field_nav) must not duplicate that row.
     */
    public static function settingsPageNavIsRedundant(?string $routeName = null): bool
    {
        $routeName = trim((string) ($routeName ?? Route::currentRouteName() ?? ''));

        return PropertyNavMode::showShellWorkspaceTabs()
            && self::shouldShow($routeName)
            && self::resolveWorkspaceKey($routeName) === 'settings';
    }

    /**
     * Canonical Settings destinations. Workspace tabs, sidebar flyout, hub cards,
     * and classic-mode page subnav all read this list.
     *
     * @return list<array<string, mixed>>
     */
    private static function settingsPrimaryTabsCatalog(): array
    {
        return [
            ['key' => 'people', 'label' => 'People & access', 'route' => 'property.settings.index', 'query' => ['section' => 'people'], 'active' => ['property.settings.roles', 'property.settings.roles.*', 'property.settings.team_users.*', 'property.settings.permissions', 'property.settings.system_setup.access', 'property.settings.system_setup.access.*', 'property.settings.api_tokens', 'property.settings.api_tokens.*'], 'requires_any_pm_permission' => ['team.users.manage', 'settings.access.manage', 'settings.manage']],
            ['key' => 'payments', 'label' => 'Payments & imports', 'route' => 'property.settings.index', 'query' => ['section' => 'payments'], 'active' => ['property.settings.payments', 'property.settings.payments.*', 'property.settings.register_imports', 'property.settings.register_imports.*', 'property.settings.bank', 'property.settings.bank.*', 'property.settings.bank_api', 'property.settings.bank_api.*', 'property.settings.etims', 'property.settings.etims.*', 'property.settings.forwarder', 'property.settings.forwarder.*']],
            ['key' => 'billing', 'label' => 'Fees & rules', 'route' => 'property.settings.index', 'query' => ['section' => 'billing'], 'active' => ['property.settings.commission', 'property.settings.commission.*', 'property.settings.deposits', 'property.settings.deposits.*', 'property.settings.expenses', 'property.settings.expenses.*', 'property.settings.rules', 'property.settings.rules.*', 'property.settings.invoice_types', 'property.settings.invoice_types.*']],
            ['key' => 'workspace', 'label' => 'Workspace & messaging', 'route' => 'property.settings.index', 'query' => ['section' => 'workspace'], 'active' => ['property.settings.branding', 'property.settings.branding.*', 'property.settings.region', 'property.settings.region.*', 'property.settings.sms', 'property.settings.sms.*', 'property.settings.email', 'property.settings.email.*']],
            ['key' => 'system', 'label' => 'System setup', 'route' => 'property.settings.index', 'query' => ['section' => 'system'], 'active' => ['property.settings.system_setup', 'property.settings.system_setup.*', 'property.settings.catalogs', 'property.settings.catalogs.*'], 'requires_any_pm_permission' => ['settings.manage']],
            ['key' => 'accounting', 'label' => 'Accounting controls', 'route' => 'property.settings.index', 'query' => ['section' => 'accounting'], 'active' => ['property.accounting.settings.*', 'property.accounting.controls.periods', 'property.accounting.controls.periods.*', 'property.accounting.payroll.settings', 'property.accounting.payroll.settings.*'], 'requires_any_pm_permission' => ['accounting.entries.manage', 'accounting.payroll.manage']],
            ['key' => 'audit', 'label' => 'Activity & audit', 'route' => 'property.settings.index', 'query' => ['section' => 'audit'], 'active' => ['property.settings.activity_log'], 'requires_any_pm_permission' => ['settings.manage', 'settings.access.manage']],
        ];
    }

    private static function settingsDetailCatalog(): array
    {
        return [
            [
                'key' => 'roles',
                'label' => 'Users & roles',
                'route' => 'property.settings.roles',
                'active' => ['property.settings.roles', 'property.settings.roles.*', 'property.settings.team_users.*'],
                'requires_any_pm_permission' => ['team.users.manage'],
                'hub_title' => 'Users & roles',
                'hub_description' => 'Add staff logins and review assignments.',
            ],
            [
                'key' => 'permissions',
                'label' => 'Permissions',
                'route' => 'property.settings.permissions',
                'active' => ['property.settings.permissions'],
                'requires_any_pm_permission' => ['settings.access.manage'],
                'hub_title' => 'Permissions',
                'hub_description' => 'View all permission keys and usage.',
            ],
            [
                'key' => 'api_tokens',
                'label' => 'API tokens',
                'route' => 'property.settings.api_tokens',
                'active' => ['property.settings.api_tokens', 'property.settings.api_tokens.*'],
                'requires_any_pm_permission' => ['settings.manage'],
                'hub_title' => 'API tokens',
                'hub_description' => 'Create and revoke workspace API credentials.',
            ],
            [
                'key' => 'access_control',
                'label' => 'Access control',
                'route' => 'property.settings.system_setup.access',
                'active' => ['property.settings.system_setup.access', 'property.settings.system_setup.access.*'],
                'requires_any_pm_permission' => ['settings.access.manage'],
                'hub_title' => 'Access control',
                'hub_description' => 'Review which users can reach modules and sensitive workspace actions.',
            ],
            [
                'key' => 'onboarding',
                'label' => 'Agency onboarding & go-live',
                'route' => 'property.settings.onboarding',
                'active' => ['property.settings.onboarding', 'property.settings.onboarding.*'],
                'requires_any_pm_permission' => ['settings.manage'],
                'hub_title' => 'Agency onboarding & go-live',
                'hub_description' => 'Track cutover control totals, privacy profile, and operational readiness before the first rent cycle.',
            ],
            [
                'key' => 'catalogs',
                'label' => 'Agency catalogs & SLAs',
                'route' => 'property.settings.catalogs',
                'active' => ['property.settings.catalogs', 'property.settings.catalogs.*'],
                'requires_any_pm_permission' => ['settings.manage'],
                'hub_title' => 'Agency catalogs & SLAs',
                'hub_description' => 'Configure branches, zones, property/unit types, layouts, and maintenance service levels.',
            ],
            [
                'key' => 'commission',
                'label' => 'Commission',
                'route' => 'property.settings.commission',
                'active' => ['property.settings.commission', 'property.settings.commission.*'],
                'hub_title' => 'Commission settings',
                'hub_description' => 'Plans and overrides.',
            ],
            [
                'key' => 'invoice_types', 'label' => 'Invoice charge types',
                'route' => 'property.settings.invoice_types',
                'active' => ['property.settings.invoice_types', 'property.settings.invoice_types.*'],
                'requires_any_pm_permission' => ['settings.manage'],
                'hub_title' => 'Invoice charge types',
                'hub_description' => 'Rename and archive agency-specific custom charge labels.',
            ],
            [
                'key' => 'payments',
                'label' => 'Payment config',
                'route' => 'property.settings.payments',
                'active' => ['property.settings.payments', 'property.settings.payments.*'],
                'hub_title' => 'Payment config (M-Pesa)',
                'hub_description' => 'Paybill, STK, settlement.',
            ],
            [
                'key' => 'register_imports',
                'label' => 'Register imports',
                'route' => 'property.settings.register_imports',
                'active' => ['property.settings.register_imports', 'property.settings.register_imports.*'],
                'requires_any_pm_permission' => ['settings.manage'],
                'hub_title' => 'Register imports',
                'hub_description' => 'Bulk-load receipt listings, vouchers, bills, and opening balances.',
            ],
            [
                'key' => 'bank',
                'label' => 'Bank sync',
                'route' => 'property.settings.bank',
                'active' => ['property.settings.bank', 'property.settings.bank.*'],
                'hub_title' => 'Collection bank sync',
                'hub_description' => 'Choose your bank (Equity, KCB, Co-op, I&M) and configure paybill API credentials.',
            ],
            [
                'key' => 'bank_api',
                'label' => 'Workspace bank APIs',
                'route' => 'property.settings.bank_api',
                'active' => ['property.settings.bank_api', 'property.settings.bank_api.*'],
                'requires_any_pm_permission' => ['settings.manage'],
                'hub_title' => 'Workspace bank API connections',
                'hub_description' => 'Securely stage each agency’s own bank credentials and environment.',
            ],
            [
                'key' => 'etims',
                'label' => 'eTIMS setup',
                'route' => 'property.settings.etims',
                'active' => ['property.settings.etims', 'property.settings.etims.*'],
                'requires_any_pm_permission' => ['settings.manage'],
                'hub_title' => 'eTIMS integration setup',
                'hub_description' => 'Taxpayer/device profile, encrypted credentials, tax codes, and sandbox readiness.',
            ],
            [
                'key' => 'branding',
                'label' => 'Branding',
                'route' => 'property.settings.branding',
                'active' => ['property.settings.branding', 'property.settings.branding.*'],
                'hub_title' => 'Branding',
                'hub_description' => 'Company name and logo used in printable docs.',
            ],
            [
                'key' => 'region',
                'label' => 'Region & currency',
                'route' => 'property.settings.region',
                'active' => ['property.settings.region', 'property.settings.region.*'],
                'requires_any_pm_permission' => ['settings.manage'],
                'hub_title' => 'Region & currency',
                'hub_description' => 'Set the workspace country, timezone, currency, and regional defaults.',
            ],
            [
                'key' => 'sms',
                'label' => 'SMS provider',
                'route' => 'property.settings.sms',
                'active' => ['property.settings.sms', 'property.settings.sms.*'],
                'requires_any_pm_permission' => ['settings.manage'],
                'hub_title' => 'SMS provider',
                'hub_description' => 'Choose the SMS gateway for this workspace.',
            ],
            [
                'key' => 'email',
                'label' => 'Email gateway',
                'route' => 'property.settings.email',
                'active' => ['property.settings.email', 'property.settings.email.*'],
                'requires_any_pm_permission' => ['settings.manage'],
                'hub_title' => 'Email gateway',
                'hub_description' => 'Configure agency SMTP credentials and sender identity.',
            ],
            [
                'key' => 'rules',
                'label' => 'Automation rules',
                'route' => 'property.settings.rules',
                'active' => ['property.settings.rules', 'property.settings.rules.*'],
                'hub_title' => 'Automation rules',
                'hub_description' => 'Penalties, reminders, guardrails.',
            ],
            [
                'key' => 'deposits',
                'label' => 'Deposit rules',
                'route' => 'property.settings.deposits',
                'active' => ['property.settings.deposits', 'property.settings.deposits.*'],
                'hub_title' => 'Deposit rules',
                'hub_description' => 'Deposit types, required flags, formulas, ledger mapping.',
            ],
            [
                'key' => 'expenses',
                'label' => 'Expense rules',
                'route' => 'property.settings.expenses',
                'active' => ['property.settings.expenses', 'property.settings.expenses.*'],
                'hub_title' => 'Expense charge rules',
                'hub_description' => 'Charge lines, required flags, formulas, and ledger mapping.',
            ],
            [
                'key' => 'forwarder',
                'label' => 'SMS forwarder',
                'route' => 'property.settings.forwarder',
                'active' => ['property.settings.forwarder', 'property.settings.forwarder.*'],
                'hub_title' => 'SMS forwarder',
                'hub_description' => 'Generate the personal token your office phone uses to forward M-Pesa SMS so payments are tagged to you.',
            ],
            [
                'key' => 'system_setup',
                'label' => 'System setup',
                'route' => 'property.settings.system_setup',
                'active' => ['property.settings.system_setup', 'property.settings.system_setup.*'],
                'requires_any_pm_permission' => ['settings.manage'],
                'hub_title' => 'System setup',
                'hub_description' => 'Adjust forms, workflows, and templates.',
            ],
            [
                'key' => 'activity',
                'label' => 'Activity log',
                'route' => 'property.settings.activity_log',
                'active' => ['property.settings.activity_log'],
                'requires_any_pm_permission' => ['settings.manage', 'settings.access.manage'],
                'hub_title' => 'Activity log',
                'hub_description' => 'Who changed settings, leases, invoices, and other system records.',
            ],
            [
                'key' => 'account_mapping',
                'label' => 'Ledger account mapping',
                'route' => 'property.accounting.settings.account_mapping',
                'active' => ['property.accounting.settings.account_mapping'],
                'requires_any_pm_permission' => ['accounting.entries.manage'],
                'hub_title' => 'Ledger account mapping',
                'hub_description' => 'Choose the ledger accounts used for rent, receipts, maintenance, and payables.',
            ],
            [
                'key' => 'financial_settings',
                'label' => 'Financial settings',
                'route' => 'property.accounting.settings.financial',
                'active' => ['property.accounting.settings.financial'],
                'requires_any_pm_permission' => ['accounting.entries.manage', 'accounting.payroll.manage'],
                'hub_title' => 'Financial settings',
                'hub_description' => 'Review commission and payroll posting defaults.',
            ],
            [
                'key' => 'chart_accounts',
                'label' => 'Chart of accounts & approvals',
                'route' => 'property.accounting.gl.chart_accounts',
                'active' => ['property.accounting.gl.chart_accounts', 'property.accounting.gl.chart_accounts.*'],
                'requires_any_pm_permission' => ['accounting.entries.manage'],
                'hub_title' => 'Chart of accounts & approvals',
                'hub_description' => 'Manage ledger accounts and account-level posting controls and approval thresholds.',
            ],
            [
                'key' => 'periods',
                'label' => 'Accounting periods',
                'route' => 'property.accounting.controls.periods',
                'active' => ['property.accounting.controls.periods', 'property.accounting.controls.periods.*'],
                'requires_any_pm_permission' => ['accounting.entries.manage'],
                'hub_title' => 'Accounting periods',
                'hub_description' => 'Set up periods and control when ledger entries can be posted.',
            ],
            [
                'key' => 'payroll_settings',
                'label' => 'Payroll settings',
                'route' => 'property.accounting.payroll.settings',
                'active' => ['property.accounting.payroll.settings', 'property.accounting.payroll.settings.*'],
                'requires_any_pm_permission' => ['accounting.payroll.manage'],
                'hub_title' => 'Payroll settings',
                'hub_description' => 'Configure payroll posting accounts and defaults.',
            ],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $tabs
     * @return list<array<string, mixed>>
     */
    private static function filterTabsForUser(array $tabs, ?User $user = null): array
    {
        $user ??= auth()->user();

        return array_values(array_filter(
            $tabs,
            static function (array $tab) use ($user): bool {
                $required = $tab['requires_any_pm_permission'] ?? null;
                if (! is_array($required) || $required === []) {
                    $required = PropertyModuleAccess::requiredForRoute((string) ($tab['route'] ?? ''));
                }

                $resolvedUser = $user instanceof User ? $user : null;
                $route = (string) ($tab['route'] ?? '');

                return PropertyModuleAccess::userHasAny($resolvedUser, $required)
                    && SubscriptionPackageFeatureAccess::allowsRoute($resolvedUser, $route);
            }
        ));
    }

    /**
     * Workspace tabs that expose a second-level sub-nav strip (Utilities-style).
     *
     * @return list<array{label: string, tabs: list<array<string, mixed>>}>
     */
    public static function subTabGroupsFor(string $workspaceKey, ?User $user = null): array
    {
        $groups = match ($workspaceKey) {
            'collections' => self::collectionsSubTabGroups(),
            'tenants' => self::tenantsSubTabGroups(),
            'maintenance' => self::maintenanceSubTabGroups(),
            'settings' => self::settingsSubTabGroups(),
            'accounting' => self::accountingSubTabGroups(),
            'reports' => self::reportsSubTabGroups(),
            default => [],
        };

        if ($workspaceKey !== 'settings') {
            $groups = array_map(static function (array $group) use ($workspaceKey, $user): array {
                $group['tabs'] = self::filterTabsForWorkspaceType($workspaceKey, $group['tabs'] ?? [], $user);

                return $group;
            }, $groups);

            return array_values(array_filter($groups, static fn (array $group): bool => ($group['tabs'] ?? []) !== []));
        }

        $groups = array_map(static function (array $group) use ($user): array {
            $group['tabs'] = self::filterTabsForWorkspaceType(
                'settings',
                self::filterTabsForUser($group['tabs'] ?? [], $user),
                $user,
            );

            return $group;
        }, $groups);

        return array_values(array_filter($groups, static fn (array $group): bool => ($group['tabs'] ?? []) !== []));
    }

    /**
     * Keep agency-only destinations out of self-managing owners' navigation.
     * These are navigation rules; route authorization continues to use the
     * existing workspace permissions and account scope.
     *
     * @param  list<array<string, mixed>>  $tabs
     * @return list<array<string, mixed>>
     */
    private static function filterTabsForWorkspaceType(string $workspaceKey, array $tabs, ?User $user): array
    {
        if (! $user?->isSelfManagedLandlordWorkspace()) {
            return $tabs;
        }

        $hiddenKeys = match ($workspaceKey) {
            'hr' => ['*'],
            'portfolio' => ['landlords', 'landlord_links'],
            'financials' => ['owner_balances', 'commission'],
            'reports' => ['landlord'],
            'accounting' => [
                'payroll', 'commission', 'property_commissions', 'landlord_payment_fees',
                'landlord_settlements', 'landlord_payables', 'landlord_payouts', 'landlord_advances',
            ],
            'settings' => ['commission', 'payroll_settings', 'financial_settings', 'landlord_fields'],
            default => [],
        };

        if (in_array('*', $hiddenKeys, true)) {
            return [];
        }

        $tabs = array_values(array_filter(
            $tabs,
            static fn (array $tab): bool => ! in_array((string) ($tab['key'] ?? ''), $hiddenKeys, true),
        ));

        // Start the Payables tab on supplier bills instead of landlord payouts.
        if ($workspaceKey === 'accounting') {
            foreach ($tabs as &$tab) {
                if (($tab['key'] ?? '') === 'payables') {
                    $tab['route'] = 'property.accounting.payables.accounts_payable';
                    $tab['active'] = ['property.accounting.payables.accounts_payable'];
                }
            }
            unset($tab);
        }

        return $tabs;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function settingsSubNavGroupTabs(string $label, ?User $user = null): array
    {
        foreach (self::subTabGroupsFor('settings', $user) as $group) {
            if (($group['label'] ?? '') === $label) {
                return $group['tabs'] ?? [];
            }
        }

        return [];
    }

    /**
     * @return list<array{label: string, tabs: list<array<string, mixed>>}>
     */
    private static function collectionsSubTabGroups(): array
    {
        return [
            [
                'label' => 'Utilities',
                'tabs' => self::collectionsUtilitySubTabs(),
            ],
        ];
    }

    /**
     * @return list<array{label: string, tabs: list<array<string, mixed>>}>
     */
    private static function tenantsSubTabGroups(): array
    {
        return [
            [
                'label' => 'Leases',
                'tabs' => [
                    ['key' => 'leases', 'label' => 'All leases', 'route' => 'property.tenants.leases', 'active' => ['property.leases.*', 'property.tenants.leases'], 'query_exclude' => ['tab' => 'expiry']],
                    ['key' => 'expiry', 'label' => 'Expiring soon', 'route' => 'property.tenants.leases', 'query' => ['tab' => 'expiry'], 'active' => ['property.tenants.leases']],
                ],
            ],
            [
                'label' => 'Listings',
                'tabs' => [
                    ['key' => 'vacant', 'label' => 'Vacant units', 'route' => 'property.listings.vacant', 'active' => ['property.listings.vacant', 'property.listings.vacant.*']],
                    ['key' => 'ads', 'label' => 'Live listings', 'route' => 'property.listings.ads', 'active' => ['property.listings.ads']],
                    ['key' => 'leads', 'label' => 'Leads', 'route' => 'property.listings.leads', 'active' => ['property.listings.leads', 'property.listings.leads.*']],
                    ['key' => 'applications', 'label' => 'Applications', 'route' => 'property.listings.applications', 'active' => ['property.listings.applications', 'property.listings.applications.*']],
                ],
            ],
        ];
    }

    /** @return list<array{label: string, tabs: list<array<string, mixed>>}> */
    private static function maintenanceSubTabGroups(): array
    {
        return [[
            'label' => 'Suppliers',
            'tabs' => [
                ['key' => 'vendor_hub', 'label' => 'Vendor hub', 'route' => 'property.vendors.index', 'active' => ['property.vendors.index']],
                ['key' => 'directory', 'label' => 'Directory', 'route' => 'property.vendors.directory', 'active' => ['property.vendors.directory', 'property.vendors.store', 'property.vendors.show', 'property.vendors.edit', 'property.vendors.update', 'property.vendors.destroy']],
                ['key' => 'bidding', 'label' => 'RFQ & bidding', 'route' => 'property.vendors.bidding', 'active' => ['property.vendors.bidding', 'property.vendors.bidding.*']],
                ['key' => 'quotes', 'label' => 'Quotes', 'route' => 'property.vendors.quotes', 'active' => ['property.vendors.quotes']],
                ['key' => 'work_records', 'label' => 'Work records', 'route' => 'property.vendors.work_records', 'active' => ['property.vendors.work_records']],
                ['key' => 'performance', 'label' => 'Performance', 'route' => 'property.vendors.performance', 'active' => ['property.vendors.performance']],
                ['key' => 'bills', 'label' => 'Vendor bills', 'route' => 'property.vendors.bills', 'active' => ['property.vendors.bills', 'property.vendors.bills.*']],
                ['key' => 'expense_requisitions', 'label' => 'Expense requisitions', 'route' => 'property.vendors.expense_requisitions', 'active' => ['property.vendors.expense_requisitions', 'property.vendors.expense_requisitions.*']],
            ],
        ]];
    }

    /**
     * @return list<array{label: string, tabs: list<array<string, mixed>>}>
     */
    private static function settingsSubTabGroups(): array
    {
        return [
            [
                'label' => 'People & access',
                'tabs' => [
                    ['key' => 'roles', 'label' => 'Users & roles', 'route' => 'property.settings.roles', 'active' => ['property.settings.roles', 'property.settings.roles.*', 'property.settings.team_users.*'], 'requires_any_pm_permission' => ['team.users.manage']],
                    ['key' => 'permissions', 'label' => 'Permissions', 'route' => 'property.settings.permissions', 'active' => ['property.settings.permissions'], 'requires_any_pm_permission' => ['settings.access.manage']],
                    ['key' => 'access_control', 'label' => 'Module access', 'route' => 'property.settings.system_setup.access', 'active' => ['property.settings.system_setup.access', 'property.settings.system_setup.access.*'], 'requires_any_pm_permission' => ['settings.access.manage']],
                    ['key' => 'api_tokens', 'label' => 'API tokens', 'route' => 'property.settings.api_tokens', 'active' => ['property.settings.api_tokens', 'property.settings.api_tokens.*'], 'requires_any_pm_permission' => ['settings.manage']],
                ],
            ],
            [
                'label' => 'Payments & imports',
                'tabs' => [
                    ['key' => 'payments', 'label' => 'M-Pesa', 'route' => 'property.settings.payments', 'active' => ['property.settings.payments', 'property.settings.payments.*'], 'requires_any_pm_permission' => ['settings.manage']],
                    ['key' => 'bank', 'label' => 'Bank sync', 'route' => 'property.settings.bank', 'active' => ['property.settings.bank', 'property.settings.bank.*']],
                    ['key' => 'bank_api', 'label' => 'Bank APIs', 'route' => 'property.settings.bank_api', 'active' => ['property.settings.bank_api', 'property.settings.bank_api.*'], 'requires_any_pm_permission' => ['settings.manage']],
                    ['key' => 'etims', 'label' => 'eTIMS', 'route' => 'property.settings.etims', 'active' => ['property.settings.etims', 'property.settings.etims.*'], 'requires_any_pm_permission' => ['settings.manage']],
                    ['key' => 'register_imports', 'label' => 'Register imports', 'route' => 'property.settings.register_imports', 'active' => ['property.settings.register_imports', 'property.settings.register_imports.*'], 'requires_any_pm_permission' => ['settings.manage']],
                    ['key' => 'forwarder', 'label' => 'M-Pesa SMS forwarder', 'route' => 'property.settings.forwarder', 'active' => ['property.settings.forwarder', 'property.settings.forwarder.*']],
                ],
            ],
            [
                'label' => 'Fees & rules',
                'tabs' => [
                    ['key' => 'commission', 'label' => 'Commission', 'route' => 'property.settings.commission', 'active' => ['property.settings.commission', 'property.settings.commission.*']],
                    ['key' => 'deposits', 'label' => 'Deposits', 'route' => 'property.settings.deposits', 'active' => ['property.settings.deposits', 'property.settings.deposits.*']],
                    ['key' => 'expenses', 'label' => 'Expenses', 'route' => 'property.settings.expenses', 'active' => ['property.settings.expenses', 'property.settings.expenses.*']],
                    ['key' => 'rules', 'label' => 'Automation', 'route' => 'property.settings.rules', 'active' => ['property.settings.rules', 'property.settings.rules.*']],
                    ['key' => 'invoice_types', 'label' => 'Invoice charge types', 'route' => 'property.settings.invoice_types', 'active' => ['property.settings.invoice_types', 'property.settings.invoice_types.*'], 'requires_any_pm_permission' => ['settings.manage']],
                ],
            ],
            [
                'label' => 'Workspace & messaging',
                'tabs' => [
                    ['key' => 'branding', 'label' => 'Branding', 'route' => 'property.settings.branding', 'active' => ['property.settings.branding', 'property.settings.branding.*']],
                    ['key' => 'region', 'label' => 'Region & currency', 'route' => 'property.settings.region', 'active' => ['property.settings.region', 'property.settings.region.*'], 'requires_any_pm_permission' => ['settings.manage']],
                    ['key' => 'sms', 'label' => 'SMS provider', 'route' => 'property.settings.sms', 'active' => ['property.settings.sms', 'property.settings.sms.*'], 'requires_any_pm_permission' => ['settings.manage']],
                    ['key' => 'email', 'label' => 'Email gateway', 'route' => 'property.settings.email', 'active' => ['property.settings.email', 'property.settings.email.*'], 'requires_any_pm_permission' => ['settings.manage']],
                ],
            ],
            [
                'label' => 'Activity & audit',
                'tabs' => [
                    ['key' => 'activity', 'label' => 'Activity log', 'route' => 'property.settings.activity_log', 'active' => ['property.settings.activity_log'], 'requires_any_pm_permission' => ['settings.manage', 'settings.access.manage']],
                ],
            ],
            [
                'label' => 'System setup',
                'tabs' => [
                    ['key' => 'hub', 'label' => 'Overview', 'route' => 'property.settings.system_setup', 'active' => ['property.settings.system_setup']],
                    ['key' => 'application', 'label' => 'Navigation & layout', 'route' => 'property.settings.system_setup.application', 'active' => ['property.settings.system_setup.application', 'property.settings.system_setup.application.*']],
                    ['key' => 'forms', 'label' => 'Form switches', 'route' => 'property.settings.system_setup.forms', 'active' => ['property.settings.system_setup.forms', 'property.settings.system_setup.forms.*']],
                    ['key' => 'workflows', 'label' => 'Workflows', 'route' => 'property.settings.system_setup.workflows', 'active' => ['property.settings.system_setup.workflows', 'property.settings.system_setup.workflows.*']],
                    ['key' => 'templates', 'label' => 'Templates', 'route' => 'property.settings.system_setup.templates', 'active' => ['property.settings.system_setup.templates', 'property.settings.system_setup.templates.*']],
                    ['key' => 'catalogs', 'label' => 'Catalogs & SLAs', 'route' => 'property.settings.catalogs', 'active' => ['property.settings.catalogs', 'property.settings.catalogs.*'], 'requires_any_pm_permission' => ['settings.manage']],
                ],
            ],
            [
                'label' => 'Field modules',
                'tabs' => [
                    ['key' => 'property_fields', 'label' => 'Property', 'route' => 'property.settings.system_setup.property_onboarding_fields', 'active' => ['property.settings.system_setup.property_onboarding_fields', 'property.settings.system_setup.property_onboarding_fields.*']],
                    ['key' => 'unit_fields', 'label' => 'Units', 'route' => 'property.settings.system_setup.unit_fields', 'active' => ['property.settings.system_setup.unit_fields', 'property.settings.system_setup.unit_fields.*']],
                    ['key' => 'amenity_fields', 'label' => 'Amenities', 'route' => 'property.settings.system_setup.amenity_fields', 'active' => ['property.settings.system_setup.amenity_fields', 'property.settings.system_setup.amenity_fields.*']],
                    ['key' => 'landlord_fields', 'label' => 'Landlords', 'route' => 'property.settings.system_setup.landlord_fields', 'active' => ['property.settings.system_setup.landlord_fields', 'property.settings.system_setup.landlord_fields.*']],
                    ['key' => 'lead_fields', 'label' => 'Leads', 'route' => 'property.settings.system_setup.lead_fields', 'active' => ['property.settings.system_setup.lead_fields', 'property.settings.system_setup.lead_fields.*']],
                    ['key' => 'rental_application_fields', 'label' => 'Applications', 'route' => 'property.settings.system_setup.rental_application_fields', 'active' => ['property.settings.system_setup.rental_application_fields', 'property.settings.system_setup.rental_application_fields.*']],
                    ['key' => 'tenant_fields', 'label' => 'Tenants', 'route' => 'property.settings.system_setup.tenant_fields', 'active' => ['property.settings.system_setup.tenant_fields', 'property.settings.system_setup.tenant_fields.*']],
                    ['key' => 'lease_fields', 'label' => 'Leases', 'route' => 'property.settings.system_setup.lease_fields', 'active' => ['property.settings.system_setup.lease_fields', 'property.settings.system_setup.lease_fields.*']],
                    ['key' => 'maintenance_fields', 'label' => 'Maintenance', 'route' => 'property.settings.system_setup.maintenance_fields', 'active' => ['property.settings.system_setup.maintenance_fields', 'property.settings.system_setup.maintenance_fields.*']],
                    ['key' => 'vendor_fields', 'label' => 'Vendors', 'route' => 'property.settings.system_setup.vendor_fields', 'active' => ['property.settings.system_setup.vendor_fields', 'property.settings.system_setup.vendor_fields.*']],
                    ['key' => 'invoice_fields', 'label' => 'Invoices', 'route' => 'property.settings.system_setup.invoice_fields', 'active' => ['property.settings.system_setup.invoice_fields', 'property.settings.system_setup.invoice_fields.*']],
                    ['key' => 'tenant_notice_fields', 'label' => 'Notices', 'route' => 'property.settings.system_setup.tenant_notice_fields', 'active' => ['property.settings.system_setup.tenant_notice_fields', 'property.settings.system_setup.tenant_notice_fields.*']],
                    ['key' => 'movement_fields', 'label' => 'Movements', 'route' => 'property.settings.system_setup.movement_fields', 'active' => ['property.settings.system_setup.movement_fields', 'property.settings.system_setup.movement_fields.*']],
                ],
            ],
        ];
    }

    /**
     * @return array{label: string, tabs: list<array<string, mixed>>}|null
     */
    public static function resolveActiveSubTabGroup(?string $routeName): ?array
    {
        $routeName = trim((string) $routeName);
        if ($routeName === '') {
            return null;
        }

        // The settings hub keeps the selected category's destinations available
        // in the same second-level navigation used by its detail pages.
        if ($routeName === 'property.settings.index') {
            $section = (string) request()->query('section', 'people');
            $labels = [
                'people' => 'People & access',
                'payments' => 'Payments & imports',
                'billing' => 'Fees & rules',
                'workspace' => 'Workspace & messaging',
                'system' => 'System setup',
                'accounting' => 'Accounting controls',
                'audit' => 'Activity & audit',
            ];
            $label = $labels[$section] ?? 'People & access';
            foreach (self::subTabGroupsFor('settings') as $group) {
                if (($group['label'] ?? '') === $label) {
                    return $group;
                }
            }

            return null;
        }

        if (PropertyNavigation::routeIsActive($routeName, self::settingsAdminRoutePatterns())) {
            return null;
        }

        $workspaceKey = self::resolveWorkspaceKey($routeName);
        if ($workspaceKey === null) {
            return null;
        }

        foreach (self::subTabGroupsFor($workspaceKey) as $group) {
            foreach ($group['tabs'] as $tab) {
                if (self::tabIsActive($tab, $routeName)) {
                    return $group;
                }
            }
        }

        return null;
    }

    /**
     * @return list<array{label: string, tabs: list<array<string, mixed>>}>
     */
    private static function accountingSubTabGroups(): array
    {
        return [
            [
                'label' => 'Financial overview',
                'tabs' => [
                    ['key' => 'summary', 'label' => 'Overview', 'route' => 'property.financials.index', 'active' => ['property.financials.index']],
                    ['key' => 'income_expenses', 'label' => 'Income & expenses', 'route' => 'property.financials.income_expenses', 'active' => ['property.financials.income_expenses']],
                    ['key' => 'cash_flow', 'label' => 'Cash flow', 'route' => 'property.financials.cash_flow', 'active' => ['property.financials.cash_flow']],
                    ['key' => 'owner_balances', 'label' => 'Owner balances', 'route' => 'property.financials.owner_balances', 'active' => ['property.financials.owner_balances']],
                    ['key' => 'commission', 'label' => 'Earnings & commission', 'route' => 'property.financials.commission', 'active' => ['property.financials.commission']],
                ],
            ],
            [
                'label' => 'GL',
                'tabs' => [
                    ['key' => 'entries', 'label' => 'Journal entries', 'route' => 'property.accounting.entries', 'active' => ['property.accounting.entries', 'property.accounting.entries.*']],
                    ['key' => 'chart', 'label' => 'Chart of accounts', 'route' => 'property.accounting.gl.chart_accounts', 'active' => ['property.accounting.gl.chart_accounts', 'property.accounting.gl.chart_accounts.*']],
                    ['key' => 'batches', 'label' => 'Journal batches', 'route' => 'property.accounting.gl.journal_batches', 'active' => ['property.accounting.gl.journal_batches', 'property.accounting.gl.journal_batches.*']],
                ],
            ],
            [
                'label' => 'Receivables',
                'tabs' => [
                    ['key' => 'accounts', 'label' => 'AR accounts', 'route' => 'property.accounting.receivables.accounts', 'active' => ['property.accounting.receivables.accounts']],
                    ['key' => 'tenant_statements', 'label' => 'Tenant statements', 'route' => 'property.accounting.receivables.tenant_statements', 'active' => ['property.accounting.receivables.tenant_statements']],
                ],
            ],
            [
                'label' => 'Payables',
                'tabs' => [
                    ['key' => 'landlord_payment_fees', 'label' => 'Landlord payment & fees', 'route' => 'property.accounting.payables.landlord_payment_fees', 'active' => ['property.accounting.payables.landlord_payment_fees', 'property.accounting.payables.landlord_payment_fees.*']],
                    ['key' => 'property_commissions', 'label' => 'Property commissions', 'route' => 'property.accounting.payables.property_commissions', 'active' => ['property.accounting.payables.property_commissions']],
                    ['key' => 'payment_vouchers', 'label' => 'Payment vouchers', 'route' => 'property.accounting.payables.payment_vouchers', 'active' => ['property.accounting.payables.payment_vouchers']],
                    ['key' => 'landlord_settlements', 'label' => 'Landlord settlements', 'route' => 'property.accounting.payables.landlord_settlements', 'active' => ['property.accounting.payables.landlord_settlements', 'property.accounting.payables.landlord_settlements.*']],
                    ['key' => 'landlord_payables', 'label' => 'Landlord payables', 'route' => 'property.accounting.payables.landlord_payables', 'active' => ['property.accounting.payables.landlord_payables']],
                    ['key' => 'landlord_payouts', 'label' => 'Landlord payouts', 'route' => 'property.accounting.payables.landlord_payouts', 'active' => ['property.accounting.payables.landlord_payouts']],
                    ['key' => 'landlord_advances', 'label' => 'Advances & pay dates', 'route' => 'property.accounting.payables.landlord_advances', 'active' => ['property.accounting.payables.landlord_advances', 'property.accounting.payables.landlord_advances.*']],
                    ['key' => 'property_takeon_balances', 'label' => 'Property take-on balances', 'route' => 'property.accounting.payables.property_takeon_balances', 'active' => ['property.accounting.payables.property_takeon_balances', 'property.accounting.payables.property_takeon_balances.*']],
                    ['key' => 'accounts_payable', 'label' => 'Bills listing', 'route' => 'property.accounting.payables.accounts_payable', 'active' => ['property.accounting.payables.accounts_payable']],
                ],
            ],
            [
                'label' => 'Cash & Bank',
                'tabs' => [
                    ['key' => 'reconciliation', 'label' => 'Reconciliation', 'route' => 'property.accounting.cash_bank.reconciliation', 'active' => ['property.accounting.cash_bank.reconciliation']],
                    ['key' => 'cash_book', 'label' => 'Cash book', 'route' => 'property.accounting.reports.cash_book', 'active' => ['property.accounting.reports.cash_book', 'property.accounting.reports.cash_book.*']],
                ],
            ],
            [
                'label' => 'GL reports',
                'tabs' => [
                    ['key' => 'trial_balance', 'label' => 'Trial balance', 'route' => 'property.accounting.reports.trial_balance', 'active' => ['property.accounting.reports.trial_balance', 'property.accounting.reports.trial_balance.*']],
                    ['key' => 'income_statement', 'label' => 'Income statement', 'route' => 'property.accounting.reports.income_statement', 'active' => ['property.accounting.reports.income_statement', 'property.accounting.reports.income_statement.*']],
                    ['key' => 'balance_sheet', 'label' => 'Balance sheet', 'route' => 'property.accounting.reports.balance_sheet', 'active' => ['property.accounting.reports.balance_sheet']],
                    ['key' => 'aged_receivables', 'label' => 'Aged receivables', 'route' => 'property.accounting.reports.aged_receivables', 'active' => ['property.accounting.reports.aged_receivables']],
                    ['key' => 'aged_payables', 'label' => 'Aged payables', 'route' => 'property.accounting.reports.aged_payables', 'active' => ['property.accounting.reports.aged_payables']],
                    ['key' => 'deposit_liability', 'label' => 'Deposit liability', 'route' => 'property.accounting.reports.deposit_liability', 'active' => ['property.accounting.reports.deposit_liability']],
                ],
            ],
            [
                'label' => 'Controls',
                'tabs' => [
                    ['key' => 'audit_trail', 'label' => 'Audit trail', 'route' => 'property.accounting.audit_trail', 'active' => ['property.accounting.audit_trail', 'property.accounting.audit_trail.*']],
                    ['key' => 'reversals', 'label' => 'Reversals', 'route' => 'property.accounting.controls.reversals', 'active' => ['property.accounting.controls.reversals']],
                    ['key' => 'periods', 'label' => 'Periods', 'route' => 'property.accounting.controls.periods', 'active' => ['property.accounting.controls.periods', 'property.accounting.controls.periods.*']],
                ],
            ],
            [
                'label' => 'Setup',
                'tabs' => [
                    ['key' => 'account_mapping', 'label' => 'Account mapping', 'route' => 'property.accounting.settings.account_mapping', 'active' => ['property.accounting.settings.account_mapping']],
                    ['key' => 'financial', 'label' => 'Financial settings', 'route' => 'property.accounting.settings.financial', 'active' => ['property.accounting.settings.financial']],
                    ['key' => 'payroll_settings', 'label' => 'Payroll settings', 'route' => 'property.accounting.payroll.settings', 'active' => ['property.accounting.payroll.settings', 'property.accounting.payroll.settings.*']],
                ],
            ],
        ];
    }

    /**
     * @return list<array{label: string, tabs: list<array<string, mixed>>}>
     */
    private static function reportsSubTabGroups(): array
    {
        return [
            [
                'label' => 'Analytics',
                'tabs' => [
                    ['key' => 'overview', 'label' => 'Overview', 'route' => 'property.performance.index', 'active' => ['property.performance.index']],
                    ['key' => 'collection_rate', 'label' => 'Collection rate', 'route' => 'property.performance.collection_rate', 'active' => ['property.performance.collection_rate']],
                    ['key' => 'vacancy', 'label' => 'Vacancy', 'route' => 'property.performance.vacancy', 'active' => ['property.performance.vacancy']],
                    ['key' => 'arrears_trends', 'label' => 'Arrears trends', 'route' => 'property.performance.arrears_trends', 'active' => ['property.performance.arrears_trends']],
                    ['key' => 'maintenance_trends', 'label' => 'Maintenance trends', 'route' => 'property.performance.maintenance_trends', 'active' => ['property.performance.maintenance_trends']],
                    ['key' => 'tenant_reliability', 'label' => 'Tenant reliability', 'route' => 'property.performance.tenant_reliability', 'active' => ['property.performance.tenant_reliability']],
                ],
            ],
            [
                'label' => 'Tenant',
                'tabs' => [
                    ['key' => 'statements', 'label' => 'Statements', 'route' => 'property.reports.tenant.statements', 'active' => ['property.reports.tenant.statements']],
                    ['key' => 'rent_penalties', 'label' => 'Rent penalties', 'route' => 'property.reports.tenant.rent_penalties', 'active' => ['property.reports.tenant.rent_penalties']],
                    ['key' => 'de_allocation', 'label' => 'De-allocation', 'route' => 'property.reports.tenant.de_allocation', 'active' => ['property.reports.tenant.de_allocation']],
                    ['key' => 'allocation', 'label' => 'Allocation', 'route' => 'property.reports.tenant.allocation', 'active' => ['property.reports.tenant.allocation']],
                    ['key' => 'deposits', 'label' => 'Deposits', 'route' => 'property.reports.tenant.deposits', 'active' => ['property.reports.tenant.deposits']],
                    ['key' => 'aging_balance', 'label' => 'Aging balance', 'route' => 'property.reports.tenant.aging_balance', 'active' => ['property.reports.tenant.aging_balance']],
                    ['key' => 'statements_by_allocation', 'label' => 'By allocation', 'route' => 'property.reports.tenant.statements_by_allocation', 'active' => ['property.reports.tenant.statements_by_allocation']],
                ],
            ],
            [
                'label' => 'Landlord',
                'tabs' => [
                    ['key' => 'statements', 'label' => 'Statements', 'route' => 'property.reports.landlord.statements', 'active' => ['property.reports.landlord.statements', 'property.reports.landlord.statements.*']],
                    ['key' => 'detailed_statement', 'label' => 'Detailed statement', 'route' => 'property.reports.landlord.detailed_statement', 'active' => ['property.reports.landlord.detailed_statement']],
                    ['key' => 'balance_summary', 'label' => 'Balance summary', 'route' => 'property.reports.landlord.balance_summary', 'active' => ['property.reports.landlord.balance_summary']],
                    ['key' => 'rental_income_commissions', 'label' => 'Income & commissions', 'route' => 'property.reports.landlord.rental_income_commissions', 'active' => ['property.reports.landlord.rental_income_commissions']],
                    ['key' => 'rent_collection', 'label' => 'Rent collection', 'route' => 'property.reports.landlord.rent_collection', 'active' => ['property.reports.landlord.rent_collection']],
                    ['key' => 'property_statement', 'label' => 'Property statement', 'route' => 'property.reports.landlord.property_statement', 'active' => ['property.reports.landlord.property_statement']],
                ],
            ],
            [
                'label' => 'Expense',
                'tabs' => [
                    ['key' => 'income_expenses_summary', 'label' => 'Income & expenses', 'route' => 'property.reports.expense.income_expenses_summary', 'active' => ['property.reports.expense.income_expenses_summary']],
                    ['key' => 'maintenance_expense', 'label' => 'Maintenance expense', 'route' => 'property.reports.expense.maintenance_expense', 'active' => ['property.reports.expense.maintenance_expense']],
                    ['key' => 'utility_aging', 'label' => 'Utility AR aging', 'route' => 'property.reports.expense.utility_aging', 'active' => ['property.reports.expense.utility_aging']],
                    ['key' => 'vendor_expense_work', 'label' => 'Vendor expense work', 'route' => 'property.reports.expense.vendor_expense_work', 'active' => ['property.reports.expense.vendor_expense_work']],
                    ['key' => 'cash_book', 'label' => 'Cash book', 'route' => 'property.reports.expense.cash_book', 'active' => ['property.reports.expense.cash_book']],
                ],
            ],
            [
                'label' => 'Meters',
                'tabs' => [
                    ['key' => 'readings', 'label' => 'Readings & billing', 'route' => 'property.reports.expense.utility_billing', 'active' => ['property.reports.expense.utility_billing']],
                ],
            ],
            [
                'label' => 'Maintenance',
                'tabs' => [
                    ['key' => 'history', 'label' => 'History', 'route' => 'property.reports.maintenance.history', 'active' => ['property.reports.maintenance.history']],
                    ['key' => 'cost', 'label' => 'Cost', 'route' => 'property.reports.maintenance.cost', 'active' => ['property.reports.maintenance.cost']],
                    ['key' => 'frequency', 'label' => 'Issue frequency', 'route' => 'property.reports.maintenance.frequency', 'active' => ['property.reports.maintenance.frequency']],
                    ['key' => 'audit_trail', 'label' => 'Audit trail', 'route' => 'property.reports.maintenance.audit_trail', 'active' => ['property.reports.maintenance.audit_trail']],
                    ['key' => 'email_logs', 'label' => 'Email logs', 'route' => 'property.reports.maintenance.email_logs', 'active' => ['property.reports.maintenance.email_logs']],
                    ['key' => 'login_logs', 'label' => 'Login logs', 'route' => 'property.reports.maintenance.login_logs', 'active' => ['property.reports.maintenance.login_logs']],
                ],
            ],
            [
                'label' => 'Financial',
                'tabs' => [
                    ['key' => 'profit_loss_summary', 'label' => 'P&L summary', 'route' => 'property.reports.financial.profit_loss_summary', 'active' => ['property.reports.financial.profit_loss_summary']],
                    ['key' => 'profit_loss_comparison', 'label' => 'P&L comparison', 'route' => 'property.reports.financial.profit_loss_comparison', 'active' => ['property.reports.financial.profit_loss_comparison']],
                    ['key' => 'profit_loss_department', 'label' => 'P&L by department', 'route' => 'property.reports.financial.profit_loss_department', 'active' => ['property.reports.financial.profit_loss_department']],
                    ['key' => 'profit_loss_months', 'label' => 'P&L by month', 'route' => 'property.reports.financial.profit_loss_months', 'active' => ['property.reports.financial.profit_loss_months']],
                    ['key' => 'manufacturing_account', 'label' => 'Manufacturing account', 'route' => 'property.reports.financial.manufacturing_account', 'active' => ['property.reports.financial.manufacturing_account']],
                    ['key' => 'balance_sheet_standard', 'label' => 'Balance sheet', 'route' => 'property.reports.financial.balance_sheet_standard', 'active' => ['property.reports.financial.balance_sheet_standard']],
                    ['key' => 'balance_sheet_itemised', 'label' => 'Balance sheet (itemised)', 'route' => 'property.reports.financial.balance_sheet_itemised', 'active' => ['property.reports.financial.balance_sheet_itemised']],
                ],
            ],
        ];
    }

    /**
     * @return list<array{key: string, label: string, route: string, route_params?: array<string, mixed>, active: list<string>}>
     */
    public static function collectionsUtilitySubTabs(): array
    {
        return [
            ['key' => 'readings', 'label' => 'Record readings', 'route' => 'property.revenue.utilities', 'active' => ['property.revenue.utilities'], 'query_default' => ['ops_tab' => 'readings']],
            ['key' => 'meters', 'label' => 'Meters', 'route' => 'property.revenue.meters', 'active' => ['property.revenue.meters']],
            ['key' => 'standing', 'label' => 'Recurring charges', 'route' => 'property.revenue.utilities', 'query' => ['ops_tab' => 'standing'], 'active' => ['property.revenue.utilities']],
            ['key' => 'billing', 'label' => 'Create bills', 'route' => 'property.revenue.utilities', 'query' => ['ops_tab' => 'billing'], 'active' => ['property.revenue.utilities']],
            ['key' => 'charges', 'label' => 'Charge history', 'route' => 'property.revenue.utilities', 'query' => ['ops_tab' => 'charges'], 'active' => ['property.revenue.utilities']],
            ['key' => 'reconciliation', 'label' => 'Reconciliation', 'route' => 'property.revenue.utilities.reconciliation', 'active' => ['property.revenue.utilities.reconciliation', 'property.revenue.utilities.ledger']],
            ['key' => 'intelligence', 'label' => 'Intelligence', 'route' => 'property.revenue.utilities.analytics', 'active' => ['property.revenue.utilities.analytics']],
            ['key' => 'period_closing', 'label' => 'Period closing', 'route' => 'property.revenue.utilities.periods', 'active' => ['property.revenue.utilities.periods', 'property.revenue.utilities.periods.*']],
        ];
    }

    public static function isCollectionsUtilityRoute(?string $routeName): bool
    {
        $group = self::resolveActiveSubTabGroup($routeName);

        return is_array($group) && ($group['label'] ?? '') === 'Utilities';
    }

    public static function tabIsActive(array $tab, ?string $routeName = null): bool
    {
        $routeName = trim((string) ($routeName ?? Route::currentRouteName() ?? ''));
        if ($routeName === '') {
            return false;
        }

        if ($routeName === 'property.settings.index' && ($tab['route'] ?? null) === 'property.settings.index') {
            return (string) request()->query('section', 'people') === (string) data_get($tab, 'query.section', '');
        }

        if (! PropertyNavigation::routeIsActive($routeName, $tab['active'] ?? [])) {
            return false;
        }

        $checkQuery = empty($tab['query_route']) || $routeName === (string) $tab['query_route'];
        if ($checkQuery && ! empty($tab['query']) && is_array($tab['query'])) {
            foreach ($tab['query'] as $key => $expected) {
                if ((string) request()->query($key, '') !== (string) $expected) {
                    return false;
                }
            }
        }

        if ($checkQuery && ! empty($tab['query_default']) && is_array($tab['query_default'])) {
            foreach ($tab['query_default'] as $key => $expected) {
                $actual = request()->query($key, $expected);
                if ((string) $actual !== (string) $expected) {
                    return false;
                }
            }
        }

        if (! empty($tab['query_exclude']) && is_array($tab['query_exclude'])) {
            foreach ($tab['query_exclude'] as $key => $excluded) {
                if ((string) request()->query($key, '') === (string) $excluded) {
                    return false;
                }
            }
        }

        return true;
    }

    public static function workspaceLabel(string $workspaceKey): string
    {
        foreach (PropertyNavigation::allAgentWorkspaces() as $workspace) {
            if (($workspace['key'] ?? '') === $workspaceKey) {
                return (string) ($workspace['label'] ?? ucfirst($workspaceKey));
            }
        }

        return ucfirst($workspaceKey);
    }
}
