<x-property-layout>
    <x-slot name="header">API access</x-slot>
    <x-property.page title="API access" subtitle="Create read-only credentials for connecting your property and unit records to other systems.">
        @include('property.agent.settings.partials.subnav')

        @if (session('new_api_token'))
            <section class="mb-5 rounded-xl border border-amber-300 bg-amber-50 p-4 text-amber-950" role="alert">
                <h2 class="font-semibold">Copy this token now</h2>
                <p class="mt-1 text-sm">It is shown only once. Store it in a password manager or your integration's secret store.</p>
                <code class="mt-3 block select-all break-all rounded-lg bg-white p-3 text-sm">{{ session('new_api_token') }}</code>
            </section>
        @endif

        @if (session('status'))
            <p class="mb-4 rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800" role="status">{{ session('status') }}</p>
        @endif

        <div class="grid gap-5 lg:grid-cols-2">
            <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-900">
                <h2 class="text-lg font-semibold text-slate-900 dark:text-white">Create an API token</h2>
                <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">Tokens can read property and unit data in this workspace. They cannot change records or access tenant financial details.</p>
                <form method="POST" action="{{ route('property.settings.api_tokens.store') }}" class="mt-4 space-y-4">
                    @csrf
                    <label class="block text-sm font-medium">Token name
                        <input name="name" required maxlength="100" value="{{ old('name') }}" placeholder="e.g. Finance dashboard" class="mt-1 block w-full rounded-lg border-slate-300 text-sm dark:border-slate-600 dark:bg-slate-800">
                        @error('name')<span class="text-xs text-rose-600">{{ $message }}</span>@enderror
                    </label>
                    <label class="block text-sm font-medium">Expiry
                        <select name="expires_in_days" class="mt-1 block w-full rounded-lg border-slate-300 text-sm dark:border-slate-600 dark:bg-slate-800">
                            <option value="30">30 days</option><option value="90" selected>90 days</option><option value="365">1 year</option><option value="">No expiry</option>
                        </select>
                    </label>
                    <button class="rounded-lg bg-teal-700 px-4 py-2 text-sm font-semibold text-white">Generate token</button>
                </form>
            </section>
            <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-900">
                <h2 class="text-lg font-semibold text-slate-900 dark:text-white">API guide</h2>
                <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">Use your token as a Bearer credential. Responses are JSON and use pagination.</p>
                <code class="mt-3 block overflow-x-auto rounded-lg bg-slate-950 p-3 text-xs text-emerald-100">GET {{ url('/api/v1/properties') }}<br>Authorization: Bearer YOUR_TOKEN</code>
                <a href="{{ asset('docs/property-api.md') }}" class="mt-3 inline-flex text-sm font-semibold text-teal-700 underline dark:text-teal-300">Read API documentation</a>
            </section>
        </div>

        <section class="mt-6 overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900">
            <h2 class="border-b border-slate-200 p-4 font-semibold dark:border-slate-700">Workspace tokens</h2>
            @forelse ($tokens as $token)
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 p-4 last:border-0 dark:border-slate-800">
                    <div><p class="font-medium">{{ $token->name }} <code class="ml-2 text-xs text-slate-500">{{ $token->token_prefix }}…</code></p><p class="text-xs text-slate-500">{{ $token->revoked_at ? 'Revoked' : ($token->expires_at ? 'Expires '.$token->expires_at->format('Y-m-d') : 'No expiry') }} · Last used {{ $token->last_used_at?->diffForHumans() ?? 'never' }}</p></div>
                    @if (! $token->revoked_at)
                        <form method="POST" action="{{ route('property.settings.api_tokens.revoke', $token) }}" data-swal-title="Revoke this token?" data-swal-confirm="Connected integrations will stop working until you create a replacement token." data-swal-confirm-text="Revoke token">@csrf<button class="rounded-lg border border-rose-300 px-3 py-2 text-sm font-semibold text-rose-700">Revoke</button></form>
                    @endif
                </div>
            @empty
                <p class="p-4 text-sm text-slate-500">No API tokens have been created for this workspace.</p>
            @endforelse
        </section>
    </x-property.page>
</x-property-layout>
