<x-property.workspace :compact-list="false"
    :title="$vendor->name"
    subtitle="Vendor profile, completed earnings, and allocation tracking."
    back-route="property.vendors.directory"
    :stats="$stats"
    :columns="$columns"
    :table-rows="$tableRows"
    empty-title="No jobs yet"
    empty-hint="This vendor has not been assigned maintenance work."
>
    <x-slot name="actions">
        <a href="{{ route('property.vendors.edit', $vendor, false) }}" class="inline-flex items-center rounded-xl border border-indigo-300 bg-white px-3 py-2 text-sm font-medium text-indigo-700 hover:bg-indigo-50">Edit vendor</a>
        <form method="post" action="{{ route('property.vendors.pay_outstanding', $vendor, false) }}" class="inline-flex items-center gap-1" data-swal-title="Settle all outstanding payments?" data-swal-confirm="This will mark all eligible allocated jobs for this vendor as paid." data-swal-confirm-text="Yes, settle all">
            @csrf
            <input type="date" name="paid_date" value="{{ now()->toDateString() }}" class="rounded border border-slate-300 px-2 py-1 text-xs text-slate-700" />
            <input type="text" name="payment_note" placeholder="Bulk note/ref (optional)" class="rounded border border-slate-300 px-2 py-1 text-xs text-slate-700" />
            <select name="wht_rate" class="rounded border border-slate-300 px-2 py-1 text-xs text-slate-700"><option value="0">No WHT</option><option value="3">3% contractual</option><option value="5">5% professional / management</option><option value="20">20% non-resident</option></select>
            <input type="text" name="confirm_phrase" placeholder='Type PAY' class="rounded border border-slate-300 px-2 py-1 text-xs text-slate-700" />
            <button type="submit" class="rounded-xl border border-blue-300 bg-blue-50 px-3 py-2 text-sm font-medium text-blue-700 hover:bg-blue-100">Pay outstanding</button>
        </form>
        @if ($b2cConfigured ?? false)
            <form method="post" action="{{ route('property.vendors.pay_outstanding_mpesa', $vendor, false) }}" class="inline-flex flex-wrap items-center gap-1" data-swal-title="Send vendor payout via M-Pesa?" data-swal-confirm="B2C pays the net amount after any selected withholding tax; jobs settle on Safaricom confirmation." data-swal-confirm-text="Send B2C">
                @csrf
                <input type="text" name="mpesa_phone" value="{{ old('mpesa_phone', $vendor->phone) }}" placeholder="M-Pesa phone" required class="rounded border border-slate-300 px-2 py-1 text-xs text-slate-700" />
                <input type="text" name="payment_note" placeholder="Note (optional)" class="rounded border border-slate-300 px-2 py-1 text-xs text-slate-700" />
                <select name="wht_rate" class="rounded border border-slate-300 px-2 py-1 text-xs text-slate-700"><option value="0">No WHT</option><option value="3">3% contractual</option><option value="5">5% professional / management</option><option value="20">20% non-resident</option></select>
                <input type="text" name="confirm_phrase" placeholder="Type PAY" required class="rounded border border-slate-300 px-2 py-1 text-xs text-slate-700" />
                <button type="submit" class="rounded-xl border border-teal-300 bg-teal-50 px-3 py-2 text-sm font-medium text-teal-800 hover:bg-teal-100">Pay via M-Pesa</button>
            </form>
        @endif
    </x-slot>

    <x-slot name="above">
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <p class="text-sm font-semibold text-slate-900">Vendor details</p>
            <div class="mt-2 grid gap-2 sm:grid-cols-2 text-sm text-slate-700">
                <p><span class="text-slate-500">Category:</span> {{ $vendor->category ?: '—' }}</p>
                <p><span class="text-slate-500">Status:</span> {{ ucfirst((string) $vendor->status) }}</p>
                <p><span class="text-slate-500">Phone:</span> <x-phone-link :value="$vendor->phone" /></p>
                <p><span class="text-slate-500">Email:</span> {{ $vendor->email ?: '—' }}</p>
                <p><span class="text-slate-500">ID / Reg. no.:</span> {{ $vendor->registration_no ?: '—' }}</p>
                <p><span class="text-slate-500">Tax PIN:</span> {{ $vendor->tax_pin ?: '—' }}</p>
                <p><span class="text-slate-500">Rating:</span> {{ $vendor->rating !== null ? number_format((float) $vendor->rating, 1).' / 5' : '—' }}</p>
                <p><span class="text-slate-500">Default property:</span> {{ $vendor->defaultProperty?->name ?: '—' }}</p>
                <p class="sm:col-span-2"><span class="text-slate-500">Address:</span> {{ $vendor->address ?: '—' }}</p>
                <p><span class="text-slate-500">Bank:</span> {{ $vendor->bank_name ?: '—' }}{{ $vendor->bank_branch_code ? ' · '.$vendor->bank_branch_code : '' }}</p>
                <p><span class="text-slate-500">Account:</span> {{ $vendor->bank_account_name ?: '—' }}{{ $vendor->bank_account_number ? ' · '.$vendor->bank_account_number : '' }}</p>
                <p><span class="text-slate-500">Creditor account:</span> {{ $vendor->creditor_account ?: '—' }}</p>
                <p><span class="text-slate-500">Insurance expires:</span> {{ $vendor->insurance_expires_at?->format('Y-m-d') ?? '—' }}</p>
                <p><span class="text-slate-500">Insurance certificate:</span>
                    @if ($vendor->insurance_document_path)
                        <a class="font-medium text-indigo-700 hover:underline" href="{{ route('property.vendors.insurance_document', $vendor, false) }}">View certificate</a>
                    @else
                        —
                    @endif
                </p>
            </div>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <p class="text-sm font-semibold text-slate-900">Payment history</p>
            @if (($paymentEntries ?? collect())->isEmpty())
                <p class="mt-2 text-sm text-slate-600">No vendor payments recorded yet.</p>
            @else
                <div class="mt-3 overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-3 py-2">Date</th>
                                <th class="px-3 py-2">Reference</th>
                                <th class="px-3 py-2">Amount</th>
                                <th class="px-3 py-2">Notes</th>
                                <th class="px-3 py-2">Recorded by</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($paymentEntries as $entry)
                                <tr>
                                    <td class="px-3 py-2">{{ $entry->entry_date?->format('Y-m-d') ?? '—' }}</td>
                                    <td class="px-3 py-2">{{ $entry->reference ?? '—' }}</td>
                                    <td class="px-3 py-2">{{ \App\Services\Property\PropertyMoney::kes((float) $entry->amount) }}</td>
                                    <td class="px-3 py-2">{{ $entry->description ?? '—' }}</td>
                                    <td class="px-3 py-2">{{ $recorderNames[$entry->recorded_by_user_id] ?? 'System' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </x-slot>
</x-property.workspace>

