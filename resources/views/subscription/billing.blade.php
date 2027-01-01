<x-property-layout>
    <x-slot name="header">Billing &amp; Plan</x-slot>
<div class="mx-auto max-w-6xl space-y-6 px-4 py-6">
    <header><p class="text-sm font-semibold text-indigo-700">Workspace settings</p><h1 class="text-3xl font-bold text-slate-900">Billing &amp; Plan</h1><p class="mt-2 text-slate-600">Manage your workspace subscription and pay securely with {{ $paymentGateway === 'daraja' ? 'M-Pesa STK Push' : strtoupper($paymentGateway) }}.</p></header>
    @if(session('error'))<div role="alert" class="rounded-lg bg-rose-50 p-3 text-rose-800">{{ session('error') }}</div>@endif
    @if($errors->any())<div role="alert" class="rounded-lg bg-rose-50 p-3 text-rose-800">{{ $errors->first() }}</div>@endif
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"><h2 class="text-lg font-bold">Current subscription</h2>
        @if($subscription)<p class="mt-2 text-slate-700"><strong>{{ $subscription->subscriptionPackage?->name ?? 'Plan' }}</strong> · {{ ucfirst($subscription->status) }} · {{ $subscription->starts_at?->format('d M Y') }} to {{ $subscription->ends_at?->format('d M Y') }} · KSH {{ number_format((float)$subscription->price_paid, 2) }}</p>@else<p class="mt-2 text-slate-600">No plan is active for this workspace.</p>@endif
    </section>
    @if($isWorkspaceStaff)<p class="rounded-xl bg-slate-100 p-4 text-slate-700">Your workspace owner manages billing. Contact them to renew or change plans.</p>@else
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"><h2 class="text-lg font-bold">Choose a plan</h2><form method="post" action="{{ route('platform.checkout.resume') }}" class="mt-4 grid gap-4 md:grid-cols-2">@csrf
        <label class="grid gap-1 text-sm font-semibold">Package<select name="package_id" required class="rounded-lg border-slate-300">@foreach($packages as $package)<option value="{{ $package->id }}" @selected($currentUnits >= (int) $package->min_units && ($package->max_units === null || $currentUnits <= (int) $package->max_units))>{{ $package->name }} · {{ $package->unit_range }} · KSH {{ number_format((float)$package->monthly_price_ksh) }}/month</option>@endforeach</select></label>
        <label class="grid gap-1 text-sm font-semibold">Units covered<input name="units" type="number" min="1" max="10000" value="{{ old('units', max(1, (int) $currentUnits)) }}" required class="rounded-lg border-slate-300"></label>
        <label class="grid gap-1 text-sm font-semibold">Billing term<select name="billing_term" class="rounded-lg border-slate-300"><option value="monthly">Monthly</option><option value="annual">Annual</option></select></label>
        @if(in_array($paymentGateway, ['daraja','tingg'], true))<label class="grid gap-1 text-sm font-semibold">M-Pesa phone<input name="phone" type="tel" required placeholder="07xx xxx xxx" class="rounded-lg border-slate-300"></label>@endif
        <div class="md:col-span-2"><button class="rounded-lg bg-indigo-600 px-5 py-3 font-bold text-white">{{ $paymentGateway === 'daraja' ? 'Pay with M-Pesa STK' : 'Continue to payment' }}</button><p class="mt-2 text-xs text-slate-500">Your plan activates automatically after the payment provider confirms payment.</p></div>
    </form></section>@endif
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"><h2 class="text-lg font-bold">Recent billing activity</h2><div class="mt-3 divide-y">@forelse($checkouts as $checkout)<div class="flex justify-between gap-3 py-3 text-sm"><span>{{ $checkout->created_at?->format('d M Y H:i') }} · {{ $checkout->package?->name ?? 'Plan checkout' }}</span><strong>{{ ucfirst($checkout->status) }} · KSH {{ number_format((float)$checkout->amount, 2) }}</strong></div>@empty<p class="py-3 text-slate-500">No billing activity yet.</p>@endforelse</div></section>
</div>
</x-property-layout>
