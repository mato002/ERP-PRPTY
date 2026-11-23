<x-property-layout>
    <x-slot name="header">Payout settings</x-slot>

    <x-property.page title="Payout preferences" subtitle="Keep your preferred bank or M-Pesa destination up to date.">
        @include('property.landlord.earnings._nav', ['active' => 'payout'])
        <form method="post" action="{{ route('property.landlord.earnings.settings.store') }}" class="w-full space-y-4 rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/80 p-4 sm:p-6 shadow-sm" data-swal-confirm="Save payout settings changes?">
            @csrf
            <div class="grid grid-cols-2 gap-3 sm:gap-4">
                <div>
                    <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">Default destination</label>
                    <select name="default_destination" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                        <option value="bank" @selected(old('default_destination', $payoutPrefs['default_destination'] ?? 'bank') === 'bank')>Bank transfer</option>
                        <option value="mpesa" @selected(old('default_destination', $payoutPrefs['default_destination'] ?? 'bank') === 'mpesa')>M-Pesa</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">Destination details</label>
                    <input type="text" name="destination_detail" value="{{ old('destination_detail', $payoutPrefs['destination_detail'] ?? '') }}" placeholder="Account number or phone number" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">Auto-withdraw day</label>
                    <input type="number" min="1" max="28" name="auto_withdraw_day" value="{{ old('auto_withdraw_day', $payoutPrefs['auto_withdraw_day'] ?? '') }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">Minimum payout amount ({{ $workspaceCurrency }})</label>
                    <input type="number" min="0" step="0.01" name="minimum_payout_amount" value="{{ old('minimum_payout_amount', $payoutPrefs['minimum_payout_amount'] ?? '') }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                </div>
            </div>
            <label class="flex items-start gap-3 text-sm text-slate-700 dark:text-slate-300">
                <input type="checkbox" name="auto_withdraw_enabled" value="1" class="mt-1 rounded border-slate-300" @checked(old('auto_withdraw_enabled', $payoutPrefs['auto_withdraw_enabled'] ?? false)) />
                <span>Enable auto-withdraw schedule</span>
            </label>
            @if ((int) session('auth.password_confirmed_at', 0) < now()->subMinutes(5)->timestamp)
                <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 dark:border-amber-800 dark:bg-amber-950/30">
                    <label for="payout-current-password" class="block text-sm font-semibold text-amber-950 dark:text-amber-100">Confirm your password to change payout details</label>
                    <input id="payout-current-password" type="password" name="current_password" required autocomplete="current-password" class="mt-2 w-full rounded-lg border border-amber-300 bg-white px-3 py-2 text-sm dark:border-amber-700 dark:bg-gray-900" />
                    @error('current_password')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
            @endif
            <button type="submit" class="rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-700">Save settings</button>
        </form>
        <a href="{{ route('property.landlord.earnings.index') }}" class="inline-block mt-4 text-sm font-medium text-emerald-700 dark:text-emerald-400 hover:underline">← Back to earnings</a>
    </x-property.page>
</x-property-layout>
