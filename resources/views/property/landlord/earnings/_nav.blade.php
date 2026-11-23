@php
    $earningsLinks = [
        ['key' => 'overview', 'label' => 'Overview', 'route' => 'property.landlord.earnings.index'],
        ['key' => 'request', 'label' => 'Request remittance', 'route' => 'property.landlord.earnings.withdraw'],
        ['key' => 'status', 'label' => 'Remittance status', 'route' => 'property.landlord.earnings.remittances'],
        ['key' => 'history', 'label' => 'Transaction history', 'route' => 'property.landlord.earnings.history'],
        ['key' => 'payout', 'label' => 'Payout preferences', 'route' => 'property.landlord.settings.index', 'params' => ['section' => 'payout']],
    ];
@endphp

<nav class="print-hide flex gap-1 overflow-x-auto rounded-2xl border border-emerald-100 bg-white p-1.5 shadow-sm dark:border-emerald-900/50 dark:bg-slate-900/70" aria-label="Earnings sections">
    @foreach ($earningsLinks as $link)
        <a href="{{ route($link['route'], $link['params'] ?? [], false) }}" data-turbo-frame="property-main" @if (($active ?? '') === $link['key']) aria-current="page" @endif class="inline-flex min-h-10 shrink-0 items-center rounded-xl px-3 py-2 text-sm font-semibold text-slate-600 transition hover:bg-emerald-50 hover:text-emerald-900 dark:text-slate-300 dark:hover:bg-emerald-950/40 dark:hover:text-white aria-[current=page]:bg-emerald-700 aria-[current=page]:text-white">
            {{ $link['label'] }}
        </a>
    @endforeach
</nav>
