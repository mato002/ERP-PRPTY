<x-property-layout>
    <x-slot name="header">Recipient Preferences</x-slot>

    <x-property.page title="Tenant communication preferences" workspace="communications">
        <div class="mb-4 rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm leading-relaxed text-sky-900">
            Record channel choices and promotional opt-in only when the tenant has confirmed them. WhatsApp replies are sent only from an active conversation during the 24-hour reply window and require Cloud API credentials.
        </div>
        @if (session('success'))
            <div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">{{ session('success') }}</div>
        @endif
        @if ($errors->any())
            <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900">{{ $errors->first() }}</div>
        @endif

        <form method="get" action="{{ route('property.communications.preferences', absolute: false) }}" class="mb-4 flex flex-wrap items-end gap-2 rounded-xl border border-slate-200 bg-white p-4">
            <label class="min-w-[240px] flex-1"><span class="block text-xs font-semibold text-slate-600">Find tenant</span><input type="search" name="q" value="{{ $search }}" placeholder="Name, phone, or email" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></label>
            <button class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white">Search</button>
            <a href="{{ route('property.communications.preferences', absolute: false) }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700">Clear</a>
            <span class="ml-auto text-xs text-slate-500">{{ $tenants->total() }} tenant(s)</span>
        </form>

        <div class="space-y-3">
            @forelse ($tenants as $tenant)
                @php
                    $general = $preferences->get($tenant->id.':general_notice');
                    $rent = $preferences->get($tenant->id.':rent_reminder');
                    $marketing = $preferences->get($tenant->id.':marketing');
                @endphp
                <form method="post" action="{{ route('property.communications.preferences.save', $tenant, absolute: false) }}" class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                    @csrf
                    <div class="mb-4 flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 pb-3">
                        <div><h2 class="font-semibold text-slate-900">{{ $tenant->name }}</h2><p class="mt-1 text-xs text-slate-500">{{ $tenant->phone ?: 'No phone' }} · {{ $tenant->email ?: 'No email' }}</p></div>
                        <button class="rounded-lg bg-emerald-700 px-3 py-2 text-xs font-semibold text-white">Save choices</button>
                    </div>
                    <div class="grid gap-4 md:grid-cols-3">
                        <fieldset class="space-y-2"><legend class="mb-2 text-xs font-bold uppercase tracking-wide text-slate-500">Service notices</legend>
                            <label class="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" name="general_sms" value="1" @checked($general?->allow_sms ?? true)> SMS</label>
                            <label class="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" name="general_email" value="1" @checked($general?->allow_email ?? true)> Email</label>
                            <label class="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" name="general_whatsapp" value="1" @checked($general?->allow_whatsapp ?? true)> WhatsApp</label>
                        </fieldset>
                        <fieldset class="space-y-2"><legend class="mb-2 text-xs font-bold uppercase tracking-wide text-slate-500">Rent reminders</legend>
                            <label class="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" name="rent_reminders" value="1" @checked($rent?->allow_arrears_reminders ?? true)> Allow rent reminders</label>
                            <label class="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" name="rent_sms" value="1" @checked($rent?->allow_sms ?? true)> SMS</label>
                            <label class="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" name="rent_email" value="1" @checked($rent?->allow_email ?? true)> Email</label>
                            <label class="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" name="rent_whatsapp" value="1" @checked($rent?->allow_whatsapp ?? true)> WhatsApp</label>
                        </fieldset>
                        <fieldset class="space-y-2"><legend class="mb-2 text-xs font-bold uppercase tracking-wide text-slate-500">Promotional messages</legend>
                            <label class="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" name="marketing_opt_in" value="1" @checked($marketing?->allow_promotional_messages ?? false)> Tenant has opted in</label>
                            @php $latestPreference = collect([$general, $rent, $marketing])->filter()->sortByDesc('recorded_at')->first(); @endphp
                            <p class="text-[11px] text-slate-500">{{ $latestPreference?->recorded_at ? 'Last recorded '.\Illuminate\Support\Carbon::parse($latestPreference->recorded_at)->format('M j, Y H:i') : 'No preference record yet' }}{{ $latestPreference?->preference_source ? ' · '.str_replace('_', ' ', $latestPreference->preference_source) : '' }}</p>
                        </fieldset>
                    </div>
                </form>
            @empty
                <div class="rounded-xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-500">No tenants matched this search.</div>
            @endforelse
        </div>
        @if ($tenants->hasPages())
            <div class="mt-4">{{ $tenants->links() }}</div>
        @endif
    </x-property.page>
</x-property-layout>
