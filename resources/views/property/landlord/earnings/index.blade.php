<x-property-layout>
    <x-slot name="header">Earnings &amp; wallet</x-slot>

    <x-property.page title="Earnings &amp; wallet" subtitle="Follow your landlord balance and remittance instructions in one place.">
        @include('property.landlord.earnings._nav', ['active' => 'overview'])

        <x-property.landlord.kpi-grid>
            <x-property.landlord.kpi-card label="Ledger balance" :value="$ledgerBalance" emphasis />
            <x-property.landlord.kpi-card label="Available for instruction" :value="$available" />
            <x-property.landlord.kpi-card label="Pending remittances" :value="$pendingRemittances" />
            <x-property.landlord.kpi-card label="Tenant AR (portfolio)" :value="$tenantAr" />
        </x-property.landlord.kpi-grid>

        <section class="flex flex-col gap-4 rounded-2xl border border-emerald-200 bg-gradient-to-r from-emerald-50 to-white p-5 shadow-sm dark:border-emerald-900/50 dark:from-emerald-950/30 dark:to-gray-900 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="font-semibold text-slate-900 dark:text-white">Need a payout?</h2>
                <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">Send a remittance instruction to your agency. They confirm and process the payment manually.</p>
            </div>
            <a href="{{ route('property.landlord.earnings.withdraw') }}" data-turbo-frame="property-main" class="inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2">Request remittance <span aria-hidden="true">→</span></a>
        </section>

        @if (! empty($payoutPrefs))
            <div class="rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/70 px-4 py-3 text-xs text-slate-600 dark:text-slate-300">
                Preferred destination:
                <span class="font-semibold">{{ strtoupper((string) ($payoutPrefs['default_destination'] ?? 'bank')) }}</span>
                @if (! empty($payoutPrefs['destination_detail']))
                    · {{ $payoutPrefs['destination_detail'] }}
                @endif
            </div>
        @endif
    </x-property.page>
</x-property-layout>
