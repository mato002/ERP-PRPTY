<x-property-layout>
    <x-slot name="header">Country and region</x-slot>
    <x-property.page title="Country and region" subtitle="Set this workspace's country defaults for currency, timezone, language, and phone prefix.">
        @include('property.agent.settings.partials.subnav')

        @if (session('status'))<p class="mb-4 rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('status') }}</p>@endif

        <div class="grid gap-5 lg:grid-cols-2">
            <form method="POST" action="{{ route('property.settings.region.store') }}" class="space-y-4 rounded-xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-900">
                @csrf
                <h2 class="text-lg font-semibold">Operating country</h2>
                <p class="text-sm text-slate-600 dark:text-slate-300">Current: {{ $currentRegion['name'] }} · {{ $currentRegion['currency'] }} · {{ $currentRegion['timezone'] }} · {{ $currentRegion['calling_code'] }}</p>
                <label class="block text-sm font-medium">Country
                    <select name="country_code" required class="mt-1 block w-full rounded-lg border-slate-300 text-sm dark:border-slate-600 dark:bg-slate-800">
                        @foreach ($countries as $code => $country)
                            <option value="{{ $code }}" @selected(old('country_code', $currentRegion['code']) === $code)>{{ $country['name'] }} ({{ $country['currency'] }})</option>
                        @endforeach
                    </select>
                </label>
                @error('country_code')<p class="text-sm text-rose-700">{{ $message }}</p>@enderror
                <label class="flex items-start gap-2 text-sm text-slate-700 dark:text-slate-200"><input type="checkbox" name="confirm_country_change" value="1" required class="mt-1"><span>I confirm the selected operating country. This also sets the workspace currency. The setting locks after financial activity begins.</span></label>
                @error('confirm_country_change')<p class="text-sm text-rose-700">{{ $message }}</p>@enderror
                <button class="rounded-lg bg-teal-700 px-4 py-2 text-sm font-semibold text-white">Save regional defaults</button>
            </form>

            <section class="rounded-xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-950 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-100">
                <h2 class="font-semibold">Tax and payment setup needs local configuration</h2>
                <p class="mt-2">This setting does not automatically calculate country taxes or connect local banks, mobile-money services, or e-invoicing authorities. Rules depend on the property, transaction, taxpayer registration, provider approval, and credentials. Confirm local requirements and configure the authority/provider integration before issuing compliant tax invoices.</p>
            </section>
        </div>
    </x-property.page>
</x-property-layout>
