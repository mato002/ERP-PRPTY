@php($title = 'Subscription payment gateways — Super Admin')
@extends('layouts.superadmin', ['title' => $title])

@section('content')
<div class="mx-auto max-w-5xl space-y-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div><h1 class="text-2xl font-black tracking-tight text-slate-900">Subscription payment gateways</h1><p class="mt-1 text-sm text-slate-600">Choose the online provider used for new subscriptions and renewals. Manual cash, M-Pesa receipt, and bank-transfer recording remains available to Super Admins.</p></div>
        <a href="{{ route('superadmin.console.subscriptions') }}" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700">Subscription ledger</a>
    </div>
    @if(session('success'))<div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ $errors->first() }}</div>@endif

    <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <h2 class="text-lg font-bold text-slate-900">Select active online gateway</h2>
        <p class="mt-1 text-sm text-slate-600">Only providers with a working adapter and detected credentials can be selected. Switching affects newly created checkouts; open checkouts keep their original provider.</p>
        <form method="POST" action="{{ route('superadmin.console.payment_gateways.update') }}" class="mt-5 space-y-3">@csrf
            @foreach(['daraja', 'paystack', 'pesapal', 'intasend', 'flutterwave', 'tingg', 'dpo'] as $key)
                @php($provider = $catalog[$key])
                <label class="flex cursor-pointer items-start gap-3 rounded-xl border p-4 {{ $selectedGateway === $key ? 'border-emerald-400 bg-emerald-50/50' : 'border-slate-200' }}">
                    <input type="radio" name="gateway" value="{{ $key }}" @checked($selectedGateway === $key) @disabled(!$provider['configured']) class="mt-1">
                    <span class="min-w-0 flex-1"><span class="block font-bold text-slate-900">{{ $provider['label'] }} @if($selectedGateway === $key)<span class="ml-2 rounded-full bg-emerald-100 px-2 py-0.5 text-xs text-emerald-800">Active</span>@endif</span><span class="mt-1 block text-sm text-slate-600">{{ $provider['detail'] }}</span></span>
                    <span class="rounded-full px-2.5 py-1 text-xs font-bold {{ $provider['configured'] ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">{{ $provider['configured'] ? 'Ready' : 'Needs setup' }}</span>
                </label>
            @endforeach
            <button class="rounded-xl bg-indigo-600 px-5 py-2.5 text-sm font-bold text-white">Save active gateway</button>
        </form>
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <h2 class="font-bold text-sky-950">Hosted gateway callback endpoints</h2>
        <p class="mt-2 text-sm text-sky-900">Register the matching HTTPS webhook URL in each provider dashboard. Provider secrets stay in server environment configuration.</p>
        <div class="mt-3 grid gap-2 sm:grid-cols-2">@foreach(['pesapal','intasend','flutterwave','tingg','dpo'] as $key)<code class="block break-all rounded-lg bg-white px-3 py-2 text-xs text-slate-800">{{ $key }}: {{ route('webhooks.subscription_gateway', ['provider' => $key]) }}</code>@endforeach</div>
    </section>

    <section class="rounded-2xl border border-sky-200 bg-sky-50 p-6">
        <h2 class="font-bold text-sky-950">Daraja callback setup</h2>
        <p class="mt-2 text-sm text-sky-900">Use this public HTTPS endpoint in the Daraja STK callback configuration:</p>
        <code class="mt-2 block break-all rounded-lg bg-white px-3 py-2 text-sm text-slate-800">{{ url('/webhooks/mpesa/stk-callback') }}</code>
        <p class="mt-2 text-xs text-sky-900">Provider credentials and sandbox/production mode are set in the server environment. Test each provider’s callback with its sandbox before switching production traffic.</p>
    </section>
</div>
@endsection
