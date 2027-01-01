<x-property-layout>
    <x-slot name="header">MRI rental income schedule</x-slot>
    <x-property.page title="MRI rental income schedule" subtitle="Monthly gross residential rent received by landlord, with an indicative 7.5% estimate.">
        <div class="space-y-4">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <form method="GET" action="{{ route('property.accounting.reports.mri_schedule') }}" class="flex flex-wrap items-end gap-2">
                    <label class="text-sm">Reporting year
                        <input type="number" name="year" value="{{ $year }}" min="{{ now()->subYears(10)->year }}" max="{{ now()->addYear()->year }}" class="mt-1 block rounded-lg border-slate-300 text-sm dark:border-slate-600 dark:bg-slate-900" />
                    </label>
                    <label class="text-sm">Property<select name="property_id" class="mt-1 block rounded-lg border-slate-300 text-sm"><option value="">All properties</option>@foreach($properties as $property)<option value="{{ $property->id }}" @selected((int)$propertyId === (int)$property->id)>{{ $property->name }}</option>@endforeach</select></label>
                    <label class="text-sm">Landlord<select name="landlord_id" class="mt-1 block rounded-lg border-slate-300 text-sm"><option value="">All landlords</option>@foreach($landlords as $landlord)<option value="{{ $landlord->id }}" @selected((int)$landlordId === (int)$landlord->id)>{{ $landlord->name }}</option>@endforeach</select></label>
                    <button class="rounded-lg bg-teal-700 px-4 py-2 text-sm font-semibold text-white">View</button>
                </form>
                <div class="flex gap-2">
                    @foreach(['csv'=>'CSV','xlsx'=>'XLSX','pdf'=>'PDF'] as $format=>$label)<a href="{{ route('property.accounting.reports.mri_schedule', array_merge(request()->query(), ['year' => $year, 'export' => $format])) }}" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold">{{ $label }}</a>@endforeach
                </div>
            </div>

            <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-950">
                This is an operational estimate from rent payments allocated to rent invoices. KRA MRI eligibility is based on the landlord's annual tax profile and gross residential rent across all properties; verify residency, annual totals, taxpayer elections, and certificates before filing. This report does not submit an iTax return.
                Current KRA guidance describes the MRI band as annual gross rent above KES {{ number_format($annualMinimum) }} and up to KES {{ number_format($annualMaximum) }}, at {{ number_format($rate, 1) }}% of gross rent.
            </div>

            <div class="grid gap-3 sm:grid-cols-3">
                <div class="rounded-xl border border-slate-200 p-4"><p class="text-xs text-slate-500">Landlords with rent received</p><p class="mt-1 text-xl font-semibold">{{ $landlordCount }}</p></div>
                <div class="rounded-xl border border-slate-200 p-4"><p class="text-xs text-slate-500">Gross rent received (workspace)</p><p class="mt-1 text-xl font-semibold">KES {{ number_format($grossTotal, 2) }}</p></div>
                <div class="rounded-xl border border-slate-200 p-4"><p class="text-xs text-slate-500">Indicative MRI estimate</p><p class="mt-1 text-xl font-semibold">KES {{ number_format($estimateTotal, 2) }}</p></div>
            </div>

            <div class="overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-700">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500 dark:bg-slate-800">
                        <tr><th class="px-3 py-2">Month</th><th class="px-3 py-2">Landlord</th><th class="px-3 py-2">KRA PIN</th><th class="px-3 py-2">Property</th><th class="px-3 py-2">Property type</th><th class="px-3 py-2 text-right">Gross rent received</th><th class="px-3 py-2 text-right">Annual residential gross in workspace</th><th class="px-3 py-2 text-right">Indicative MRI</th><th class="px-3 py-2">Eligibility note</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $row)
                            <tr class="border-t border-slate-100 dark:border-slate-700">
                                <td class="px-3 py-2">{{ \Illuminate\Support\Carbon::create($year, $row['month'], 1)->format('F') }}</td>
                                <td class="px-3 py-2">{{ $row['landlord'] }}</td>
                                <td class="px-3 py-2">{{ $row['landlord_kra_pin'] ?: '—' }}</td>
                                <td class="px-3 py-2">{{ $row['property'] }}</td>
                                <td class="px-3 py-2">{{ $row['property_type'] ?: 'Unspecified' }}</td>
                                <td class="px-3 py-2 text-right tabular-nums">KES {{ number_format($row['gross_rent'], 2) }}</td>
                                <td class="px-3 py-2 text-right tabular-nums">KES {{ number_format($row['annual_gross'], 2) }}</td>
                                <td class="px-3 py-2 text-right tabular-nums">KES {{ number_format($row['mri_estimate'], 2) }}</td>
                                <td class="px-3 py-2">{{ $row['eligibility'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="px-3 py-8 text-center text-slate-500">No allocated rent receipts found for {{ $year }}.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </x-property.page>
</x-property-layout>
