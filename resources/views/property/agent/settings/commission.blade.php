<x-property-layout>
    <x-slot name="header">Commission settings</x-slot>

    <x-property.page title="Commission settings" subtitle="Set the default rate and manage property overrides.">
        @include('property.agent.settings.partials.subnav', ['active' => 'property.settings.commission'])

        @if (session('success'))
            <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">{{ session('success') }}</div>
        @endif

        @if ($errors->any())
            <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                <ul class="list-disc space-y-1 pl-5">
                    @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                </ul>
            </div>
        @endif

        <form method="post" action="{{ route('property.settings.commission.store') }}" class="w-full space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-gray-800/80">
            @csrf
            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <label class="block text-sm font-medium text-slate-700 dark:text-slate-200">Default commission (%)</label>
                    <input type="number" step="0.01" min="0" max="100" name="commission_default_percent" value="{{ old('commission_default_percent', $defaultPercent) }}" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-gray-900" placeholder="For example, 8.5" />
                    @error('commission_default_percent')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 dark:text-slate-200">VAT on commission (%)</label>
                    <input type="number" step="0.01" min="0" max="100" name="commission_vat_percent" value="{{ old('commission_vat_percent', $vatPercent ?? '0') }}" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-gray-900" />
                    @error('commission_vat_percent')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 dark:text-slate-200">Default commission basis</label>
                    <select name="commission_default_basis" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-gray-900">
                        <option value="rent_only" @selected(old('commission_default_basis', $commissionBasis ?? 'rent_only') === 'rent_only')>Rent only</option>
                        <option value="all_collected" @selected(old('commission_default_basis', $commissionBasis ?? 'rent_only') === 'all_collected')>All collected funds</option>
                    </select>
                </div>
                <div class="space-y-3 rounded-lg border border-slate-200 p-3 dark:border-slate-700">
                    <label class="flex items-start gap-2 text-sm text-slate-700 dark:text-slate-200">
                        <input type="hidden" name="agency_vat_registered" value="0" />
                        <input type="checkbox" name="agency_vat_registered" value="1" @checked(old('agency_vat_registered', $vatRegistered ?? '0') === '1') />
                        <span>Agency is VAT registered (VAT rate above applies to commission invoices)</span>
                    </label>
                    @error('agency_vat_registered')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>
                <div class="space-y-3 rounded-lg border border-slate-200 p-3 dark:border-slate-700">
                    <label class="flex items-start gap-2 text-sm text-slate-700 dark:text-slate-200">
                        <input type="hidden" name="agency_mri_withholding_agent" value="0" />
                        <input type="checkbox" name="agency_mri_withholding_agent" value="1" @checked(old('agency_mri_withholding_agent', $mriAgent ?? '0') === '1') />
                        <span>Agency is formally appointed by KRA as a rental income withholding agent</span>
                    </label>
                    @error('agency_mri_withholding_agent')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700 dark:text-slate-200">Notes <span class="font-normal text-slate-500">(optional)</span></label>
                <textarea name="commission_notes" rows="2" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-gray-900">{{ old('commission_notes', $notes) }}</textarea>
                @error('commission_notes')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
            </div>
            <button type="submit" class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Save default settings</button>
        </form>

        <section class="w-full overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-gray-800/80">
            <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-700">
                <h2 class="font-semibold text-slate-900 dark:text-white">Property commission overrides</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[640px] text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500 dark:bg-slate-900/50 dark:text-slate-400">
                        <tr>
                            <th class="px-5 py-3">Property</th>
                            <th class="px-5 py-3">Current rate</th>
                            <th class="px-5 py-3">Override (%)</th>
                            <th class="px-5 py-3 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                        @forelse (($properties ?? collect()) as $property)
                            @php
                                $pid = (string) $property->id;
                                $override = $propertyCommissionOverrides[$pid] ?? '';
                                $value = old('commission_percent', $override);
                            @endphp
                            <tr>
                                <td class="px-5 py-3 font-medium text-slate-800 dark:text-slate-100">{{ $property->name }}</td>
                                <td class="px-5 py-3 text-slate-600 dark:text-slate-300">{{ $override !== '' ? $override.'% override' : (($defaultPercent !== '' && is_numeric($defaultPercent)) ? $defaultPercent.'% default' : 'Not set') }}</td>
                                <td class="px-5 py-3">
                                    <form id="commission-override-{{ $pid }}" method="post" action="{{ route('property.settings.commission.property.store', ['property' => $property->id]) }}">
                                        @csrf
                                        <input type="number" step="0.01" min="0" max="100" name="commission_percent" value="{{ $value }}" class="w-full max-w-56 rounded-lg border border-slate-300 bg-white px-3 py-2 dark:border-slate-600 dark:bg-gray-900" placeholder="Use default" aria-label="Commission override for {{ $property->name }}" />
                                    </form>
                                </td>
                                <td class="px-5 py-3 text-right">
                                    <button type="submit" form="commission-override-{{ $pid }}" class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Save</button>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-5 py-8 text-center text-slate-500">No properties found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <a href="{{ route('property.settings.index') }}" class="text-sm font-medium text-blue-600 hover:underline dark:text-blue-400">← Back to settings</a>
    </x-property.page>
</x-property-layout>
