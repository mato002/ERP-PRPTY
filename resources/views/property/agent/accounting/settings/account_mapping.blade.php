<x-property.workspace
    title="Account mapping"
    subtitle="Configure the active ledger accounts used for invoices, payments, and maintenance."
    back-route="property.accounting.index"
    :stats="[['label' => 'Mappings', 'value' => '5', 'hint' => 'Core posting slots']]"
    :columns="[]"
    :table-rows="[]"
>
    @php($showMappingModal = $errors->any())
    <x-slot name="pageModalsAttributes" x-data="{!! \Illuminate\Support\Js::from(['showMappingModal' => $showMappingModal]) !!}"></x-slot>
    <x-slot name="actions">
        <button type="button" data-property-modal-open="showMappingModal" @click="showMappingModal = true" class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Edit account mapping</button>
    </x-slot>
    <div class="max-w-5xl rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <h2 class="text-sm font-semibold text-slate-900">Auto-posting account mapping</h2>
        <p class="mt-1 text-xs text-slate-500">Select active chart accounts for invoices, payments, maintenance, and payables. Cash / Bank defaults to a matching Trust Bank or M-Pesa account where available.</p>
        <dl class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @php
                $mappingLabels = [
                    'accounts_receivable' => 'Invoice → Accounts Receivable',
                    'rental_income' => 'Invoice → Rental Income',
                    'cash_bank' => 'Payment → Cash / Bank',
                    'maintenance_expense' => 'Maintenance → Expense Account',
                    'accounts_payable' => 'Payables → Accounts Payable',
                ];
            @endphp
            @foreach($mappingLabels as $mapKey => $label)
                @php($selectedAccount = ($accounts ?? collect())->firstWhere('id', (int) ($accountMapIds[$mapKey] ?? 0)))
                <div class="rounded-xl border border-slate-200 p-3">
                    <dt class="text-xs font-medium text-slate-500">{{ $label }}</dt>
                    <dd class="mt-1 text-sm font-semibold text-slate-900">{{ $selectedAccount ? $selectedAccount->code.' - '.$selectedAccount->name : 'Not configured' }}</dd>
                </div>
            @endforeach
        </dl>
    </div>
    <x-property.modal show="showMappingModal" close="showMappingModal = false" name="account-mapping-edit" title="Edit account mapping" max-width="4xl">
    <form method="post" action="{{ route('property.accounting.settings.account_map.save') }}" class="space-y-4">
        @csrf
        <div>
            <p class="text-sm text-slate-600">Choose the active ledger accounts used for each posting type.</p>
        </div>
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @php
                $mappingLabels = [
                    'accounts_receivable' => 'Invoice → Accounts Receivable',
                    'rental_income' => 'Invoice → Rental Income',
                    'cash_bank' => 'Payment → Cash / Bank',
                    'maintenance_expense' => 'Maintenance → Expense Account',
                    'accounts_payable' => 'Payables → Accounts Payable',
                ];
            @endphp
            @foreach($mappingLabels as $mapKey => $label)
                <label class="block text-xs font-medium text-slate-600">{{ $label }} <span class="text-rose-600">*</span>
                    <select name="{{ $mapKey }}" required class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm">
                        <option value="">Select account</option>
                        @foreach(($accounts ?? collect()) as $account)
                            <option value="{{ $account->id }}" @selected((string) old($mapKey, $accountMapIds[$mapKey] ?? '') === (string) $account->id)>{{ $account->code }} - {{ $account->name }}</option>
                        @endforeach
                    </select>
                    @error($mapKey)<span class="mt-1 block text-xs text-rose-700">{{ $message }}</span>@enderror
                </label>
            @endforeach
        </div>
        @error('accounts_receivable')<p class="text-xs text-rose-700">{{ $message }}</p>@enderror
        <div class="flex justify-end gap-2 border-t border-slate-200 pt-4">
            <button type="button" @click="showMappingModal = false" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-medium">Cancel</button>
            <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Save mapping</button>
        </div>
    </form>
    </x-property.modal>
</x-property.workspace>
