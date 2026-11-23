<?php

namespace App\Http\Controllers\Property\Agent;

use App\Http\Controllers\Controller;
use App\Models\PmInvoice;
use App\Models\PmPayment;
use App\Models\PmTenant;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Models\User;
use App\Support\Property\PropertyModuleAccess;
use App\Support\Property\PropertyNavigation;
use App\Support\Property\PropertyWorkspaceTabs;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Throwable;
use Illuminate\View\View;

class PropertySearchController extends Controller
{
    /**
     * @return array{scope:string,needle:string}
     */
    private function normalizeQuery(string $raw): array
    {
        $q = trim(preg_replace('/\s+/', ' ', $raw) ?? '');
        [$scope, $term] = $this->parseScopeAndTerm($q);
        $needle = $term !== '' ? $term : $q;
        return ['scope' => $scope, 'needle' => $needle];
    }

    public function index(Request $request): View
    {
        $q = (string) $request->query('q', '');
        $parsed = $this->normalizeQuery($q);
        $scope = $parsed['scope'];
        $needle = $parsed['needle'];

        $tenants = collect();
        $landlords = collect();
        $properties = collect();
        $units = collect();
        $invoices = collect();
        $payments = collect();
        $pages = [];
        $actions = [];
        $searchError = null;

        if ($q !== '') {
            try {
                $wantAll = $scope === '';
                $isNumeric = ctype_digit($needle);

                if ($wantAll || $scope === 'page') {
                    $pages = $this->searchablePages($needle);
                }
                if ($wantAll || $scope === 'action') {
                    $actions = $this->searchableActions($needle, $request->user());
                }

                if (($wantAll || $scope === 'landlord') && Schema::hasTable('users')) {
                    $landlords = User::query()
                        ->where('property_portal_role', 'landlord')
                        ->where(function ($b) use ($needle, $isNumeric) {
                            $b->where('name', 'like', '%'.$needle.'%');
                            if (Schema::hasColumn('users', 'email')) {
                                $b->orWhere('email', 'like', '%'.$needle.'%');
                            }
                            if ($isNumeric) {
                                $b->orWhere('id', (int) $needle);
                            }
                        })
                        ->withCount('landlordProperties')
                        ->orderBy('name')
                        ->limit(12)
                        ->get(['id', 'name', 'email']);
                }

                if (($wantAll || $scope === 'tenant') && Schema::hasTable('pm_tenants')) {
                    $tenants = PmTenant::query()
                        ->where(function ($b) use ($needle, $isNumeric) {
                            $b->where('name', 'like', '%'.$needle.'%');
                            if (Schema::hasColumn('pm_tenants', 'phone')) {
                                $b->orWhere('phone', 'like', '%'.$needle.'%');
                            }
                            if (Schema::hasColumn('pm_tenants', 'email')) {
                                $b->orWhere('email', 'like', '%'.$needle.'%');
                            }
                            if (Schema::hasColumn('pm_tenants', 'account_number')) {
                                $b->orWhere('account_number', 'like', '%'.$needle.'%');
                            }
                            if ($isNumeric) {
                                $b->orWhere('id', (int) $needle);
                            }
                        })
                        ->orderBy('name')
                        ->limit(12)
                        ->get(['id', 'name', 'phone', 'email']);
                }

                if (($wantAll || $scope === 'property') && Schema::hasTable('properties')) {
                    $properties = Property::query()
                        ->where(function ($b) use ($needle) {
                            $b->where('name', 'like', '%'.$needle.'%');
                            if (Schema::hasColumn('properties', 'code')) {
                                $b->orWhere('code', 'like', '%'.$needle.'%');
                            }
                            if (Schema::hasColumn('properties', 'city')) {
                                $b->orWhere('city', 'like', '%'.$needle.'%');
                            }
                            if (Schema::hasColumn('properties', 'address_line')) {
                                $b->orWhere('address_line', 'like', '%'.$needle.'%');
                            }
                        })
                        ->orderBy('name')
                        ->limit(10)
                        ->get(['id', 'name']);
                }

                if (($wantAll || $scope === 'unit') && Schema::hasTable('property_units')) {
                    $units = PropertyUnit::query()
                        ->with('property:id,name')
                        ->where(function ($b) use ($needle, $isNumeric) {
                            $b->where('label', 'like', '%'.$needle.'%');
                            if (Schema::hasColumn('property_units', 'unit_type')) {
                                $b->orWhere('unit_type', 'like', '%'.$needle.'%');
                            }
                            $b->orWhereHas('property', fn ($p) => $p->where('name', 'like', '%'.$needle.'%'));
                            if ($isNumeric) {
                                $b->orWhere('id', (int) $needle);
                            }
                        })
                        ->orderBy('property_id')
                        ->orderBy('label')
                        ->limit(12)
                        ->get(['id', 'property_id', 'label', 'unit_type', 'status', 'rent_amount']);
                }

                if (($wantAll || $scope === 'invoice') && Schema::hasTable('pm_invoices')) {
                    $invoices = PmInvoice::query()
                        ->with(['tenant:id,name', 'unit:id,label,property_id', 'unit.property:id,name'])
                        ->where(function ($b) use ($needle, $isNumeric) {
                            if (Schema::hasColumn('pm_invoices', 'invoice_no')) {
                                $b->where('invoice_no', 'like', '%'.$needle.'%');
                            }
                            if (Schema::hasColumn('pm_invoices', 'description')) {
                                $b->orWhere('description', 'like', '%'.$needle.'%');
                            }
                            if (Schema::hasColumn('pm_invoices', 'billing_period')) {
                                $b->orWhere('billing_period', 'like', '%'.$needle.'%');
                            }
                            $b->orWhereHas('tenant', fn ($t) => $t->where('name', 'like', '%'.$needle.'%')->orWhere('phone', 'like', '%'.$needle.'%'))
                                ->orWhereHas('unit', fn ($u) => $u->where('label', 'like', '%'.$needle.'%'));
                            if ($isNumeric) {
                                $b->orWhere('id', (int) $needle);
                            }
                        })
                        ->orderByDesc('issue_date')
                        ->limit(12)
                        ->get();
                }

                if (($wantAll || $scope === 'payment') && Schema::hasTable('pm_payments')) {
                    $payments = PmPayment::query()
                        ->with('tenant:id,name,phone')
                        ->where(function ($b) use ($needle, $isNumeric) {
                            if (Schema::hasColumn('pm_payments', 'external_ref')) {
                                $b->where('external_ref', 'like', '%'.$needle.'%');
                            }
                            if (Schema::hasColumn('pm_payments', 'channel')) {
                                $b->orWhere('channel', 'like', '%'.$needle.'%');
                            }
                            $b->orWhereHas('tenant', fn ($t) => $t->where('name', 'like', '%'.$needle.'%')->orWhere('phone', 'like', '%'.$needle.'%'));
                            if ($isNumeric) {
                                $b->orWhere('id', (int) $needle);
                            }
                        })
                        ->orderByDesc('paid_at')
                        ->orderByDesc('id')
                        ->limit(12)
                        ->get(['id', 'pm_tenant_id', 'channel', 'amount', 'external_ref', 'paid_at', 'status', 'meta']);
                }
            } catch (Throwable $e) {
                // Keep search UX alive even when schema/data mismatch exists.
                report($e);
                $searchError = 'Some search sources are unavailable right now. Try a simpler term or check setup.';
            }
        }

        return property_view('property.agent.search.index', [
            'q' => trim((string) preg_replace('/\s+/', ' ', $q)),
            'scope' => $scope,
            'landlords' => $landlords,
            'tenants' => $tenants,
            'properties' => $properties,
            'units' => $units,
            'invoices' => $invoices,
            'payments' => $payments,
            'pages' => $pages,
            'actions' => $actions,
            'searchError' => $searchError,
        ]);
    }

    public function suggest(Request $request): JsonResponse
    {
        $q = (string) $request->query('q', '');
        $parsed = $this->normalizeQuery($q);
        $scope = $parsed['scope'];
        $needle = $parsed['needle'];

        $empty = [
            'query' => trim((string) preg_replace('/\s+/', ' ', $q)),
            'scope' => $scope,
            'groups' => [
                'pages' => [],
                'actions' => [],
                'landlords' => [],
                'tenants' => [],
                'properties' => [],
                'units' => [],
                'invoices' => [],
                'payments' => [],
            ],
            'has_results' => false,
            'error' => null,
        ];
        if ($needle === '') {
            return response()->json($empty);
        }

        $isNumeric = ctype_digit($needle);
        $wantAll = $scope === '';
        $groups = $empty['groups'];
        $error = null;

        try {
            if ($wantAll || $scope === 'page') {
                $groups['pages'] = $this->searchablePages($needle);
            }
            if ($wantAll || $scope === 'action') {
                $groups['actions'] = $this->searchableActions($needle, $request->user());
            }

            if (($wantAll || $scope === 'landlord') && Schema::hasTable('users')) {
                $landlords = User::query()
                    ->where('property_portal_role', 'landlord')
                    ->where(function ($b) use ($needle, $isNumeric) {
                        $b->where('name', 'like', '%'.$needle.'%');
                        if (Schema::hasColumn('users', 'email')) {
                            $b->orWhere('email', 'like', '%'.$needle.'%');
                        }
                        if ($isNumeric) {
                            $b->orWhere('id', (int) $needle);
                        }
                    })
                    ->withCount('landlordProperties')
                    ->orderBy('name')
                    ->limit(5)
                    ->get(['id', 'name', 'email']);

                $groups['landlords'] = $landlords->map(fn (User $u) => [
                    'id' => (int) $u->id,
                    'title' => (string) $u->name,
                    'subtitle' => trim(((string) ($u->email ?? '—')).' • '.((int) ($u->landlord_properties_count ?? 0)).' properties'),
                    'url' => route('property.landlords.show', $u->id),
                ])->all();
            }

            if (($wantAll || $scope === 'tenant') && Schema::hasTable('pm_tenants')) {
                $tenants = PmTenant::query()
                    ->where(function ($b) use ($needle, $isNumeric) {
                        $b->where('name', 'like', '%'.$needle.'%');
                        if (Schema::hasColumn('pm_tenants', 'phone')) {
                            $b->orWhere('phone', 'like', '%'.$needle.'%');
                        }
                        if (Schema::hasColumn('pm_tenants', 'email')) {
                            $b->orWhere('email', 'like', '%'.$needle.'%');
                        }
                        if ($isNumeric) {
                            $b->orWhere('id', (int) $needle);
                        }
                    })
                    ->orderBy('name')
                    ->limit(5)
                    ->get(['id', 'name', 'phone', 'email']);

                $groups['tenants'] = $tenants->map(fn (PmTenant $t) => [
                    'id' => (int) $t->id,
                    'title' => (string) $t->name,
                    'subtitle' => trim(((string) ($t->phone ?? '—')).' • '.((string) ($t->email ?? '—'))),
                    'url' => route('property.tenants.show', $t->id),
                ])->all();
            }

            if (($wantAll || $scope === 'property') && Schema::hasTable('properties')) {
                $properties = Property::query()
                    ->where(function ($b) use ($needle, $isNumeric) {
                        $b->where('name', 'like', '%'.$needle.'%');
                        if (Schema::hasColumn('properties', 'code')) {
                            $b->orWhere('code', 'like', '%'.$needle.'%');
                        }
                        if (Schema::hasColumn('properties', 'city')) {
                            $b->orWhere('city', 'like', '%'.$needle.'%');
                        }
                        if ($isNumeric) {
                            $b->orWhere('id', (int) $needle);
                        }
                    })
                    ->orderBy('name')
                    ->limit(5)
                    ->get(['id', 'name']);

                $groups['properties'] = $properties->map(fn (Property $p) => [
                    'id' => (int) $p->id,
                    'title' => (string) $p->name,
                    'subtitle' => 'Property #'.$p->id,
                    'url' => route('property.properties.show', $p->id),
                ])->all();
            }

            if (($wantAll || $scope === 'unit') && Schema::hasTable('property_units')) {
                $units = PropertyUnit::query()
                    ->with('property:id,name')
                    ->where(function ($b) use ($needle, $isNumeric) {
                        $b->where('label', 'like', '%'.$needle.'%');
                        if (Schema::hasColumn('property_units', 'unit_type')) {
                            $b->orWhere('unit_type', 'like', '%'.$needle.'%');
                        }
                        $b->orWhereHas('property', fn ($p) => $p->where('name', 'like', '%'.$needle.'%'));
                        if ($isNumeric) {
                            $b->orWhere('id', (int) $needle);
                        }
                    })
                    ->orderBy('property_id')
                    ->orderBy('label')
                    ->limit(5)
                    ->get(['id', 'property_id', 'label', 'unit_type', 'status']);

                $groups['units'] = $units->map(fn (PropertyUnit $u) => [
                    'id' => (int) $u->id,
                    'title' => (string) $u->label,
                    'subtitle' => trim(((string) ($u->property?->name ?? 'Property')).' • '.((string) $u->unitTypeLabel())),
                    'url' => route('property.properties.units', ['q' => $u->label]),
                ])->all();
            }

            if (($wantAll || $scope === 'invoice') && Schema::hasTable('pm_invoices')) {
                $invoices = PmInvoice::query()
                    ->with(['tenant:id,name', 'unit:id,label,property_id', 'unit.property:id,name'])
                    ->where(function ($b) use ($needle, $isNumeric) {
                        if (Schema::hasColumn('pm_invoices', 'invoice_no')) {
                            $b->where('invoice_no', 'like', '%'.$needle.'%');
                        }
                        if (Schema::hasColumn('pm_invoices', 'description')) {
                            $b->orWhere('description', 'like', '%'.$needle.'%');
                        }
                        $b->orWhereHas('tenant', fn ($t) => $t->where('name', 'like', '%'.$needle.'%')->orWhere('phone', 'like', '%'.$needle.'%'))
                            ->orWhereHas('unit', fn ($u) => $u->where('label', 'like', '%'.$needle.'%'));
                        if ($isNumeric) {
                            $b->orWhere('id', (int) $needle);
                        }
                    })
                    ->orderByDesc('issue_date')
                    ->limit(5)
                    ->get(['id', 'invoice_no', 'pm_tenant_id', 'property_unit_id', 'status']);

                $groups['invoices'] = $invoices->map(fn (PmInvoice $i) => [
                    'id' => (int) $i->id,
                    'title' => (string) ($i->invoice_no ?? ('INV-'.$i->id)),
                    'subtitle' => trim(((string) ($i->tenant?->name ?? '—')).' • '.((string) ucfirst((string) $i->status))),
                    'url' => route('property.revenue.invoices', ['q' => $i->invoice_no ?: $i->id]),
                ])->all();
            }

            if (($wantAll || $scope === 'payment') && Schema::hasTable('pm_payments')) {
                $payments = PmPayment::query()
                    ->with('tenant:id,name,phone')
                    ->where(function ($b) use ($needle, $isNumeric) {
                        if (Schema::hasColumn('pm_payments', 'external_ref')) {
                            $b->where('external_ref', 'like', '%'.$needle.'%');
                        }
                        if (Schema::hasColumn('pm_payments', 'channel')) {
                            $b->orWhere('channel', 'like', '%'.$needle.'%');
                        }
                        $b->orWhereHas('tenant', fn ($t) => $t->where('name', 'like', '%'.$needle.'%')->orWhere('phone', 'like', '%'.$needle.'%'));
                        if ($isNumeric) {
                            $b->orWhere('id', (int) $needle);
                        }
                    })
                    ->orderByDesc('paid_at')
                    ->orderByDesc('id')
                    ->limit(5)
                    ->get(['id', 'pm_tenant_id', 'channel', 'amount', 'external_ref', 'status']);

                $groups['payments'] = $payments->map(fn (PmPayment $p) => [
                    'id' => (int) $p->id,
                    'title' => 'PAY-'.(int) $p->id,
                    'subtitle' => trim(((string) ($p->tenant?->name ?? '—')).' • '.((string) ($p->external_ref ?: $p->channel))),
                    'url' => route('property.revenue.payments', ['q' => $p->external_ref ?: ('PAY-'.$p->id)]),
                ])->all();
            }
        } catch (Throwable $e) {
            report($e);
            $error = 'Search sources are temporarily unavailable.';
        }

        $hasResults = collect($groups)->flatten(1)->isNotEmpty();

        return response()->json([
            'query' => $empty['query'],
            'scope' => $scope,
            'groups' => $groups,
            'has_results' => $hasResults,
            'error' => $error,
        ]);
    }

    /**
     * Supports scoped search syntax:
     * landlord:jane, tenant:john, unit:A1, invoice:INV-001, payment:123, property:Westlands
     *
     * @return array{0:string,1:string}
     */
    private function parseScopeAndTerm(string $q): array
    {
        if (! str_contains($q, ':')) {
            return ['', $q];
        }
        [$rawScope, $rawTerm] = array_pad(explode(':', $q, 2), 2, '');
        $scope = strtolower(trim($rawScope));
        $term = trim($rawTerm);
        $aliases = [
            'page' => 'page',
            'pages' => 'page',
            'action' => 'action',
            'actions' => 'action',
            'landlord' => 'landlord',
            'landlords' => 'landlord',
            'tenant' => 'tenant',
            'tenants' => 'tenant',
            'unit' => 'unit',
            'units' => 'unit',
            'invoice' => 'invoice',
            'invoices' => 'invoice',
            'payment' => 'payment',
            'payments' => 'payment',
            'property' => 'property',
            'properties' => 'property',
        ];
        if (! isset($aliases[$scope])) {
            return ['', $q];
        }
        return [$aliases[$scope], $term !== '' ? $term : $q];
    }

    /**
     * @return list<array{id:int,title:string,subtitle:string,url:string}>
     */
    private function searchablePages(string $needle): array
    {
        $n = mb_strtolower(trim($needle));
        if ($n === '') {
            return [];
        }

        $hits = [];
        $user = auth()->user();
        $add = function (string $title, string $subtitle, string $routeName, array $params = [], array $query = [], string $keywords = '') use (&$hits, $n, $user): void {
            if ($routeName === '' || ! PropertyModuleAccess::allows($user, $routeName)) return;
            $hay = mb_strtolower($title.' '.$subtitle.' '.$routeName.' '.$keywords);
            if (! str_contains($hay, $n)) return;
            try {
                $url = route($routeName, $params, false);
                if ($query !== []) $url .= (str_contains($url, '?') ? '&' : '?').http_build_query($query);
                if (collect($hits)->contains(fn ($hit) => $hit['url'] === $url)) return;
                $hits[] = ['id' => count($hits) + 1, 'title' => $title, 'subtitle' => $subtitle, 'url' => $url];
            } catch (Throwable) {
                // Some routes require a record context; skip those destinations.
            }
        };

        foreach (PropertyNavigation::allAgentWorkspaces($user) as $workspace) {
            $routeName = (string) ($workspace['route'] ?? '');
            $add((string) ($workspace['label'] ?? 'Workspace'), (string) ($workspace['sublabel'] ?? ''), $routeName, $workspace['route_params'] ?? [], $workspace['route_query'] ?? [], (string) ($workspace['key'] ?? ''));
            foreach (($workspace['flyout'] ?? []) as $item) {
                $add((string) ($item['label'] ?? ''), (string) ($workspace['label'] ?? ''), (string) ($item['route'] ?? ''), $item['route_params'] ?? [], $item['query'] ?? [], (string) ($workspace['key'] ?? ''));
            }
        }

        foreach (PropertyWorkspaceTabs::implementedWorkspaceKeys() as $workspaceKey) {
            foreach (PropertyWorkspaceTabs::tabsFor($workspaceKey, $user) as $tab) {
                $routeName = (string) ($tab['route'] ?? '');
                $title = (string) ($tab['label'] ?? $tab['hub_title'] ?? '');
                $add($title, (string) ($tab['hub_description'] ?? $workspaceKey), $routeName, $tab['route_params'] ?? [], $tab['query'] ?? [], $workspaceKey.' '.(string) ($tab['key'] ?? ''));
            }
            foreach (PropertyWorkspaceTabs::subTabGroupsFor($workspaceKey, $user) as $group) {
                foreach (($group['tabs'] ?? []) as $tab) {
                    $add((string) ($tab['label'] ?? ''), (string) ($group['label'] ?? $workspaceKey), (string) ($tab['route'] ?? ''), $tab['route_params'] ?? [], $tab['query'] ?? [], $workspaceKey);
                }
            }
        }
        foreach (PropertyWorkspaceTabs::settingsHubSections($user) as $section) {
            foreach (($section['items'] ?? []) as $item) {
                $add((string) ($item['title'] ?? ''), (string) ($item['description'] ?? $section['title'] ?? 'Settings'), (string) ($item['route'] ?? ''), [], [], 'settings setup configuration');
            }
        }
        return array_slice($hits, 0, 20);
    }

    /** Safe navigation shortcuts only; mutations still require confirmation on their destination form. */
    private function searchableActions(string $needle, ?User $user): array
    {
        $actions = [
            ['Add tenant', 'Create a tenant profile', 'property.tenants.directory', ['new' => 1], 'tenant resident renter people'],
            ['Add lease', 'Start a tenancy and allocate a unit', 'property.tenants.leases', ['open_create' => 1], 'tenancy contract agreement'],
            ['Record payment', 'Enter rent or other tenant payment', 'property.revenue.payments', ['form' => 'invoice'], 'receipt mpesa cash bank collection'],
            ['Enter meter reading', 'Capture a utility meter reading', 'property.field.readings', [], 'water electricity utility'],
            ['Manage properties', 'Open the property register to add or update buildings', 'property.properties.list', [], 'add create building portfolio'],
            ['Manage units', 'Open the unit register to add or update spaces', 'property.properties.units', [], 'add create room apartment'],
            ['Manage invoices', 'Open rent and charge invoices', 'property.revenue.invoices', [], 'create bill charge billing rent'],
            ['Manage landlords', 'Open landlord profiles and ownership links', 'property.landlords.index', [], 'add create owner'],
            ['Add employee', 'Create an employee HR profile', 'property.hr.employees.create', [], 'staff hr profile'],
            ['Open maintenance requests', 'Log and manage repairs or service requests', 'property.maintenance.requests', [], 'create repair job'],
            ['Set rent penalties', 'Configure late-rent penalty rules', 'property.settings.rules', [], 'penalty penalties late rent fine rules'],
            ['Configure charge types', 'Set invoice charge labels and defaults', 'property.settings.invoice_types', [], 'charges fees invoice types'],
            ['Manage tenant credits', 'Review tenant credit balances and adjustments', 'property.revenue.tenant_credits', [], 'credit balance refund'],
            ['Edit sidebar navigation', 'Open navigation and workspace configuration', 'property.settings.system_setup.application', [], 'sidebar menu navigation'],
        ];
        $needle = mb_strtolower(trim($needle));
        $hits = [];
        foreach ($actions as [$title, $subtitle, $routeName, $query, $keywords]) {
            if (! str_contains(mb_strtolower($title.' '.$subtitle.' '.$keywords), $needle)) continue;
            try {
                if (! PropertyModuleAccess::allows($user, $routeName)) continue;
                $hits[] = ['id' => count($hits) + 1, 'title' => $title, 'subtitle' => $subtitle, 'url' => route($routeName, $query, false)];
            } catch (Throwable) {
                continue;
            }
        }
        return $hits;
    }
}

