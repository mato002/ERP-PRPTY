<x-property.workspace title="General ledger" subtitle="Posted journal activity with account running balance." back-route="property.accounting.index" :columns="['Date','Code','Account','Property','Description','Reference','Debit','Credit','Running balance']" :table-rows="$rows">
    <x-slot name="actions">@include('property.agent.partials.export_dropdown', ['csvUrl' => route('property.accounting.reports.general_ledger', array_merge(request()->query(), ['export' => 'csv'])), 'xlsUrl' => route('property.accounting.reports.general_ledger', array_merge(request()->query(), ['export' => 'xlsx'])), 'pdfUrl' => route('property.accounting.reports.general_ledger', array_merge(request()->query(), ['export' => 'pdf']))])</x-slot>
    <x-slot name="toolbar"><form method="get" action="{{ route('property.accounting.reports.general_ledger') }}" class="flex flex-wrap items-end gap-2">
        <select name="account_id" class="rounded-lg border-slate-300"><option value="0">All accounts</option>@foreach($accounts as $account)<option value="{{ $account->id }}" @selected($filters['account_id']===$account->id)>{{ $account->code }} · {{ $account->name }}</option>@endforeach</select>
        <select name="property_id" class="rounded-lg border-slate-300"><option value="0">All properties</option>@foreach($properties as $property)<option value="{{ $property->id }}" @selected($filters['property_id']===$property->id)>{{ $property->name }}</option>@endforeach</select>
        <input type="date" name="from" value="{{ $filters['from'] }}" class="rounded-lg border-slate-300"><input type="date" name="to" value="{{ $filters['to'] }}" class="rounded-lg border-slate-300">
        <input name="q" value="{{ $filters['q'] }}" placeholder="Memo, reference, account" class="rounded-lg border-slate-300"><button class="rounded-lg bg-emerald-700 px-4 py-2 font-semibold text-white">Apply</button>
    </form></x-slot>
    @if($filters['account_id']>0)<p class="mb-3 text-sm text-slate-600">Opening balance before this page: <strong>{{ \App\Services\Property\PropertyMoney::kes($openingBalance) }}</strong></p>@endif
    {{ $paginator->links() }}
</x-property.workspace>
