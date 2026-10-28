@php
    $topup = (array) ($smsTopup ?? []);
    $config = (array) ($topup['config'] ?? []);
    $canTopup = (bool) ($topup['can_topup'] ?? false);
    $minAmount = (float) ($config['min_amount'] ?? 10);
    $maxAmount = (float) ($config['max_amount'] ?? 50000);
    $currency = (string) ($config['currency'] ?? 'KES');
    $defaultPhone = old('phone', (string) ($topup['default_phone'] ?? ''));
    $showForm = $canTopup || (isset($errors) && $errors->hasAny(['sms_topup', 'amount', 'phone']));
    $pendingTopupId = session('sms_topup_pending_id');
    $topupFlash = session('success');
    $showPendingNotice = filled($pendingTopupId) || (is_string($topupFlash) && str_contains(strtolower($topupFlash), 'm-pesa'));
@endphp

@if ($showForm)
    <div id="sms-topup-card" class="w-full max-w-xl space-y-3">
        <div class="flex flex-wrap items-center gap-2">
            <p class="text-sm font-semibold text-slate-900 dark:text-white">Top up SMS wallet</p>
            @if ($canTopup)
                <span class="inline-flex rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-600 dark:bg-slate-700 dark:text-slate-200">
                    {{ number_format($minAmount, 0) }}–{{ number_format($maxAmount, 0) }} {{ $currency }}
                </span>
            @endif
        </div>

        @if ($canTopup)
            <form
                method="post"
                action="{{ route('property.communications.sms_topup', absolute: false) }}"
                class="space-y-3"
                data-turbo="false"
                x-data="{ submitting: false }"
                @submit="submitting = true"
            >
                @csrf
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-300">M-Pesa phone</label>
                    <input
                        type="text"
                        name="phone"
                        value="{{ $defaultPhone }}"
                        required
                        placeholder="07XXXXXXXX"
                        class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-gray-900"
                    />
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-300">Amount ({{ $currency }})</label>
                    <input
                        type="number"
                        name="amount"
                        value="{{ old('amount') }}"
                        min="{{ $minAmount }}"
                        max="{{ $maxAmount }}"
                        step="1"
                        required
                        placeholder="{{ number_format($minAmount, 0) }}"
                        class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-gray-900"
                    />
                </div>
                <button
                    type="submit"
                    class="w-full rounded-xl bg-teal-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-teal-700 disabled:cursor-not-allowed disabled:opacity-60"
                    :disabled="submitting"
                    data-swal-confirm="Send M-Pesa STK push for this SMS top-up?"
                >
                    <span x-show="!submitting">Send STK push</span>
                    <span x-show="submitting">Processing STK request…</span>
                </button>

                @if ($showPendingNotice)
                    <p class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900 dark:border-amber-900/40 dark:bg-amber-950/30 dark:text-amber-100">
                        @if ($pendingTopupId)
                            STK sent. Complete payment on your phone, then refresh the SMS balance.
                        @elseif (is_string($topupFlash))
                            {{ $topupFlash }}
                        @endif
                    </p>
                @endif
            </form>
            @error('sms_topup')<p class="text-xs text-rose-700 dark:text-rose-300">{{ $message }}</p>@enderror
            @error('amount')<p class="text-xs text-rose-700 dark:text-rose-300">{{ $message }}</p>@enderror
            @error('phone')<p class="text-xs text-rose-700 dark:text-rose-300">{{ $message }}</p>@enderror
        @else
            <p class="text-xs text-amber-800 dark:text-amber-200">
                {{ $config['error'] ?? 'SMS top-up is unavailable.' }}
            </p>
        @endif
    </div>
@endif
