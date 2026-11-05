@php($title = 'Financial overview — Super Admin')
@extends('layouts.superadmin', ['title' => $title])

@section('content')
<div x-data="{ expenseModalOpen: @js($errors->has('title') || $errors->has('category') || $errors->has('amount') || $errors->has('expense_date') || $errors->has('payment_method') || $errors->has('reference') || $errors->has('notes')) }" @keydown.escape.window="expenseModalOpen = false">
    <div class="mb-6 flex flex-col justify-between gap-4 lg:flex-row lg:items-end">
        <div>
            <p class="text-xs font-black uppercase tracking-[0.2em] text-emerald-700">Platform administration</p>
            <h1 class="mt-1 text-2xl font-black tracking-tight text-slate-900">Platform financial overview</h1>
            <p class="mt-1 max-w-3xl text-sm text-slate-600">Subscription and onboarding income received, less recorded company expenses. Property rent collected for agents is excluded.</p>
        </div>
        <form method="GET" action="{{ route('superadmin.financials') }}" data-sa-auto-filter class="flex min-w-0 flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white p-3">
            <label class="text-xs font-semibold text-slate-600">From<input type="date" name="from" value="{{ $periodStart->toDateString() }}" class="mt-1 block rounded-lg border border-slate-300 px-3 py-2 text-sm"></label>
            <label class="text-xs font-semibold text-slate-600">To<input type="date" name="to" value="{{ $periodEnd->toDateString() }}" class="mt-1 block rounded-lg border border-slate-300 px-3 py-2 text-sm"></label>
            <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-bold text-white">Apply</button>
        </form>
        @if($expensesAvailable)
            <button type="button" @click="expenseModalOpen = true" class="inline-flex items-center justify-center rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white hover:bg-emerald-800">+ Record expense</button>
        @endif
    </div>

    @if(session('success'))<div class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="mb-5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ $errors->first() }}</div>@endif

    <div class="mb-7 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <article class="rounded-2xl border border-slate-200 border-l-4 border-l-emerald-500 bg-white p-5 shadow-sm"><p class="text-sm font-semibold text-slate-500">Subscription revenue received</p><p class="mt-2 text-2xl font-black text-slate-900">KSh {{ number_format($revenueTotal, 2) }}</p><p class="mt-1 text-xs text-slate-500">{{ number_format($incomeCount) }} payments · selected period</p></article>
        <article class="rounded-2xl border border-slate-200 border-l-4 border-l-rose-400 bg-white p-5 shadow-sm"><p class="text-sm font-semibold text-slate-500">Recorded company expenses</p><p class="mt-2 text-2xl font-black text-slate-900">KSh {{ number_format($expenseTotal, 2) }}</p><p class="mt-1 text-xs text-slate-500">{{ number_format($expenseCount) }} expense records</p></article>
        <article class="rounded-2xl border border-slate-200 border-l-4 border-l-indigo-500 bg-white p-5 shadow-sm"><p class="text-sm font-semibold text-slate-500">Net operating result</p><p class="mt-2 text-2xl font-black {{ $netTotal === null ? 'text-slate-400' : ($netTotal >= 0 ? 'text-indigo-800' : 'text-rose-700') }}">{{ $netTotal === null ? 'Unavailable' : 'KSh '.number_format($netTotal, 2) }}</p><p class="mt-1 text-xs text-slate-500">{{ $netTotal === null ? 'Expense tracking is not available' : 'Revenue less expenses recorded here' }}</p></article>
        <article class="rounded-2xl border border-slate-200 border-l-4 border-l-amber-400 bg-white p-5 shadow-sm"><p class="text-sm font-semibold text-slate-500">Payment methods</p><p class="mt-2 text-2xl font-black text-slate-900">{{ number_format($incomeByMethod->count()) }}</p><p class="mt-1 text-xs text-slate-500">Methods with revenue this period</p></article>
    </div>

    <section class="mb-7 rounded-2xl border border-indigo-100 bg-indigo-50/40 p-5 shadow-sm" aria-labelledby="run-rate-heading">
        <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
            <div><h2 id="run-rate-heading" class="text-lg font-black text-slate-900">Recurring revenue run-rate</h2><p class="mt-1 text-sm text-slate-600">Estimated from active plan prices and each agent’s paid unit allowance.</p></div>
            <a href="{{ route('superadmin.console.subscriptions') }}" data-turbo-frame="_top" class="text-sm font-bold text-indigo-700 hover:underline">Review active subscriptions →</a>
        </div>
        <div class="grid gap-4 sm:grid-cols-3">
            <article class="rounded-xl border border-white bg-white p-4"><p class="text-xs font-bold uppercase tracking-wide text-slate-500">Estimated MRR</p><p class="mt-2 text-2xl font-black text-slate-900">KSh {{ number_format($subscriptionMetrics['mrr'], 2) }}</p><p class="mt-1 text-xs text-slate-500">Normalized monthly equivalent</p></article>
            <article class="rounded-xl border border-white bg-white p-4"><p class="text-xs font-bold uppercase tracking-wide text-slate-500">Estimated ARR</p><p class="mt-2 text-2xl font-black text-slate-900">KSh {{ number_format($subscriptionMetrics['arr'], 2) }}</p><p class="mt-1 text-xs text-slate-500">MRR × 12; not cash already received</p></article>
            <article class="rounded-xl border border-white bg-white p-4"><p class="text-xs font-bold uppercase tracking-wide text-slate-500">Above paid capacity</p><p class="mt-2 text-2xl font-black {{ count($subscriptionMetrics['capacity_overruns']) ? 'text-rose-700' : 'text-slate-900' }}">{{ number_format(count($subscriptionMetrics['capacity_overruns'])) }}</p><p class="mt-1 text-xs text-slate-500">Active accounts with more units than allowance</p></article>
        </div>
        <p class="mt-3 text-xs leading-relaxed text-slate-500">MRR/ARR are estimates using today’s package prices, observed billing period, and paid capacity. Annual discounts are spread over 12 months. One-time onboarding and optional usage are excluded; custom or manually negotiated rates may differ.</p>
    </section>

    <div class="grid gap-6 xl:grid-cols-3">
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm xl:col-span-2">
            <div class="mb-5"><h2 class="text-lg font-black text-slate-900">Revenue and expenses</h2><p class="text-sm text-slate-500">Monthly totals for the six months ending {{ $periodEnd->format('M Y') }} · KSh</p></div>
            @php($maxBar = max(1, (float) $months->max(fn ($month) => max($month['revenue'], $month['expenses']))))
            <div class="space-y-4">
                @foreach($months as $month)
                    <div>
                        <div class="mb-1 flex items-center justify-between text-xs"><span class="font-bold text-slate-700">{{ $month['label'] }}</span><span class="text-slate-500">Net {{ $month['net'] === null ? '—' : 'KSh '.number_format($month['net'], 2) }}</span></div>
                        <div class="space-y-1">
                            <div class="flex items-center gap-2"><span class="w-16 text-[10px] uppercase tracking-wide text-emerald-700">Revenue</span><div class="h-2.5 flex-1 rounded-full bg-slate-100"><div class="h-2.5 rounded-full bg-emerald-500" style="width: {{ min(100, $month['revenue'] / $maxBar * 100) }}%"></div></div><span class="w-28 text-right text-xs font-semibold text-slate-700">{{ number_format($month['revenue'], 2) }}</span></div>
                            <div class="flex items-center gap-2"><span class="w-16 text-[10px] uppercase tracking-wide text-rose-700">Expenses</span><div class="h-2.5 flex-1 rounded-full bg-slate-100"><div class="h-2.5 rounded-full bg-rose-400" style="width: {{ min(100, $month['expenses'] / $maxBar * 100) }}%"></div></div><span class="w-28 text-right text-xs font-semibold text-slate-700">{{ number_format($month['expenses'], 2) }}</span></div>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="text-lg font-black text-slate-900">Income by payment method</h2>
            @forelse($incomeByMethod as $method => $amount)
                <div class="flex items-center justify-between gap-3 border-b border-slate-100 py-3 text-sm"><span class="font-semibold capitalize text-slate-700">{{ str_replace('_', ' ', $method) }}</span><span class="font-bold text-slate-900">KSh {{ number_format($amount, 2) }}</span></div>
            @empty
                <p class="py-6 text-sm text-slate-500">No subscription revenue was recorded for this period.</p>
            @endforelse
            <a href="{{ route('superadmin.console.subscriptions') }}" data-turbo-frame="_top" class="mt-4 inline-flex text-sm font-bold text-emerald-700 hover:underline">View subscriptions and receipts →</a>
        </section>
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-2">
        @unless($expensesAvailable)
            <section class="rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-900">Company expense tracking is unavailable until the accounting migrations are applied.</section>
        @endunless
        <section class="space-y-6">
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="text-lg font-black text-slate-900">Recent subscription income</h2>
                @forelse($recentIncome as $income)
                    <div class="flex items-center justify-between gap-3 border-b border-slate-100 py-3 text-sm"><div><p class="font-semibold text-slate-800">{{ str_replace('_', ' ', $income->method) }}</p><p class="text-xs text-slate-500">{{ $income->paid_at->format('M j, Y') }} · {{ $income->source }}</p></div><span class="font-bold text-emerald-800">+ KSh {{ number_format($income->amount, 2) }}</span></div>
                @empty<p class="py-5 text-sm text-slate-500">No payments in this period.</p>@endforelse
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="text-lg font-black text-slate-900">Recent company expenses</h2>
                @forelse($recentExpenses as $expense)
                    <div class="flex items-center justify-between gap-3 border-b border-slate-100 py-3 text-sm"><div><p class="font-semibold text-slate-800">{{ $expense->title }}</p><p class="text-xs text-slate-500">{{ $expense->expense_date?->format('M j, Y') }}{{ $expense->category ? ' · '.$expense->category : '' }}</p></div><span class="font-bold text-rose-700">− KSh {{ number_format((float) $expense->amount, 2) }}</span></div>
                @empty<p class="py-5 text-sm text-slate-500">No expenses recorded in this period.</p>@endforelse
            </div>
        </section>
    </div>

    <section class="mt-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="flex flex-wrap items-start justify-between gap-3"><div><h2 class="text-lg font-black text-slate-900">Payment reconciliation checks</h2><p class="mt-1 text-sm text-slate-500">Cross-checks recorded payment sources by provider reference. Review source records before making accounting adjustments.</p></div><span class="rounded-full bg-amber-50 px-3 py-1 text-xs font-bold text-amber-800">Review indicators</span></div>
        <div class="mt-4 grid gap-3 sm:grid-cols-2">
            <div class="rounded-xl border border-slate-200 p-4"><div class="text-xs font-bold uppercase tracking-wide text-slate-500">Duplicate references excluded from revenue</div><div class="mt-2 text-2xl font-black text-slate-900">{{ number_format($duplicateIncomeRows) }}</div><p class="mt-1 text-xs text-slate-500">Across the selected report range and chart window, exact provider references appearing in both payment sources are counted once.</p></div>
            <div class="rounded-xl border border-slate-200 p-4"><div class="text-xs font-bold uppercase tracking-wide text-slate-500">Paid online checkouts without a provider reference</div><div class="mt-2 text-2xl font-black text-slate-900">{{ number_format($unreferencedPaidCheckouts) }}</div><p class="mt-1 text-xs text-slate-500">Records cannot be matched to a gateway transaction until a receipt or gateway reference is present.</p></div>
        </div>
        <p class="mt-4 text-xs text-slate-500">These checks identify records for investigation; they do not confirm bank settlement or replace a formal accounting reconciliation.</p>
    </section>

    <p class="mt-6 rounded-xl border border-slate-200 bg-slate-50 p-4 text-xs leading-relaxed text-slate-600">This is an operational estimate, not an audited profit statement. It counts successfully recorded platform subscription payments and company expense entries in KSh. It excludes unrecorded costs, tax, payment processor fees, and rental money collected for property owners or agents.</p>

    @if($expensesAvailable)
        <div x-show="expenseModalOpen" x-cloak class="fixed inset-0 z-[7000] flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="expense-modal-title">
            <button type="button" class="absolute inset-0 bg-slate-950/60" aria-label="Close dialog" @click="expenseModalOpen = false"></button>
            <div class="relative max-h-[92vh] w-full max-w-2xl overflow-y-auto rounded-2xl bg-white p-5 shadow-2xl sm:p-7">
                <div class="mb-5 flex items-start justify-between gap-4">
                    <div>
                        <h2 id="expense-modal-title" class="text-xl font-black tracking-tight text-slate-900">Record a company expense</h2>
                        <p class="mt-1 text-sm text-slate-600">Add operating costs to make the net result more useful.</p>
                    </div>
                    <button type="button" @click="expenseModalOpen = false" class="rounded-lg px-3 py-2 text-slate-500 hover:bg-slate-100" aria-label="Close">✕</button>
                </div>
                <form method="POST" action="{{ route('superadmin.financials.expenses.store') }}" data-turbo-frame="_top" class="grid gap-4 sm:grid-cols-2">
                    @csrf<input type="hidden" name="from" value="{{ $periodStart->toDateString() }}"><input type="hidden" name="to" value="{{ $periodEnd->toDateString() }}">
                    <label class="text-sm font-semibold text-slate-700 sm:col-span-2">Expense name<input name="title" required maxlength="255" value="{{ old('title') }}" placeholder="e.g. Hosting and infrastructure" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></label>
                    <label class="text-sm font-semibold text-slate-700">Category<input name="category" maxlength="120" value="{{ old('category') }}" placeholder="Hosting, payroll, marketing…" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></label>
                    <label class="text-sm font-semibold text-slate-700">Amount (KSh)<input type="number" name="amount" required min="0.01" step="0.01" value="{{ old('amount') }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></label>
                    <label class="text-sm font-semibold text-slate-700">Date<input type="date" name="expense_date" required value="{{ old('expense_date', now()->toDateString()) }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></label>
                    <label class="text-sm font-semibold text-slate-700">Paid by<select name="payment_method" required class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"><option value="bank" @selected(old('payment_method', 'bank') === 'bank')>Bank</option><option value="mpesa" @selected(old('payment_method') === 'mpesa')>M-Pesa</option><option value="cash" @selected(old('payment_method') === 'cash')>Cash</option><option value="card" @selected(old('payment_method') === 'card')>Card</option><option value="other" @selected(old('payment_method') === 'other')>Other</option></select></label>
                    <label class="text-sm font-semibold text-slate-700 sm:col-span-2">Reference (optional)<input name="reference" maxlength="120" value="{{ old('reference') }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></label>
                    <label class="text-sm font-semibold text-slate-700 sm:col-span-2">Notes (optional)<textarea name="notes" rows="3" maxlength="2000" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">{{ old('notes') }}</textarea></label>
                    <div class="flex justify-end gap-3 sm:col-span-2">
                        <button type="button" @click="expenseModalOpen = false" class="rounded-xl border border-slate-300 bg-white px-5 py-2.5 text-sm font-bold text-slate-700 hover:bg-slate-50">Cancel</button>
                        <button type="submit" class="rounded-xl bg-emerald-700 px-5 py-2.5 text-sm font-bold text-white hover:bg-emerald-800">Save expense</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
@endsection
