@props([
    'label' => 'Module UI',
])

@php
    $moduleDescription = match (strtolower(trim($label))) {
        'collections', 'revenue', 'payments' => 'Connect your M-Pesa Daraja API or upload a bank statement to begin matching tenant payments.',
        'maintenance' => 'Track maintenance requests, coordinate jobs, and review repair costs.',
        'vendors' => 'Manage vendor details, work orders, and service costs.',
        'tenants' => 'Keep tenant records, leases, and account activity organized.',
        'properties' => 'Manage your properties, units, and ownership details.',
        'settings' => 'Manage workspace preferences and integrations.',
        default => 'View and manage '.strtolower($label).' for your property workspace.',
    };
@endphp

<div {{ $attributes->merge(['class' => 'rounded-xl border border-blue-200/80 dark:border-blue-900/50 bg-blue-50/60 dark:bg-blue-950/25 px-4 py-3 text-sm text-blue-900 dark:text-blue-100']) }}>
    <span class="text-blue-800/90 dark:text-blue-200/90">{{ $moduleDescription }}</span>
</div>
