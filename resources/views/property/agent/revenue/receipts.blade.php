@php $appName = \App\Support\Property\PlatformWebsiteContent::brandNameForCurrentSite(); @endphp
<x-property.workspace
    :legacy-toolbar="false"
    :show-search="false"
    title="{{ ($ezenReceiptRegister ?? false) ? 'Rent receipt register' : 'Receipts (KRA eTIMS)' }}"
    subtitle="{{ ($ezenReceiptRegister ?? false) ? 'Imported receipt register, including unmatched records.' : 'Paid invoice records and the eTIMS integration outbox.' }}"
    back-route="property.revenue.index"
    :stats="$stats"
    :columns="$columns"
    :table-rows="$tableRows"
    :table-min-width="($ezenReceiptRegister ?? false) ? '1280px' : '720px'"
    empty-title="{{ ($ezenReceiptRegister ?? false) ? 'No receipt register rows yet' : 'No paid-invoice receipts listed' }}"
    empty-hint="{{ ($ezenReceiptRegister ?? false) ? 'No imported receipts yet.' : 'No paid invoices yet.' }}"
>
    <x-slot name="secondary">
        @if ($ezenReceiptRegister ?? false)
            <div class="rounded-2xl border border-blue-200 bg-gradient-to-br from-blue-50 to-white p-5 shadow-sm max-w-3xl">
                <p class="text-lg font-semibold text-slate-900">Receipt register</p>
                <p class="mt-1 text-sm text-slate-600">Every imported receipt row is stored with receipt #, M-Pesa ref, and payment method. Re-run the register import after adding tenants to refresh links to Payments.</p>
            </div>
        @else
            <p class="text-lg font-semibold text-slate-900">Receipts</p>
            <p class="mt-1 text-sm text-slate-600">Receipts appear after invoices are fully paid. Prepare fiscal invoice snapshots from the eTIMS outbox when workspace setup is complete.</p>
            @if (count($tableRows ?? []) === 0)
                <ol class="mt-4 grid gap-3 sm:grid-cols-3" aria-label="Steps to start issuing receipts">
                    <li class="rounded-xl border border-slate-200 bg-white p-4">
                        <span class="inline-flex h-7 w-7 items-center justify-center rounded-full bg-emerald-100 text-sm font-bold text-emerald-800">1</span>
                        <a href="{{ route('property.properties.list', absolute: false) }}" data-turbo-frame="property-main" class="mt-2 block text-sm font-semibold text-slate-900 hover:text-emerald-700">Add a property and units</a>
                    </li>
                    <li class="rounded-xl border border-slate-200 bg-white p-4">
                        <span class="inline-flex h-7 w-7 items-center justify-center rounded-full bg-emerald-100 text-sm font-bold text-emerald-800">2</span>
                        <a href="{{ route('property.tenants.leases', ['open_create' => 1], false) }}" data-turbo-frame="property-main" class="mt-2 block text-sm font-semibold text-slate-900 hover:text-emerald-700">Add a tenant and lease</a>
                    </li>
                    <li class="rounded-xl border border-slate-200 bg-white p-4">
                        <span class="inline-flex h-7 w-7 items-center justify-center rounded-full bg-emerald-100 text-sm font-bold text-emerald-800">3</span>
                        <a href="{{ route('property.revenue.payments', ['form' => 'invoice'], false) }}" data-turbo-frame="property-main" class="mt-2 block text-sm font-semibold text-slate-900 hover:text-emerald-700">Record or sync a payment</a>
                    </li>
                </ol>
            @endif
        @endif
    </x-slot>

    <x-slot name="toolbar">
        @include('property.agent.partials.filter_toolbars.receipts', get_defined_vars())
    </x-slot>
    <x-slot name="footer">
        @isset($paginator)
            <div class="mt-2 flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-slate-600">
                    Showing {{ $paginator->firstItem() ?? 0 }}-{{ $paginator->lastItem() ?? 0 }} of {{ $paginator->total() }} receipt(s)
                </p>
                {{ $paginator->links() }}
            </div>
        @endisset
    </x-slot>
</x-property.workspace>
