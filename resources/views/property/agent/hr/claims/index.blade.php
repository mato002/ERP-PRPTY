@php
    $formContext = (string) old('form_context', '');
    $initialClaimAction = '';
    $initialClaimId = null;
    if ($formContext === 'expense_claim' || $errors->hasAny(['employee_id', 'category', 'title', 'expense_date', 'amount', 'property_id', 'description', 'receipt'])) {
        $initialClaimAction = 'new';
    } elseif (preg_match('/^claim_(approve|reject|pay)_(\d+)$/', $formContext, $matches)) {
        $initialClaimAction = $matches[1];
        $initialClaimId = (int) $matches[2];
    }
@endphp

<x-property.workspace title="Staff expense claims" subtitle="Submit and review reimbursable work expenses, with receipts and payment tracking." back-route="property.hr.employees.index" :stats="[]" :columns="[]">
    <x-slot name="pageModalsAttributes" x-data="{!! \Illuminate\Support\Js::from([
        'activeClaimAction' => $initialClaimAction,
        'activeClaimId' => $initialClaimId,
    ]) !!}"></x-slot>

    <x-slot name="actions">
        <button type="button" @click="activeClaimAction = 'new'; activeClaimId = null" class="rounded-lg bg-emerald-700 px-3 py-2 text-sm font-semibold text-white hover:bg-emerald-800">Submit expense claim</button>
    </x-slot>

    <x-slot name="modals">
        <x-property.modal show="activeClaimAction === 'new'" close="activeClaimAction = ''; activeClaimId = null" name="expense-claim-create" title="Submit an expense claim" max-width="3xl" :close-on-escape="true">
            <p class="mb-4 text-sm text-slate-500">Add the expense date, amount, and receipt. Approved claims are marked reimbursed here after payment.</p>
            <form method="post" enctype="multipart/form-data" action="{{ route('property.hr.claims.store', absolute: false) }}" class="grid gap-3 md:grid-cols-2">
                @csrf
                <input type="hidden" name="form_context" value="expense_claim">
                @if ($manage)
                    <label class="text-sm font-medium">Employee <span class="text-rose-600">*</span>
                        <select required name="employee_id" class="mt-1 block min-h-11 w-full rounded-lg border-slate-300 dark:border-slate-600 dark:bg-gray-900">
                            <option value="">Select employee</option>
                            @foreach ($employees as $person)
                                <option value="{{ $person->id }}" @selected((string) old('employee_id') === (string) $person->id)>{{ $person->full_name }} · {{ $person->employee_number }}</option>
                            @endforeach
                        </select>
                        @error('employee_id')<span class="mt-1 block text-xs text-rose-700">{{ $message }}</span>@enderror
                    </label>
                @endif
                <label class="text-sm font-medium">Category <span class="text-rose-600">*</span>
                    <select required name="category" class="mt-1 block min-h-11 w-full rounded-lg border-slate-300 dark:border-slate-600 dark:bg-gray-900">
                        @foreach (['transport' => 'Transport', 'supplies' => 'Supplies', 'phone_data' => 'Phone / data', 'meals' => 'Meals', 'accommodation' => 'Accommodation', 'training' => 'Training', 'other' => 'Other'] as $key => $label)
                            <option value="{{ $key }}" @selected(old('category', 'transport') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('category')<span class="mt-1 block text-xs text-rose-700">{{ $message }}</span>@enderror
                </label>
                <label class="text-sm font-medium">Title <span class="text-rose-600">*</span>
                    <input required name="title" maxlength="191" value="{{ old('title') }}" class="mt-1 block min-h-11 w-full rounded-lg border-slate-300 dark:border-slate-600 dark:bg-gray-900">
                    @error('title')<span class="mt-1 block text-xs text-rose-700">{{ $message }}</span>@enderror
                </label>
                <label class="text-sm font-medium">Expense date <span class="text-rose-600">*</span>
                    <input required type="date" name="expense_date" max="{{ today()->toDateString() }}" value="{{ old('expense_date', today()->toDateString()) }}" class="mt-1 block min-h-11 w-full rounded-lg border-slate-300 dark:border-slate-600 dark:bg-gray-900">
                    @error('expense_date')<span class="mt-1 block text-xs text-rose-700">{{ $message }}</span>@enderror
                </label>
                <label class="text-sm font-medium">Amount (KES) <span class="text-rose-600">*</span>
                    <input required type="number" min="0.01" step="0.01" name="amount" value="{{ old('amount') }}" class="mt-1 block min-h-11 w-full rounded-lg border-slate-300 dark:border-slate-600 dark:bg-gray-900">
                    @error('amount')<span class="mt-1 block text-xs text-rose-700">{{ $message }}</span>@enderror
                </label>
                @if ($properties->isNotEmpty())
                    <label class="text-sm font-medium">Property (optional)
                        <select name="property_id" class="mt-1 block min-h-11 w-full rounded-lg border-slate-300 dark:border-slate-600 dark:bg-gray-900">
                            <option value="">Company-wide</option>
                            @foreach ($properties as $property)
                                <option value="{{ $property->id }}" @selected((string) old('property_id') === (string) $property->id)>{{ $property->name }}</option>
                            @endforeach
                        </select>
                        @error('property_id')<span class="mt-1 block text-xs text-rose-700">{{ $message }}</span>@enderror
                    </label>
                @endif
                <label class="text-sm font-medium md:col-span-2">Description (optional)
                    <textarea name="description" rows="3" class="mt-1 block w-full rounded-lg border-slate-300 dark:border-slate-600 dark:bg-gray-900">{{ old('description') }}</textarea>
                    @error('description')<span class="mt-1 block text-xs text-rose-700">{{ $message }}</span>@enderror
                </label>
                <label class="text-sm font-medium">Receipt (PDF/JPG/PNG, max 10 MB)
                    <input type="file" name="receipt" accept=".pdf,.jpg,.jpeg,.png" class="mt-1 block w-full text-sm">
                    @error('receipt')<span class="mt-1 block text-xs text-rose-700">{{ $message }}</span>@enderror
                </label>
                <div class="flex items-end justify-end gap-2 md:col-span-2">
                    <button type="button" @click="activeClaimAction = ''; activeClaimId = null" class="min-h-11 rounded-lg border border-slate-300 px-4 font-semibold text-slate-700">Cancel</button>
                    <button class="min-h-11 rounded-lg bg-emerald-700 px-5 font-semibold text-white hover:bg-emerald-800">Submit claim</button>
                </div>
            </form>
        </x-property.modal>

        @if ($manage)
            @foreach ($claims as $claim)
                @if ($claim->status === 'submitted')
                    <x-property.modal show="activeClaimAction === 'approve' && activeClaimId === {{ (int) $claim->id }}" close="activeClaimAction = ''; activeClaimId = null" name="expense-claim-approve-{{ $claim->id }}" title="Approve expense claim" max-width="md" :close-on-escape="true">
                        <p class="mb-4 text-sm text-slate-600">Approve <strong>{{ $claim->claim_number }}</strong> for KES {{ number_format((float) $claim->amount, 2) }}?</p>
                        <form method="post" action="{{ route('property.hr.claims.review', $claim, false) }}" class="space-y-4">
                            @csrf
                            <input type="hidden" name="form_context" value="claim_approve_{{ $claim->id }}">
                            <input type="hidden" name="status" value="approved">
                            <label class="block text-sm font-medium">Review note (optional)
                                <input name="review_note" value="{{ old('review_note') }}" class="mt-1 block min-h-11 w-full rounded-lg border-slate-300 dark:border-slate-600 dark:bg-gray-900">
                                @if ($formContext === 'claim_approve_'.$claim->id) @error('review_note')<span class="mt-1 block text-xs text-rose-700">{{ $message }}</span>@enderror @endif
                            </label>
                            <div class="flex justify-end gap-2">
                                <button type="button" @click="activeClaimAction = ''; activeClaimId = null" class="min-h-11 rounded-lg border border-slate-300 px-4 font-semibold text-slate-700">Cancel</button>
                                <button class="min-h-11 rounded-lg bg-emerald-700 px-4 font-semibold text-white">Approve claim</button>
                            </div>
                        </form>
                    </x-property.modal>
                    <x-property.modal show="activeClaimAction === 'reject' && activeClaimId === {{ (int) $claim->id }}" close="activeClaimAction = ''; activeClaimId = null" name="expense-claim-reject-{{ $claim->id }}" title="Reject expense claim" max-width="md" :close-on-escape="true">
                        <p class="mb-4 text-sm text-slate-600">Reject <strong>{{ $claim->claim_number }}</strong> for KES {{ number_format((float) $claim->amount, 2) }}?</p>
                        <form method="post" action="{{ route('property.hr.claims.review', $claim, false) }}" class="space-y-4">
                            @csrf
                            <input type="hidden" name="form_context" value="claim_reject_{{ $claim->id }}">
                            <input type="hidden" name="status" value="rejected">
                            <label class="block text-sm font-medium">Reason (optional)
                                <input name="review_note" value="{{ old('review_note') }}" class="mt-1 block min-h-11 w-full rounded-lg border-slate-300 dark:border-slate-600 dark:bg-gray-900">
                                @if ($formContext === 'claim_reject_'.$claim->id) @error('review_note')<span class="mt-1 block text-xs text-rose-700">{{ $message }}</span>@enderror @endif
                            </label>
                            <div class="flex justify-end gap-2">
                                <button type="button" @click="activeClaimAction = ''; activeClaimId = null" class="min-h-11 rounded-lg border border-slate-300 px-4 font-semibold text-slate-700">Cancel</button>
                                <button class="min-h-11 rounded-lg bg-rose-700 px-4 font-semibold text-white">Reject claim</button>
                            </div>
                        </form>
                    </x-property.modal>
                @elseif ($claim->status === 'approved')
                    <x-property.modal show="activeClaimAction === 'pay' && activeClaimId === {{ (int) $claim->id }}" close="activeClaimAction = ''; activeClaimId = null" name="expense-claim-pay-{{ $claim->id }}" title="Mark claim reimbursed" max-width="md" :close-on-escape="true">
                        <p class="mb-4 text-sm text-slate-600">Record reimbursement of <strong>{{ $claim->claim_number }}</strong> for KES {{ number_format((float) $claim->amount, 2) }}.</p>
                        <form method="post" action="{{ route('property.hr.claims.pay', $claim, false) }}" class="space-y-4">
                            @csrf
                            <input type="hidden" name="form_context" value="claim_pay_{{ $claim->id }}">
                            <label class="block text-sm font-medium">Payment date
                                <input type="date" name="paid_at" value="{{ old('paid_at', today()->toDateString()) }}" class="mt-1 block min-h-11 w-full rounded-lg border-slate-300 dark:border-slate-600 dark:bg-gray-900">
                                @if ($formContext === 'claim_pay_'.$claim->id) @error('paid_at')<span class="mt-1 block text-xs text-rose-700">{{ $message }}</span>@enderror @endif
                            </label>
                            <label class="block text-sm font-medium">Payment reference (optional)
                                <input name="payment_reference" value="{{ old('payment_reference') }}" class="mt-1 block min-h-11 w-full rounded-lg border-slate-300 dark:border-slate-600 dark:bg-gray-900">
                                @if ($formContext === 'claim_pay_'.$claim->id) @error('payment_reference')<span class="mt-1 block text-xs text-rose-700">{{ $message }}</span>@enderror @endif
                            </label>
                            <div class="flex justify-end gap-2">
                                <button type="button" @click="activeClaimAction = ''; activeClaimId = null" class="min-h-11 rounded-lg border border-slate-300 px-4 font-semibold text-slate-700">Cancel</button>
                                <button class="min-h-11 rounded-lg bg-blue-700 px-4 font-semibold text-white">Mark reimbursed</button>
                            </div>
                        </form>
                    </x-property.modal>
                @endif
            @endforeach
        @endif
    </x-slot>

    <x-slot name="above">
        @if (session('status'))<div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-900">{{ session('status') }}</div>@endif
        @if ($errors->any())<div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-900">{{ $errors->first() }}</div>@endif
    </x-slot>

    <section class="overflow-hidden rounded-xl border bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900">
        <div class="border-b p-4"><h2 class="font-semibold">Claims</h2></div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500 dark:bg-slate-800"><tr><th class="p-3">Claim</th><th class="p-3">Employee</th><th class="p-3">Property</th><th class="p-3">Date</th><th class="p-3">Amount</th><th class="p-3">Status</th><th class="p-3">Receipt / action</th></tr></thead>
                <tbody>
                    @forelse ($claims as $claim)
                        <tr class="border-t dark:border-slate-700">
                            <td class="p-3"><b>{{ $claim->claim_number }}</b><div>{{ $claim->title }}</div><small class="text-slate-500">{{ ucfirst(str_replace('_', ' ', $claim->category)) }}</small></td>
                            <td class="p-3">{{ $claim->employee?->full_name }}</td>
                            <td class="p-3">{{ $claim->property?->name ?? 'Company-wide' }}</td>
                            <td class="p-3">{{ $claim->expense_date?->format('d M Y') }}</td>
                            <td class="p-3 font-semibold">KES {{ number_format((float) $claim->amount, 2) }}</td>
                            <td class="p-3"><span class="rounded-full bg-slate-100 px-2 py-1 text-xs font-semibold">{{ ucfirst($claim->status) }}</span>@if ($claim->review_note)<p class="mt-1 text-xs text-slate-500">{{ $claim->review_note }}</p>@endif @if ($claim->payment_reference)<p class="text-xs text-slate-500">Ref: {{ $claim->payment_reference }}</p>@endif</td>
                            <td class="p-3">
                                <div class="flex flex-wrap gap-2">
                                    @if ($claim->receipt_path)<a class="text-blue-700 underline" href="{{ route('property.hr.claims.receipt', $claim, false) }}">Receipt</a>@endif
                                    @if ($manage && $claim->status === 'submitted')
                                        <button type="button" @click="activeClaimAction = 'approve'; activeClaimId = {{ (int) $claim->id }}" class="rounded bg-emerald-700 px-2 py-1 text-xs font-semibold text-white">Approve</button>
                                        <button type="button" @click="activeClaimAction = 'reject'; activeClaimId = {{ (int) $claim->id }}" class="rounded bg-rose-700 px-2 py-1 text-xs font-semibold text-white">Reject</button>
                                    @elseif ($manage && $claim->status === 'approved')
                                        <button type="button" @click="activeClaimAction = 'pay'; activeClaimId = {{ (int) $claim->id }}" class="rounded bg-blue-700 px-2 py-1 text-xs font-semibold text-white">Mark reimbursed</button>
                                    @else
                                        <span class="text-xs text-slate-500">{{ $claim->reviewed_at?->format('d M Y') }}</span>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="p-8 text-center text-slate-500">No expense claims have been submitted.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4">{{ $claims->links() }}</div>
    </section>
</x-property.workspace>
