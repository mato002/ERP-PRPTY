@php
    $oldLines = old('lines', [
        ['account_id' => '', 'property_id' => '', 'description' => '', 'debit' => '', 'credit' => ''],
        ['account_id' => '', 'property_id' => '', 'description' => '', 'debit' => '', 'credit' => ''],
    ]);
    $defaultMap = [
        'accounts_receivable' => 'Accounts Receivable',
        'rental_income' => 'Rental Income',
        'cash_bank' => 'Cash / Bank',
        'maintenance_expense' => 'Maintenance Expense',
        'accounts_payable' => 'Accounts Payable',
    ];
    $journalFormHasErrors = $errors->has('entry_date')
        || $errors->has('reference')
        || $errors->has('description')
        || $errors->has('property_id')
        || $errors->has('lines')
        || collect($errors->keys())->contains(fn ($key) => is_string($key) && str_starts_with($key, 'lines.'));
@endphp
<x-property.workspace
    title="Journal entry management"
    subtitle="Controlled double-entry posting, property-level cost allocation, and reversal-only correction."
    back-route="property.accounting.index"
    :stats="$stats"
    :columns="$columns"
    :table-rows="$tableRows"
    empty-title="No journal entries"
    empty-hint="Post your first balanced journal below."
>
    <x-slot name="pageModalsAttributes" x-data="{!! \Illuminate\Support\Js::from(['showJournalForm' => $journalFormHasErrors]) !!}" ></x-slot>

    <x-slot name="actions">
        <button
            type="button"
            class="inline-flex items-center justify-center gap-2 rounded-lg bg-blue-600 px-3 py-2 text-sm font-semibold text-white hover:bg-blue-700"
            data-property-modal-open="showJournalForm" @click="showJournalForm = true"
        >
            <i class="fa-solid fa-book" aria-hidden="true"></i>
            <span>New journal entry</span>
        </button>
        @include('property.agent.partials.export_dropdown', [
            'csvUrl' => route('property.accounting.entries.export', request()->query()),
            'pdfUrl' => route('property.accounting.entries.export', array_merge(request()->query(), ['format' => 'pdf'])),
        ])
    </x-slot>

    <x-slot name="modals">
        <x-property.modal
            show="showJournalForm"
            close="showJournalForm = false"
            name="journal-entry-create"
            title="Create journal entry"
            max-width="4xl"
        >
        <form method="post" action="{{ route('property.accounting.entries.store') }}" id="journal-builder-form" class="space-y-3">
            @csrf
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <label class="block text-xs font-medium text-slate-600">Date <span class="text-slate-400">(closed periods are blocked)</span></label>
                    <input type="date" name="entry_date" value="{{ old('entry_date', now()->format('Y-m-d')) }}" required class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm" />
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600">Reference</label>
                    <input type="text" name="reference" value="{{ old('reference') }}" class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm" placeholder="Auto if blank" />
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600">Default property (optional)</label>
                    <select name="property_id" class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm">
                        <option value="">General</option>
                        @foreach(($properties ?? collect()) as $property)
                            <option value="{{ $property->id }}" @selected((string) old('property_id') === (string) $property->id)>{{ $property->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="sm:col-span-2 lg:col-span-1">
                    <label class="block text-xs font-medium text-slate-600">Description</label>
                    <input type="text" name="description" value="{{ old('description') }}" required class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm" placeholder="Journal narrative" />
                </div>
            </div>

            @error('lines')<p class="text-xs text-rose-700">{{ $message }}</p>@enderror
            @error('property_id')<p class="text-xs text-rose-700">{{ $message }}</p>@enderror
            <p class="text-xs text-slate-500">For a shared expense, leave the default as General and assign each expense debit line to its property. The balancing cash or payable line can stay General. A property tag allocates the general ledger only; it does not create a landlord remittance deduction. Record owner-chargeable costs through Expenses/Maintenance.</p>
            <section class="rounded-xl border border-emerald-200 bg-emerald-50/60 p-3 space-y-3" aria-labelledby="shared-expense-allocation-title">
                <div>
                    <h4 id="shared-expense-allocation-title" class="text-sm font-semibold text-slate-900">Split a shared expense automatically</h4>
                    <p class="text-xs text-slate-600">Creates property tagged debit lines. Optionally choose an offset account to add the matching credit line.</p>
                </div>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <label class="text-xs font-medium text-slate-600">Expense account
                        <select id="shared-split-account" class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm"><option value="">Select expense account</option>@foreach(($accounts ?? collect())->filter(fn ($acc) => strtolower((string) ($acc->type ?: $acc->account_type)) === 'expense') as $acc)<option value="{{ $acc->id }}">{{ $acc->code }} - {{ $acc->name }}</option>@endforeach</select>
                    </label>
                    <label class="text-xs font-medium text-slate-600">Total expense (KES)
                        <input id="shared-split-total" type="number" min="0.01" step="0.01" class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm" placeholder="0.00" />
                    </label>
                    <label class="text-xs font-medium text-slate-600">Allocation basis
                        <select id="shared-split-basis" class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm"><option value="equal">Equal shares</option><option value="units">Unit count</option><option value="area">Floor area</option></select>
                    </label>
                    <label class="text-xs font-medium text-slate-600">Line description
                        <input id="shared-split-description" type="text" maxlength="500" class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm" placeholder="Shared expense" />
                    </label>
                    <label class="text-xs font-medium text-slate-600">Offset / payment account (optional)
                        <select id="shared-split-offset" class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm"><option value="">Add credit manually</option>@foreach(($accounts ?? collect())->filter(fn ($acc) => in_array(strtolower((string) ($acc->type ?: $acc->account_type)), ['asset', 'liability'], true)) as $acc)<option value="{{ $acc->id }}">{{ $acc->code }} - {{ $acc->name }}</option>@endforeach</select>
                    </label>
                </div>
                <div class="grid max-h-36 gap-2 overflow-auto sm:grid-cols-2 lg:grid-cols-3">
                    @foreach(($properties ?? collect()) as $property)
                        <label class="flex items-center gap-2 rounded-lg border border-emerald-100 bg-white px-3 py-2 text-xs text-slate-700">
                            <input type="checkbox" class="shared-split-property h-4 w-4 accent-emerald-700" value="{{ $property->id }}" />
                            <span>{{ $property->name }}</span>
                            <span class="ml-auto text-slate-400">{{ (int) ($property->units_count ?? 0) }} units</span>
                        </label>
                    @endforeach
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <button type="button" id="generate-shared-split" class="rounded-lg bg-emerald-700 px-3 py-2 text-xs font-semibold text-white hover:bg-emerald-800">Generate debit lines</button>
                    <p id="shared-split-message" class="text-xs text-slate-600" role="status" aria-live="polite"></p>
                </div>
            </section>
            <div class="overflow-auto rounded-xl border border-slate-200">
                <table class="min-w-full text-sm" id="journal-lines-table">
                    <thead class="bg-slate-50">
                        <tr class="text-left text-slate-600">
                            <th class="px-3 py-2">Account</th>
                            <th class="px-3 py-2">Property</th>
                            <th class="px-3 py-2">Description</th>
                            <th class="px-3 py-2">Debit</th>
                            <th class="px-3 py-2">Credit</th>
                            <th class="px-3 py-2">Action</th>
                        </tr>
                    </thead>
                    <tbody id="journal-lines-body">
                        @foreach($oldLines as $i => $line)
                            <tr class="border-t border-slate-100">
                                <td class="px-3 py-2">
                                    <select name="lines[{{ $i }}][account_id]" required class="w-full rounded-lg border border-slate-200 px-2 py-1.5 text-sm">
                                        <option value="">Select account</option>
                                        @foreach(($accounts ?? collect()) as $acc)
                                            <option value="{{ $acc->id }}" data-account-name="{{ $acc->name }}" data-account-type="{{ $acc->type ?: $acc->account_type }}" @selected((string)($line['account_id'] ?? '') === (string)$acc->id)>{{ $acc->code }} - {{ $acc->name }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td class="px-3 py-2">
                                    <select name="lines[{{ $i }}][property_id]" class="w-full rounded-lg border border-slate-200 px-2 py-1.5 text-sm">
                                        <option value="">Use default</option>
                                        @foreach(($properties ?? collect()) as $property)
                                            <option value="{{ $property->id }}" @selected((string)($line['property_id'] ?? '') === (string)$property->id)>{{ $property->name }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td class="px-3 py-2">
                                    <input type="text" name="lines[{{ $i }}][description]" value="{{ $line['description'] ?? '' }}" class="w-full rounded-lg border border-slate-200 px-2 py-1.5 text-sm" />
                                </td>
                                <td class="px-3 py-2">
                                    <input type="number" step="0.01" min="0" name="lines[{{ $i }}][debit]" value="{{ $line['debit'] ?? '' }}" class="line-debit w-full rounded-lg border border-slate-200 px-2 py-1.5 text-sm text-right" />
                                </td>
                                <td class="px-3 py-2">
                                    <input type="number" step="0.01" min="0" name="lines[{{ $i }}][credit]" value="{{ $line['credit'] ?? '' }}" class="line-credit w-full rounded-lg border border-slate-200 px-2 py-1.5 text-sm text-right" />
                                </td>
                                <td class="px-3 py-2">
                                    <button type="button" class="remove-line rounded-lg border border-rose-200 px-2 py-1 text-xs font-medium text-rose-700 hover:bg-rose-50">Remove</button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" id="add-line" class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50">Add line</button>
                <p class="text-xs text-slate-500">At least two lines required. Debit and credit must balance.</p>
            </div>

            <div id="journal-totals" class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                <div class="grid gap-2 sm:grid-cols-3 text-sm">
                    <p><span class="font-semibold">Total Debit:</span> <span id="total-debit">KES 0.00</span></p>
                    <p><span class="font-semibold">Total Credit:</span> <span id="total-credit">KES 0.00</span></p>
                    <p><span class="font-semibold">Difference:</span> <span id="total-diff">KES 0.00</span></p>
                </div>
                <p id="balance-hint" class="mt-2 text-xs font-semibold text-slate-600">Enter amounts to balance</p>
                <p id="fund-mix-warning" class="mt-2 hidden rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-xs font-medium text-amber-900" role="status">Warning: Mixing Trust and Agency accounts in a single journal entry may distort landlord trust balances.</p>
            </div>

            <button type="submit" id="submit-journal" class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:bg-slate-400">Post journal</button>
        </form>
        </x-property.modal>
    </x-slot>

    <x-slot name="toolbar">
        <form method="get" action="{{ route('property.accounting.entries') }}" class="w-full rounded-2xl border border-slate-200 bg-white p-4 shadow-sm space-y-3">
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
                <div>
                    <label class="block text-xs font-medium text-slate-600">From</label>
                    <input type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm" />
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600">To</label>
                    <input type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm" />
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600">Source</label>
                    <select name="source" class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm">
                        <option value="">All</option>
                        <option value="manual" @selected(($filters['source'] ?? '') === 'manual')>Manual</option>
                        <option value="system" @selected(($filters['source'] ?? '') === 'system')>System</option>
                        @foreach(($sourceOptions ?? []) as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['source'] ?? '') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600">Status</label>
                    <select name="status" class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm">
                        <option value="">All</option>
                        @foreach(($statusOptions ?? []) as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600">Account</label>
                    <select name="account_id" class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm">
                        <option value="">All</option>
                        @foreach(($accounts ?? collect()) as $acc)
                            <option value="{{ $acc->id }}" @selected((int)($filters['account_id'] ?? 0) === (int)$acc->id)>{{ $acc->code }} - {{ $acc->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600">Property</label>
                    <select name="property_id" class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm">
                        <option value="">All</option>
                        @foreach(($properties ?? collect()) as $property)
                            <option value="{{ $property->id }}" @selected((int)($filters['property_id'] ?? 0) === (int)$property->id)>{{ $property->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="sm:col-span-2 lg:col-span-6">
                    <label class="block text-xs font-medium text-slate-600">Search</label>
                    <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Reference, description, source..." class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm" />
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700">Apply filters</button>
                <a href="{{ route('property.accounting.entries') }}" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Reset</a>
            </div>
        </form>
    </x-slot>

    <x-slot name="secondary">
        <form method="post" action="{{ route('property.accounting.settings.account_map.save') }}" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm space-y-3 max-w-5xl">
            @csrf
            <div class="flex items-center justify-between gap-2">
                <h3 class="text-sm font-semibold text-slate-900">Auto-posting account mapping</h3>
                <button type="button" id="mapping-reset-defaults" class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50">Reset to default</button>
            </div>
            <p class="text-xs text-slate-500">Only active chart accounts can be mapped.</p>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach($defaultMap as $mapKey => $defaultLabel)
                    <div>
                        <label class="block text-xs font-medium text-slate-600">{{ ucwords(str_replace('_', ' ', $mapKey)) }}</label>
                        <select
                            name="{{ $mapKey }}"
                            required
                            data-default-label="{{ $defaultLabel }}"
                            class="mapping-select mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm"
                        >
                            <option value="">Select account</option>
                            @foreach(($accounts ?? collect()) as $acc)
                                <option
                                    value="{{ $acc->id }}"
                                    data-label="{{ $acc->name }}"
                                    @selected((old($mapKey) && (int) old($mapKey) === (int) $acc->id) || (!old($mapKey) && (($accountMap[$mapKey] ?? '') === $acc->name)))
                                >
                                    {{ $acc->code }} - {{ $acc->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
            </div>
            <button type="submit" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Save mapping</button>
        </form>
        <section class="mt-5 max-w-5xl rounded-2xl border border-emerald-200 bg-white p-5 shadow-sm space-y-4">
            <div>
                <h3 class="text-sm font-semibold text-slate-900">Recurring shared expense allocations</h3>
                <p class="mt-1 text-xs text-slate-500">Save a monthly rule. On its due date, the system posts a balanced journal with the expense split across properties and a general offset credit. Area splits require matching configured units.</p>
            </div>
            <form method="post" action="{{ route('property.accounting.expense_allocation_rules.store') }}" class="space-y-3 rounded-xl bg-slate-50 p-3">
                @csrf
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <label class="text-xs font-medium text-slate-600">Rule name
                        <input name="name" required maxlength="120" value="{{ old('name') }}" class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm" placeholder="Shared security contract" />
                    </label>
                    <label class="text-xs font-medium text-slate-600">Expense account
                        <select name="expense_account_id" required class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm"><option value="">Select expense</option>@foreach(($accounts ?? collect())->filter(fn ($acc) => strtolower((string) ($acc->type ?: $acc->account_type)) === 'expense') as $acc)<option value="{{ $acc->id }}" @selected((string) old('expense_account_id') === (string) $acc->id)>{{ $acc->code }} - {{ $acc->name }}</option>@endforeach</select>
                    </label>
                    <label class="text-xs font-medium text-slate-600">Offset account
                        <select name="offset_account_id" required class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm"><option value="">Select cash/payable</option>@foreach(($accounts ?? collect()) as $acc)<option value="{{ $acc->id }}" @selected((string) old('offset_account_id') === (string) $acc->id)>{{ $acc->code }} - {{ $acc->name }}</option>@endforeach</select>
                    </label>
                    <label class="text-xs font-medium text-slate-600">Total per month ({{ $workspaceCurrency }})
                        <input name="amount" type="number" min="0.01" step="0.01" required value="{{ old('amount') }}" class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm" />
                    </label>
                    <label class="text-xs font-medium text-slate-600">Split basis
                        <select name="basis" required class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm"><option value="equal">Equal shares</option><option value="units">Occupied unit count</option><option value="area">Net/gross lettable area</option></select>
                    </label>
                    <label class="text-xs font-medium text-slate-600">First posting date
                        <input name="start_on" type="date" required value="{{ old('start_on', now()->addMonth()->startOfMonth()->format('Y-m-d')) }}" class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm" />
                    </label>
                </div>
                <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach(($properties ?? collect()) as $property)
                        <label class="flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs">
                            <input type="checkbox" name="property_ids[]" value="{{ $property->id }}" @checked(collect(old('property_ids', []))->contains((string) $property->id)) />
                            <span>{{ $property->name }}</span>
                        </label>
                    @endforeach
                </div>
                @foreach(['name', 'expense_account_id', 'offset_account_id', 'amount', 'basis', 'start_on', 'property_ids'] as $field)
                    @error($field)<p class="text-xs text-rose-700">{{ $message }}</p>@enderror
                @endforeach
                <button type="submit" class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800">Save monthly rule</button>
            </form>
            <div class="space-y-2">
                @forelse(($recurringExpenseRules ?? collect()) as $rule)
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-slate-200 px-3 py-2 text-xs">
                        <span><strong>{{ $rule->name }}</strong> · {{ AppServicesPropertyPropertyMoney::kes((float) $rule->amount) }} / month · {{ ucfirst($rule->basis) }} · next {{ $rule->next_run_on?->format('d M Y') }} · {{ $rule->is_active ? 'Active' : 'Paused' }}</span>
                        @if($rule->is_active)
                            <form method="post" action="{{ route('property.accounting.expense_allocation_rules.pause', $rule) }}">@csrf<button type="submit" class="font-semibold text-rose-700">Pause</button></form>
                        @endif
                    </div>
                @empty
                    <p class="text-xs text-slate-500">No recurring shared expense rules yet.</p>
                @endforelse
            </div>
        </section>
    </x-slot>

    @isset($paginator)
        <x-slot name="footer">
            @include('property.agent.partials.pagination_controls', ['paginator' => $paginator])
        </x-slot>
    @endisset

    <script>
        (function () {
            const currency = new Intl.NumberFormat(@js($operatingRegion['locale']), { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            const body = document.getElementById('journal-lines-body');
            const addBtn = document.getElementById('add-line');
            const submitBtn = document.getElementById('submit-journal');
            const totalDebitEl = document.getElementById('total-debit');
            const totalCreditEl = document.getElementById('total-credit');
            const totalDiffEl = document.getElementById('total-diff');
            const balanceHint = document.getElementById('balance-hint');
            const fundMixWarning = document.getElementById('fund-mix-warning');
            const mappingResetBtn = document.getElementById('mapping-reset-defaults');
            const mappingSelects = document.querySelectorAll('.mapping-select');
            const accountOptionsHtml = @json(($accounts ?? collect())->map(fn ($acc) => '<option value="'.$acc->id.'" data-account-name="'.e($acc->name).'" data-account-type="'.e($acc->type ?: $acc->account_type).'">'.$acc->code.' - '.e($acc->name).'</option>')->implode(''));
            const propertyOptionsHtml = @json(($properties ?? collect())->map(fn ($property) => '<option value="'.$property->id.'">'.e($property->name).'</option>')->implode(''));
@php
    $allocationPropertiesForJs = ($properties ?? collect())->map(static function ($property) {
        return [
            'id' => (int) $property->id,
            'name' => (string) $property->name,
            'units' => (int) ($property->units_count ?? 0),
            'area' => (float) ($property->net_lettable_area ?: $property->gross_lettable_area ?: 0),
            'areaUnit' => (string) ($property->area_unit ?? ''),
        ];
    })->values()->all();
@endphp

            const allocationProperties = @json($allocationPropertiesForJs);

            const ensureRowHint = (row) => {
                let hint = row.querySelector('.line-hint');
                if (!hint) {
                    hint = document.createElement('p');
                    hint.className = 'line-hint mt-1 text-[11px] font-medium';
                    row.querySelector('td:last-child')?.appendChild(hint);
                }
                return hint;
            };

            const validateRows = () => {
                const rows = Array.from(body.querySelectorAll('tr'));
                let nonEmptyRows = 0;
                let hasInvalid = false;

                rows.forEach((row) => {
                    const account = row.querySelector('select')?.value || '';
                    const debit = parseFloat(row.querySelector('.line-debit')?.value || '0');
                    const credit = parseFloat(row.querySelector('.line-credit')?.value || '0');
                    const hasDebit = Number.isFinite(debit) && debit > 0;
                    const hasCredit = Number.isFinite(credit) && credit > 0;
                    const hasAmount = hasDebit || hasCredit;
                    const isBlank = !account && !hasAmount;
                    const hint = ensureRowHint(row);

                    hint.textContent = '';
                    hint.classList.remove('text-rose-700', 'text-emerald-700');

                    if (isBlank) {
                        return;
                    }

                    nonEmptyRows += 1;
                    if (!account) {
                        hasInvalid = true;
                        hint.textContent = 'Select an account.';
                        hint.classList.add('text-rose-700');
                        return;
                    }
                    if (hasDebit && hasCredit) {
                        hasInvalid = true;
                        hint.textContent = 'Use only one side: debit OR credit.';
                        hint.classList.add('text-rose-700');
                        return;
                    }
                    if (!hasAmount) {
                        hasInvalid = true;
                        hint.textContent = 'Enter a positive debit or credit amount.';
                        hint.classList.add('text-rose-700');
                        return;
                    }

                    hint.textContent = 'Line valid.';
                    hint.classList.add('text-emerald-700');
                });

                return { hasInvalid, nonEmptyRows };
            };

            const removeBlankRows = () => {
                const rows = Array.from(body.querySelectorAll('tr'));
                rows.forEach((row) => {
                    const account = row.querySelector('select')?.value || '';
                    const debit = parseFloat(row.querySelector('.line-debit')?.value || '0');
                    const credit = parseFloat(row.querySelector('.line-credit')?.value || '0');
                    const hasAmount = (Number.isFinite(debit) && debit > 0) || (Number.isFinite(credit) && credit > 0);
                    if (!account && !hasAmount && body.querySelectorAll('tr').length > 2) {
                        row.remove();
                    }
                });
                reindexRows();
            };

            const computeTotals = () => {
                let debit = 0;
                let credit = 0;
                body.querySelectorAll('tr').forEach((row) => {
                    const d = parseFloat(row.querySelector('.line-debit')?.value || '0');
                    const c = parseFloat(row.querySelector('.line-credit')?.value || '0');
                    debit += Number.isFinite(d) ? d : 0;
                    credit += Number.isFinite(c) ? c : 0;
                });
                const diff = debit - credit;
                const rowState = validateRows();
                totalDebitEl.textContent = `KES ${currency.format(debit)}`;
                totalCreditEl.textContent = `KES ${currency.format(credit)}`;
                totalDiffEl.textContent = `KES ${currency.format(diff)}`;

                const isBalanced = Math.abs(diff) < 0.0001 && (rowState?.nonEmptyRows || 0) >= 2 && !rowState?.hasInvalid;
                submitBtn.disabled = !isBalanced;
                const hasAmounts = debit > 0 || credit > 0;
                if (isBalanced) {
                    balanceHint.textContent = 'Balanced';
                    balanceHint.className = 'mt-2 inline-flex rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-semibold text-emerald-800';
                } else if (!hasAmounts) {
                    balanceHint.textContent = 'Enter amounts to balance';
                    balanceHint.className = 'mt-2 text-xs font-semibold text-slate-600';
                } else {
                    balanceHint.textContent = `Unbalanced entry (Difference: KES ${currency.format(Math.abs(diff))})`;
                    balanceHint.className = 'mt-2 text-xs font-semibold text-rose-700';
                }
                updateFundMixWarning();
            };

            const updateFundMixWarning = () => {
                const selected = Array.from(body.querySelectorAll('select[name$="[account_id]"] option:checked'))
                    .filter((option) => option.value)
                    .map((option) => `${option.dataset.accountName || ''} ${option.dataset.accountType || ''}`.toLowerCase());
                const isTrust = (value) => /trust|landlord payable|tenant deposit|client money/.test(value);
                const hasTrust = selected.some(isTrust);
                const hasAgency = selected.some((value) => !isTrust(value));
                fundMixWarning?.classList.toggle('hidden', !(hasTrust && hasAgency));
            };

            const reindexRows = () => {
                body.querySelectorAll('tr').forEach((row, idx) => {
                    row.querySelectorAll('select,input').forEach((input) => {
                        const name = input.getAttribute('name') || '';
                        const next = name.replace(/lines\[\d+\]/, `lines[${idx}]`);
                        input.setAttribute('name', next);
                    });
                });
            };

            const addLine = () => {
                const idx = body.querySelectorAll('tr').length;
                const tr = document.createElement('tr');
                tr.className = 'border-t border-slate-100';
                tr.innerHTML = `
                    <td class="px-3 py-2"><select name="lines[${idx}][account_id]" required class="w-full rounded-lg border border-slate-200 px-2 py-1.5 text-sm"><option value="">Select account</option>${accountOptionsHtml}</select></td>
                    <td class="px-3 py-2"><select name="lines[${idx}][property_id]" class="w-full rounded-lg border border-slate-200 px-2 py-1.5 text-sm"><option value="">Use default</option>${propertyOptionsHtml}</select></td>
                    <td class="px-3 py-2"><input type="text" name="lines[${idx}][description]" class="w-full rounded-lg border border-slate-200 px-2 py-1.5 text-sm" /></td>
                    <td class="px-3 py-2"><input type="number" step="0.01" min="0" name="lines[${idx}][debit]" class="line-debit w-full rounded-lg border border-slate-200 px-2 py-1.5 text-sm text-right" /></td>
                    <td class="px-3 py-2"><input type="number" step="0.01" min="0" name="lines[${idx}][credit]" class="line-credit w-full rounded-lg border border-slate-200 px-2 py-1.5 text-sm text-right" /></td>
                    <td class="px-3 py-2"><button type="button" class="remove-line rounded-lg border border-rose-200 px-2 py-1 text-xs font-medium text-rose-700 hover:bg-rose-50">Remove</button></td>
                `;
                body.appendChild(tr);
                computeTotals();
                return tr;
            };

            if (addBtn) {
                addBtn.addEventListener('click', addLine);
            }
            document.getElementById('generate-shared-split')?.addEventListener('click', () => {
                const message = document.getElementById('shared-split-message');
                const accountId = document.getElementById('shared-split-account')?.value || '';
                const total = Number(document.getElementById('shared-split-total')?.value || 0);
                const basis = document.getElementById('shared-split-basis')?.value || 'equal';
                const description = document.getElementById('shared-split-description')?.value.trim() || 'Shared expense';
                const selectedIds = Array.from(document.querySelectorAll('.shared-split-property:checked')).map((input) => Number(input.value));
                const selected = allocationProperties.filter((property) => selectedIds.includes(property.id));

                if (!accountId || !Number.isFinite(total) || total <= 0 || selected.length < 2) {
                    message.textContent = 'Choose an expense account, enter a positive total, and select at least two properties.';
                    message.className = 'text-xs text-rose-700';
                    return;
                }

                const weights = selected.map((property) => basis === 'units' ? property.units : (basis === 'area' ? property.area : 1));
                if (basis === 'area' && (selected.some((property) => !property.areaUnit.trim()) || new Set(selected.map((property) => property.areaUnit.trim().toLowerCase())).size !== 1)) {
                    message.textContent = 'Area splits require every selected property to use the same configured area unit.';
                    message.className = 'text-xs text-rose-700';
                    return;
                }
                if (weights.some((weight) => !Number.isFinite(weight) || weight <= 0)) {
                    message.textContent = basis === 'units'
                        ? 'Every selected property needs at least one unit for a unit count split.'
                        : 'Every selected property needs net or gross lettable area for an area split.';
                    message.className = 'text-xs text-rose-700';
                    return;
                }

                const totalCents = Math.round(total * 100);
                const weightTotal = weights.reduce((sum, weight) => sum + weight, 0);
                const shares = weights.map((weight) => (totalCents * weight) / weightTotal);
                const cents = shares.map((share) => Math.floor(share));
                let remainder = totalCents - cents.reduce((sum, amount) => sum + amount, 0);
                shares.map((share, index) => ({ index, fraction: share - Math.floor(share) }))
                    .sort((a, b) => b.fraction - a.fraction)
                    .forEach(({ index }) => { if (remainder > 0) { cents[index] += 1; remainder -= 1; } });

                body.querySelectorAll('tr[data-shared-split="true"]').forEach((row) => row.remove());
                reindexRows();
                selected.forEach((property, index) => {
                    const row = addLine();
                    row.dataset.sharedSplit = 'true';
                    row.querySelector('select[name$="[account_id]"]').value = accountId;
                    row.querySelector('select[name$="[property_id]"]').value = String(property.id);
                    row.querySelector('input[name$="[description]"]').value = `${description} — ${property.name}`;
                    row.querySelector('.line-debit').value = (cents[index] / 100).toFixed(2);
                });
                const offsetId = document.getElementById('shared-split-offset')?.value || '';
                if (offsetId) {
                    const creditRow = addLine();
                    creditRow.dataset.sharedSplit = 'true';
                    creditRow.querySelector('select[name$="[account_id]"]').value = offsetId;
                    creditRow.querySelector('input[name$="[description]"]').value = description;
                    creditRow.querySelector('.line-credit').value = (totalCents / 100).toFixed(2);
                }
                message.textContent = `${selected.length} debit lines generated. They total KES ${(totalCents / 100).toFixed(2)}${offsetId ? ' and the offset credit line was added.' : '; add the matching credit line.'}`;
                message.className = 'text-xs text-emerald-800';
                computeTotals();
            });
            body.addEventListener('input', computeTotals);
            body.addEventListener('change', computeTotals);
            body.addEventListener('click', (event) => {
                const target = event.target;
                if (!(target instanceof HTMLElement)) return;
                if (!target.classList.contains('remove-line')) return;
                if (body.querySelectorAll('tr').length <= 2) return;
                target.closest('tr')?.remove();
                reindexRows();
                computeTotals();
            });

            document.getElementById('journal-builder-form')?.addEventListener('submit', (event) => {
                removeBlankRows();
                computeTotals();
                if (submitBtn.disabled) {
                    event.preventDefault();
                    balanceHint.textContent = 'Fix validation errors and ensure totals balance before posting.';
                    balanceHint.className = 'mt-2 text-xs font-semibold text-rose-700';
                }
            });

            if (mappingResetBtn) {
                mappingResetBtn.addEventListener('click', () => {
                    mappingSelects.forEach((select) => {
                        const def = select.getAttribute('data-default-label');
                        const option = Array.from(select.options).find((opt) => opt.getAttribute('data-label') === def);
                        select.value = option ? option.value : '';
                    });
                });
            }

            computeTotals();
        })();
    </script>
</x-property.workspace>
