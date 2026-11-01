@php
    $communicationExemptions = is_array($property->communication_exemptions)
        ? collect($property->communication_exemptions)->map(fn ($value) => ucfirst(str_replace('_', ' ', (string) $value)))->implode(', ')
        : '';
    $areaUnit = trim((string) ($property->area_unit ?? ''));
    $moneyRange = static function ($minimum, $maximum): string {
        if ($minimum === null && $maximum === null) {
            return '—';
        }
        if ($minimum === null) {
            return 'Up to '.\App\Services\Property\PropertyMoney::kes((float) $maximum);
        }
        if ($maximum === null) {
            return 'From '.\App\Services\Property\PropertyMoney::kes((float) $minimum);
        }

        return \App\Services\Property\PropertyMoney::kes((float) $minimum).' – '.\App\Services\Property\PropertyMoney::kes((float) $maximum);
    };
@endphp
<section class="mt-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
    <h3 class="text-sm font-semibold text-slate-900">Additional property details</h3>
    <dl class="mt-3 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2 lg:grid-cols-3">
        <div><dt class="text-xs text-slate-500">Country</dt><dd>{{ $property->country ?: '—' }}</dd></div>
        <div><dt class="text-xs text-slate-500">Acquired</dt><dd>{{ $property->acquired_at?->format('Y-m-d') ?? '—' }}</dd></div>
        <div><dt class="text-xs text-slate-500">Field officer</dt><dd>{{ $property->fieldOfficer?->name ?: '—' }}</dd></div>
        <div><dt class="text-xs text-slate-500">Building</dt><dd>{{ collect([$property->storey_type, $property->floors_count ? $property->floors_count.' floors' : null])->filter()->implode(' · ') ?: '—' }}</dd></div>
        <div><dt class="text-xs text-slate-500">Specification</dt><dd>{{ $property->specification ?: '—' }}</dd></div>
        <div><dt class="text-xs text-slate-500">Management status</dt><dd>{{ $property->managementStatusLabel() }}</dd></div>
        <div><dt class="text-xs text-slate-500">Rent due day</dt><dd>{{ $property->rent_due_day ?: 'System default' }}</dd></div>
        <div><dt class="text-xs text-slate-500">Statement cutoff day</dt><dd>{{ $property->statement_balance_cutoff_day ?: '—' }}</dd></div>
        <div><dt class="text-xs text-slate-500">Fee summary</dt><dd>{{ $property->exclude_from_fee_summary ? 'Excluded' : 'Included' }}</dd></div>
        <div><dt class="text-xs text-slate-500">Gross lettable area</dt><dd>{{ $property->gross_lettable_area !== null ? number_format((float) $property->gross_lettable_area, 2).' '.$areaUnit : '—' }}</dd></div>
        <div><dt class="text-xs text-slate-500">Net lettable area</dt><dd>{{ $property->net_lettable_area !== null ? number_format((float) $property->net_lettable_area, 2).' '.$areaUnit : '—' }}</dd></div>
        <div><dt class="text-xs text-slate-500">Rent per measure</dt><dd>{{ $property->rent_per_measure !== null ? \App\Services\Property\PropertyMoney::kes((float) $property->rent_per_measure).($areaUnit !== '' ? ' / '.$areaUnit : '') : '—' }}</dd></div>
        <div class="sm:col-span-2 lg:col-span-3"><dt class="text-xs text-slate-500">Property contact</dt><dd class="whitespace-pre-wrap">{{ $property->contact_info ?: '—' }}</dd></div>
        <div class="sm:col-span-2 lg:col-span-3"><dt class="text-xs text-slate-500">Internal notes</dt><dd class="whitespace-pre-wrap">{{ $property->notes ?: '—' }}</dd></div>
        <div><dt class="text-xs text-slate-500">Coordinates</dt><dd>{{ $property->latitude !== null && $property->longitude !== null ? $property->latitude.', '.$property->longitude : '—' }}</dd></div>
        <div><dt class="text-xs text-slate-500">Communication exemptions</dt><dd>{{ $communicationExemptions ?: 'None' }}</dd></div>
        <div class="sm:col-span-2 lg:col-span-3"><dt class="text-xs text-slate-500">Listing notes</dt><dd class="whitespace-pre-wrap">{{ $property->listing_notes ?: '—' }}</dd></div>
        <div><dt class="text-xs text-slate-500">Listing agent</dt><dd>{{ $property->listing_agent_name ?: '—' }}</dd></div>
        <div><dt class="text-xs text-slate-500">Listing contact</dt><dd>{{ collect([$property->listing_contact_email, $property->listing_contact_phone])->filter()->implode(' · ') ?: '—' }}</dd></div>
        <div><dt class="text-xs text-slate-500">Advertised rent range</dt><dd>{{ $moneyRange($property->listing_min_rent, $property->listing_max_rent) }}</dd></div>
        <div><dt class="text-xs text-slate-500">Advertised service charge range</dt><dd>{{ $moneyRange($property->listing_min_service_charge, $property->listing_max_service_charge) }}</dd></div>
    </dl>
</section>
