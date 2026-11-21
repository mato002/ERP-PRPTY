@php
    $exemptionLabels = [
        'sms_all' => 'All SMS', 'sms_invoice' => 'Invoice SMS', 'sms_general' => 'General SMS', 'sms_receipt' => 'Receipt SMS', 'sms_balance' => 'Balance SMS',
        'email_all' => 'All email', 'email_invoice' => 'Invoice email', 'email_general' => 'General email', 'email_receipt' => 'Receipt email', 'email_balance' => 'Balance email',
    ];
    $communicationExemptions = is_array($property->communication_exemptions)
        ? collect($exemptionLabels)->filter(fn ($label, $key) => (bool) ($property->communication_exemptions[$key] ?? false))->values()->implode(', ')
        : '';
    $areaUnit = trim((string) ($property->area_unit ?? ''));
    $moneyRange = static function ($minimum, $maximum): ?string {
        if ($minimum === null && $maximum === null) return null;
        if ($minimum === null) return 'Up to '.\App\Services\Property\PropertyMoney::kes((float) $maximum);
        if ($maximum === null) return 'From '.\App\Services\Property\PropertyMoney::kes((float) $minimum);
        return \App\Services\Property\PropertyMoney::kes((float) $minimum).' – '.\App\Services\Property\PropertyMoney::kes((float) $maximum);
    };
    $extraRows = collect([
        ['Country', $property->country],
        ['Acquired', $property->acquired_at?->format('Y-m-d')],
        ['Field officer', $property->fieldOfficer?->name],
        ['Building', collect([$property->storey_type, $property->floors_count ? $property->floors_count.' floors' : null])->filter()->implode(' · ')],
        ['Specification', $property->specification],
        ['Management status', $property->managementStatusLabel()],
        ['Rent due day', $property->rent_due_day ? (string) $property->rent_due_day : null],
        ['Statement cutoff day', $property->statement_balance_cutoff_day],
        ['Fee summary', $property->exclude_from_fee_summary ? 'Excluded' : null],
        ['Gross lettable area', $property->gross_lettable_area !== null ? number_format((float) $property->gross_lettable_area, 2).' '.$areaUnit : null],
        ['Net lettable area', $property->net_lettable_area !== null ? number_format((float) $property->net_lettable_area, 2).' '.$areaUnit : null],
        ['Rent per measure', $property->rent_per_measure !== null ? \App\Services\Property\PropertyMoney::kes((float) $property->rent_per_measure).($areaUnit !== '' ? ' / '.$areaUnit : '') : null],
        ['Property contact', $property->contact_info],
        ['Internal notes', $property->notes],
        ['Coordinates', $property->latitude !== null && $property->longitude !== null ? $property->latitude.', '.$property->longitude : null],
        ['Communication exemptions', $communicationExemptions],
        ['Listing notes', $property->listing_notes],
        ['Listing agent', $property->listing_agent_name],
        ['Listing contact', collect([$property->listing_contact_email, $property->listing_contact_phone])->filter()->implode(' · ')],
        ['Advertised rent range', $moneyRange($property->listing_min_rent, $property->listing_max_rent)],
        ['Advertised service charge range', $moneyRange($property->listing_min_service_charge, $property->listing_max_service_charge)],
    ])->filter(fn ($row) => filled($row[1]));
@endphp

@if ($extraRows->isNotEmpty())
    <details class="mt-3 rounded-2xl border border-slate-200 bg-white shadow-sm group">
        <summary class="flex cursor-pointer list-none items-center justify-between gap-3 px-4 py-3 text-sm font-semibold text-slate-800 marker:hidden">
            <span>More property details</span>
            <span class="text-xs font-medium text-slate-500">{{ $extraRows->count() }} saved {{ \Illuminate\Support\Str::plural('detail', $extraRows->count()) }} <span class="ml-1 inline-block transition-transform group-open:rotate-180">⌄</span></span>
        </summary>
        <dl class="grid gap-x-6 gap-y-3 border-t border-slate-100 px-4 py-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($extraRows as [$label, $value])
                <div class="min-w-0 {{ in_array($label, ['Property contact', 'Internal notes', 'Listing notes'], true) ? 'sm:col-span-2 lg:col-span-3' : '' }}">
                    <dt class="text-xs text-slate-500">{{ $label }}</dt>
                    <dd class="mt-0.5 whitespace-pre-wrap break-words text-slate-800">{{ $value }}</dd>
                </div>
            @endforeach
        </dl>
    </details>
@endif
