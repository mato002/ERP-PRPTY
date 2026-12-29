@php
    $totalDue = $totalDue ?? [];
    $depositSnapshot = $depositSnapshot ?? ['held' => 0.0, 'expected' => 0.0, 'due' => 0.0];
    $standingTotal = (float) collect($standingExtras ?? [])->sum('amount');
    $rentTotal = (float) ($monthlyRentTotal ?? 0);
    $streetAddress = trim((string) ($tenant->postal_address ?? ''));
    foreach ([$tenant->postal_code ?? '', $tenant->town ?? '', $tenant->country ?? ''] as $knownAddressPart) {
        $knownAddressPart = trim((string) $knownAddressPart);
        if ($knownAddressPart !== '') {
            $streetAddress = preg_replace('/(?<![\pL\pN])'.preg_quote($knownAddressPart, '/').'(?![\pL\pN])/iu', ' ', $streetAddress) ?? $streetAddress;
        }
    }
    $addressSeen = [];
    $streetAddressParts = preg_split('/[,;\r\n]+/', $streetAddress) ?: [];
    $addressParts = collect([
        ...$streetAddressParts,
        $tenant->postal_code,
        $tenant->town,
        $tenant->country,
    ])->map(fn ($part) => trim((string) $part, " \t\n\r\0\x0B,"))
        ->filter()
        ->filter(function (string $part) use (&$addressSeen): bool {
            $key = mb_strtolower($part);
            if (isset($addressSeen[$key])) {
                return false;
            }
            $addressSeen[$key] = true;

            return true;
        });
    $latestCollectionContact = ($recentCollectionContacts ?? collect())->first();
    $latestActivity = collect($activityFeed ?? [])->take(4);
@endphp

<section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-4 py-4 sm:px-5">
        <div class="flex min-w-0 items-center gap-3">
            @if ($tenant->photoUrl())
                <img src="{{ $tenant->photoUrl() }}" alt="" class="h-12 w-12 rounded-full border border-slate-200 object-cover" />
            @else
                <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-slate-100 text-lg font-semibold text-slate-600">{{ mb_substr((string) $tenant->name, 0, 1) }}</span>
            @endif
            <div class="min-w-0">
                <h2 class="truncate text-lg font-semibold text-slate-900">{{ $tenant->name }}{{ $tenant->other_names ? ' · '.$tenant->other_names : '' }}</h2>
                <p class="mt-0.5 text-sm text-slate-500">{{ $tenant->phone ?: 'No phone' }}{{ $tenant->email ? ' · '.$tenant->email : '' }}</p>
            </div>
        </div>
    </div>

    <x-property.collapsible-stats :storage-key="'property.hub.tenantSummaryVisible.'.$tenant->id" class="border-b border-slate-100">
    <div class="grid gap-px bg-slate-100 sm:grid-cols-2 xl:grid-cols-4">
        <div class="bg-white px-4 py-4 sm:px-5">
            <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Occupancy</p>
            <p class="mt-1.5 text-sm font-semibold text-slate-900">{{ $occupancyLabel ?: 'No current unit' }}</p>
            <p class="mt-1 text-xs text-slate-500">{{ (int) ($activeLeaseCount ?? 0) }} active{{ (int) ($upcomingLeaseCount ?? 0) > 0 ? ' · '.(int) $upcomingLeaseCount.' scheduled' : '' }} {{ \Illuminate\Support\Str::plural('lease', (int) ($activeLeaseCount ?? 0) + (int) ($upcomingLeaseCount ?? 0)) }}</p>
        </div>
        <div class="bg-white px-4 py-4 sm:px-5">
            <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Monthly commitment</p>
            <p class="mt-1.5 text-lg font-semibold tabular-nums text-slate-900">{{ \App\Services\Property\PropertyMoney::kes((float) ($monthlyRentTotal ?? 0) + (float) ($standingTotal ?? collect($standingExtras ?? [])->sum('amount'))) }}</p>
            <p class="mt-1 text-xs text-slate-500">Rent {{ \App\Services\Property\PropertyMoney::kes($rentTotal) }} + standing extras {{ \App\Services\Property\PropertyMoney::kes($standingTotal) }}/month{{ $standingTotal > 0 ? ' · not yet invoiced' : '' }}</p>
            @if (! empty($meteredUtilities ?? []))
                <p class="mt-1 text-xs text-slate-500">Metered separately: {{ collect($meteredUtilities)->map(fn ($line) => $line['type_label'].' @ '.\App\Services\Property\PropertyMoney::kes((float) $line['rate_per_unit']).'/m³')->unique()->implode(' · ') }} (billed from readings)</p>
            @endif
        </div>
        <div class="bg-white px-4 py-4 sm:px-5">
            <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Future billed</p>
            <p class="mt-1.5 text-lg font-semibold tabular-nums {{ (float) ($totalDue['future_billed'] ?? 0) > 0 ? 'text-amber-700' : 'text-emerald-700' }}">{{ \App\Services\Property\PropertyMoney::kes((float) ($totalDue['future_billed'] ?? 0)) }}</p>
            <p class="mt-1 text-xs text-slate-500">Posted invoices due after today</p>
        </div>
        <div class="bg-white px-4 py-4 sm:px-5">
            <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Deposits held</p>
            <p class="mt-1.5 text-lg font-semibold tabular-nums text-slate-900">{{ \App\Services\Property\PropertyMoney::kes((float) ($depositSnapshot['held'] ?? 0)) }}</p>
            <p class="mt-1 text-xs text-slate-500">Expected {{ \App\Services\Property\PropertyMoney::kes((float) ($depositSnapshot['expected'] ?? 0)) }}</p>
            @if ((float) ($uninvoicedDepositDue ?? 0) > 0)
                <p class="mt-1 text-xs font-medium text-amber-700">{{ \App\Services\Property\PropertyMoney::kes((float) $uninvoicedDepositDue) }} due and included in total due</p>
            @endif
        </div>
    </div>
    </x-property.collapsible-stats>

    <nav aria-label="Tenant records" class="flex flex-wrap gap-2 border-t border-slate-100 px-4 py-3 sm:px-5">
        @foreach ([['leases', 'Leases'], ['invoices', 'Invoices'], ['payments', 'Payments'], ['credit', 'Credit'], ['deposits', 'Deposits'], ['utilities', 'Meter readings'], ['maintenance', 'Maintenance'], ['statement', 'Statement']] as [$tab, $label])
            @if ($tab !== 'credit' || (float) ($creditBalance ?? 0) > 0.009)
                <a href="{{ route('property.tenants.show', ['tenant' => $tenant->id, 'tab' => $tab], false) }}" data-turbo-frame="property-main" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-600 transition hover:border-indigo-300 hover:bg-indigo-50 hover:text-indigo-700">{{ $label }} <span aria-hidden="true">→</span></a>
            @endif
        @endforeach
    </nav>
</section>

<div class="grid gap-4 xl:grid-cols-2">
    <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
        <div class="flex items-center justify-between gap-3">
            <div>
                <h3 class="text-sm font-semibold text-slate-900">Tenant details</h3>
                <p class="mt-1 text-xs text-slate-500">Quick contact and account reference.</p>
            </div>
            @if (\Illuminate\Support\Facades\Route::has('property.tenants.edit'))
                <a href="{{ route('property.tenants.edit', $tenant, false) }}" data-turbo-frame="property-main" class="text-xs font-semibold text-indigo-700 hover:underline">Edit details →</a>
            @endif
        </div>
        <dl class="mt-4 grid gap-x-5 gap-y-3 text-sm sm:grid-cols-2">
            <div><dt class="text-xs text-slate-500">Payment account</dt><dd class="mt-0.5 font-mono font-medium text-slate-900">{{ $tenant->account_number ?: '—' }}</dd></div>
            <div><dt class="text-xs text-slate-500">Tenant type</dt><dd class="mt-0.5 font-medium text-slate-900">{{ $tenant->tenantTypeLabel() }}</dd></div>
            <div><dt class="text-xs text-slate-500">National ID / reference</dt><dd class="mt-0.5 text-slate-900">{{ $tenant->national_id ?: '—' }}</dd></div>
            <div><dt class="text-xs text-slate-500">Portal access</dt><dd class="mt-0.5 text-slate-900">{{ $tenant->user_id ? 'Linked' : 'Not linked' }}</dd></div>
            <div class="sm:col-span-2"><dt class="text-xs text-slate-500">Address</dt><dd class="mt-0.5 text-slate-900">{{ $addressParts->implode(', ') ?: '—' }}</dd></div>
            @if (trim((string) ($tenant->notes ?? '')) !== '')
                <div class="sm:col-span-2"><dt class="text-xs text-slate-500">Notes</dt><dd class="mt-0.5 whitespace-pre-wrap text-slate-900">{{ $tenant->notes }}</dd></div>
            @endif
        </dl>
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
        <div class="flex items-center justify-between gap-3">
            <div>
                <h3 class="text-sm font-semibold text-slate-900">Recent activity</h3>
                <p class="mt-1 text-xs text-slate-500">A short timeline across this tenant’s records.</p>
            </div>
            <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-600">{{ $latestActivity->count() }} updates</span>
        </div>
        @if ($latestActivity->isNotEmpty())
            <div class="mt-4 divide-y divide-slate-100">
                @foreach ($latestActivity as $activity)
                    <div class="flex items-start justify-between gap-3 py-2.5 first:pt-0 last:pb-0">
                        <div class="min-w-0">
                            @if (! empty($activity['href']))
                                <a href="{{ $activity['href'] }}" data-turbo-frame="property-main" class="text-sm font-medium text-indigo-700 hover:underline">{{ $activity['title'] ?? 'Update' }}</a>
                            @else
                                <p class="text-sm font-medium text-slate-900">{{ $activity['title'] ?? 'Update' }}</p>
                            @endif
                            @if (! empty($activity['subtitle']))
                                <p class="mt-0.5 text-xs text-slate-500">{{ $activity['subtitle'] }}</p>
                            @endif
                        </div>
                        <time class="shrink-0 text-xs text-slate-500">{{ $activity['at'] ?? '' }}</time>
                    </div>
                @endforeach
            </div>
        @else
            <p class="mt-4 rounded-xl bg-slate-50 px-3 py-5 text-center text-sm text-slate-500">No recent activity recorded.</p>
        @endif
        @if ($latestCollectionContact)
            <div class="mt-4 rounded-xl bg-slate-50 p-3">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Latest collection follow-up</p>
                <p class="mt-1 text-sm font-medium text-slate-900">{{ \Illuminate\Support\Str::headline(str_replace('_', ' ', (string) $latestCollectionContact->outcome)) }} <span class="font-normal text-slate-500">via {{ \Illuminate\Support\Str::headline(str_replace('_', ' ', (string) $latestCollectionContact->contact_method)) }}</span></p>
                <p class="mt-1 text-xs text-slate-500">{{ $latestCollectionContact->contacted_at?->format('d M Y, H:i') }}{{ $latestCollectionContact->createdBy?->name ? ' · '.$latestCollectionContact->createdBy->name : '' }}</p>
                @if ($latestCollectionContact->promised_payment_date)
                    <p class="mt-1 text-xs font-medium text-amber-700">Payment promised by {{ $latestCollectionContact->promised_payment_date->format('d M Y') }}</p>
                @endif
            </div>
        @endif
    </section>
</div>
