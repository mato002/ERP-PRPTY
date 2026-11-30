<x-property-layout>
    <x-slot name="header">Reports</x-slot>
    <x-property.page title="Your reports" subtitle="Open a ready-to-run portfolio report. Each report is limited to properties linked to your landlord account.">
        <div class="mb-4 flex justify-end"><a href="{{ route('property.landlord.reports.custom') }}" class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800">Create custom report</a></div>
        <form method="get" action="{{ route('property.landlord.reports.index') }}" class="mb-5 flex flex-wrap items-end gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <label class="text-sm font-semibold text-slate-700">Report month<input type="month" name="month" value="{{ request('month', now()->format('Y-m')) }}" class="mt-1 block rounded-lg border-slate-300"></label>
            <button class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white">Set month</button>
            <p class="text-sm text-slate-600">Monthly reports open for this period. You can adjust the filters on each report.</p>
        </form>
        <section class="mb-5 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <h2 class="font-bold text-slate-900">Save a report shortcut</h2>
            <p class="mt-1 text-sm text-slate-600">Save a report and selected month to your landlord account. Saved reports are private to you.</p>
            <form method="post" action="{{ route('property.landlord.reports.saved.store') }}" class="mt-3 grid gap-3 sm:grid-cols-4">@csrf
                <label class="text-sm font-semibold text-slate-700 sm:col-span-2">Shortcut name<input required maxlength="120" name="name" placeholder="e.g. November owner statement" class="mt-1 block w-full rounded-lg border-slate-300"></label>
                <label class="text-sm font-semibold text-slate-700">Report<select name="panel" class="mt-1 block w-full rounded-lg border-slate-300">@foreach(['owner_statement'=>'Owner statement','leases'=>'Lease register','rent_roll'=>'Rent roll','arrears'=>'Arrears aging','income'=>'Income','expenses'=>'Expenses','cash_flow'=>'Cash flow','water'=>'Water billing','statement'=>'Ledger detail','documents'=>'Documents'] as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
                <label class="text-sm font-semibold text-slate-700">Month<input type="month" name="month" value="{{ request('month', now()->format('Y-m')) }}" class="mt-1 block w-full rounded-lg border-slate-300"></label>
                <div class="sm:col-span-4"><button class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white">Save shortcut</button></div>
            </form>
            @if($savedReports->isNotEmpty())<div class="mt-4 flex flex-wrap gap-2">@foreach($savedReports as $savedReport)<div class="flex items-center gap-1 rounded-lg border border-slate-200 p-1"><a href="{{ route('property.landlord.reports.index', ['saved_report'=>$savedReport->id]) }}" class="rounded-md px-3 py-2 text-sm font-semibold text-blue-800 hover:bg-blue-50">{{ $savedReport->name }}</a><form method="post" action="{{ route('property.landlord.reports.saved.destroy', $savedReport->id) }}">@csrf @method('DELETE')<button class="rounded-md px-2 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-50" aria-label="Delete {{ $savedReport->name }}">Delete</button></form></div>@endforeach</div>@endif
        </section>
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @php($cards = [
                ['Monthly owner remittance', 'Owner share collected, management fees, net amount and ledger trail.', 'owner_statement'],
                ['Rent roll & occupancy', 'Current leases, rent and occupied units.', 'rent_roll'],
                ['Water billing summary', 'Meter reads and billed water charges by unit and month.', 'water'],
                ['Expense & repair log', 'Maintenance costs and expenses recorded for your portfolio.', 'expenses'],
                ['Arrears aging', 'Outstanding tenant balances and time overdue.', 'arrears'],
            ])
            @foreach($cards as [$title,$description,$panel])
                <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"><h2 class="text-base font-bold text-slate-900">{{ $title }}</h2><p class="mt-2 text-sm leading-6 text-slate-600">{{ $description }}</p><div class="mt-4 flex flex-wrap gap-2"><a href="{{ route('property.landlord.reports.index', array_filter(['panel'=>$panel, 'month'=>request('month', now()->format('Y-m'))])) }}" class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800">Run report</a><a href="{{ route('property.landlord.reports.index', array_filter(['panel'=>$panel, 'month'=>request('month', now()->format('Y-m'))])) }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Open filters</a></div></article>
            @endforeach
        </div>
    </x-property.page>
</x-property-layout>
