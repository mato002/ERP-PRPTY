<x-property-layout>
    <x-slot name="header">Workspace bank API connections</x-slot>
    <x-property.page title="Workspace bank API connections" subtitle="Store bank-issued API configuration per agency workspace, separately from the platform collection setup.">
        @include('property.agent.settings.partials.subnav', ['active' => 'property.settings.bank_api'])
        <div class="mx-auto max-w-4xl space-y-4">
            <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-950">
                Credentials are encrypted at rest. Pull attempts only work when the bank has approved access and a provider adapter is registered. Enabling a connection does not imply the bank has approved production access.
            </div>
            <div class="flex flex-wrap gap-2">
                @foreach ($providers as $id => $meta)
                    <a href="{{ route('property.settings.bank_api', ['provider' => $id], false) }}" class="rounded-lg border px-3 py-2 text-sm {{ $selectedProvider === $id ? 'border-teal-600 bg-teal-50 font-semibold text-teal-900' : 'border-slate-300 text-slate-700' }}">{{ $meta['label'] ?? strtoupper($id) }}</a>
                @endforeach
            </div>
            <form method="post" action="{{ route('property.settings.bank_api.store', absolute: false) }}" class="space-y-4 rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-gray-800">
                @csrf
                <input type="hidden" name="provider" value="{{ $selectedProvider }}" />
                <h2 class="font-semibold">{{ $providers[$selectedProvider]['label'] ?? strtoupper($selectedProvider) }}</h2>
                <p class="text-sm text-slate-600">Adapter status: <strong>{{ $hasPullAdapter ? 'registered' : 'not registered yet' }}</strong></p>
                <label class="block text-sm">Environment
                    <select name="environment" class="mt-1 w-full rounded-lg border-slate-300 dark:border-slate-600 dark:bg-gray-900">
                        <option value="sandbox" @selected(old('environment', $connection?->environment ?? 'sandbox') === 'sandbox')>Sandbox</option>
                        <option value="production" @selected(old('environment', $connection?->environment) === 'production')>Production (requires bank approval)</option>
                    </select>
                </label>
                <label class="block text-sm">Bank API configuration (JSON; saved encrypted and never shown again)
                    <textarea name="credentials_json" rows="6" placeholder='{"base_url":"https://…","client_id":"…","client_secret":"…","account_reference":"…"}' class="mt-1 w-full rounded-lg border-slate-300 font-mono text-xs dark:border-slate-600 dark:bg-gray-900"></textarea>
                    <span class="text-xs text-slate-500">Leave blank to keep saved settings. Use only values issued for this workspace.</span>
                    @error('credentials_json')<span class="block text-xs text-red-600">{{ $message }}</span>@enderror
                </label>
                <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="enabled" value="1" @checked(old('enabled', $connection?->status === 'active')) class="mt-1 rounded border-slate-300" /><span>Enable pull attempts for this workspace. This does not certify or verify the connection.</span></label>
                <p class="text-xs text-slate-500">Saved status: {{ $connection?->status ?? 'not configured' }} · Last test: {{ $connection?->last_tested_at?->format('Y-m-d H:i') ?? 'not tested' }}</p>
                <button class="rounded-lg bg-teal-700 px-4 py-2 text-sm font-semibold text-white">Save workspace connection</button>
            </form>
            <a href="{{ route('property.settings.bank', absolute: false) }}" class="text-sm font-semibold text-teal-800 hover:underline">Open collection and webhook settings →</a>
        </div>
    </x-property.page>
</x-property-layout>
