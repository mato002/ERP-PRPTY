<x-property-layout>
    <x-slot name="header">Payment configs</x-slot>
    @php $isSuperAdmin = (bool) (auth()->user()->is_super_admin ?? false); @endphp

    <x-property.page
        title="Payment configs"
        subtitle="Safaricom Daraja M-Pesa STK Push API fields and notes. Treat secrets as sensitive — this build stores plain text in the portal settings table."
    >
        @include('property.agent.settings.partials.subnav', ['active' => 'property.settings.payments'])

        <x-property.responsive.stat-card-grid class="mb-4" :stats="[
            ['label' => 'Shortcode', 'value' => $shortcode !== '' ? $shortcode : 'Not set'],
            ['label' => 'Consumer secret', 'value' => $hasConsumerSecret ? 'Configured' : 'Not set'],
            ['label' => 'Passkey', 'value' => $hasPasskey ? 'Configured' : 'Not set'],
            ['label' => 'Trust account', 'value' => ($trustAccountLabel ?? '') !== '' ? $trustAccountLabel : 'Not set'],
        ]" />
        <div class="grid gap-6 lg:grid-cols-2 w-full min-w-0">
            <form method="post" action="{{ route('property.settings.payments.store') }}" class="rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/80 p-4 sm:p-6 shadow-sm space-y-4 min-w-0">
                @csrf
                <h2 class="text-sm font-semibold text-slate-900 dark:text-white">M-Pesa STK Push (collection)</h2>
                <div>
                    <label class="block text-xs font-medium text-slate-500 dark:text-slate-400">Shortcode / paybill / till</label>
                    <input type="text" name="mpesa_shortcode" value="{{ old('mpesa_shortcode', $shortcode) }}" class="mt-1 w-full min-w-0 rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-900/50 text-sm px-3 py-2" />
                    @error('mpesa_shortcode')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-500 dark:text-slate-400">Consumer key</label>
                    <input type="text" name="mpesa_consumer_key" value="{{ old('mpesa_consumer_key', $consumerKey) }}" autocomplete="off" class="mt-1 w-full min-w-0 rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-900/50 text-sm px-3 py-2" />
                    @error('mpesa_consumer_key')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-500 dark:text-slate-400">Consumer secret</label>
                    <input type="password" name="mpesa_consumer_secret" value="{{ old('mpesa_consumer_secret') }}" autocomplete="off" class="mt-1 w-full min-w-0 rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-900/50 text-sm px-3 py-2" placeholder="{{ $hasConsumerSecret ? 'Leave blank to keep saved value' : 'Not set' }}" />
                    @error('mpesa_consumer_secret')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-500 dark:text-slate-400">Passkey</label>
                    <input type="password" name="mpesa_passkey" value="{{ old('mpesa_passkey') }}" autocomplete="off" class="mt-1 w-full min-w-0 rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-900/50 text-sm px-3 py-2" placeholder="{{ $hasPasskey ? 'Leave blank to keep saved value' : 'Not set' }}" />
                    @error('mpesa_passkey')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-500 dark:text-slate-400">Callback URL</label>
                    <input type="url" name="mpesa_callback_url" value="{{ old('mpesa_callback_url', $callbackUrl) }}" class="mt-1 w-full min-w-0 rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-900/50 text-sm px-3 py-2" />
                    @error('mpesa_callback_url')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-500 dark:text-slate-400">Internal notes</label>
                    <textarea name="payments_notes" rows="3" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-900/50 text-sm px-3 py-2">{{ old('payments_notes', $notes) }}</textarea>
                    @error('payments_notes')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700">Save payment settings</button>
            </form>

            <div class="rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/80 p-4 sm:p-6 shadow-sm space-y-4 min-w-0">
                <h2 class="text-sm font-semibold text-slate-900 dark:text-white">Bank settlement</h2>
                <form method="post" action="{{ route('property.settings.payments.store') }}" class="space-y-3">
                    @csrf
                    <input type="hidden" name="save_trust_account" value="1" />
                    <label class="block text-xs font-medium text-slate-500">Trust account label</label>
                    <input type="text" name="trust_account_label" value="{{ old('trust_account_label', $trustAccountLabel ?? '') }}" class="w-full min-w-0 rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-900/50 text-sm px-3 py-2" placeholder="e.g. Client trust — Acme PM" />
                    @error('trust_account_label')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                    <label class="block text-xs font-medium text-slate-500">Bank name</label>
                    <input type="text" name="trust_bank_name" value="{{ old('trust_bank_name', $trustBankName ?? '') }}" class="w-full min-w-0 rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-900/50 text-sm px-3 py-2" />
                    @error('trust_bank_name')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                    <label class="block text-xs font-medium text-slate-500">Account number</label>
                    <input type="text" name="trust_account_number" value="{{ old('trust_account_number', $trustAccountNumber ?? '') }}" autocomplete="off" class="w-full min-w-0 rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-900/50 text-sm px-3 py-2" />
                    @error('trust_account_number')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                    <button type="submit" class="rounded-xl border border-slate-200 dark:border-slate-600 px-4 py-2 text-sm font-medium text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700/50">Save trust account</button>
                </form>
                <div class="pt-2 border-t border-slate-100 dark:border-slate-700">
                    <label class="block text-xs font-medium text-slate-500">Reconciliation import</label>
                    <form method="post" action="{{ route('property.quick_action.store') }}" enctype="multipart/form-data" class="mt-2 flex flex-col sm:flex-row gap-2 items-stretch sm:items-center">
                        @csrf
                        <input type="hidden" name="action_key" value="bank_statement_upload" />
                        <input type="file" name="attachment" accept=".csv,.txt,text/csv" required class="text-sm text-slate-600 dark:text-slate-300 file:mr-2 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-2 dark:file:bg-slate-800" />
                        <button type="submit" class="rounded-lg border border-slate-200 dark:border-slate-600 px-3 py-2 text-sm text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700/50 shrink-0">Upload CSV / text</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="mt-6 rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/80 p-4 sm:p-6 shadow-sm">
            <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <h2 class="text-sm font-semibold text-slate-900 dark:text-white">Tenant payment channels</h2>
                    <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">M-Pesa STK Push is available now. Bank collection options can be prepared here as each bank provides its integration pack.</p>
                </div>
                <a href="{{ route('property.settings.bank') }}" class="inline-flex shrink-0 items-center justify-center rounded-lg bg-blue-600 px-3 py-2 text-sm font-semibold text-white hover:bg-blue-700">Manage bank integrations</a>
            </div>
            <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
                @foreach(($bankProviders ?? []) as $bank)
                    <a href="{{ route('property.settings.bank', ['provider' => $bank['id']]) }}" class="rounded-xl border border-slate-200 dark:border-slate-700 p-4 hover:border-blue-400 dark:hover:border-blue-500">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-semibold text-slate-900 dark:text-white">{{ $bank['label'] }}</span>
                            <span class="rounded-full px-2 py-1 text-[11px] font-semibold {{ $bank['configured'] ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300' : 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300' }}">{{ $bank['configured'] ? 'Credentials saved' : 'Awaiting bank setup' }}</span>
                        </div>
                        <p class="mt-2 text-xs font-medium text-slate-600 dark:text-slate-300">{{ $bank['connection_model'] }}</p>
                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $bank['onboarding_note'] }}</p>
                    </a>
                @endforeach
            </div>
            <p class="mt-3 text-xs text-slate-500 dark:text-slate-400">Saving credentials does not activate tenant checkout. Each bank still needs its bank-specific connection, callback, and reconciliation flow configured and verified.</p>
        </div>

        <div class="mt-6">
            <a href="{{ route('property.settings.index') }}" class="text-sm font-medium text-blue-600 dark:text-blue-400 hover:underline">← Back to settings</a>
        </div>
    </x-property.page>
</x-property-layout>

