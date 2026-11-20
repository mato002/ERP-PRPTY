<x-property-layout>
<x-slot name="header">Account statement</x-slot>
<div class="mx-auto max-w-6xl space-y-5 p-4 sm:p-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">My account statement</h1>
            <p class="mt-1 text-sm text-slate-600">Your rent, other charges, payments and running balance.</p>
        </div>
        <a href="{{ route('property.tenant.statement.pdf', array_filter(['from' => request('from'), 'to' => request('to')])) }}" class="rounded-lg bg-teal-700 px-4 py-2 text-sm font-semibold text-white">Download PDF</a>
    </div>
    <form method="get" class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white p-4">
        <label class="text-sm">From <input type="date" name="from" value="{{ request('from') }}" class="mt-1 block rounded-md border-slate-300"></label>
        <label class="text-sm">To <input type="date" name="to" value="{{ request('to') }}" class="mt-1 block rounded-md border-slate-300"></label>
        <button class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium">Apply dates</button>
        <span class="ml-auto text-sm text-slate-600">Closing balance: <strong class="text-slate-900">KES {{ number_format($closingBalance, 2) }}</strong></span>
    </form>
    <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
        <table class="min-w-full text-sm">
            <thead class="bg-slate-50 text-left text-slate-600"><tr><th class="px-4 py-3">Date</th><th class="px-4 py-3">Type / Ref</th><th class="px-4 py-3">Description</th><th class="px-4 py-3 text-right">Debit</th><th class="px-4 py-3 text-right">Credit</th><th class="px-4 py-3 text-right">Balance</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
            @forelse($rows as $row)
                <tr><td class="whitespace-nowrap px-4 py-3">{{ $row['date'] }}</td><td class="px-4 py-3">{{ $row['type'] }} <span class="text-slate-500">{{ $row['ref'] }}</span></td><td class="px-4 py-3">{{ $row['description'] }}</td><td class="px-4 py-3 text-right">{{ $row['debit'] > 0 ? number_format($row['debit'], 2) : '—' }}</td><td class="px-4 py-3 text-right">{{ $row['credit'] > 0 ? number_format($row['credit'], 2) : '—' }}</td><td class="px-4 py-3 text-right font-medium">KES {{ number_format($row['balance'], 2) }}</td></tr>
            @empty
                <tr><td colspan="6" class="px-4 py-8 text-center text-slate-500">No transactions in this period.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
</x-property-layout>
