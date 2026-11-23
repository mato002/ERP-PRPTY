@php
    $packet = $propertyStatement ?? [];
    $fy = (int) ($packet['fy'] ?? ($fyValue ?? now()->year));
    $openMonth = (string) ($packet['open_month'] ?? '');
    $statementScope = (string) ($packet['scope'] ?? request()->query('statement_scope', 'property'));
    $selectedLandlordId = (int) ($packet['landlord_id'] ?? 0);
    $selectedLandlord = $statementLandlords->firstWhere('id', $selectedLandlordId);
    $showUnitGrid = (bool) ($packet['unit_grid_loaded'] ?? false);
    $yearSettlement = $packet['year_settlement'] ?? null;
    $monthSettlement = $packet['month_settlement'] ?? null;
    $monthly = collect($packet['monthly'] ?? []);
    $unitMonths = collect($packet['unit_months'] ?? []);
    $monthKeys = $packet['month_keys'] ?? [];
    $kes = static fn (float $n): string => \App\Services\Property\PropertyMoney::kes($n);
    $yearTotals = is_array($yearSettlement) ? ($yearSettlement['unit_totals'] ?? []) : [];
    $baseQuery = array_filter([
        'property' => $property->id,
        'tab' => 'statements',
        'fy' => $fy,
        'statement_scope' => $statementScope,
        'landlord_id' => $selectedLandlordId ?: null,
        'show_unit_grid' => $showUnitGrid ? 1 : null,
    ]);
    $printYearUrl = route('property.properties.show', $baseQuery + ['print_scope' => 'year'], false);
    $printMonthUrl = $openMonth !== ''
        ? route('property.properties.show', $baseQuery + ['month' => $openMonth, 'print_scope' => 'month'], false)
        : null;
    $exportUrl = static function (string $scope, string $format = 'csv') use ($property, $fy, $openMonth, $statementScope, $selectedLandlordId): string {
        return route('property.properties.show', array_filter([
            'property' => $property->id,
            'tab' => 'statements',
            'fy' => $fy,
            'month' => $openMonth !== '' ? $openMonth : null,
            'export' => $format,
            'export_scope' => $scope,
            'statement_scope' => $statementScope,
            'landlord_id' => $selectedLandlordId ?: null,
        ]), false);
    };
    $monthLabel = $openMonth !== ''
        ? \Illuminate\Support\Carbon::createFromFormat('Y-m', $openMonth)->format('M Y')
        : '';
    $quickActions = array_values(array_filter([
        ['label' => 'Print year', 'href' => $printYearUrl, 'kind' => 'print'],
        $printMonthUrl ? ['label' => 'Print '.$monthLabel, 'href' => $printMonthUrl, 'kind' => 'print'] : null,
        ['label' => 'Export yearly units (CSV)', 'href' => $exportUrl('year_units'), 'kind' => 'download'],
        $openMonth !== '' ? ['label' => 'Export '.$monthLabel.' units (CSV)', 'href' => $exportUrl('month_units'), 'kind' => 'download'] : null,
        ['label' => 'Export month list (CSV)', 'href' => $exportUrl('months'), 'kind' => 'download'],
        ['label' => 'Export unit grid (CSV)', 'href' => $exportUrl('unit_grid'), 'kind' => 'download'],
    ]));
@endphp

<div class="mt-5 space-y-5">
    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm overflow-visible">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <h3 class="text-sm font-semibold text-slate-900">{{ $statementScope === 'landlord' && $selectedLandlord ? 'Landlord statement — '.$selectedLandlord->name.' · '.$property->name : 'Property statement — '.$property->name }}</h3>
                <p class="mt-1 text-xs text-slate-500">FY {{ $fy }}. Select a month to load its unit detail. The full unit grid loads only when requested.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if ($statementHasUnits && ($statementScope !== 'landlord' || $selectedLandlord))
                @include('property.agent.partials.statement_report_builder', [
                    'showUrl' => route('property.properties.show', ['property' => $property->id], false),
                    'printUrl' => route('property.properties.show', ['property' => $property->id], false),
                    'showProperty' => false,
                    'showDetailLevel' => true,
                    'defaultPeriod' => $openMonth !== '' ? 'month' : 'fy',
                    'defaultReport' => 'detail',
                    'defaultFy' => $fy,
                    'defaultMonth' => $openMonth !== '' ? $openMonth : now()->format('Y-m'),
                    'extraQuery' => ['tab' => 'statements', 'statement_scope' => $statementScope, 'landlord_id' => $selectedLandlordId ?: null],
                    'layout' => 'split',
                    'buttonLabel' => 'Print / Export Statement',
                    'formats' => ['pdf', 'xls', 'csv', 'word'],
                    'quickActions' => $quickActions,
                ])
                @endif
            </div>
        </div>
        <form method="get" action="{{ route('property.properties.show', ['property' => $property->id], false) }}" class="mt-4 flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-slate-50 p-3" data-turbo-frame="property-main">
            <input type="hidden" name="tab" value="statements">
            <label class="grid gap-1 text-xs font-medium text-slate-600">Financial scope
                <select name="statement_scope" class="min-w-52 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900">
                    <option value="property" @selected($statementScope === 'property')>Property account summary</option>
                    <option value="landlord" @selected($statementScope === 'landlord')>Landlord statement</option>
                </select>
            </label>
            <label class="grid gap-1 text-xs font-medium text-slate-600">Landlord
                <select name="landlord_id" class="min-w-56 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900" @disabled($statementLandlords->isEmpty())>
                    <option value="">Select a linked landlord</option>
                    @foreach ($statementLandlords as $landlord)
                        <option value="{{ $landlord->id }}" @selected($selectedLandlordId === (int) $landlord->id)>{{ $landlord->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="grid gap-1 text-xs font-medium text-slate-600">Financial year
                <input type="number" name="fy" min="2000" max="2100" value="{{ $fy }}" class="w-32 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900">
            </label>
            <button type="submit" class="rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-800">Update statement</button>
            @if ($statementLandlords->isEmpty())
                <span class="text-xs text-amber-800">No landlord is linked to this property yet.</span>
            @endif
        </form>
        @if ($statementScope === 'landlord' && ! $selectedLandlord)
            <div class="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-950">
                @if ($statementLandlords->isEmpty())
                    No landlord statement can be prepared until a landlord is linked to this property.
                    <a href="{{ route('property.properties.show', ['property' => $property->id, 'tab' => 'landlords'], false) }}" data-turbo-frame="property-main" class="ml-1 font-semibold underline">Link a landlord</a>.
                @else
                    Choose a linked landlord above to view that owner’s statement.
                @endif
            </div>
        @elseif (! $statementHasUnits)
            <div class="mt-4 rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm text-slate-700">
                This property has no units, so there is no unit statement to show yet.
                <a href="{{ route('property.properties.show', ['property' => $property->id, 'tab' => 'units'], false) }}" data-turbo-frame="property-main" class="ml-1 font-semibold text-indigo-700 underline">Review units</a>.
            </div>
        @else
        <div class="mt-4 grid grid-cols-2 md:grid-cols-4 gap-3">
            @if ($statementScope === 'landlord')
                @foreach ([
                    ['label' => 'Owner receipts (FY)', 'value' => data_get($yearSettlement, 'owner_collected.total', 0), 'tone' => 'teal'],
                    ['label' => 'Management fee', 'value' => data_get($yearSettlement, 'management_fee', 0), 'tone' => 'slate'],
                    ['label' => 'Balance brought forward', 'value' => data_get($yearSettlement, 'balance_brought_forward', 0), 'tone' => 'amber'],
                    ['label' => 'Net amount due', 'value' => data_get($yearSettlement, 'net_amount_due', 0), 'tone' => 'indigo'],
                ] as $card)
                    <div @class([
                        'rounded-xl border p-3',
                        'border-teal-100 bg-teal-50' => $card['tone'] === 'teal',
                        'border-slate-100 bg-slate-50' => $card['tone'] === 'slate',
                        'border-amber-100 bg-amber-50' => $card['tone'] === 'amber',
                        'border-indigo-100 bg-indigo-50' => $card['tone'] === 'indigo',
                    ])>
                        <p class="text-[11px] uppercase tracking-wide text-slate-600">{{ $card['label'] }}</p>
                        <p class="mt-1 text-lg font-semibold tabular-nums text-slate-900">{{ $kes((float) $card['value']) }}</p>
                    </div>
                @endforeach
            @else
                <div class="rounded-xl border border-slate-100 bg-slate-50 p-3">
                    <p class="text-[11px] uppercase tracking-wide text-slate-500">Invoiced (FY)</p>
                    <p class="mt-1 text-lg font-semibold tabular-nums text-slate-900">{{ $kes((float) ($yearTotals['total_billed'] ?? 0)) }}</p>
                </div>
                <div class="rounded-xl border border-teal-100 bg-teal-50 p-3">
                    <p class="text-[11px] uppercase tracking-wide text-teal-700">Received (FY)</p>
                    <p class="mt-1 text-lg font-semibold tabular-nums text-teal-900">{{ $kes((float) ($yearTotals['total_received'] ?? 0)) }}</p>
                </div>
                <div class="rounded-xl border border-amber-100 bg-amber-50 p-3">
                    <p class="text-[11px] uppercase tracking-wide text-amber-700">B/F at 1 Jan</p>
                    <p class="mt-1 text-lg font-semibold tabular-nums text-amber-900">{{ $kes((float) (($yearTotals['rent_bf'] ?? 0) + ($yearTotals['garbage_bf'] ?? 0) + ($yearTotals['water_bf'] ?? 0))) }}</p>
                </div>
                <div class="rounded-xl border border-indigo-100 bg-indigo-50 p-3">
                    <p class="text-[11px] uppercase tracking-wide text-indigo-700">Closing</p>
                    <p class="mt-1 text-lg font-semibold tabular-nums text-indigo-900">{{ $kes((float) (($yearTotals['rent_closing'] ?? 0) + ($yearTotals['garbage_closing'] ?? 0) + ($yearTotals['water_closing'] ?? 0))) }}</p>
                </div>
            @endif
        </div>
    </div>

    @if (is_array($yearSettlement))
        <details class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <summary class="cursor-pointer list-none text-sm font-semibold text-slate-900">
                <span class="mr-2 inline-flex h-6 w-6 items-center justify-center rounded-md border border-slate-300 text-slate-700" aria-hidden="true">+</span>
                {{ $statementScope === 'landlord' ? 'Yearly property unit activity' : 'Yearly unit statement' }} · FY {{ $fy }}
                <span class="mt-1 block pl-8 text-xs font-normal text-slate-600">Opening B/F, year invoiced, year received · expand to view unit details</span>
            </summary>
            <div class="mt-3">
                @include('property.agent.landlords.partials.month-statement-detail', ['settlement' => $yearSettlement])
            </div>
        </details>
    @endif

    <div class="rounded-2xl border border-slate-200 bg-white shadow-sm overflow-hidden">
        <div class="px-4 py-3 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2">
            <h3 class="text-sm font-semibold text-slate-900">{{ $statementScope === 'landlord' ? 'Property activity by month (FY '.$fy.')' : 'Month-by-month (FY '.$fy.')' }}</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full border-collapse text-sm [&_th]:border [&_th]:border-slate-200 [&_td]:border [&_td]:border-slate-200">
                <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-3 py-2">Month</th>
                        <th class="px-3 py-2 text-right">{{ $statementScope === 'landlord' ? 'Property invoiced' : 'Invoiced' }}</th>
                        <th class="px-3 py-2 text-right">{{ $statementScope === 'landlord' ? 'Property received' : 'Received' }}</th>
                        <th class="px-3 py-2">Units</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($monthly as $row)
                        @php
                            $ym = (string) ($row['month'] ?? '');
                            $isOpen = $openMonth !== '' && $ym === $openMonth;
                            $toggleUrl = $isOpen
                                ? route('property.properties.show', $baseQuery, false)
                                : route('property.properties.show', $baseQuery + ['month' => $ym], false);
                            $monthDetailUrl = route('property.properties.show', $baseQuery + ['month' => $ym, 'statement_fragment' => 'month'], false);
                        @endphp
                        <tr data-statement-month-summary="{{ $ym }}" @class([
                            'border-t border-slate-100',
                            'bg-teal-50/70' => $isOpen,
                            'hover:bg-slate-50/70' => ! $isOpen,
                        ])>
                            <td class="px-3 py-2">
                                <div class="flex items-center gap-2">
                                    <a href="{{ $toggleUrl }}" data-property-statement-month-toggle data-month-toggle-role="icon" data-month="{{ $ym }}" data-month-detail-url="{{ $monthDetailUrl }}" class="inline-flex h-7 w-7 items-center justify-center rounded-md border border-slate-300 bg-white text-sm font-bold text-slate-700 hover:bg-slate-50" aria-expanded="{{ $isOpen ? 'true' : 'false' }}">{{ $isOpen ? '−' : '+' }}</a>
                                    <span @class(['font-semibold text-teal-900' => $isOpen])>{{ $row['month_label'] ?? $ym }}</span>
                                </div>
                            </td>
                            <td class="px-3 py-2 text-right tabular-nums">{{ $kes((float) ($row['billed'] ?? 0)) }}</td>
                            <td class="px-3 py-2 text-right tabular-nums">{{ $kes((float) ($row['received'] ?? 0)) }}</td>
                            <td class="px-3 py-2 text-xs">
                                <a href="{{ $toggleUrl }}" data-property-statement-month-toggle data-month-toggle-role="label" data-month="{{ $ym }}" data-month-detail-url="{{ $monthDetailUrl }}" class="font-semibold text-indigo-700 hover:underline" aria-expanded="{{ $isOpen ? 'true' : 'false' }}">{{ $isOpen ? 'Hide units' : 'Unit breakdown' }}</a>
                            </td>
                        </tr>
                        @if ($isOpen)
                            <tr data-statement-month-detail="{{ $ym }}" class="bg-slate-50/80">
                                <td colspan="4" class="px-3 py-4">
                                    @if (is_array($monthSettlement))
                                        @include('property.agent.landlords.partials.month-statement-detail', ['settlement' => $monthSettlement])
                                    @else
                                        <p class="text-sm text-slate-500">No unit statement for this month.</p>
                                    @endif
                                </td>
                            </tr>
                        @endif
                    @empty
                        <tr><td colspan="4" class="px-4 py-8 text-center text-slate-500">No monthly activity in this year.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="rounded-2xl border border-slate-200 bg-white shadow-sm overflow-hidden">
        <div class="px-4 py-3 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2">
            <div>
                <h3 class="text-sm font-semibold text-slate-900">Unit monthly grid (FY {{ $fy }})</h3>
                <p class="text-xs text-slate-500 mt-0.5">Each unit across the year. Top figure is invoiced, bottom is received.</p>
            </div>
            @if (! $showUnitGrid)
                <a href="{{ route('property.properties.show', $baseQuery + ['show_unit_grid' => 1], false) }}" data-turbo-frame="property-main" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Load unit grid</a>
            @else
                <a href="{{ route('property.properties.show', collect($baseQuery)->except('show_unit_grid')->all(), false) }}" data-turbo-frame="property-main" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Hide unit grid</a>
            @endif
        </div>
        @if ($showUnitGrid)
        <div class="overflow-x-auto">
            <table class="min-w-full border-collapse text-[11px] [&_th]:border [&_th]:border-slate-200 [&_td]:border [&_td]:border-slate-200">
                <thead class="bg-slate-50 text-left font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-2 py-2 sticky left-0 top-0 bg-slate-50 z-20">Unit</th>
                        <th class="px-2 py-2">Tenant</th>
                        @foreach ($monthKeys as $ym)
                            <th class="px-2 py-2 text-right whitespace-nowrap">{{ \Illuminate\Support\Carbon::createFromFormat('Y-m', $ym)->format('M') }}</th>
                        @endforeach
                        <th class="px-2 py-2 text-right bg-slate-100">Year</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($unitMonths as $unit)
                        <tr class="border-t border-slate-100">
                            <td class="px-2 py-1.5 font-medium text-slate-900 sticky left-0 bg-white z-10 whitespace-nowrap">{{ $unit['unit_label'] ?? '—' }}</td>
                            <td class="px-2 py-1.5 text-slate-600 whitespace-nowrap max-w-[10rem] truncate">{{ $unit['tenant_name'] ?? '—' }}</td>
                            @foreach ($monthKeys as $ym)
                                @php
                                    $cell = $unit['months'][$ym] ?? ['billed' => 0, 'received' => 0];
                                    $billed = (float) ($cell['billed'] ?? 0);
                                    $received = (float) ($cell['received'] ?? 0);
                                @endphp
                                <td class="px-2 py-1 text-right tabular-nums">
                                    @if ($billed <= 0.009 && $received <= 0.009)
                                        <span class="text-slate-300">—</span>
                                    @else
                                        <div>{{ $billed > 0.009 ? number_format($billed, 0) : '—' }}</div>
                                        <div class="text-teal-700">{{ $received > 0.009 ? number_format($received, 0) : '—' }}</div>
                                    @endif
                                </td>
                            @endforeach
                            <td class="px-2 py-1 text-right tabular-nums bg-slate-50 font-semibold">
                                <div>{{ number_format((float) ($unit['year_billed'] ?? 0), 0) }}</div>
                                <div class="text-teal-800">{{ number_format((float) ($unit['year_received'] ?? 0), 0) }}</div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ 3 + count($monthKeys) }}" class="px-4 py-8 text-center text-slate-500">No units on this property.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @endif
    </div>
        @endif
</div>
