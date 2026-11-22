<x-property-layout>
    <x-slot name="header">Invoice charge types</x-slot>
    <x-property.page title="Invoice charge types" subtitle="Rename custom charge labels without changing their stable keys. Archived types remain on historic invoices and disappear from new invoice forms.">
        @include('property.agent.settings.partials.subnav')
        @if (session('success'))<p class="mb-4 rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('success') }}</p>@endif
        @if ($errors->any())<p class="mb-4 rounded-lg bg-rose-50 p-3 text-sm text-rose-800">{{ $errors->first() }}</p>@endif
        <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900">
            <table class="min-w-full text-left text-sm"><thead><tr class="border-b"><th class="px-4 py-3">Stable key</th><th class="px-4 py-3">Display label</th><th class="px-4 py-3">Actions</th></tr></thead><tbody>
                @forelse ($customTypes as $key => $label)
                    <tr class="border-b last:border-0"><td class="px-4 py-3 font-mono">{{ $key }}</td><td class="px-4 py-3"><form id="type-{{ $key }}" method="post" action="{{ route('property.settings.invoice_types.update', ['type' => $key]) }}">@csrf @method('PATCH')<input name="label" value="{{ $label }}" required maxlength="64" class="w-full max-w-md rounded-lg border border-slate-300 px-3 py-2 dark:bg-slate-800"></form></td><td class="px-4 py-3"><button form="type-{{ $key }}" class="rounded-lg bg-blue-600 px-3 py-2 text-xs font-semibold text-white">Save label</button> <form method="post" action="{{ route('property.settings.invoice_types.archive', ['type' => $key]) }}" class="inline" data-swal-confirm="Archive this charge type from new invoices? Existing invoices stay unchanged.">@csrf @method('DELETE')<button class="rounded-lg border border-rose-300 px-3 py-2 text-xs font-semibold text-rose-700">Archive</button></form></td></tr>
                @empty
                    <tr><td colspan="3" class="px-4 py-8 text-center text-slate-500">No custom charge types exist yet. Add one from the invoice editor.</td></tr>
                @endforelse
            </tbody></table>
        </div>
    </x-property.page>
</x-property-layout>
