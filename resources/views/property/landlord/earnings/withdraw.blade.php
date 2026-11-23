<x-property-layout>
    <x-slot name="header">Request remittance</x-slot>

    <x-property.page title="Request a remittance" subtitle="Send your agency a payment instruction for available funds.">
        @include('property.landlord.earnings._nav', ['active' => 'request'])
        <x-property.landlord.kpi-grid cols="2">
            <x-property.landlord.kpi-card label="Ledger balance" :value="$ledgerBalance" emphasis />
            <x-property.landlord.kpi-card label="Available for new instruction" :value="$available" />
        </x-property.landlord.kpi-grid>

        <p class="rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-950 dark:border-sky-900/60 dark:bg-sky-950/30 dark:text-sky-100">Your agency processes this instruction manually. No payment is initiated by the portal.</p>

        <form method="post" action="{{ route('property.landlord.earnings.withdraw.store') }}" class="w-full min-w-0 space-y-4 rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/80 p-4 sm:p-6 shadow-sm" data-swal-confirm="Submit this remittance instruction?">
            @csrf
            <div>
                <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">Amount ({{ $workspaceCurrency }})</label>
                <input type="number" name="amount" value="{{ old('amount') }}" step="0.01" min="1" required class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                @error('amount')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">Destination</label>
                <select name="payout_destination" required class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                    <option value="bank" @selected(old('payout_destination', $payoutPrefs['default_destination'] ?? 'bank') === 'bank')>Bank transfer</option>
                    <option value="mpesa" @selected(old('payout_destination', $payoutPrefs['default_destination'] ?? 'bank') === 'mpesa')>M-Pesa</option>
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">Destination detail</label>
                <input type="text" name="destination_detail" value="{{ old('destination_detail', $payoutPrefs['destination_detail'] ?? '') }}" required class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" placeholder="Account or M-Pesa number" />
                @error('destination_detail')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">Reference note (optional)</label>
                <input type="text" name="reference_note" value="{{ old('reference_note') }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
            </div>
            @if ((int) session('auth.password_confirmed_at', 0) < now()->subMinutes(5)->timestamp)
                <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 dark:border-amber-800 dark:bg-amber-950/30">
                    <label for="withdraw-current-password" class="block text-sm font-semibold text-amber-950 dark:text-amber-100">Confirm your password to submit this remittance</label>
                    <input id="withdraw-current-password" type="password" name="current_password" required autocomplete="current-password" class="mt-2 w-full rounded-lg border border-amber-300 bg-white px-3 py-2 text-sm dark:border-amber-700 dark:bg-gray-900" />
                    @error('current_password')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
            @endif
            <button type="submit" class="rounded-xl bg-emerald-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-emerald-700">Submit instruction</button>
        </form>

        <a href="{{ route('property.landlord.earnings.index') }}" class="inline-block mt-6 text-sm font-medium text-emerald-700 hover:underline">← Back</a>
    </x-property.page>
</x-property-layout>
