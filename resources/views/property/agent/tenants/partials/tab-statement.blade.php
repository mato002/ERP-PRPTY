@php
    $statementEntries = collect($tenantStatementEntries ?? []);
    $statementRunningBalance = (float) ($tenantStatementOpeningBalance ?? 0);
    $statementDebits = (float) $statementEntries->sum(fn ($entry) => (float) ($entry['debit'] ?? 0));
    $statementCredits = (float) $statementEntries->sum(fn ($entry) => (float) ($entry['credit'] ?? 0));
    $statementClosingBalance = $statementRunningBalance + $statementDebits - $statementCredits;
@endphp

<section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-4 py-3">
        <div>
            <h3 class="text-sm font-semibold text-slate-900">Statement</h3>
            <p class="mt-0.5 text-xs text-slate-500">Posted invoices, payments, and the running tenant balance.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('property.tenants.statement', $tenant, false) }}" data-turbo-frame="property-main" class="rounded-lg border border-indigo-300 px-3 py-1.5 text-xs font-semibold text-indigo-700 hover:bg-indigo-50">Full statement</a>
            <a href="{{ route('property.reports.tenant.statements', ['tenant_id' => $tenant->id], false) }}" data-turbo-frame="property-main" class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Reports</a>
            @include('property.agent.partials.statement_report_builder', [
                'showUrl' => route('property.tenants.statement', $tenant, false),
                'printUrl' => route('property.tenants.statement', $tenant, false),
                'showProperty' => false,
                'showDetailLevel' => true,
                'defaultPeriod' => 'fy',
                'defaultReport' => 'detail',
                'defaultFy' => (int) now()->year,
                'layout' => 'split',
                'formats' => ['pdf', 'xls', 'csv', 'word'],
            ])
        </div>
    </div>

    <div class="flex flex-wrap items-end justify-between gap-3 border-b border-slate-100 bg-slate-50/70 px-4 py-3">
        <form method="get" action="{{ route('property.tenants.show', ['tenant' => $tenant->id], false) }}" data-turbo-frame="property-main" class="flex flex-wrap items-end gap-2">
            <input type="hidden" name="tab" value="statement" />
            <label class="grid gap-1 text-xs font-medium text-slate-600">From
                <input type="date" name="statement_from" value="{{ $statementFrom ?? '' }}" class="rounded-lg border border-slate-300 px-2.5 py-1.5 text-sm font-normal text-slate-800" />
            </label>
            <label class="grid gap-1 text-xs font-medium text-slate-600">To
                <input type="date" name="statement_to" value="{{ $statementTo ?? '' }}" class="rounded-lg border border-slate-300 px-2.5 py-1.5 text-sm font-normal text-slate-800" />
            </label>
            <button type="submit" class="rounded-lg bg-slate-800 px-3 py-1.5 text-xs font-semibold text-white hover:bg-slate-700">Apply dates</button>
            @if (($statementFrom ?? '') !== '' || ($statementTo ?? '') !== '')
                <a href="{{ route('property.tenants.show', ['tenant' => $tenant->id, 'tab' => 'statement'], false) }}" data-turbo-frame="property-main" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-600 hover:bg-slate-100">Clear</a>
            @endif
        </form>
        <p class="text-xs text-slate-500">{{ ($statementFrom ?? '') !== '' || ($statementTo ?? '') !== '' ? 'Filtered statement period' : 'All available transactions' }}</p>
    </div>

    <div class="grid gap-px border-b border-slate-100 bg-slate-100 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ([
            ['Opening balance', $statementRunningBalance],
            ['Total debits', $statementDebits],
            ['Total credits', $statementCredits],
            ['Closing balance', $statementClosingBalance],
        ] as [$label, $amount])
            <div class="bg-white px-4 py-3">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-500">{{ $label }}</p>
                <p class="mt-1 text-sm font-semibold tabular-nums text-slate-900">{{ \App\Services\Property\PropertyMoney::kes((float) $amount) }}</p>
            </div>
        @endforeach
    </div>

    <div class="overflow-x-auto">
        <table class="min-w-full border-collapse text-sm [&_th]:border [&_th]:border-slate-200 [&_td]:border [&_td]:border-slate-200">
            <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                <tr>
                    <th class="px-3 py-2">Issued</th>
                    <th class="px-3 py-2">Due date</th>
                    <th class="px-3 py-2">Type</th>
                    <th class="px-3 py-2">Reference</th>
                    <th class="px-3 py-2">Description</th>
                    <th class="px-3 py-2 text-right">Debit</th>
                    <th class="px-3 py-2 text-right">Credit</th>
                    <th class="px-3 py-2 text-right">Running balance</th>
                </tr>
            </thead>
            <tbody>
                @if (abs($statementRunningBalance) > 0.009)
                    <tr>
                        <td class="whitespace-nowrap px-3 py-2">—</td>
                        <td class="whitespace-nowrap px-3 py-2">—</td>
                        <td class="px-3 py-2">Opening balance</td>
                        <td class="px-3 py-2">B/F</td>
                        <td class="px-3 py-2 text-slate-500">Balance brought forward</td>
                        <td class="px-3 py-2 text-right">—</td>
                        <td class="px-3 py-2 text-right">—</td>
                        <td class="whitespace-nowrap px-3 py-2 text-right font-semibold">{{ \App\Services\Property\PropertyMoney::kes($statementRunningBalance) }}</td>
                    </tr>
                @endif
                @forelse ($statementEntries as $entry)
                    @php
                        $debit = (float) ($entry['debit'] ?? 0);
                        $credit = (float) ($entry['credit'] ?? 0);
                        $statementRunningBalance += $debit - $credit;
                    @endphp
                    <tr class="align-top">
                        <td class="whitespace-nowrap px-3 py-2">{{ $entry['date'] ?: '—' }}</td>
                        <td class="whitespace-nowrap px-3 py-2">{{ $entry['due_date'] ?? '—' }}</td>
                        <td class="whitespace-nowrap px-3 py-2">{{ $entry['type'] ?? '—' }}</td>
                        <td class="whitespace-nowrap px-3 py-2 font-medium text-indigo-700">
                            @if (! empty($entry['invoice_id']))
                                <a href="{{ route('property.revenue.invoices.show', ['invoice' => $entry['invoice_id']], false) }}" data-turbo-frame="property-main" class="hover:underline">{{ $entry['ref'] ?? '—' }}</a>
                            @else
                                {{ $entry['ref'] ?? '—' }}
                            @endif
                        </td>
                        <td class="min-w-56 px-3 py-2 text-slate-700">{{ $entry['description'] ?? '—' }}</td>
                        <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums">{{ $debit > 0.009 ? \App\Services\Property\PropertyMoney::kes($debit) : '—' }}</td>
                        <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums">{{ $credit > 0.009 ? \App\Services\Property\PropertyMoney::kes($credit) : '—' }}</td>
                        <td class="whitespace-nowrap px-3 py-2 text-right font-semibold tabular-nums">{{ \App\Services\Property\PropertyMoney::kes($statementRunningBalance) }}</td>
                    </tr>
                @empty
                    @if (abs((float) ($tenantStatementOpeningBalance ?? 0)) <= 0.009)
                        <tr><td colspan="8" class="px-3 py-8 text-center text-slate-500">No transactions recorded for this tenant.</td></tr>
                    @endif
                @endforelse
            </tbody>
        </table>
    </div>
</section>
