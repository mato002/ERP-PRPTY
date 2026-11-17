<x-property-layout>
    <x-slot name="header">eTIMS integration setup</x-slot>
    <x-property.page title="eTIMS integration setup" subtitle="Prepare taxpayer, branch, device, and code mappings for a future KRA-approved provider adapter.">
        @include('property.agent.settings.partials.subnav', ['active' => 'property.settings.etims'])
        <div class="mx-auto max-w-4xl space-y-4">
            <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-950">
                This page saves integration configuration only. The Local sandbox adapter is a software contract test; it never contacts KRA and cannot issue a fiscal receipt. Production stays blocked until an approved provider adapter, taxpayer device approval, and production credentials are configured.
            </div>
            <form method="post" action="{{ route('property.settings.etims.store', absolute: false) }}" class="space-y-4 rounded-xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-gray-800">
                @csrf
                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="text-sm">Taxpayer KRA PIN
                        <input name="kra_pin" maxlength="32" required value="{{ old('kra_pin', $connection?->kra_pin) }}" class="mt-1 w-full rounded-lg border-slate-300 dark:border-slate-600 dark:bg-gray-900" />
                        @error('kra_pin')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
                    </label>
                    <label class="text-sm">Branch ID
                        <input name="branch_id" maxlength="32" value="{{ old('branch_id', $connection?->branch_id) }}" class="mt-1 w-full rounded-lg border-slate-300 dark:border-slate-600 dark:bg-gray-900" />
                    </label>
                    <label class="text-sm">Approved device serial
                        <input name="device_serial" maxlength="96" value="{{ old('device_serial', $connection?->device_serial) }}" class="mt-1 w-full rounded-lg border-slate-300 dark:border-slate-600 dark:bg-gray-900" />
                    </label>
                    <label class="text-sm">Environment
                        <select name="environment" class="mt-1 w-full rounded-lg border-slate-300 dark:border-slate-600 dark:bg-gray-900">
                            <option value="sandbox" @selected(old('environment', $connection?->environment ?? 'sandbox') === 'sandbox')>Sandbox</option>
                            <option value="production" @selected(old('environment', $connection?->environment) === 'production')>Production (blocked until approved)</option>
                        </select>
                    </label>
                    <label class="text-sm">Provider adapter
                        <select name="provider" class="mt-1 w-full rounded-lg border-slate-300 dark:border-slate-600 dark:bg-gray-900">
                            <option value="disabled" @selected(old('provider', $connection?->provider ?? 'disabled') === 'disabled')>Disabled</option>
                            <option value="local_sandbox" @selected(old('provider', $connection?->provider) === 'local_sandbox')>Local contract simulator</option>
                        </select>
                    </label>
                </div>
                <label class="block text-sm">KRA tax code mapping (JSON object keyed by tax rate, or “exempt”)
                    <textarea name="tax_code_map_json" rows="3" placeholder='{"16":"KRA-CODE","exempt":"KRA-EXEMPT-CODE"}' class="mt-1 w-full rounded-lg border-slate-300 font-mono text-xs dark:border-slate-600 dark:bg-gray-900">{{ old('tax_code_map_json', json_encode($connection?->tax_code_map ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) }}</textarea>
                    @error('tax_code_map_json')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
                </label>
                <label class="block text-sm">Item classification mapping (JSON object keyed by invoice line type)
                    <textarea name="item_code_map_json" rows="3" placeholder='{"rent":"KRA-ITEM-CODE","service":"KRA-SERVICE-CODE"}' class="mt-1 w-full rounded-lg border-slate-300 font-mono text-xs dark:border-slate-600 dark:bg-gray-900">{{ old('item_code_map_json', json_encode($connection?->item_code_map ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) }}</textarea>
                    @error('item_code_map_json')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
                </label>
                <label class="block text-sm">Provider credentials (JSON; saved encrypted and never shown again)
                    <textarea name="credentials_json" rows="3" placeholder='{"client_id":"…","client_secret":"…"}' class="mt-1 w-full rounded-lg border-slate-300 font-mono text-xs dark:border-slate-600 dark:bg-gray-900"></textarea>
                    <span class="text-xs text-slate-500">Leave blank to keep existing credentials. The local simulator does not use these.</span>
                    @error('credentials_json')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
                </label>
                <p class="text-xs text-slate-500">Setup status: <strong>{{ str_replace('_', ' ', $connection?->status ?? 'not configured') }}</strong></p>
                <button class="rounded-lg bg-teal-700 px-4 py-2 text-sm font-semibold text-white">Save integration setup</button>
            </form>
        </div>
    </x-property.page>
</x-property-layout>
