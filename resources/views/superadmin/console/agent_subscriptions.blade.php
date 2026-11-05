@php($title = 'Agent Subscriptions — Super Admin')
@extends('layouts.superadmin', ['title' => $title])

@section('content')
    <div class="mb-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div><h1 class="text-2xl font-black tracking-tight text-slate-900">Agent Subscriptions</h1><p class="mt-1 text-sm text-slate-600">Manage agent subscriptions and payment records.</p></div>
            @if($tablesReady && $cashPaymentTablesReady)
                <div x-data="{ cashModalOpen: @js($errors->any()) }" @keydown.escape.window="cashModalOpen = false">
                    <button type="button" @click="cashModalOpen = true" class="rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white hover:bg-emerald-800">Record payment</button>
                    <div x-show="cashModalOpen" x-cloak class="fixed inset-0 z-[7100] flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="cash-payment-title">
                        <button type="button" class="absolute inset-0 bg-slate-950/60" aria-label="Close dialog" @click="cashModalOpen = false"></button>
                        <div class="relative max-h-[92vh] w-full max-w-3xl overflow-y-auto rounded-2xl bg-white p-6 shadow-2xl">
                            <div class="mb-5 flex items-start justify-between gap-4"><div><h2 id="cash-payment-title" class="text-lg font-bold text-slate-900">Record subscription payment</h2><p class="mt-1 text-sm text-slate-500">Choose a payment method; the form will show only the details needed for it.</p></div><button type="button" @click="cashModalOpen = false" class="rounded-lg px-3 py-2 text-slate-500 hover:bg-slate-100" aria-label="Close">✕</button></div>
                            @if($errors->any())<div class="mb-4 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700" role="alert">{{ $errors->first() }}</div>@endif
                            <form action="{{ route('superadmin.console.subscriptions.manual_payment.store') }}" method="POST" class="space-y-4" id="cash-subscription-form">
                                @csrf
                                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                                    <div><label class="mb-1 block text-sm font-medium text-slate-700">Agent</label><select name="user_id" id="cash-agent" required class="w-full rounded-lg border border-slate-300 px-3 py-2"><option value="">Select agent</option>@foreach($agents as $agent)<option value="{{ $agent->id }}" data-units="{{ $applicantUnitCounts[$agent->id] ?? '' }}" @selected(old('user_id') == $agent->id)>{{ $agent->name }} ({{ $agent->email }})</option>@endforeach</select><small id="cash-applicant-units" class="mt-1 block text-slate-500">Select an applicant to load their submitted managed unit count.</small></div>
                                    <div><label class="mb-1 block text-sm font-medium text-slate-700">Package</label><select name="subscription_package_id" id="cash-package" required class="w-full rounded-lg border border-slate-300 px-3 py-2"><option value="">Select package</option>@foreach($cashPackages as $cashPackage)<option value="{{ $cashPackage->id }}" data-name="{{ $cashPackage->name }}" data-included="{{ $cashPackage->included_units ?? $cashPackage->max_units ?? 1 }}" data-monthly="{{ $cashPackage->monthly_price_ksh }}" data-annual="{{ $cashPackage->annual_price_ksh ?? '' }}" data-extra="{{ $cashPackage->extra_unit_price_ksh ?? 0 }}" @selected(old('subscription_package_id') == $cashPackage->id)>{{ $cashPackage->name }} (includes {{ $cashPackage->included_units ?? $cashPackage->max_units ?? 1 }})</option>@endforeach</select></div>
                                    <div><label class="mb-1 block text-sm font-medium text-slate-700">Managed units, vacant and occupied</label><input type="number" name="units_count" id="cash-units" min="1" value="{{ old('units_count', old('user_id') ? ($applicantUnitCounts[old('user_id')] ?? 1) : 1) }}" required class="w-full rounded-lg border border-slate-300 px-3 py-2"><small class="mt-1 block text-slate-500">Prefilled from the applicant’s latest subscription request; you can adjust it if needed.</small></div>
                                    <div><label class="mb-1 block text-sm font-medium text-slate-700">Billing term</label><select name="billing_term" id="cash-term" required class="w-full rounded-lg border border-slate-300 px-3 py-2"><option value="monthly" @selected(old('billing_term') !== 'annual')>Monthly</option><option value="annual" @selected(old('billing_term') === 'annual')>Annual · two months free</option></select></div>
                                    <div><label class="mb-1 block text-sm font-medium text-slate-700">Payment method</label><select name="payment_method" id="cash-payment-method" required class="w-full rounded-lg border border-slate-300 px-3 py-2"><option value="cash" @selected(old('payment_method', 'cash') === 'cash')>Cash</option><option value="mpesa" @selected(old('payment_method') === 'mpesa')>M-Pesa</option><option value="bank_transfer" @selected(old('payment_method') === 'bank_transfer')>Bank transfer</option></select></div>
                                    <div><label class="mb-1 block text-sm font-medium text-slate-700">Amount received (KSh)</label><input type="number" name="amount_ksh" id="cash-amount" min="0.01" step="0.01" value="{{ old('amount_ksh') }}" required class="w-full rounded-lg border border-slate-300 px-3 py-2"><small id="cash-quote" class="mt-1 block text-slate-500">Select a package to calculate the expected amount.</small></div>
                                    <div><label class="mb-1 block text-sm font-medium text-slate-700">Payment date</label><input type="date" name="paid_at" value="{{ old('paid_at', now()->toDateString()) }}" required class="w-full rounded-lg border border-slate-300 px-3 py-2"></div>
                                    <div id="cash-bank-field" hidden><label class="mb-1 block text-sm font-medium text-slate-700">Bank</label><select name="bank_name" id="cash-bank-name" class="w-full rounded-lg border border-slate-300 px-3 py-2"><option value="">Select bank</option>@foreach(\App\Support\Payments\KenyanCommercialBanks::options() as $bankCode => $bankName)<option value="{{ $bankCode }}" @selected(old('bank_name') === $bankCode)>{{ $bankName }}</option>@endforeach</select></div>
                                    <div id="cash-phone-field" hidden><label class="mb-1 block text-sm font-medium text-slate-700">Payer phone (optional)</label><input type="tel" name="payment_phone" value="{{ old('payment_phone') }}" maxlength="32" placeholder="e.g. 0712 345 678" class="w-full rounded-lg border border-slate-300 px-3 py-2"></div>
                                    <div><label class="mb-1 block text-sm font-medium text-slate-700" id="cash-reference-label">Cash receipt / reference (optional)</label><input type="text" name="payment_reference" id="cash-payment-reference" value="{{ old('payment_reference') }}" maxlength="120" placeholder="Cash receipt number" class="w-full rounded-lg border border-slate-300 px-3 py-2"></div>
                                    <div class="flex items-center"><label class="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" name="onboarding" value="1" id="cash-onboarding" @checked(old('onboarding')) class="rounded border-slate-300"> Include one-time KSh 5,000 onboarding</label></div>
                                </div>
                                <div><label class="mb-1 block text-sm font-medium text-slate-700">Notes</label><textarea name="notes" rows="2" maxlength="2000" class="w-full rounded-lg border border-slate-300 px-3 py-2">{{ old('notes') }}</textarea></div>
                                <div class="flex justify-end"><button type="submit" class="rounded-xl bg-emerald-700 px-5 py-2.5 text-sm font-bold text-white hover:bg-emerald-800">Record payment and activate</button></div>
                            </form>
                        </div>
                    </div>
                </div>
            @elseif($tablesReady)
                <p class="text-sm text-amber-700">Cash recording becomes available after billing migrations are applied.</p>
            @endif
            @if($tablesReady)
                <button type="button" @click="$dispatch('open-subscription-modal')" class="rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-indigo-700">Add subscription</button>
            @endif
        </div>
    </div>

    @if (!$tablesReady)
        <div class="rounded-2xl border border-amber-200 bg-amber-50/50 p-6 shadow-sm">
            <div class="flex items-center gap-3 mb-4">
                <div class="bg-amber-100 p-2 rounded-lg">
                    <svg class="h-6 w-6 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path>
                    </svg>
                </div>
                <h3 class="text-lg font-semibold text-amber-900">Database Tables Not Ready</h3>
            </div>
            <p class="text-amber-700">The agent subscriptions database tables have not been created yet. Please run the database migrations first.</p>
        </div>
    @else
        <div x-data="{ subscriptionModalOpen: false }" @open-subscription-modal.window="subscriptionModalOpen = true" @keydown.escape.window="subscriptionModalOpen = false" class="contents">
            <div x-show="subscriptionModalOpen" x-cloak class="fixed inset-0 z-[7000] flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="subscription-modal-title">
                <button type="button" class="absolute inset-0 bg-slate-950/60" aria-label="Close dialog" @click="subscriptionModalOpen = false"></button>
                <div class="relative max-h-[90vh] w-full max-w-3xl overflow-y-auto rounded-2xl bg-white p-6 shadow-2xl">
                    <div class="mb-5 flex items-start justify-between gap-4">
                        <div>
                            <h2 id="subscription-modal-title" class="text-lg font-bold tracking-tight text-slate-900">Add new subscription</h2>
                            <p class="mt-1 text-sm text-slate-500">Assign a package and record the subscription period and payment.</p>
                        </div>
                        <button type="button" @click="subscriptionModalOpen = false" class="rounded-lg px-3 py-2 text-slate-500 hover:bg-slate-100" aria-label="Close">✕</button>
                    </div>
                    <form action="{{ route('superadmin.console.subscriptions.store') }}" method="POST" class="space-y-4">
                @csrf
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1">Agent</label>
                        <select name="user_id" required class="w-full rounded-lg border border-slate-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                            <option value="">Select Agent</option>
                            @foreach ($agents as $agent)
                                <option value="{{ $agent->id }}">{{ $agent->name }} ({{ $agent->email }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1">Package</label>
                        <select name="subscription_package_id" required class="w-full rounded-lg border border-slate-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                            <option value="">Select Package</option>
                            @foreach ($packages as $id => $name)
                                <option value="{{ $id }}">{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1">Status</label>
                        <select name="status" required class="w-full rounded-lg border border-slate-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                            <option value="suspended">Suspended</option>
                            <option value="cancelled">Cancelled</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1">Start Date</label>
                        <input type="date" name="starts_at" required class="w-full rounded-lg border border-slate-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1">End Date (optional)</label>
                        <input type="date" name="ends_at" class="w-full rounded-lg border border-slate-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1">Price Paid (KSH)</label>
                        <input type="number" name="price_paid" min="0" step="0.01" class="w-full rounded-lg border border-slate-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1">Payment Method</label>
                        <input type="text" name="payment_method" class="w-full rounded-lg border border-slate-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-1">Payment Reference</label>
                        <input type="text" name="payment_reference" class="w-full rounded-lg border border-slate-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Notes</label>
                    <textarea name="notes" rows="3" class="w-full rounded-lg border border-slate-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500"></textarea>
                </div>
                <button type="submit" class="px-4 py-2 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 transition-colors">
                    Add Subscription
                </button>
            </form>
                </div>
            </div>
        </div>

        {{-- Filters --}}
        <div class="mb-4 flex flex-col gap-2 sm:flex-row sm:items-end">
            <form method="GET" data-sa-auto-filter class="min-w-0 flex-1 flex flex-wrap gap-3 items-end">
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Search</label>
                    <input type="text" name="q" value="{{ $q }}" placeholder="Agent name or email..." class="rounded-lg border border-slate-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Status</label>
                    <select name="status" class="rounded-lg border border-slate-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        <option value="">All Statuses</option>
                        <option value="active" {{ $status === 'active' ? 'selected' : '' }}>Active</option>
                        <option value="inactive" {{ $status === 'inactive' ? 'selected' : '' }}>Inactive</option>
                        <option value="suspended" {{ $status === 'suspended' ? 'selected' : '' }}>Suspended</option>
                        <option value="cancelled" {{ $status === 'cancelled' ? 'selected' : '' }}>Cancelled</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Package</label>
                    <select name="package" class="rounded-lg border border-slate-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        <option value="">All Packages</option>
                        @foreach ($packages as $id => $name)
                            <option value="{{ $id }}" {{ $package == $id ? 'selected' : '' }}>{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="px-4 py-2 bg-slate-600 text-white rounded-lg hover:bg-slate-700 transition-colors">
                    Filter
                </button>
                <a href="{{ route('superadmin.console.subscriptions') }}" class="px-4 py-2 text-slate-600 hover:text-slate-900 transition-colors">
                    Clear
                </a>
            </form>
            <x-superadmin.export-dropdown route-name="superadmin.console.subscriptions" />
        </div>

        {{-- Subscriptions List --}}
        <div class="rounded-2xl bg-white shadow-sm">
            <div class="p-6 border-b border-slate-200 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <h2 class="text-lg font-bold tracking-tight text-slate-900 min-w-0">Subscriptions ({{ $items->total() }})</h2>
            </div>
            @if ($items->isEmpty())
                <div class="p-12 text-center">
                    <svg class="mx-auto h-12 w-12 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                    </svg>
                    <h3 class="mt-2 text-sm font-medium text-slate-900">No subscriptions found</h3>
                    <p class="mt-1 text-sm text-slate-500">Get started by creating your first agent subscription.</p>
                </div>
            @else
                <form id="subs-bulk-form" method="post" action="{{ route('superadmin.console.subscriptions.bulk') }}" class="hidden border-b border-slate-200 bg-slate-50/60 px-4 py-2">
                    @csrf
                    <div id="subs-bulk-ids"></div>
                    <div class="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
                        <span id="subs-bulk-selection-count" class="text-xs font-semibold text-slate-600" aria-live="polite"></span>
                        <div>
                            <label for="subs-bulk-action" class="sr-only">Bulk action</label>
                            <select name="bulk_action" id="subs-bulk-action" class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
                                <option value="set_status">Set status</option>
                                <option value="delete">Delete</option>
                            </select>
                        </div>
                        <div id="subs-bulk-status-wrap">
                            <label for="subs-bulk-status" class="sr-only">Status</label>
                            <select name="status" id="subs-bulk-status" class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                                <option value="suspended">Suspended</option>
                                <option value="cancelled">Cancelled</option>
                            </select>
                        </div>
                        <button type="button" id="subs-bulk-apply" class="rounded-lg bg-slate-800 px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-900">
                            Apply to selected
                        </button>
                    </div>
                </form>
                <div class="overflow-x-auto overscroll-x-contain">
                    <table class="min-w-[900px] w-full">
                        <thead class="bg-slate-50 border-b border-slate-200">
                            <tr>
                                <th class="w-10 px-3 py-3 text-left text-xs font-medium text-slate-500 uppercase tracking-wider" scope="col">
                                    <span class="sr-only">Select</span>
                                    <input type="checkbox" id="subs-select-page" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" title="Select all on this page" aria-label="Select all subscriptions on this page">
                                </th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-slate-500 uppercase tracking-wider">Agent</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-slate-500 uppercase tracking-wider">Package</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-slate-500 uppercase tracking-wider">Status</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-slate-500 uppercase tracking-wider">Period</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-slate-500 uppercase tracking-wider">Payment</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-slate-500 uppercase tracking-wider">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach ($items as $subscription)
                                <tr class="hover:bg-slate-50">
                                    <td class="px-3 py-4 align-middle">
                                        <input type="checkbox" value="{{ $subscription->id }}" class="subs-row-cb rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" aria-label="Select subscription {{ $subscription->id }}">
                                    </td>
                                    <td class="px-6 py-4">
                                        <div>
                                            <div class="text-sm font-medium text-slate-900">{{ $subscription->user->name }}</div>
                                            <div class="text-sm text-slate-500">{{ $subscription->user->email }}</div>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4">
                                        <div>
                                            <div class="text-sm font-medium text-slate-900">{{ $subscription->subscriptionPackage->name }}</div>
                                            <div class="text-sm text-slate-500">{{ $subscription->subscriptionPackage->formatted_monthly_price }}</div>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4">
                                        @if ($subscription->status === 'active' && $subscription->isExpired())
                                            <span class="inline-flex items-center rounded-full bg-rose-100 px-2.5 py-0.5 text-xs font-medium text-rose-800">Expired</span>
                                        @else
                                        @switch($subscription->status)
                                            @case('active')
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-emerald-100 text-emerald-800">
                                                    Active
                                                </span>
                                                @break
                                            @case('inactive')
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-slate-100 text-slate-800">
                                                    Inactive
                                                </span>
                                                @break
                                            @case('suspended')
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-amber-100 text-amber-800">
                                                    Suspended
                                                </span>
                                                @break
                                            @case('cancelled')
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-rose-100 text-rose-800">
                                                    Cancelled
                                                </span>
                                                @break
                                        @endswitch
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 text-sm text-slate-900">
                                        <div>{{ $subscription->starts_at?->format('M j, Y') }}</div>
                                        @if ($subscription->ends_at)
                                            <div class="text-slate-500">to {{ $subscription->ends_at->format('M j, Y') }}</div>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 text-sm text-slate-900">
                                        @if ($subscription->price_paid)
                                            <div>{{ $subscription->formatted_price_paid }}</div>
                                            @if ($subscription->payment_method)
                                                <div class="text-slate-500">{{ $subscription->payment_method }}</div>
                                            @endif
                                        @else
                                            <span class="text-slate-400">—</span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 text-sm">
                                        <form action="{{ route('superadmin.console.subscriptions.delete', $subscription) }}" method="POST" class="inline" data-swal-confirm="Are you sure you want to delete this subscription?">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-rose-600 hover:text-rose-900">Delete</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                {{ $items->links() }}

                <script>
                    (function () {
                        const form = document.getElementById('subs-bulk-form');
                        const idsWrap = document.getElementById('subs-bulk-ids');
                        const actionEl = document.getElementById('subs-bulk-action');
                        const statusWrap = document.getElementById('subs-bulk-status-wrap');
                        const master = document.getElementById('subs-select-page');
                        const applyBtn = document.getElementById('subs-bulk-apply');
                        const selectionCount = document.getElementById('subs-bulk-selection-count');
                        if (!form || !idsWrap || !actionEl || !statusWrap || !master || !applyBtn) return;

                        function rowCheckboxes() {
                            return document.querySelectorAll('.subs-row-cb');
                        }

                        const statusSelect = document.getElementById('subs-bulk-status');

                        function syncStatusVisibility() {
                            const del = actionEl.value === 'delete';
                            statusWrap.classList.toggle('hidden', del);
                            if (statusSelect) {
                                statusSelect.disabled = del;
                                if (del) {
                                    statusSelect.removeAttribute('name');
                                } else {
                                    statusSelect.setAttribute('name', 'status');
                                }
                            }
                        }

                        function syncSelectionVisibility() {
                            const checked = Array.from(rowCheckboxes()).filter(function (cb) { return cb.checked; });
                            form.classList.toggle('hidden', checked.length === 0);
                            if (selectionCount) selectionCount.textContent = checked.length + ' selected';
                        }

                        actionEl.addEventListener('change', syncStatusVisibility);
                        syncStatusVisibility();

                        master.addEventListener('change', function () {
                            master.indeterminate = false;
                            rowCheckboxes().forEach(function (cb) {
                                cb.checked = master.checked;
                            });
                            syncSelectionVisibility();
                        });

                        rowCheckboxes().forEach(function (cb) {
                            cb.addEventListener('change', function () {
                                const all = Array.from(rowCheckboxes());
                                master.checked = all.length > 0 && all.every(function (x) { return x.checked; });
                                master.indeterminate = all.some(function (x) { return x.checked; }) && !master.checked;
                                syncSelectionVisibility();
                            });
                        });
                        syncSelectionVisibility();

                        applyBtn.addEventListener('click', function () {
                            const checked = Array.from(rowCheckboxes()).filter(function (cb) { return cb.checked; });
                            if (checked.length === 0) {
                                if (window.Swal && typeof window.Swal.fire === 'function') {
                                    window.Swal.fire({ icon: 'info', title: 'No rows selected', text: 'Select at least one subscription.' });
                                } else {
                                    window.alert('Select at least one subscription.');
                                }
                                return;
                            }
                            const isDelete = actionEl.value === 'delete';
                            const msg = isDelete
                                ? 'Delete ' + checked.length + ' subscription(s)? This cannot be undone.'
                                : 'Update status for ' + checked.length + ' subscription(s)?';
                            idsWrap.innerHTML = '';
                            checked.forEach(function (cb) {
                                const h = document.createElement('input');
                                h.type = 'hidden';
                                h.name = 'ids[]';
                                h.value = cb.value;
                                idsWrap.appendChild(h);
                            });
                            function doSubmit() {
                                HTMLFormElement.prototype.submit.call(form);
                            }
                            if (window.Swal && typeof window.Swal.fire === 'function') {
                                window.Swal.fire({
                                    icon: isDelete ? 'warning' : 'question',
                                    title: isDelete ? 'Confirm delete' : 'Confirm update',
                                    text: msg,
                                    showCancelButton: true,
                                    confirmButtonText: isDelete ? 'Yes, delete' : 'Yes, apply',
                                    cancelButtonText: 'Cancel',
                                }).then(function (res) {
                                    if (res.isConfirmed) doSubmit();
                                });
                            } else {
                                doSubmit();
                            }
                        });
                    })();
                </script>
            @endif
        </div>
    @endif

    @if($cashPaymentTablesReady)
        <section class="mt-8 overflow-hidden rounded-2xl bg-white shadow-sm" aria-labelledby="cash-payment-history-title">
            <div class="border-b border-slate-200 px-6 py-4"><h2 id="cash-payment-history-title" class="text-lg font-bold text-slate-900">Recent manual subscription payments</h2><p class="mt-1 text-sm text-slate-500">Latest 30 manually recorded receipts.</p></div>
            @if($cashPayments->isEmpty())
                <p class="px-6 py-8 text-sm text-slate-500">No cash subscription payments recorded yet.</p>
            @else
                <div class="overflow-x-auto"><table class="min-w-[860px] w-full"><thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-6 py-3">Agent</th><th class="px-6 py-3">Invoice</th><th class="px-6 py-3">Method</th><th class="px-6 py-3">Bank / reference</th><th class="px-6 py-3">Paid at</th><th class="px-6 py-3 text-right">Amount</th></tr></thead><tbody class="divide-y divide-slate-100">@foreach($cashPayments as $cashPayment)@php($paymentMeta = json_decode((string) $cashPayment->metadata, true) ?: [])<tr><td class="px-6 py-4"><div class="font-semibold text-slate-900">{{ $cashPayment->agent_name }}</div><div class="text-sm text-slate-500">{{ $cashPayment->agent_email }}</div></td><td class="px-6 py-4 text-sm text-slate-700">{{ $cashPayment->invoice_number }}</td><td class="px-6 py-4 text-sm text-slate-700">{{ ucfirst(str_replace('_', ' ', (string) ($paymentMeta['payment_method'] ?? $cashPayment->provider))) }}</td><td class="px-6 py-4 text-sm text-slate-700">{{ $paymentMeta['bank_name'] ?? $cashPayment->provider_reference }}</td><td class="px-6 py-4 text-sm text-slate-700">{{ $cashPayment->paid_at ? \Illuminate\Support\Carbon::parse($cashPayment->paid_at)->format('M j, Y') : '—' }}</td><td class="px-6 py-4 text-right font-semibold text-slate-900">KSh {{ number_format((float) $cashPayment->amount_ksh, 2) }}</td></tr>@endforeach</tbody></table></div>
            @endif
        </section>
    @endif

    <script>
    (() => {
        const packageSelect = document.getElementById('cash-package'), units = document.getElementById('cash-units'), term = document.getElementById('cash-term'), onboarding = document.getElementById('cash-onboarding'), amount = document.getElementById('cash-amount'), message = document.getElementById('cash-quote');
        if (!packageSelect || !units || !term || !amount) return;
        const refresh = () => {
            const option = packageSelect.selectedOptions[0];
            const count = Math.max(1, Number.parseInt(units.value || '1', 10));
            const included = Number(option?.dataset.included || 0);
            const base = Number(option?.dataset.monthly || 0);
            const extraUnits = Math.max(0, count - included);
            const extraRate = Number(option?.dataset.extra || 0);
            const isAnnual = term.value === 'annual';
            const annualBase = option?.dataset.annual;
            const annualUnavailable = isAnnual && annualBase === '';
            const total = (isAnnual ? Number(annualBase || 0) + extraUnits * extraRate * 10 : base + extraUnits * extraRate) + (onboarding?.checked ? 5000 : 0);
            amount.value = annualUnavailable ? '' : total.toFixed(2);
            message.textContent = annualUnavailable ? 'Annual price is negotiated. Record monthly cash or agree the annual quote first.' : `Expected cash: KSh ${total.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} · ${extraUnits} extra units${onboarding?.checked ? ' · includes one-time onboarding' : ''}.`;
            amount.readOnly = !annualUnavailable;
        };
        [packageSelect, units, term, onboarding].filter(Boolean).forEach(el => { el.addEventListener('input', refresh); el.addEventListener('change', refresh); });
        refresh();
    })();
    (() => {
        const method = document.getElementById('cash-payment-method');
        const bankField = document.getElementById('cash-bank-field');
        const bank = document.getElementById('cash-bank-name');
        const phoneField = document.getElementById('cash-phone-field');
        const reference = document.getElementById('cash-payment-reference');
        const referenceLabel = document.getElementById('cash-reference-label');
        if (!method || !bankField || !bank || !phoneField || !reference || !referenceLabel) return;
        const updateFields = () => {
            const isBank = method.value === 'bank_transfer';
            const isMpesa = method.value === 'mpesa';
            bankField.hidden = !isBank;
            bank.disabled = !isBank;
            bank.required = isBank;
            phoneField.hidden = !isMpesa;
            phoneField.querySelector('input').disabled = !isMpesa;
            reference.required = isBank || isMpesa;
            referenceLabel.textContent = isBank ? 'Bank transfer reference *' : (isMpesa ? 'M-Pesa transaction code *' : 'Cash receipt / reference (optional)');
            reference.placeholder = isBank ? 'Bank transaction reference' : (isMpesa ? 'e.g. QGH7K9M2P1' : 'Cash receipt number');
        };
        method.addEventListener('change', updateFields);
        updateFields();
    })();
    (() => {
        const agent = document.getElementById('cash-agent');
        const units = document.getElementById('cash-units');
        const hint = document.getElementById('cash-applicant-units');
        if (!agent || !units || !hint) return;
        agent.addEventListener('change', () => {
            const option = agent.selectedOptions[0];
            const submittedUnits = Number.parseInt(option?.dataset.units || '', 10);
            if (Number.isInteger(submittedUnits) && submittedUnits > 0) {
                units.value = String(submittedUnits);
                hint.textContent = `Loaded ${submittedUnits} managed unit${submittedUnits === 1 ? '' : 's'} from the applicant’s latest subscription request.`;
            } else {
                units.value = '';
                hint.textContent = 'This applicant has no saved subscription unit count; enter the managed units.';
            }
            units.dispatchEvent(new Event('input', { bubbles: true }));
        });
        const selected = agent.selectedOptions[0];
        const initialCount = Number.parseInt(selected?.dataset.units || '', 10);
        if (Number.isInteger(initialCount) && initialCount > 0) {
            hint.textContent = `Applicant submitted ${initialCount} managed unit${initialCount === 1 ? '' : 's'} in their latest subscription request.`;
        }
    })();
    </script>
@endsection
