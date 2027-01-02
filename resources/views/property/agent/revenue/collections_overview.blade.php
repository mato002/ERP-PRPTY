<x-property-layout>
    <x-slot name="header">Collections</x-slot>

    <x-property.page
        title="Collections overview"
        subtitle="Billed versus collected by charge type for {{ $periodLabel ?? now()->format('F Y') }}."
        workspace="collections"
    >
        <x-property.module-status label="Collections" class="mb-4" />

        <div class="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5">
            @foreach ($stats as $stat)
                <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-gray-800/80">
                    <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ $stat['label'] }}</p>
                    <p class="mt-1 text-xl font-semibold text-slate-900 dark:text-slate-100">{{ $stat['value'] }}</p>
                    @if (! empty($stat['hint']))
                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $stat['hint'] }}</p>
                    @endif
                </div>
            @endforeach
        </div>

        @php
            $collectionChartRows = collect($chargeSummaries ?? [])
                ->reject(fn ($row) => ($row['key'] ?? '') === 'deposit')
                ->values();
        @endphp
        <div
            id="collections-overview-chart-data"
            class="hidden"
            data-labels="{{ $collectionChartRows->pluck('label')->values()->toJson() }}"
            data-billed="{{ $collectionChartRows->map(fn ($row) => (float) ($row['billed'] ?? 0))->values()->toJson() }}"
            data-collected="{{ $collectionChartRows->map(fn ($row) => (float) ($row['applied'] ?? 0))->values()->toJson() }}"
        ></div>

        <section class="mb-5 grid grid-cols-1 gap-3 xl:grid-cols-5" aria-label="Collection charts">
            <article class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-gray-800/80 xl:col-span-3">
                <div class="mb-3 flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <h3 class="text-sm font-semibold text-slate-900 dark:text-slate-100">Billed vs collected</h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400">Revenue charges only; refundable deposits are excluded.</p>
                    </div>
                    <div class="flex gap-3 text-xs text-slate-600 dark:text-slate-300">
                        <span class="inline-flex items-center gap-1.5"><i class="h-2.5 w-2.5 rounded-sm bg-emerald-500"></i>Billed</span>
                        <span class="inline-flex items-center gap-1.5"><i class="h-2.5 w-2.5 rounded-sm bg-sky-500"></i>Collected</span>
                    </div>
                </div>
                <div class="relative h-64 w-full">
                    <canvas id="collections-billed-collected-chart" role="img" aria-label="Billed and collected amounts by charge type"></canvas>
                    <p id="collections-billed-collected-empty" class="absolute inset-0 flex hidden items-center justify-center px-4 text-center text-sm text-slate-500 dark:text-slate-400">No billed or collected amounts to chart for this month yet.</p>
                </div>
            </article>
            <article class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-gray-800/80 xl:col-span-2">
                <div class="mb-3">
                    <h3 class="text-sm font-semibold text-slate-900 dark:text-slate-100">Billed amount by charge type</h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400">See which revenue charges make up this month’s invoices.</p>
                </div>
                <div class="relative mx-auto h-64 w-full max-w-sm">
                    <canvas id="collections-charge-mix-chart" role="img" aria-label="Share of billed amount by charge type"></canvas>
                    <p id="collections-charge-mix-empty" class="absolute inset-0 flex hidden items-center justify-center px-4 text-center text-sm text-slate-500 dark:text-slate-400">No billed charges to show yet.</p>
                </div>
            </article>
        </section>

        <div class="mb-3 flex flex-wrap items-end justify-between gap-2">
            <div>
                <h3 class="text-sm font-semibold text-slate-900 dark:text-slate-100">By charge type</h3>
                <p class="text-xs text-slate-500 dark:text-slate-400">Revenue charges are shown by type. Overall outstanding includes refundable deposits and older unpaid invoices.</p>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
            @foreach (($chargeSummaries ?? []) as $row)
                @php
                    $isDeposit = ($row['key'] ?? '') === 'deposit';
                    $rate = $row['rate'];
                    $bar = $rate === null ? 0 : min(100, max(0, (float) $rate));
                    $received = (float) ($row['collected'] ?? 0);
                    $applied = (float) ($row['applied'] ?? 0);
                    $billed = (float) ($row['billed'] ?? 0);
                    $dueThisMonth = (float) ($row['due_this_month'] ?? max(0.0, $billed - $applied));
                    $caughtUp = $billed <= 0.009 && $received > 0.009;
                    $tone = match (true) {
                        $caughtUp => 'bg-amber-500',
                        $rate === null => 'bg-slate-200',
                        $rate >= 95 => 'bg-emerald-500',
                        $rate >= 60 => 'bg-sky-500',
                        default => 'bg-rose-500',
                    };
                @endphp
                @if ($isDeposit)
                    <div class="rounded-2xl border border-amber-200 bg-amber-50/80 p-4 shadow-sm dark:border-amber-900/60 dark:bg-amber-950/20">
                        <div class="flex items-start justify-between gap-2">
                            <h4 class="text-sm font-semibold text-slate-900 dark:text-slate-100">Refundable deposits</h4>
                            <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-semibold text-amber-800 dark:bg-amber-900/50 dark:text-amber-200">Excluded from revenue</span>
                        </div>
                        <p class="mt-2 text-xs text-slate-600 dark:text-slate-300">Tenant funds held as a liability, separate from rent and operating revenue.</p>
                        <dl class="mt-4 border-t border-amber-200 pt-3 dark:border-amber-900/60">
                            <div class="flex items-center justify-between gap-3">
                                <dt class="text-sm text-slate-600 dark:text-slate-300">Outstanding deposit balance</dt>
                                <dd class="tabular-nums text-sm font-semibold text-slate-900 dark:text-slate-100">{{ \App\Services\Property\PropertyMoney::kes((float) $row['outstanding']) }}</dd>
                            </div>
                        </dl>
                    </div>
                @else
                <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-gray-800/80">
                    <div class="flex items-start justify-between gap-2">
                        <h4 class="text-sm font-semibold text-slate-900 dark:text-slate-100">{{ $row['label'] }}</h4>
                        <span class="text-xs font-semibold tabular-nums {{ $rate === null ? 'text-slate-400' : ($rate >= 95 ? 'text-emerald-700' : ($rate >= 60 ? 'text-sky-700' : 'text-rose-700')) }}">
                            {{ $rate === null ? '—' : number_format($rate, 1).'%' }}
                        </span>
                    </div>
                    <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-700">
                        <div class="h-full rounded-full {{ $tone }}" style="width: {{ $caughtUp ? 100 : $bar }}%"></div>
                    </div>
                    <dl class="mt-3 space-y-1.5 text-sm">
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-slate-500">Billed</dt>
                            <dd class="tabular-nums font-medium text-slate-900 dark:text-slate-100">{{ \App\Services\Property\PropertyMoney::kes($billed) }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-slate-500">Collected</dt>
                            <dd class="tabular-nums font-medium text-slate-900 dark:text-slate-100">{{ \App\Services\Property\PropertyMoney::kes($applied) }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-slate-500">Still due this month</dt>
                            <dd class="tabular-nums font-medium text-slate-900 dark:text-slate-100">{{ \App\Services\Property\PropertyMoney::kes($dueThisMonth) }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-slate-500">Outstanding</dt>
                            <dd class="tabular-nums font-medium text-slate-900 dark:text-slate-100">{{ \App\Services\Property\PropertyMoney::kes((float) $row['outstanding']) }}</dd>
                        </div>
                    </dl>
                    @if($received > 0.009)
                        <p class="mt-2 text-[11px] text-slate-500">Received this month {{ \App\Services\Property\PropertyMoney::kes($received) }}</p>
                    @endif
                    @if($caughtUp)
                        <p class="mt-2 text-[11px] text-amber-700">Catch-up on older invoices — nothing billed this month.</p>
                    @endif
                </div>
                @endif
            @endforeach
        </div>
        <section class="mt-6 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-gray-800/80">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 p-4 dark:border-slate-700">
                <div><h3 class="font-semibold text-slate-900 dark:text-slate-100">Collections by payment channel and charge</h3><p class="text-xs text-slate-500">Completed receipts allocated to invoices or deposit lines.</p></div>
                <div class="flex gap-2">@foreach(['csv'=>'CSV','xlsx'=>'Excel','pdf'=>'PDF'] as $format=>$label)<a class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-semibold" href="{{ route('property.revenue.overview', array_merge(request()->query(), ['export'=>$format])) }}">{{ $label }}</a>@endforeach</div>
            </div>
            <form method="get" action="{{ route('property.revenue.overview') }}" class="flex flex-wrap items-end gap-2 border-b border-slate-100 p-4 dark:border-slate-700">
                <label class="text-xs text-slate-600">From<input type="date" name="from" value="{{ $from }}" class="mt-1 block rounded-lg border-slate-300 text-sm"></label>
                <label class="text-xs text-slate-600">To<input type="date" name="to" value="{{ $to }}" class="mt-1 block rounded-lg border-slate-300 text-sm"></label>
                <label class="text-xs text-slate-600">Property<select name="property_id" class="mt-1 block rounded-lg border-slate-300 text-sm"><option value="">All properties</option>@foreach($properties as $property)<option value="{{ $property->id }}" @selected((int)$propertyId === (int)$property->id)>{{ $property->name }}</option>@endforeach</select></label>
                <button class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold">Apply</button>
            </form>
            <div class="overflow-x-auto"><table class="min-w-full text-sm"><thead class="bg-slate-50 text-left text-xs uppercase text-slate-500"><tr><th class="px-4 py-3">Channel</th>@foreach($matrixCategories as $category)<th class="px-4 py-3 text-right">{{ $category }}</th>@endforeach<th class="px-4 py-3 text-right">Total</th></tr></thead><tbody class="divide-y divide-slate-100">@forelse($matrixRows as $row)<tr><td class="px-4 py-3 font-semibold">{{ $row[0] }}</td>@foreach(array_slice($row,1) as $amount)<td class="px-4 py-3 text-right tabular-nums">{{ \App\Services\Property\PropertyMoney::kes((float)$amount) }}</td>@endforeach</tr>@empty<tr><td colspan="7" class="px-4 py-6 text-center text-slate-500">No allocated collections for this date range.</td></tr>@endforelse</tbody></table></div>
        </section>
    </x-property.page>
</x-property-layout>
