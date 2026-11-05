<div class="py-6">
    <div class="mx-auto max-w-6xl space-y-5 sm:px-6 lg:px-8">
        {{-- Account summary --}}
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-sm">
                <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-500">Role</p>
                <p class="mt-1 text-base font-semibold text-[#0f2744]">{{ $roleLabel ?? 'User' }}</p>
            </div>
            <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-sm">
                <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-500">Email status</p>
                <p class="mt-1 text-base font-semibold {{ !empty($user?->email_verified_at) ? 'text-emerald-700' : 'text-amber-700' }}">
                    {{ !empty($user?->email_verified_at) ? 'Verified' : 'Unverified' }}
                </p>
                @if (!empty($user?->email_verified_at))
                    <p class="mt-0.5 text-xs text-slate-500">{{ optional($user->email_verified_at)->format('M j, Y') }}</p>
                @endif
            </div>
            <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-sm">
                <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-500">Active devices</p>
                <p class="mt-1 text-base font-semibold text-[#0f2744]">{{ isset($activeDevices) ? $activeDevices->count() : 0 }}</p>
            </div>
        </div>

        <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-2">
            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                @include('profile.partials.update-profile-information-form')
            </div>
            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                @include('profile.partials.update-password-form')
            </div>
        </div>

        <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-2">
            <section class="rounded-xl border border-slate-200 bg-white px-5 py-5 shadow-sm" aria-labelledby="profile-security-heading">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 id="profile-security-heading" class="text-lg font-bold text-[#0f2744]">Sign-in security</h2>
                        <p class="mt-1 text-sm text-slate-500">Manage authenticator MFA and recovery codes.</p>
                    </div>
                    <a href="{{ route('security.mfa.setup') }}" data-turbo-frame="_top" class="inline-flex items-center justify-center rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-800">
                        {{ $user->mfa_enabled_at ? 'Manage MFA' : 'Set up MFA' }}
                    </a>
                </div>
            </section>

            <div class="rounded-xl border border-red-200 bg-white p-5 shadow-sm sm:p-6">
                @include('profile.partials.delete-user-form')
            </div>
        </div>

        @if (($activeSystem ?? null) === 'property' && ($user->property_portal_role ?? null) === 'agent')
            @php
                $subscriptionIsCurrent = $currentSubscription && $currentSubscription->isActive();
                $subscriptionCheckoutUrl = $latestCheckout
                    ? \Illuminate\Support\Facades\URL::signedRoute('platform.checkout.status', ['checkout' => $latestCheckout->id])
                    : null;
                $renewalUrl = route('subscription.required', array_filter([
                    'package_id' => $currentSubscription?->subscription_package_id ?? $latestCheckout?->subscription_package_id,
                    'units' => max(1, (int) ($unitCapacity['allowed'] ?? $subscriptionCheckout?->units_count ?? $latestCheckout?->units_count ?? $unitCapacity['used'] ?? 1)),
                    'billing_term' => $subscriptionCheckout?->billing_term,
                ], fn ($value) => $value !== null));
            @endphp
            <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm" aria-labelledby="profile-subscription-heading">
                <div class="flex flex-col gap-4 border-b border-slate-100 px-5 py-5 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                    <div>
                        <div class="flex flex-wrap items-center gap-3">
                            <h2 id="profile-subscription-heading" class="text-lg font-bold text-[#0f2744]">Property subscription</h2>
                            @if ($subscriptionIsCurrent)
                                <span class="rounded-full bg-emerald-50 px-3 py-1 text-xs font-bold text-emerald-700 ring-1 ring-emerald-200">Active</span>
                            @elseif ($currentSubscription)
                                <span class="rounded-full bg-amber-50 px-3 py-1 text-xs font-bold text-amber-700 ring-1 ring-amber-200">{{ ucfirst($currentSubscription->status) }}</span>
                            @elseif ($latestCheckout && in_array($latestCheckout->status, ['pending', 'initiating'], true))
                                <span class="rounded-full bg-amber-50 px-3 py-1 text-xs font-bold text-amber-700 ring-1 ring-amber-200">Payment pending</span>
                            @else
                                <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-600">No active plan</span>
                            @endif
                        </div>
                <p class="mt-1 text-sm text-slate-500">{{ ($subscriptionManagedByWorkspace ?? false) ? 'Your employee login is covered by the workspace owner’s plan.' : 'Plan access, renewal date, and payment status.' }}</p>
                    </div>
                    @if ($subscriptionManagedByWorkspace ?? false)
                        <span class="text-sm font-semibold text-slate-600">Managed by workspace owner</span>
                    @elseif ($latestCheckout && in_array($latestCheckout->status, ['pending', 'initiating', 'failed'], true) && $subscriptionCheckoutUrl)
                        <a href="{{ $subscriptionCheckoutUrl }}" data-turbo-frame="_top" class="inline-flex items-center justify-center rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-800">{{ in_array($latestCheckout->status, ['pending', 'initiating'], true) ? 'Continue payment' : 'Retry payment' }}</a>
                    @else
                        <a href="{{ $renewalUrl }}" data-turbo-frame="_top" class="inline-flex items-center justify-center rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-800">{{ $subscriptionIsCurrent ? 'Renew or change plan' : 'Choose a plan' }}</a>
                    @endif
                </div>

                <div class="grid gap-4 px-5 py-5 sm:grid-cols-2 {{ ($subscriptionManagedByWorkspace ?? false) ? 'lg:grid-cols-4' : 'lg:grid-cols-5' }} sm:px-6">
                    <div>
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Current plan</p>
                        <p class="mt-1 text-sm font-semibold text-slate-900">{{ $currentSubscription?->subscriptionPackage?->name ?? ($latestCheckout?->package?->name ?? 'Not subscribed') }}</p>
                    </div>
                    <div>
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Units in use</p>
                        <p class="mt-1 text-sm font-semibold text-slate-900">{{ $unitCapacity['used'] ?? '—' }}</p>
                    </div>
                    <div>
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Paid capacity</p>
                        <p class="mt-1 text-sm font-semibold text-slate-900">
                            @if (($unitCapacity['allowed'] ?? null) !== null)
                                {{ $unitCapacity['allowed'] }} total · {{ max(0, (int) $unitCapacity['allowed'] - (int) ($unitCapacity['used'] ?? 0)) }} available
                            @else
                                —
                            @endif
                        </p>
                    </div>
                    <div>
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Access through</p>
                        <p class="mt-1 text-sm font-semibold text-slate-900">{{ $currentSubscription?->ends_at?->format('M j, Y') ?? '—' }}</p>
                    </div>
                    @unless ($subscriptionManagedByWorkspace ?? false)
                        <div>
                            <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Last payment</p>
                            <p class="mt-1 text-sm font-semibold text-slate-900">
                                @if ($currentSubscription)
                                    KES {{ number_format((float) $currentSubscription->price_paid, 2) }}
                                @elseif ($latestCheckout)
                                    KES {{ number_format((float) $latestCheckout->amount, 2) }} · {{ ucfirst($latestCheckout->status) }}
                                @else
                                    —
                                @endif
                            </p>
                        </div>
                    @endunless
                </div>
                @if ($subscriptionIsCurrent)
                    <div class="border-t border-slate-100 bg-slate-50 px-5 py-3 text-xs text-slate-600 sm:px-6">{{ ($subscriptionManagedByWorkspace ?? false) ? 'Subscription changes and payments are managed by the workspace owner.' : 'Renewals are paid manually. If you renew before the access-through date, the next plan starts when your current plan ends.' }}</div>
                @endif
            </section>

            @unless ($subscriptionManagedByWorkspace ?? false)
            <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm" aria-labelledby="profile-billing-history-heading">
                <div class="border-b border-slate-100 px-5 py-4 sm:px-6">
                    <h2 id="profile-billing-history-heading" class="text-lg font-bold text-[#0f2744]">Subscription billing history</h2>
                    <p class="mt-1 text-sm text-slate-500">Confirmed subscription payments and downloadable receipts.</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-[10px] font-semibold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-5 py-3">Date</th>
                                <th class="px-5 py-3">Receipt / reference</th>
                                <th class="px-5 py-3">Method</th>
                                <th class="px-5 py-3 text-right">Amount</th>
                                <th class="px-5 py-3 text-right">Receipt</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($billingHistory as $payment)
                                <tr>
                                    <td class="whitespace-nowrap px-5 py-3 text-slate-700">{{ $payment->paid_at ? \Carbon\Carbon::parse($payment->paid_at)->format('M j, Y') : '—' }}</td>
                                    <td class="px-5 py-3 font-medium text-slate-900">{{ $payment->receipt_number ?: ($payment->payment_reference ?: '—') }}</td>
                                    <td class="px-5 py-3 capitalize text-slate-600">{{ str_replace('_', ' ', (string) $payment->payment_method) }}</td>
                                    <td class="whitespace-nowrap px-5 py-3 text-right font-semibold text-slate-900">{{ $payment->currency ?? 'KES' }} {{ number_format((float) $payment->amount, 2) }}</td>
                                    <td class="whitespace-nowrap px-5 py-3 text-right">
                                        <a href="{{ route('profile.billing.receipt', ['source' => $payment->source, 'id' => $payment->source_id]) }}" data-turbo-frame="_top" class="font-semibold text-emerald-700 hover:underline">Download PDF</a>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-5 py-8 text-center text-sm text-slate-500">No confirmed subscription payments yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($billingHistory->hasPages())
                    <div class="border-t border-slate-100 px-5 py-3 sm:px-6">{{ $billingHistory->links() }}</div>
                @endif
            </section>
            @endunless
        @endif

        <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-base font-bold text-[#0f2744]">Active devices</h2>
                    <p class="mt-0.5 text-sm text-slate-500">Review signed-in sessions and revoke unknown devices.</p>
                </div>
                <form method="post" action="{{ route('profile.devices.others.destroy') }}" class="inline" data-swal-confirm="Sign out all other devices?">
                    @csrf
                    @method('delete')
                    <button type="submit" class="rounded-md border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Sign out other devices</button>
                </form>
            </div>

            <div class="mt-4 overflow-hidden rounded-lg border border-slate-200">
                <div class="md:hidden divide-y divide-slate-100">
                    @forelse (($activeDevices ?? collect()) as $device)
                        <div class="p-4">
                            <div class="text-sm font-medium text-slate-900 break-words">{{ $device->user_agent }}</div>
                            @if ($device->is_current)
                                <span class="mt-2 inline-flex rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-emerald-700 ring-1 ring-emerald-200">Current</span>
                            @endif
                            <div class="mt-2 space-y-0.5 text-xs text-slate-600">
                                <p><span class="font-medium text-slate-700">IP:</span> {{ $device->ip }}</p>
                                <p><span class="font-medium text-slate-700">Last active:</span> {{ $device->last_seen > 0 ? \Carbon\Carbon::createFromTimestamp($device->last_seen)->diffForHumans() : 'Unknown' }}</p>
                            </div>
                            <div class="mt-2">
                                @if (! $device->is_current)
                                    <form method="post" action="{{ route('profile.devices.destroy', $device->id) }}" class="inline" data-swal-confirm="Remove this active device session?">
                                        @csrf
                                        @method('delete')
                                        <button type="submit" class="text-xs font-semibold text-red-700 hover:underline">Remove</button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    @empty
                        <div class="px-4 py-8 text-center text-sm text-slate-500">No active device sessions found.</div>
                    @endforelse
                </div>

                <div class="hidden md:block overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-[10px] font-semibold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-4 py-2.5">Device</th>
                                <th class="px-4 py-2.5">IP address</th>
                                <th class="px-4 py-2.5">Last active</th>
                                <th class="px-4 py-2.5 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 bg-white">
                            @forelse (($activeDevices ?? collect()) as $device)
                                <tr class="hover:bg-slate-50/50">
                                    <td class="px-4 py-2.5 text-slate-700">
                                        <div class="font-medium text-slate-900">{{ $device->user_agent }}</div>
                                        @if ($device->is_current)
                                            <span class="mt-1 inline-flex rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-emerald-700 ring-1 ring-emerald-200">Current</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-2.5 text-slate-600">{{ $device->ip }}</td>
                                    <td class="px-4 py-2.5 text-slate-600">
                                        {{ $device->last_seen > 0 ? \Carbon\Carbon::createFromTimestamp($device->last_seen)->diffForHumans() : 'Unknown' }}
                                    </td>
                                    <td class="px-4 py-2.5 text-right">
                                        @if (! $device->is_current)
                                            <form method="post" action="{{ route('profile.devices.destroy', $device->id) }}" class="inline" data-swal-confirm="Remove this active device session?">
                                                @csrf
                                                @method('delete')
                                                <button type="submit" class="text-xs font-semibold text-red-700 hover:underline">Remove</button>
                                            </form>
                                        @else
                                            <span class="text-xs text-slate-400">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="px-4 py-8 text-center text-sm text-slate-500">No active device sessions found.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    </div>
</div>
