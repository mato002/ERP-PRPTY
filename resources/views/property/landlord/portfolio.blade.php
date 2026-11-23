<x-property-layout>
    <x-slot name="header">Your property portfolio</x-slot>

    <x-property.page title="Your property portfolio" subtitle="A clear view of rent, occupancy and property activity managed on your behalf.">
        <section class="relative isolate overflow-hidden rounded-2xl sm:rounded-3xl px-5 py-6 text-white shadow-xl shadow-emerald-950/15 sm:px-8 sm:py-8" style="background: linear-gradient(135deg, #073b35 0%, #08795e 55%, #0f766e 100%);">
            <div aria-hidden="true" class="absolute -right-16 -top-24 -z-10 h-72 w-72 rounded-full border-[36px] border-white/5"></div>
            <div aria-hidden="true" class="absolute bottom-0 right-1/4 -z-10 h-32 w-32 rounded-full bg-teal-300/10 blur-2xl"></div>
            <div class="flex flex-col gap-6 sm:flex-row sm:items-end sm:justify-between">
                <div class="max-w-2xl">
                    <p class="text-xs font-semibold uppercase tracking-[0.2em] text-emerald-100/80">Landlord portfolio</p>
                    <h2 class="mt-2 text-2xl font-semibold tracking-tight sm:text-3xl">Your properties, at a glance</h2>
                    <p class="mt-2 max-w-xl text-sm leading-6 text-emerald-50/85">Track what was billed, what came in, and where your portfolio needs attention.</p>
                </div>
                <div class="flex flex-wrap items-end gap-3">
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3 backdrop-blur-sm">
                        <p class="text-[11px] font-semibold uppercase tracking-wider text-emerald-100/75">Properties</p>
                        <p class="mt-1 text-2xl font-semibold tabular-nums">{{ $propertyCount }}</p>
                    </div>
                    <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3 backdrop-blur-sm">
                        <p class="text-[11px] font-semibold uppercase tracking-wider text-emerald-100/75">Rental units</p>
                        <p class="mt-1 text-2xl font-semibold tabular-nums">{{ $totalUnitsCount }}</p>
                    </div>
                    <a href="{{ route('property.landlord.properties') }}" data-turbo-frame="property-main" class="inline-flex min-h-11 items-center gap-2 rounded-xl bg-white px-4 py-2.5 text-sm font-semibold text-emerald-900 shadow-sm transition hover:bg-emerald-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white focus-visible:ring-offset-2 focus-visible:ring-offset-emerald-800">
                        View properties <span aria-hidden="true">→</span>
                    </a>
                    <a href="{{ route('property.landlord.settings.index', ['section' => 'contact']) }}#contact" data-turbo-frame="property-main" class="inline-flex min-h-11 items-center rounded-xl border border-white/50 px-4 py-2.5 text-sm font-semibold text-white transition hover:border-white" style="background-color: rgba(255,255,255,.14);">Contact agency</a>
                </div>
            </div>
        </section>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-5 sm:gap-4 w-full min-w-0">
            <div class="group relative overflow-hidden rounded-2xl border border-emerald-200 bg-white p-4 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md dark:border-emerald-900/60 dark:bg-gray-800/90 sm:p-5">
                <div class="absolute inset-y-0 left-0 w-1 bg-emerald-500"></div>
                <div class="flex items-start justify-between gap-3"><p class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Billed this month</p><span class="grid h-9 w-9 place-items-center rounded-xl bg-emerald-100 text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-300"><i class="fa-solid fa-file-invoice-dollar" aria-hidden="true"></i></span></div>
                <p class="mt-4 text-2xl font-semibold tracking-tight text-slate-950 dark:text-white tabular-nums break-words">{{ $incomeMonth }}</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Rent due across your portfolio</p>
            </div>
            <div class="group relative overflow-hidden rounded-2xl border border-sky-200 bg-white p-4 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md dark:border-sky-900/60 dark:bg-gray-800/90 sm:p-5">
                <div class="absolute inset-y-0 left-0 w-1 bg-sky-500"></div>
                <div class="flex items-start justify-between gap-3"><p class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Collected this month</p><span class="grid h-9 w-9 place-items-center rounded-xl bg-sky-100 text-sky-800 dark:bg-sky-900/50 dark:text-sky-300"><i class="fa-solid fa-money-bill-transfer" aria-hidden="true"></i></span></div>
                <p class="mt-4 text-2xl font-semibold tracking-tight text-slate-950 dark:text-white tabular-nums break-words">{{ $incomeCollectedMonth }}</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Collection rate: <span class="font-semibold text-sky-800 dark:text-sky-300">{{ $collectionRateDisplay }}</span></p>
            </div>
            <div class="group relative overflow-hidden rounded-2xl border border-indigo-200 bg-white p-4 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md dark:border-indigo-900/60 dark:bg-gray-800/90 sm:p-5">
                <div class="absolute inset-y-0 left-0 w-1 bg-indigo-500"></div>
                <div class="flex items-start justify-between gap-3"><p class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Occupancy</p><span class="grid h-9 w-9 place-items-center rounded-xl bg-indigo-100 text-indigo-800 dark:bg-indigo-900/50 dark:text-indigo-300"><i class="fa-solid fa-building-user" aria-hidden="true"></i></span></div>
                <p class="mt-4 text-2xl font-semibold tracking-tight text-slate-950 dark:text-white">{{ $occupancyDisplay }}</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $occupiedUnitsCount }} of {{ $totalUnitsCount }} units occupied</p>
            </div>
            <div class="group relative overflow-hidden rounded-2xl border border-amber-200 bg-amber-50/70 p-4 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md dark:border-amber-900/60 dark:bg-amber-950/20 sm:p-5">
                <div class="absolute inset-y-0 left-0 w-1 bg-amber-500"></div>
                <div class="flex items-start justify-between gap-3"><p class="text-xs font-semibold uppercase tracking-wide text-amber-900/75 dark:text-amber-200/80">Outstanding arrears</p><span class="grid h-9 w-9 place-items-center rounded-xl bg-amber-100 text-amber-900 dark:bg-amber-900/50 dark:text-amber-200"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i></span></div>
                <p class="mt-4 text-2xl font-semibold tracking-tight text-slate-950 dark:text-white tabular-nums break-words">{{ $arrearsImpact }}</p>
                <a href="{{ route('property.landlord.reports.index', ['panel' => 'arrears']) }}" data-turbo-frame="property-main" class="mt-1 inline-flex items-center gap-1 text-xs font-semibold text-amber-900 underline decoration-amber-500/50 underline-offset-2 hover:text-amber-700 dark:text-amber-200 dark:hover:text-amber-100">Review arrears <span aria-hidden="true">→</span></a>
            </div>
            <div class="group relative overflow-hidden rounded-2xl border border-violet-200 bg-white p-4 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md dark:border-violet-900/60 dark:bg-gray-800/90 sm:p-5">
                <div class="absolute inset-y-0 left-0 w-1 bg-violet-500"></div>
                <div class="flex items-start justify-between gap-3"><p class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Net earnings</p><span class="grid h-9 w-9 place-items-center rounded-xl bg-violet-100 text-violet-800 dark:bg-violet-900/50 dark:text-violet-300"><i class="fa-solid fa-wallet" aria-hidden="true"></i></span></div>
                <p class="mt-4 text-2xl font-semibold tracking-tight text-slate-950 dark:text-white tabular-nums break-words">{{ $netEarnings }}</p>
                @if (! empty($availableBalance))
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Available to request: <span class="font-semibold text-violet-800 dark:text-violet-300">{{ $availableBalance }}</span></p>
                @else
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">After expenses and deductions</p>
                @endif
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3 sm:gap-4">
            <div class="rounded-xl sm:rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/60 p-4 sm:p-6">
                <h2 class="text-sm font-semibold text-slate-900 dark:text-white">Operational health</h2>
                <div class="mt-4 space-y-3 text-sm">
                    <div class="flex items-center justify-between">
                        <span class="text-slate-500 dark:text-slate-400">Vacant units</span>
                        <a href="{{ route('property.landlord.properties', ['view' => 'vacancies']) }}" data-turbo-frame="property-main" class="font-semibold text-emerald-700 dark:text-emerald-400 hover:underline">{{ $vacantUnitsCount }}</a>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-500 dark:text-slate-400">Notice units</span>
                        <a href="{{ route('property.landlord.properties', ['view' => 'vacancies']) }}" data-turbo-frame="property-main" class="font-semibold text-slate-900 dark:text-white hover:underline">{{ $noticeUnitsCount }}</a>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-500 dark:text-slate-400">Open maintenance</span>
                        <a href="{{ route('property.landlord.maintenance') }}" data-turbo-frame="property-main" class="font-semibold text-slate-900 dark:text-white hover:underline">{{ $openMaintenanceCount }}</a>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-500 dark:text-slate-400">Due next 30 days</span>
                        <span class="font-semibold text-slate-900 dark:text-white">{{ $dueNext30Days }}</span>
                    </div>
                    @if (($pendingRemittanceCount ?? 0) > 0)
                        <div class="flex items-center justify-between">
                            <span class="text-slate-500 dark:text-slate-400">Pending remittances</span>
                            <a href="{{ route('property.landlord.earnings.remittances') }}" data-turbo-frame="property-main" class="font-semibold text-amber-700 dark:text-amber-400 hover:underline">{{ $pendingRemittanceCount }}</a>
                        </div>
                    @endif
                </div>
            </div>

            <div class="rounded-xl sm:rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/60 p-4 sm:p-6 xl:col-span-2">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="text-sm font-semibold text-slate-900 dark:text-white">Property performance breakdown</h2>
                    <a href="{{ route('property.landlord.reports.index', ['panel' => 'owner_statement']) }}" data-turbo-frame="property-main" class="text-xs font-medium text-emerald-700 dark:text-emerald-400 hover:underline shrink-0">Owner statement</a>
                </div>
                <div class="mt-4 overflow-x-auto">
                    <table class="min-w-full table-auto text-sm">
                        <thead class="text-left text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400 border-b border-slate-200 dark:border-slate-700">
                            <tr>
                                <th class="py-2 pr-3 whitespace-normal break-words">Property</th>
                                <th class="py-2 pr-3 whitespace-normal break-words">Managing company / agent</th>
                                <th class="py-2 pr-3 whitespace-normal break-words">Ownership</th>
                                <th class="py-2 pr-3 whitespace-normal break-words">Units</th>
                                <th class="py-2 pr-3 whitespace-normal break-words">Occupancy</th>
                                <th class="py-2 pr-3 whitespace-normal break-words">Billed (MTD)</th>
                                <th class="py-2 whitespace-normal break-words">Arrears</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($propertyBreakdown as $p)
                                <tr class="border-b border-slate-100 dark:border-slate-700/70">
                                    <td class="py-2 pr-3 font-medium text-slate-900 dark:text-white">{{ $p['name'] }}</td>
                                    <td class="py-2 pr-3">
                                        <div class="text-xs font-medium text-slate-800 dark:text-slate-200">{{ $p['company'] }}</div>
                                        <div class="text-xs text-slate-500 dark:text-slate-400">Agent: {{ $p['agent'] }}</div>
                                    </td>
                                    <td class="py-2 pr-3 tabular-nums">{{ number_format((float) ($p['ownership'] ?? 100), 1) }}%</td>
                                    <td class="py-2 pr-3">{{ $p['units'] }}</td>
                                    <td class="py-2 pr-3">{{ $p['occupancy'] !== null ? $p['occupancy'].'%' : '—' }}</td>
                                    <td class="py-2 pr-3">{{ \App\Services\Property\PropertyMoney::kes((float) $p['mtd_billed']) }}</td>
                                    <td class="py-2">{{ \App\Services\Property\PropertyMoney::kes((float) $p['arrears']) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="py-3 text-slate-500 dark:text-slate-400">No properties linked yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3 sm:gap-4">
            <div class="rounded-xl sm:rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/60 p-4 sm:p-6 xl:col-span-3">
                <h2 class="text-sm font-semibold text-slate-900 dark:text-white">Recent invoice activity</h2>
                <div class="mt-4 overflow-x-auto">
                    <table class="min-w-full table-auto text-sm">
                        <thead class="text-left text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400 border-b border-slate-200 dark:border-slate-700">
                            <tr>
                                <th class="py-2 pr-3 whitespace-normal break-words">Invoice</th>
                                <th class="py-2 pr-3 whitespace-normal break-words">Property / Unit</th>
                                <th class="py-2 pr-3 whitespace-normal break-words">Issue date</th>
                                <th class="py-2 pr-3 whitespace-normal break-words">Amount</th>
                                <th class="py-2 whitespace-normal break-words">Outstanding</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($recentInvoices as $invoice)
                                <tr class="border-b border-slate-100 dark:border-slate-700/70">
                                    <td class="py-2 pr-3 font-medium text-slate-900 dark:text-white">{{ $invoice->invoice_no }}</td>
                                    <td class="py-2 pr-3">{{ $invoice->unit?->property?->name ?? '—' }} / {{ $invoice->unit?->label ?? '—' }}</td>
                                    <td class="py-2 pr-3">{{ $invoice->issue_date?->format('Y-m-d') ?? '—' }}</td>
                                    <td class="py-2 pr-3">{{ \App\Services\Property\PropertyMoney::kes((float) $invoice->amount) }}</td>
                                    <td class="py-2">{{ \App\Services\Property\PropertyMoney::kes(max(0, (float) $invoice->amount - (float) $invoice->amount_paid)) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="py-3 text-slate-500 dark:text-slate-400">No invoices yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

        </div>

        <div class="mt-4 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3 sm:gap-4">
            <div class="rounded-xl sm:rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/60 p-4 sm:p-6 lg:col-span-3">
                <h2 class="text-sm font-semibold text-slate-900 dark:text-white">Billed vs Collected (last 6 months)</h2>
                @php
                    $chartMonthsSafe = $chartMonths ?? [];
                    $chartBilledSafe = $chartBilled ?? [];
                    $chartCollectedSafe = $chartCollected ?? [];
                    $mx = max(1.0, max(array_merge([0.0], array_map('floatval', $chartBilledSafe), array_map('floatval', $chartCollectedSafe))));
                @endphp
                @if (count($chartMonthsSafe) > 0)
                    <div class="mt-4 rounded-xl border border-slate-100 dark:border-slate-700/70 bg-slate-50/60 dark:bg-slate-900/30 p-4">
                        <div class="flex items-end gap-3 h-44">
                            @foreach ($chartMonthsSafe as $idx => $m)
                                @php
                                    $b = (float) ($chartBilledSafe[$idx] ?? 0);
                                    $c = (float) ($chartCollectedSafe[$idx] ?? 0);
                                    $bh = max(2, (int) round(($b / $mx) * 100));
                                    $ch = max(2, (int) round(($c / $mx) * 100));
                                @endphp
                                <div class="flex-1 min-w-0">
                                    <div class="h-36 flex items-end justify-center gap-1">
                                        <div class="w-3 sm:w-4 rounded-t bg-emerald-500/85" style="height: {{ $bh }}%" title="Billed: {{ \App\Services\Property\PropertyMoney::kes($b) }}"></div>
                                        <div class="w-3 sm:w-4 rounded-t bg-amber-400/90" style="height: {{ $ch }}%" title="Collected: {{ \App\Services\Property\PropertyMoney::kes($c) }}"></div>
                                    </div>
                                    <div class="mt-2 text-center text-[11px] text-slate-600 dark:text-slate-400 truncate">{{ $m }}</div>
                                </div>
                            @endforeach
                        </div>
                        <div class="mt-3 flex items-center gap-4 text-xs text-slate-600 dark:text-slate-400">
                            <span class="inline-flex items-center gap-1"><span class="inline-block w-3 h-3 bg-emerald-500/85 rounded-sm"></span> Billed</span>
                            <span class="inline-flex items-center gap-1"><span class="inline-block w-3 h-3 bg-amber-400/90 rounded-sm"></span> Collected</span>
                        </div>
                    </div>
                @else
                    <p class="mt-3 text-sm text-slate-500 dark:text-slate-400">No data.</p>
                @endif
            </div>
        </div>
    </x-property.page>
</x-property-layout>
