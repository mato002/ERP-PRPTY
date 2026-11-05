<x-property.page
    title="Financials"
    subtitle="Portfolio summary · {{ $periodLabel }}"
>
    <section class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-5" aria-label="Financial summary">
        @foreach ($stats as $stat)
            <article class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-gray-800/80">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ $stat['label'] }}</p>
                <p class="mt-2 text-xl font-bold tabular-nums text-slate-900 dark:text-white">{{ $stat['value'] }}</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $stat['hint'] }}</p>
            </article>
        @endforeach
    </section>

    <div class="mt-4 grid grid-cols-1 gap-4 xl:grid-cols-2">
        <x-property.chart-line-dual
            title="Collections and maintenance · last 6 months"
            label-a="Collected"
            label-b="Maintenance"
            :series="$cashFlowSeries"
        />

        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-gray-800/80" aria-labelledby="financial-breakdown-title">
            <div class="border-b border-slate-200 px-4 py-3 dark:border-slate-700">
                <h2 id="financial-breakdown-title" class="text-sm font-semibold text-slate-900 dark:text-white">Period breakdown</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[32rem] text-sm">
                    <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500 dark:bg-slate-900/50 dark:text-slate-400">
                        <tr>
                            <th scope="col" class="px-4 py-2.5">Summary</th>
                            <th scope="col" class="px-4 py-2.5 text-right">Amount</th>
                            <th scope="col" class="px-4 py-2.5">Basis</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                        @foreach ($breakdown as $line)
                            <tr>
                                <th scope="row" class="px-4 py-3 text-left font-medium text-slate-800 dark:text-slate-200">{{ $line['item'] }}</th>
                                <td class="px-4 py-3 text-right font-semibold tabular-nums text-slate-900 dark:text-white">{{ \App\Services\Property\PropertyMoney::kes($line['amount']) }}</td>
                                <td class="px-4 py-3 text-xs text-slate-500 dark:text-slate-400">{{ $line['basis'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</x-property.page>
