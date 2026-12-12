@php($title = 'Workspace Subscriptions — Super Admin')
@extends('layouts.superadmin', ['title' => $title])

@section('content')
    <div class="mb-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div><h1 class="text-2xl font-black tracking-tight text-slate-900">Workspace Subscriptions</h1><p class="mt-1 text-sm text-slate-600">Manage billing for agencies and landlords who manage their own properties.</p></div>
            <a href="{{ route('superadmin.console.payment_gateways') }}" class="rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-bold text-slate-700 hover:bg-slate-50">Payment gateways</a>
            @if($tablesReady && $cashPaymentTablesReady)
                <div x-data="{ cashModalOpen: @js($errors->any()) }" @keydown.escape.window="cashModalOpen = false">
                    <button type="button" @click="cashModalOpen = true" class="rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white hover:bg-emerald-800">Record payment</button>
                    <div x-show="cashModalOpen" x-cloak class="fixed inset-0 z-[7100] flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="cash-payment-title">
                        <button type="button" class="absolute inset-0 bg-slate-950/60" aria-label="Close dialog" @click="cashModalOpen = false"></button>
                        <div class="relative max-h-[92vh] w-full max-w-3xl overflow-y-auto rounded-2xl bg-white p-6 shadow-2xl">
                            <div class="mb-5 flex items-start justify-between gap-4"><div><h2 id="cash-payment-title" class="text-lg font-bold text-slate-900">Record subscription payment</h2></div><button type="button" @click="cashModalOpen = false" class="rounded-lg px-3 py-2 text-slate-500 hover:bg-slate-100" aria-label="Close">✕</button></div>
                            @if($errors->any())<div class="mb-4 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700" role="alert">{{ $errors->first() }}</div>@endif
                            <form action="{{ route('superadmin.console.subscriptions.manual_payment.store') }}" method="POST" class="space-y-4" id="cash-subscription-form">
                                @csrf
                                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                                    <div><label class="mb-1 block text-sm font-medium text-slate-700">Workspace owner</label><select name="user_id" id="cash-agent" required class="w-full rounded-lg border border-slate-300 px-3 py-2"><option value="">Select workspace owner</option>@foreach($agents as $agent)<option value="{{ $agent->id }}" data-units="{{ $applicantUnitCounts[$agent->id] ?? '' }}" @selected(old('user_id') == $agent->id)>{{ $agent->name }} · {{ $agent->propertyWorkspaceTypeLabel() }} ({{ $agent->email }})</option>@endforeach</select><small id="cash-applicant-units" class="mt-1 block text-slate-500"></small></div>
                                    <div><label class="mb-1 block text-sm font-medium text-slate-700">Package</label><select name="subscription_package_id" id="cash-package" required class="w-full rounded-lg border border-slate-300 px-3 py-2"><option value="">Select package</option>@foreach($cashPackages as $cashPackage)<option value="{{ $cashPackage->id }}" data-name="{{ $cashPackage->name }}" data-included="{{ $cashPackage->included_units ?? $cashPackage->max_units ?? 1 }}" data-monthly="{{ $cashPackage->monthly_price_ksh }}" data-annual="{{ $cashPackage->annual_price_ksh ?? '' }}" data-extra="{{ $cashPackage->extra_unit_price_ksh ?? 0 }}" @selected(old('subscription_package_id') == $cashPackage->id)>{{ $cashPackage->name }} (includes {{ $cashPackage->included_units ?? $cashPackage->max_units ?? 1 }})</option>@endforeach</select></div>
                                    <div><label class="mb-1 block text-sm font-medium text-slate-700">Managed units, vacant and occupied</label><input type="number" name="units_count" id="cash-units" min="1" value="{{ old('units_count', old('user_id') ? ($applicantUnitCounts[old('user_id')] ?? 1) : 1) }}" required class="w-full rounded-lg border border-slate-300 px-3 py-2"></div>
                                    <div><label class="mb-1 block text-sm font-medium text-slate-700">Billing term</label><select name="billing_term" id="cash-term" required class="w-full rounded-lg border border-slate-300 px-3 py-2"><option value="monthly" @selected(old('billing_term') !== 'annual')>Monthly</option><option value="annual" @selected(old('billing_term') === 'annual')>Annual · two months free</option></select></div>
                                    <div><label class="mb-1 block text-sm font-medium text-slate-700">Payment method</label><select name="payment_method" id="cash-payment-method" required class="w-full rounded-lg border border-slate-300 px-3 py-2"><option value="cash" @selected(old('payment_method', 'cash') === 'cash')>Cash</option><option value="mpesa" @selected(old('payment_method') === 'mpesa')>M-Pesa</option><option value="bank_transfer" @selected(old('payment_method') === 'bank_transfer')>Bank transfer</option></select></div>
                                    <div><label class="mb-1 block text-sm font-medium text-slate-700">Amount received (KSh)</label><input type="number" name="amount_ksh" id="cash-amount" min="0.01" step="0.01" value="{{ old('amount_ksh') }}" required class="w-full rounded-lg border border-slate-300 px-3 py-2"><small id="cash-quote" class="mt-1 block text-slate-500"></small></div>
                                    <div><label class="mb-1 block text-sm font-medium text-slate-700">Approved discount (KSh, optional)</label><input type="number" name="discount_ksh" id="cash-discount" min="0" step="0.01" value="{{ old('discount_ksh', '0') }}" class="w-full rounded-lg border border-slate-300 px-3 py-2"></div>
                                    <div><label class="mb-1 block text-sm font-medium text-slate-700">Discount reason</label><input type="text" name="discount_reason" id="cash-discount-reason" value="{{ old('discount_reason') }}" maxlength="500" class="w-full rounded-lg border border-slate-300 px-3 py-2"></div>
                                    <div><label class="mb-1 block text-sm font-medium text-slate-700">Payment date</label><input type="date" name="paid_at" value="{{ old('paid_at', now()->toDateString()) }}" required class="w-full rounded-lg border border-slate-300 px-3 py-2"></div>
                                    <div id="cash-bank-field" hidden><label class="mb-1 block text-sm font-medium text-slate-700">Bank</label><select name="bank_name" id="cash-bank-name" class="w-full rounded-lg border border-slate-300 px-3 py-2"><option value="">Select bank</option>@foreach(\App\Support\Payments\KenyanCommercialBanks::options() as $bankCode => $bankName)<option value="{{ $bankCode }}" @selected(old('bank_name') === $bankCode)>{{ $bankName }}</option>@endforeach</select></div>
                                    <div id="cash-phone-field" hidden><label class="mb-1 block text-sm font-medium text-slate-700">Payer phone (optional)</label><input type="tel" name="payment_phone" value="{{ old('payment_phone') }}" maxlength="32" class="w-full rounded-lg border border-slate-300 px-3 py-2"></div>
                                    <div><label class="mb-1 block text-sm font-medium text-slate-700" id="cash-reference-label">Cash receipt / reference (optional)</label><input type="text" name="payment_reference" id="cash-payment-reference" value="{{ old('payment_reference') }}" maxlength="120" class="w-full rounded-lg border border-slate-300 px-3 py-2"></div>
                                    <div class="flex items-center"><label class="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" name="onboarding" value="1" id="cash-onboarding" @checked(old('onboarding')) class="rounded border-slate-300"> Include one-time KSh 5,000 onboarding</label></div>
                                </div>
                                <div><label class="mb-1 block text-sm font-medium text-slate-700">Notes</label><textarea name="notes" rows="2" maxlength="2000" class="w-full rounded-lg border border-slate-300 px-3 py-2">{{ old('notes') }}</textarea></div>
                                <div class="flex justify-end"><button type="submit" class="rounded-xl bg-emerald-700 px-5 py-2.5 text-sm font-bold text-white hover:bg-emerald-800">Record payment and activate</button></div>
                            </form>
                        </div>
                    </div>
                </div>
                <details class="relative"><summary class="cursor-pointer list-none rounded-xl border border-indigo-300 bg-white px-4 py-2.5 text-sm font-bold text-indigo-700">Grant complimentary</summary><form method="POST" action="{{ route('superadmin.console.subscriptions.complimentary.store') }}" class="absolute right-0 z-30 mt-2 w-[min(92vw,28rem)] space-y-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-2xl">@csrf
                    <div><h2 class="font-bold text-slate-900">Complimentary subscription</h2></div>
                    <label class="block text-sm">Workspace owner<select name="user_id" required class="mt-1 w-full rounded-lg border-slate-300"><option value="">Select workspace owner</option>@foreach($agents as $agent)<option value="{{ $agent->id }}">{{ $agent->name }} · {{ $agent->propertyWorkspaceTypeLabel() }} · {{ $agent->email }}</option>@endforeach</select></label>
                    <label class="block text-sm">Package<select name="subscription_package_id" required class="mt-1 w-full rounded-lg border-slate-300"><option value="">Select package</option>@foreach($cashPackages as $cashPackage)<option value="{{ $cashPackage->id }}">{{ $cashPackage->name }}</option>@endforeach</select></label>
                    <div class="grid grid-cols-2 gap-3"><label class="block text-sm">Units<input type="number" name="units_count" min="1" value="1" required class="mt-1 w-full rounded-lg border-slate-300"></label><label class="block text-sm">Term<select name="billing_term" class="mt-1 w-full rounded-lg border-slate-300"><option value="monthly">Monthly</option><option value="annual">Annual</option></select></label></div>
                    <label class="block text-sm">Reason<textarea name="reason" required minlength="10" maxlength="1000" rows="3" class="mt-1 w-full rounded-lg border-slate-300"></textarea></label>
                    <button class="w-full rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-bold text-white" data-swal-confirm="Grant a complimentary subscription and record the waived invoice?">Grant and record waiver</button>
                </form></details>
            @elseif($tablesReady)
                <p class="text-sm text-amber-700">Cash recording becomes available after billing migrations are applied.</p>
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
        {{-- Filters --}}
        <div class="mb-4 flex flex-col gap-2 sm:flex-row sm:items-end">
            <form method="GET" data-sa-auto-filter class="min-w-0 flex-1 flex flex-wrap gap-3 items-end">
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Search</label>
                    <input type="text" name="q" value="{{ $q }}" placeholder="Workspace owner name or email..." class="rounded-lg border border-slate-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Workspace type</label>
                    <select name="workspace_type" class="rounded-lg border border-slate-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        <option value="">All workspaces</option>
                        <option value="agency" @selected($workspaceType === 'agency')>Agency / property manager</option>
                        <option value="self_managed_landlord" @selected($workspaceType === 'self_managed_landlord')>Self-managing landlord</option>
                    </select>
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

        <section class="mb-6 overflow-hidden rounded-2xl bg-white shadow-sm" aria-labelledby="workspace-accounts-title">
            <div class="flex flex-col gap-2 border-b border-slate-200 px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
                <div><h2 id="workspace-accounts-title" class="text-lg font-bold text-slate-900">Property workspaces ({{ $workspaceAccounts->total() }})</h2><p class="mt-1 text-sm text-slate-500">Includes trial and newly registered accounts even when no subscription has been created yet.</p></div>
            </div>
            @if($workspaceAccounts->isEmpty())
                <p class="px-6 py-8 text-center text-sm text-slate-500">No property workspaces match these filters.</p>
            @else
                <div class="overflow-x-auto"><table class="min-w-[760px] w-full text-left">
                    <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-6 py-3">Workspace owner</th><th class="px-6 py-3">Workspace type</th><th class="px-6 py-3">Subscription</th><th class="px-6 py-3">Trial</th><th class="px-6 py-3">Registered</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($workspaceAccounts as $workspaceAccount)
                            @php($accountSubscription = $workspaceSubscriptions->get($workspaceAccount->id))
                            @php($accountCheckout = $workspaceCheckouts->get($workspaceAccount->id))
                            <tr>
                                <td class="px-6 py-4"><div class="font-semibold text-slate-900">{{ $workspaceAccount->name }}</div><div class="text-sm text-slate-500">{{ $workspaceAccount->email }}</div></td>
                                <td class="px-6 py-4"><span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $workspaceAccount->isSelfManagedLandlordWorkspace() ? 'bg-amber-100 text-amber-800' : 'bg-sky-100 text-sky-800' }}">{{ $workspaceAccount->propertyWorkspaceTypeLabel() }}</span></td>
                                <td class="px-6 py-4 text-sm text-slate-700">@if($accountSubscription){{ $accountSubscription->subscriptionPackage?->name ?? 'Plan' }} · {{ ucfirst($accountSubscription->status) }}@elseif($accountCheckout)Checkout {{ ucfirst($accountCheckout->status) }}@if($accountCheckout->status === 'paid')<span class="block text-xs font-semibold text-amber-700">Paid but no subscription row — review reconciliation</span>@endif@else<span class="text-slate-500">No subscription record</span>@endif</td>
                                <td class="px-6 py-4 text-sm text-slate-700">@if($workspaceAccount->property_trial_ends_at && $workspaceAccount->property_trial_ends_at->isFuture())<span class="text-emerald-700">Active until {{ $workspaceAccount->property_trial_ends_at->format('M j, Y H:i') }}</span>@elseif($workspaceAccount->property_trial_ends_at)<span class="text-slate-500">Ended {{ $workspaceAccount->property_trial_ends_at->format('M j, Y') }}</span>@else<span class="text-slate-500">—</span>@endif</td>
                                <td class="px-6 py-4 text-sm text-slate-600">{{ $workspaceAccount->created_at?->format('M j, Y') ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
                @if($workspaceAccounts->hasPages())<div class="border-t border-slate-100 px-6 py-4">{{ $workspaceAccounts->links() }}</div>@endif
            @endif
        </section>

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
                    <h3 class="mt-2 text-sm font-medium text-slate-900">No subscription records found</h3><p class="mt-1 text-sm text-slate-500">Workspace owners are listed above, including accounts still in trial or awaiting payment.</p>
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
                                <option value="cancel">Cancel subscription (keep history)</option>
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
                        <div id="subs-bulk-reason-wrap"><label for="subs-bulk-reason" class="sr-only">Reason for status change</label><input type="text" id="subs-bulk-reason" name="reason" minlength="5" maxlength="1000" class="min-w-64 rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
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
                                <th class="px-6 py-3 text-left text-xs font-medium text-slate-500 uppercase tracking-wider">Workspace owner</th>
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
                                            <div class="mt-1 text-xs font-medium text-slate-600">{{ $subscription->user?->propertyWorkspaceTypeLabel() ?? 'Property workspace' }}</div>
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
                                        <details class="relative inline-block"><summary class="cursor-pointer list-none rounded-lg border border-slate-300 px-3 py-1.5 text-sm text-slate-700">Manage ▾</summary><div class="absolute right-0 z-20 mt-2 w-80 rounded-xl border border-slate-200 bg-white p-4 shadow-xl">
                                        <form action="{{ route('superadmin.console.subscriptions.update', $subscription) }}" method="POST" class="space-y-2">
                                            @csrf @method('PATCH')
                                            <label class="block text-xs font-semibold text-slate-600">Status</label><select name="status" class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm"><option value="active" @selected($subscription->status === 'active')>Active</option><option value="inactive" @selected($subscription->status === 'inactive')>Inactive</option><option value="suspended" @selected($subscription->status === 'suspended')>Suspended</option><option value="cancelled" @selected($subscription->status === 'cancelled')>Cancelled</option></select>
                                            <label class="block text-xs font-semibold text-slate-600">Starts</label><input type="date" name="starts_at" value="{{ $subscription->starts_at?->format('Y-m-d') }}" required class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm">
                                            <label class="block text-xs font-semibold text-slate-600">Ends</label><input type="date" name="ends_at" value="{{ $subscription->ends_at?->format('Y-m-d') }}" class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm">
                                            <label class="block text-xs font-semibold text-slate-600">Reason for change</label><textarea name="notes" required minlength="5" maxlength="1000" rows="2" class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm"></textarea>
                                            <button class="w-full rounded-lg bg-indigo-600 px-3 py-2 text-sm font-semibold text-white">Save adjustment</button>
                                        </form>
                                        <form action="{{ route('superadmin.console.subscriptions.delete', $subscription) }}" method="POST" class="mt-3 border-t border-slate-100 pt-3" data-swal-confirm="Cancel this subscription? Billing history will be retained.">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-sm font-semibold text-rose-600 hover:text-rose-900">Cancel subscription</button>
                                        </form></div></details>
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
                        const reasonWrap = document.getElementById('subs-bulk-reason-wrap');
                        const reasonInput = document.getElementById('subs-bulk-reason');
                        const master = document.getElementById('subs-select-page');
                        const applyBtn = document.getElementById('subs-bulk-apply');
                        const selectionCount = document.getElementById('subs-bulk-selection-count');
                        if (!form || !idsWrap || !actionEl || !statusWrap || !master || !applyBtn) return;

                        function rowCheckboxes() {
                            return document.querySelectorAll('.subs-row-cb');
                        }

                        const statusSelect = document.getElementById('subs-bulk-status');

                        function syncStatusVisibility() {
                            const del = actionEl.value === 'cancel';
                            statusWrap.classList.toggle('hidden', del);
                            if (reasonWrap) reasonWrap.classList.toggle('hidden', del);
                            if (reasonInput) reasonInput.required = !del;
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
                            const isDelete = actionEl.value === 'cancel';
                            const msg = isDelete
                                ? 'Cancel ' + checked.length + ' subscription(s)? Billing history will be retained.'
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
                                    title: isDelete ? 'Confirm cancellation' : 'Confirm update',
                                    text: msg,
                                    showCancelButton: true,
                                    confirmButtonText: isDelete ? 'Yes, cancel' : 'Yes, apply',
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
            <div class="border-b border-slate-200 px-6 py-4"><h2 id="cash-payment-history-title" class="text-lg font-bold text-slate-900">Recent manual subscription payments</h2></div>
            @if($cashPayments->isEmpty())
                <p class="px-6 py-8 text-sm text-slate-500">No cash subscription payments recorded yet.</p>
            @else
                <div class="overflow-x-auto"><table class="min-w-[980px] w-full"><thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-6 py-3">Workspace owner</th><th class="px-6 py-3">Invoice</th><th class="px-6 py-3">Method</th><th class="px-6 py-3">Bank / reference</th><th class="px-6 py-3">Paid at</th><th class="px-6 py-3 text-right">Amount</th><th class="px-6 py-3">Status / correction</th></tr></thead><tbody class="divide-y divide-slate-100">@foreach($cashPayments as $cashPayment)@php($paymentMeta = json_decode((string) $cashPayment->metadata, true) ?: [])<tr><td class="px-6 py-4"><div class="font-semibold text-slate-900">{{ $cashPayment->agent_name }}</div><div class="text-sm text-slate-500">{{ $cashPayment->agent_email }}</div><div class="mt-1 text-xs text-slate-600">{{ in_array($cashPayment->property_workspace_type, ['self_managed_landlord'], true) ? 'Self-managed landlord' : 'Agency / property manager' }}</div></td><td class="px-6 py-4 text-sm text-slate-700">{{ $cashPayment->invoice_number }}</td><td class="px-6 py-4 text-sm text-slate-700">{{ ucfirst(str_replace('_', ' ', (string) ($paymentMeta['payment_method'] ?? $cashPayment->provider))) }}</td><td class="px-6 py-4 text-sm text-slate-700">{{ $paymentMeta['bank_name'] ?? $cashPayment->provider_reference }}</td><td class="px-6 py-4 text-sm text-slate-700">{{ $cashPayment->paid_at ? \Illuminate\Support\Carbon::parse($cashPayment->paid_at)->format('M j, Y') : '—' }}</td><td class="px-6 py-4 text-right font-semibold text-slate-900">KSh {{ number_format((float) $cashPayment->amount_ksh, 2) }}</td><td class="px-6 py-4 text-sm"><span class="font-semibold">{{ ucfirst($cashPayment->payment_status) }}</span>@if($cashPayment->payment_status === 'succeeded')<details class="mt-2"><summary class="cursor-pointer text-rose-700">Record external refund</summary><form class="mt-2 w-64 space-y-2" method="POST" action="{{ route('superadmin.console.subscription_payments.refund', $cashPayment->id) }}" data-swal-confirm="Record a refund already completed outside this system? This does not send money.">@csrf<input name="refund_reference" required maxlength="120" class="w-full rounded border-slate-300 text-xs" placeholder="Refund transaction / receipt"><input name="refunded_at" type="date" required class="w-full rounded border-slate-300 text-xs"><textarea name="reason" required minlength="8" maxlength="1000" rows="2" class="w-full rounded border-slate-300 text-xs" placeholder="Reason for refund"></textarea><button class="rounded bg-rose-700 px-3 py-1.5 text-xs font-semibold text-white">Record confirmed refund</button></form></details>@endif</td></tr>@endforeach</tbody></table></div>
            @endif
        </section>
    @endif

    @if($checkoutTablesReady)
        <section class="mt-8 overflow-hidden rounded-2xl bg-white shadow-sm" aria-labelledby="checkout-attempts-title">
            <div class="border-b border-slate-200 px-6 py-4"><h2 id="checkout-attempts-title" class="text-lg font-bold text-slate-900">Online checkout attempts</h2></div>
            @if($checkouts->isEmpty())
                <p class="px-6 py-8 text-sm text-slate-500">No online checkout attempts found.</p>
            @else
                <div class="overflow-x-auto"><table class="min-w-[980px] w-full"><thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3">Workspace owner</th><th class="px-5 py-3">Plan / term</th><th class="px-5 py-3">Amount</th><th class="px-5 py-3">Reference</th><th class="px-5 py-3">Status</th><th class="px-5 py-3">Created</th><th class="px-5 py-3">Reconciliation</th></tr></thead><tbody class="divide-y divide-slate-100">
                    @foreach($checkouts as $checkout)
                        @php($checkoutMeta = is_array($checkout->meta) ? $checkout->meta : [])
                        <tr><td class="px-5 py-4"><div class="font-semibold text-slate-900">{{ $checkout->user?->name ?? 'Unknown user' }}</div><div class="text-sm text-slate-500">{{ $checkout->user?->email ?? '—' }}</div><div class="mt-1 text-xs text-slate-600">{{ $checkout->user?->propertyWorkspaceTypeLabel() ?? 'Property workspace' }}</div></td><td class="px-5 py-4 text-sm text-slate-700">{{ $checkout->package?->name ?? 'Deleted package' }} · {{ ucfirst($checkout->billing_term) }} · {{ $checkout->units_count }} units<div class="mt-1 text-xs font-semibold uppercase text-slate-500">{{ str_replace('_', ' ', (string) $checkout->payment_method) }}</div></td><td class="px-5 py-4 text-sm font-semibold">KSh {{ number_format((float) $checkout->amount, 2) }}</td><td class="px-5 py-4 text-xs text-slate-600">{{ $checkout->paystack_reference ?: $checkout->checkout_request_id ?: $checkout->mpesa_receipt ?: 'No reference' }}</td><td class="px-5 py-4"><span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $checkout->status === 'paid' ? 'bg-emerald-100 text-emerald-800' : (in_array($checkout->status, ['failed','abandoned','cancelled']) ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800') }}">{{ ucfirst($checkout->status) }}</span></td><td class="px-5 py-4 text-sm text-slate-600">{{ $checkout->created_at?->format('M j, Y H:i') }}</td><td class="px-5 py-4"><div class="flex flex-wrap gap-2">
                            @if($checkout->payment_method === 'paystack' && $checkout->paystack_reference && $checkout->status !== 'paid')<form method="POST" action="{{ route('superadmin.console.subscriptions.checkouts.verify', $checkout) }}">@csrf<button class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700">Verify</button></form>@endif
                            @if($checkout->status !== 'paid' && in_array($checkout->status, ['failed','abandoned','cancelled']) || ($checkout->status !== 'paid' && ! $checkout->paystack_reference && ! $checkout->checkout_request_id))<form method="POST" action="{{ route('superadmin.console.subscriptions.checkouts.retry', $checkout) }}" data-swal-confirm="@if($checkout->payment_method === 'daraja')Send a new M-Pesa prompt to {{ $checkout->phone }}?@elseCreate a new Paystack payment attempt for this agent?@endif">@csrf<button class="rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white">{{ $checkout->payment_method === 'daraja' ? 'Send M-Pesa prompt' : 'New payment link' }}</button></form>@endif
                            @if(data_get($checkoutMeta, 'admin_retry.url'))<a href="{{ data_get($checkoutMeta, 'admin_retry.url') }}" target="_blank" rel="noopener" class="rounded-lg border border-emerald-300 px-3 py-1.5 text-xs font-semibold text-emerald-800">Open {{ ucfirst($checkout->payment_method) }}</a><a href="{{ \Illuminate\Support\Facades\URL::signedRoute('platform.checkout.status', ['checkout' => $checkout->id]) }}" target="_blank" rel="noopener" class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700">Agent status link</a>@endif
                        </div></td></tr>
                    @endforeach
                </tbody></table></div>
            @endif
        </section>
    @endif

    <script>
    (() => {
        const packageSelect = document.getElementById('cash-package'), units = document.getElementById('cash-units'), term = document.getElementById('cash-term'), onboarding = document.getElementById('cash-onboarding'), amount = document.getElementById('cash-amount'), discount = document.getElementById('cash-discount'), discountReason = document.getElementById('cash-discount-reason'), message = document.getElementById('cash-quote');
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
            const total = (isAnnual ? Number(annualBase || base * 10) + extraUnits * extraRate * 10 : base + extraUnits * extraRate) + (onboarding?.checked ? 5000 : 0);
            const discountValue = Math.max(0, Number(discount?.value || 0));
            const due = Math.max(0, total - discountValue);
            amount.value = due.toFixed(2);
            amount.readOnly = true;
            if (discountReason) discountReason.required = discountValue > 0;
            message.textContent = `Quote: KSh ${total.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} · payable: KSh ${due.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} · ${extraUnits} extra units${onboarding?.checked ? ' · includes one-time onboarding' : ''}.`;
        };
        [packageSelect, units, term, onboarding, discount].filter(Boolean).forEach(el => { el.addEventListener('input', refresh); el.addEventListener('change', refresh); });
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
