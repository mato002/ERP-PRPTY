@php
    $statusUser = auth()->user();
    $workspaceStatusText = $companyName !== ''
        ? $companyName
        : ($statusUser?->isSelfManagedLandlordWorkspace() ? 'Your property workspace' : 'Property management workspace');
    if ($statusUser && $statusUser->property_portal_role === 'agent' && \Illuminate\Support\Facades\Schema::hasTable('agent_subscriptions')) {
        $ownerId = $statusUser->subscriptionOwnerId();
        $activePlan = \App\Models\AgentSubscription::query()
            ->active()
            ->forUser($ownerId)
            ->with('subscriptionPackage')
            ->orderByDesc('ends_at')
            ->first();
        if ($activePlan?->subscriptionPackage) {
            $allowance = null;
            if (\Illuminate\Support\Facades\Schema::hasTable('subscription_usage')) {
                $allowance = \Illuminate\Support\Facades\DB::table('subscription_usage')
                    ->where('agent_subscription_id', $activePlan->id)
                    ->where('metric', 'rentable_units')
                    ->orderByDesc('period_end')
                    ->value('quantity');
            }
            if ($allowance === null && $activePlan->payment_reference && \Illuminate\Support\Facades\Schema::hasTable('agent_subscription_checkouts')) {
                $allowance = \App\Models\AgentSubscriptionCheckout::query()
                    ->where('user_id', $ownerId)
                    ->where('paystack_reference', $activePlan->payment_reference)
                    ->where('status', 'paid')
                    ->value('units_count');
            }
            $allowance ??= $activePlan->subscriptionPackage->included_units ?? $activePlan->subscriptionPackage->max_units;
            $workspaceStatusText = $activePlan->subscriptionPackage->name;
            if ((int) $allowance > 0) {
                $workspaceStatusText .= ' · '.number_format((int) $allowance).' '.\Illuminate\Support\Str::plural('unit', (int) $allowance);
            }
        }
    }
@endphp
<span class="property-collapse-text relative z-10 flex flex-col gap-0.5 text-[11px]" title="{{ $workspaceStatusText }}">
    <span class="inline-flex items-center gap-1.5 font-semibold text-emerald-200"><span class="h-1.5 w-1.5 rounded-full bg-emerald-300 shadow-[0_0_8px_rgba(110,231,183,.9)]"></span>Active</span>
    <span class="truncate text-white/85">{{ $workspaceStatusText }}</span>
    <a href="{{ route('property.billing') }}" class="text-[10px] font-bold text-emerald-200 underline">Billing &amp; Plan</a>
</span>
