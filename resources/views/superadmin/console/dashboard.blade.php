@php($title = 'Dashboard — Super Admin')
@extends('layouts.superadmin', ['title' => $title])

@section('content')
    <div class="mb-7 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-xs font-black uppercase tracking-[0.18em] text-emerald-700">Platform pulse · {{ now()->format('l, d M Y') }}</p>
            <h1 class="mt-1 text-3xl font-black tracking-tight text-slate-900">Good {{ now()->hour < 12 ? 'morning' : (now()->hour < 18 ? 'afternoon' : 'evening') }}, {{ auth()->user()->name }}</h1>
            <p class="mt-1 max-w-3xl text-sm text-slate-600">A live operating view of platform growth, subscription health, collections and work that needs your attention.</p>
        </div>
        <a href="{{ route('superadmin.financials') }}" class="inline-flex items-center justify-center gap-2 rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-bold text-white hover:bg-slate-700">Open financial overview <span aria-hidden="true">→</span></a>
    </div>

    <section aria-labelledby="pulse-heading" class="mb-7">
        <div class="mb-3 flex items-center justify-between">
            <h2 id="pulse-heading" class="text-xs font-black uppercase tracking-[0.16em] text-slate-500">At a glance</h2>
            <span class="text-xs text-slate-400">Updated {{ now()->format('H:i') }}</span>
        </div>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-5">
            <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-sm font-semibold text-slate-500">Active subscriptions</p>
                <p class="mt-2 text-3xl font-black text-slate-900">{{ number_format($stats['active_subscriptions']) }}</p>
                <p class="mt-1 text-xs text-slate-500">{{ number_format($stats['agents']) }} agent accounts total</p>
            </article>
            <article class="rounded-2xl border border-emerald-100 bg-emerald-50/70 p-5 shadow-sm">
                <p class="text-sm font-semibold text-emerald-800">Estimated monthly recurring</p>
                <p class="mt-2 text-3xl font-black text-emerald-950">KSh {{ number_format($stats['mrr_estimate'], 2) }}</p>
                <p class="mt-1 text-xs text-emerald-800/75">About KSh {{ number_format($stats['arr_estimate'], 2) }} annualized</p>
            </article>
            <article class="rounded-2xl border border-indigo-100 bg-indigo-50/70 p-5 shadow-sm">
                <p class="text-sm font-semibold text-indigo-800">Collected this month</p>
                <p class="mt-2 text-3xl font-black text-indigo-950">KSh {{ number_format($stats['collected_this_month'], 2) }}</p>
                <p class="mt-1 text-xs text-indigo-800/75">Recorded subscription receipts and verified top-ups</p>
            </article>
            <article class="rounded-2xl border border-sky-100 bg-sky-50/70 p-5 shadow-sm">
                <p class="text-sm font-semibold text-sky-800">New agents this month</p>
                <p class="mt-2 text-3xl font-black text-sky-950">{{ number_format($stats['new_agents_month']) }}</p>
                <p class="mt-1 text-xs text-sky-800/75">Across {{ number_format($stats['users']) }} platform accounts</p>
            </article>
            <article class="rounded-2xl border border-amber-100 bg-amber-50/80 p-5 shadow-sm">
                <p class="text-sm font-semibold text-amber-900">Renewals due in 30 days</p>
                <p class="mt-2 text-3xl font-black text-amber-950">{{ number_format($stats['expiring_soon']) }}</p>
                <p class="mt-1 text-xs text-amber-900/75">Active plans approaching their end date</p>
            </article>
        </div>
    </section>

    <section aria-labelledby="attention-heading" class="mb-7 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
        <div class="mb-4 flex items-start justify-between gap-4">
            <div>
                <h2 id="attention-heading" class="text-lg font-black text-slate-900">Needs attention</h2>
                <p class="mt-1 text-sm text-slate-500">Resolve access requests, payment follow-ups and subscription coverage.</p>
            </div>
            <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-600">{{ $stats['pending_access'] + $stats['pending_checkouts'] + $stats['failed_checkouts'] + $stats['agents_without_active_plan'] + $stats['capacity_overruns'] + $stats['expiring_soon'] }} open items</span>
        </div>
        <div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-4">
            <a href="{{ route('superadmin.access_approvals') }}" class="rounded-xl border border-slate-200 p-4 transition hover:border-amber-300 hover:bg-amber-50/60">
                <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Access approvals</p><p class="mt-2 text-2xl font-black text-slate-900">{{ number_format($stats['pending_access']) }}</p><p class="mt-1 text-xs text-slate-500">Requests awaiting review →</p>
            </a>
            <a href="{{ route('superadmin.console.subscriptions') }}" class="rounded-xl border border-slate-200 p-4 transition hover:border-sky-300 hover:bg-sky-50/60">
                <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Payments pending</p><p class="mt-2 text-2xl font-black text-slate-900">{{ number_format($stats['pending_checkouts']) }}</p><p class="mt-1 text-xs text-slate-500">{{ number_format($stats['failed_checkouts']) }} failed checkout(s) to follow up →</p>
            </a>
            <a href="{{ route('superadmin.console.subscriptions') }}" class="rounded-xl border border-slate-200 p-4 transition hover:border-rose-300 hover:bg-rose-50/60">
                <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Agents without active plan</p><p class="mt-2 text-2xl font-black text-slate-900">{{ number_format($stats['agents_without_active_plan']) }}</p><p class="mt-1 text-xs text-slate-500">Review activation and retention →</p>
            </a>
            <a href="{{ route('superadmin.console.subscriptions') }}" class="rounded-xl border border-slate-200 p-4 transition hover:border-amber-300 hover:bg-amber-50/60">
                <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Renewals due soon</p><p class="mt-2 text-2xl font-black text-slate-900">{{ number_format($stats['expiring_soon']) }}</p><p class="mt-1 text-xs text-slate-500">See affected subscriptions →</p>
            </a>
        </div>
        @if ($stalePendingCheckouts->isNotEmpty() || $recentFailedCheckouts->isNotEmpty() || $subscriptionMetrics['capacity_overruns'] !== [])
            <div class="mt-5 grid grid-cols-1 gap-4 xl:grid-cols-3">
                @if ($stalePendingCheckouts->isNotEmpty())
                    <div class="rounded-xl border border-amber-200 bg-amber-50/70 p-4">
                        <h3 class="text-sm font-black text-amber-950">Payments pending over 24 hours</h3>
                        @foreach ($stalePendingCheckouts as $checkout)
                            <div class="mt-3 border-t border-amber-200/70 pt-3 text-xs"><p class="font-bold text-amber-950">{{ $checkout->user?->name ?? 'Agent account' }} · KSh {{ number_format((float) $checkout->amount, 2) }}</p><p class="mt-1 text-amber-900/75">{{ $checkout->package?->name ?? 'Capacity top-up' }} · started {{ $checkout->created_at?->diffForHumans() }} · {{ ucfirst($checkout->status) }}</p></div>
                        @endforeach
                    </div>
                @endif
                @if ($recentFailedCheckouts->isNotEmpty())
                    <div class="rounded-xl border border-rose-200 bg-rose-50/70 p-4">
                        <h3 class="text-sm font-black text-rose-950">Failed payments · last 30 days</h3>
                        @foreach ($recentFailedCheckouts as $checkout)
                            <div class="mt-3 border-t border-rose-200/70 pt-3 text-xs"><p class="font-bold text-rose-950">{{ $checkout->user?->name ?? 'Agent account' }} · KSh {{ number_format((float) $checkout->amount, 2) }}</p><p class="mt-1 text-rose-900/75">{{ $checkout->package?->name ?? 'Capacity top-up' }} · {{ $checkout->updated_at?->diffForHumans() }}</p></div>
                        @endforeach
                    </div>
                @endif
                @if ($subscriptionMetrics['capacity_overruns'] !== [])
                    <div class="rounded-xl border border-orange-200 bg-orange-50/70 p-4">
                        <h3 class="text-sm font-black text-orange-950">Units above paid allowance</h3>
                        @foreach (array_slice($subscriptionMetrics['capacity_overruns'], 0, 6) as $overrun)
                            <div class="mt-3 border-t border-orange-200/70 pt-3 text-xs"><p class="font-bold text-orange-950">{{ $overrun['name'] }} · {{ $overrun['package'] }}</p><p class="mt-1 text-orange-900/75">{{ number_format($overrun['units']) }} managed / {{ number_format($overrun['allowance']) }} paid · {{ number_format($overrun['units'] - $overrun['allowance']) }} over</p></div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif
    </section>

    <div class="mb-7 grid grid-cols-1 gap-5 xl:grid-cols-5">
        <section aria-labelledby="revenue-heading" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6 xl:col-span-3">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div><h2 id="revenue-heading" class="text-lg font-black text-slate-900">Subscription collections</h2><p class="mt-1 text-sm text-slate-500">Verified checkout amounts over the last six months, including capacity add-ons.</p></div>
                <a href="{{ route('superadmin.financials') }}" class="text-sm font-bold text-emerald-700 hover:underline">Revenue details →</a>
            </div>
            <div class="relative mt-5 h-64"><canvas data-superadmin-chart="collections" data-chart-labels="{{ json_encode($revenueTrend->pluck('label')->values()) }}" data-chart-values="{{ json_encode($revenueTrend->pluck('amount')->values()) }}" aria-label="Line chart of subscription collections over six months" role="img"></canvas></div>
            <p class="mt-3 text-xs text-slate-400">Cash received is separate from estimated recurring run-rate. The run-rate uses active plans, paid unit allowance and current package prices; it excludes one-time onboarding and optional usage charges.</p>
        </section>

        <section aria-labelledby="mix-heading" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6 xl:col-span-2">
            <div class="flex items-start justify-between gap-3"><div><h2 id="mix-heading" class="text-lg font-black text-slate-900">Plan mix</h2><p class="mt-1 text-sm text-slate-500">Current active subscriptions by package.</p></div><a href="{{ route('superadmin.console.packages') }}" class="text-sm font-bold text-emerald-700 hover:underline">Manage plans →</a></div>
            @if ($planDistribution->isNotEmpty())
                <div class="relative mx-auto mt-4 h-56 max-w-xs"><canvas data-superadmin-chart="plans" data-chart-labels="{{ json_encode($planDistribution->pluck('name')->values()) }}" data-chart-values="{{ json_encode($planDistribution->pluck('count')->values()) }}" aria-label="Doughnut chart of active subscriptions by plan" role="img"></canvas></div>
            @else
                <div class="mt-6 rounded-xl bg-slate-50 px-4 py-8 text-center"><p class="text-sm font-semibold text-slate-700">No active subscriptions yet</p><p class="mt-1 text-xs text-slate-500">Plan mix appears after agents are activated.</p></div>
            @endif
            <div class="mt-5 grid grid-cols-2 gap-3 border-t border-slate-100 pt-4">
                <div><p class="text-xs text-slate-500">Properties</p><p class="text-xl font-black text-slate-900">{{ number_format($stats['properties']) }}</p></div>
                <div><p class="text-xs text-slate-500">Units managed</p><p class="text-xl font-black text-slate-900">{{ number_format($stats['units']) }}</p></div>
            </div>
        </section>
    </div>

    <section aria-labelledby="growth-heading" class="mb-7 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
        <div><h2 id="growth-heading" class="text-lg font-black text-slate-900">Agent sign-ups</h2><p class="mt-1 text-sm text-slate-500">New agent accounts created each month over the last six months.</p></div>
        <div class="relative mt-5 h-56"><canvas data-superadmin-chart="growth" data-chart-labels="{{ json_encode($agentGrowth->pluck('label')->values()) }}" data-chart-values="{{ json_encode($agentGrowth->pluck('agents')->values()) }}" aria-label="Bar chart of new agent sign-ups over six months" role="img"></canvas></div>
    </section>

    <div class="grid grid-cols-1 gap-5 xl:grid-cols-2">
        <section aria-labelledby="renewals-heading" class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4"><div><h2 id="renewals-heading" class="font-black text-slate-900">Upcoming renewals</h2><p class="mt-1 text-xs text-slate-500">Active subscriptions ending within 30 days.</p></div><a href="{{ route('superadmin.console.subscriptions') }}" class="text-xs font-bold text-emerald-700 hover:underline">All subscriptions →</a></div>
            @forelse ($expiringSubscriptions as $subscription)
                <div class="flex items-center justify-between gap-3 border-b border-slate-50 px-5 py-3 last:border-0">
                    <div class="min-w-0"><p class="truncate text-sm font-bold text-slate-800">{{ $subscription->user?->name ?? 'Agent account' }}</p><p class="truncate text-xs text-slate-500">{{ $subscription->subscriptionPackage?->name ?? 'Package unavailable' }} · {{ $subscription->user?->email }}</p></div>
                    <span class="shrink-0 rounded-lg bg-amber-50 px-2.5 py-1 text-xs font-bold text-amber-800">{{ $subscription->ends_at?->format('d M Y') }}</span>
                </div>
            @empty
                <p class="px-5 py-8 text-center text-sm text-slate-500">No renewals due in the next 30 days.</p>
            @endforelse
        </section>

        <section aria-labelledby="payments-heading" class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4"><div><h2 id="payments-heading" class="font-black text-slate-900">Recent payments</h2><p class="mt-1 text-xs text-slate-500">Latest verified subscription and capacity payments.</p></div><a href="{{ route('superadmin.console.subscriptions') }}" class="text-xs font-bold text-emerald-700 hover:underline">Payment records →</a></div>
            @forelse ($recentPayments as $payment)
                <div class="flex items-center justify-between gap-3 border-b border-slate-50 px-5 py-3 last:border-0">
                    <div class="min-w-0"><p class="truncate text-sm font-bold text-slate-800">{{ $payment->user?->name ?? 'Agent account' }}</p><p class="truncate text-xs text-slate-500">{{ $payment->package?->name ?? 'Capacity top-up' }} · {{ strtoupper(str_replace('_', ' ', $payment->payment_method ?: 'payment')) }} · {{ $payment->paid_at?->diffForHumans() }}</p></div>
                    <span class="shrink-0 text-sm font-black text-emerald-800">KSh {{ number_format((float) $payment->amount, 2) }}</span>
                </div>
            @empty
                <p class="px-5 py-8 text-center text-sm text-slate-500">No verified subscription payments recorded yet.</p>
            @endforelse
        </section>

        <section aria-labelledby="activity-heading" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm xl:col-span-2 sm:p-6">
            <div class="mb-4 flex items-start justify-between gap-4"><div><h2 id="activity-heading" class="font-black text-slate-900">Platform activity</h2><p class="mt-1 text-sm text-slate-500">Recent governance and platform actions.</p></div><a href="{{ route('superadmin.audit_trail') }}" class="text-sm font-bold text-emerald-700 hover:underline">Open audit trail →</a></div>
            @forelse ($recentActivities as $activity)
                <div class="flex flex-col gap-1 border-t border-slate-100 py-3 sm:flex-row sm:items-center sm:justify-between"><p class="text-sm text-slate-700"><span class="font-bold">{{ $activity->user?->name ?? 'System' }}</span><span class="mx-2 text-slate-300">·</span><span class="font-mono text-xs">{{ $activity->action_key }}</span>@if ($activity->notes)<span class="ml-2 text-slate-500">{{ \Illuminate\Support\Str::limit((string) $activity->notes, 100) }}</span>@endif</p><span class="shrink-0 text-xs text-slate-400">{{ $activity->created_at?->diffForHumans() }}</span></div>
            @empty
                <p class="border-t border-slate-100 py-6 text-center text-sm text-slate-500">No platform activity is recorded yet.</p>
            @endforelse
        </section>
    </div>

    <p class="mt-6 text-xs text-slate-400">Platform metrics describe records in this system. Collected amounts exclude unrecorded payments, taxes, processor fees and company expenses.</p>
@endsection
