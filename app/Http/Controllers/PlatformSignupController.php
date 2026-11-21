<?php

namespace App\Http\Controllers;

use App\Models\AgentSubscriptionCheckout;
use App\Models\AgentSubscription;
use App\Models\PropertyPortalSetting;
use App\Models\SubscriptionPackage;
use App\Models\User;
use App\Models\UserModuleAccess;
use App\Services\Payments\PaystackSubscriptionService;
use App\Support\Property\PropertyWorkspaceBranding;
use App\Services\Subscriptions\HybridPricing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PlatformSignupController extends Controller
{
    public function pricing(): View
    {
        return view('platform.pricing', [
            'packages' => SubscriptionPackage::query()->active()->ordered()->get(),
            'siteContent' => \App\Support\Property\PlatformWebsiteContent::all(),
        ]);
    }

    public function create(?SubscriptionPackage $package = null): View
    {
        abort_if($package && ! $package->is_active, 404);
        return view('platform.signup', ['package' => $package]);
    }

    public function store(Request $request, PaystackSubscriptionService $paystack): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'company_name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', \Illuminate\Validation\Rules\Password::defaults(), 'confirmed'],
            'package_id' => ['required', 'integer', 'exists:subscription_packages,id'],
            'billing_term' => ['required', 'in:monthly,annual'],
            'units' => ['required', 'integer', 'min:1'],
            'onboarding' => ['nullable', 'boolean'],
        ]);
        $package = SubscriptionPackage::query()->active()->findOrFail($data['package_id']);
        if ($data['billing_term'] === 'annual' && $package->annual_price_ksh === null) {
            throw ValidationException::withMessages(['billing_term' => 'Annual pricing for this package is negotiated. Contact the platform team for a quote.']);
        }
        $quote = app(HybridPricing::class)->quote($package, (int) $data['units'], $data['billing_term'], (bool) ($data['onboarding'] ?? false));
        $amount = $quote['first_payment'];
        if ($amount <= 0) {
            throw ValidationException::withMessages(['package_id' => 'This package does not have a valid price for the selected billing term.']);
        }
        if (! $paystack->isConfigured()) {
            throw ValidationException::withMessages(['payment' => 'Secure checkout is temporarily unavailable. Please contact the platform team.']);
        }

        $user = DB::transaction(function () use ($data, $package, $amount): User {
            $user = User::create([
                'name' => $data['name'], 'email' => $data['email'],
                'password' => Hash::make($data['password']), 'property_portal_role' => 'agent',
            ]);
            UserModuleAccess::query()->updateOrCreate(
                ['user_id' => $user->id, 'module' => 'property'],
                ['status' => UserModuleAccess::STATUS_APPROVED, 'approved_at' => now()]
            );
            $slug = Str::slug($data['company_name']).'-'.$user->id;
            $mainHost = PropertyWorkspaceBranding::normalizePublicHost((string) parse_url((string) config('app.url'), PHP_URL_HOST));
            if ($mainHost !== '') {
                PropertyPortalSetting::query()->updateOrCreate(['agent_user_id' => $user->id, 'key' => 'public_website_domain'], ['value' => $slug.'.'.$mainHost]);
            }
            PropertyPortalSetting::query()->updateOrCreate(['agent_user_id' => $user->id, 'key' => 'company_name'], ['value' => $data['company_name']]);

            return $user;
        });

        $checkout = AgentSubscriptionCheckout::query()->create([
            'user_id' => $user->id, 'subscription_package_id' => $package->id,
            'billing_term' => $data['billing_term'], 'payment_method' => 'paystack',
            'amount' => $amount, 'units_count' => (int) $data['units'],
            'status' => 'initiating',
            'meta' => ['pricing_snapshot' => $quote + ['package_name' => $package->name, 'package_id' => $package->id, 'billing_term' => $data['billing_term'], 'quoted_at' => now()->toIso8601String()]],
        ]);
        $result = $paystack->initialize($checkout);
        if (! $result['ok'] || ! $result['reference'] || ! $result['url']) {
            $checkout->update(['status' => 'failed', 'meta' => ['initialization_error' => $result['message'], 'gateway' => $result['body'], 'pricing_snapshot' => $checkout->meta['pricing_snapshot'] ?? null]]);
            Auth::login($user);
            return redirect(URL::signedRoute('platform.checkout.status', ['checkout' => $checkout->id]))
                ->with('error', 'We could not start secure checkout. Please try again or contact support.');
        }
        $checkout->update([
            'status' => 'pending', 'paystack_reference' => $result['reference'],
            'meta' => ['authorization_url' => $result['url'], 'access_code' => $result['access_code'], 'pricing_snapshot' => $quote + ['package_name' => $package->name, 'package_id' => $package->id, 'billing_term' => $data['billing_term'], 'quoted_at' => now()->toIso8601String()]],
        ]);
        Auth::login($user);

        return redirect(URL::signedRoute('platform.checkout.status', ['checkout' => $checkout->id]));
    }

    public function status(Request $request, AgentSubscriptionCheckout $checkout): View|\Illuminate\Http\JsonResponse
    {
        abort_unless(! $request->user() || $request->user()->id === $checkout->user_id, 403);

        if ($request->expectsJson()) {
            return response()->json(['status' => strtolower(trim((string) $checkout->status))]);
        }

        $checkout->load('package');
        $authorizationUrl = data_get($checkout->meta, 'authorization_url');
        $accessCode = data_get($checkout->meta, 'access_code');

        return view('platform.checkout', [
            'checkout' => $checkout,
            'checkoutStatus' => strtolower(trim((string) $checkout->status)),
            'authorizationUrl' => is_string($authorizationUrl) && str_starts_with($authorizationUrl, 'https://checkout.paystack.com/') ? $authorizationUrl : null,
            'accessCode' => is_string($accessCode) ? $accessCode : null,
            'retryUrl' => URL::signedRoute('platform.checkout.retry', ['checkout' => $checkout->id]),
        ]);
    }

    public function resume(Request $request, PaystackSubscriptionService $paystack): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && $user->property_portal_role === 'agent', 403);
        abort_if($user->isScopedStaffLogin(), 403, 'Workspace employees use their employer’s subscription.');

        $data = $request->validate([
            'package_id' => ['required', 'integer', 'exists:subscription_packages,id'],
            'billing_term' => ['required', 'in:monthly,annual'],
            'units' => ['required', 'integer', 'min:1'],
            'onboarding' => ['nullable', 'boolean'],
        ]);
        $package = SubscriptionPackage::query()->active()->findOrFail($data['package_id']);
        if ($data['billing_term'] === 'annual' && $package->annual_price_ksh === null) {
            throw ValidationException::withMessages(['billing_term' => 'Annual pricing for this package is negotiated. Contact the platform team for a quote.']);
        }
        if (! $paystack->isConfigured()) {
            throw ValidationException::withMessages(['payment' => 'Secure checkout is temporarily unavailable. Please contact the platform team.']);
        }

        $quote = app(HybridPricing::class)->quote($package, (int) $data['units'], $data['billing_term'], (bool) ($data['onboarding'] ?? false));
        $amount = $quote['first_payment'];
        if ($amount <= 0) {
            throw ValidationException::withMessages(['package_id' => 'This package does not have a valid price for the selected billing term.']);
        }

        $checkout = AgentSubscriptionCheckout::query()->create([
            'user_id' => $user->id,
            'subscription_package_id' => $package->id,
            'billing_term' => $data['billing_term'],
            'payment_method' => 'paystack',
            'amount' => $amount,
            'units_count' => (int) $data['units'],
            'status' => 'initiating',
            'meta' => ['pricing_snapshot' => $quote + ['package_name' => $package->name, 'package_id' => $package->id, 'billing_term' => $data['billing_term'], 'quoted_at' => now()->toIso8601String()]],
        ]);
        $result = $paystack->initialize($checkout);
        if (! $result['ok'] || ! $result['reference'] || ! $result['url']) {
            $checkout->update(['status' => 'failed', 'meta' => ['initialization_error' => $result['message'], 'gateway' => $result['body'], 'pricing_snapshot' => $checkout->meta['pricing_snapshot'] ?? null]]);

            return redirect(URL::signedRoute('platform.checkout.status', ['checkout' => $checkout->id]))
                ->with('error', 'We could not start secure checkout. Please retry or contact support.');
        }

        $checkout->update([
            'status' => 'pending',
            'paystack_reference' => $result['reference'],
            'meta' => ['authorization_url' => $result['url'], 'access_code' => $result['access_code'], 'pricing_snapshot' => $quote + ['package_name' => $package->name, 'package_id' => $package->id, 'billing_term' => $data['billing_term'], 'quoted_at' => now()->toIso8601String()]],
        ]);

        return redirect(URL::signedRoute('platform.checkout.status', ['checkout' => $checkout->id]));
    }

    public function capacityPage(Request $request): View
    {
        $user = $request->user();
        abort_unless($user && $user->property_portal_role === 'agent', 403);
        abort_if($user->isScopedStaffLogin(), 403, 'Workspace employees cannot purchase unit capacity for a workspace.');
        $subscription = AgentSubscription::query()->with('subscriptionPackage')
            ->active()->forUser($user->subscriptionOwnerId())->orderByDesc('ends_at')->firstOrFail();
        $allowance = $this->paidUnitAllowance($subscription);
        $currentUnits = Schema::hasTable('properties') && Schema::hasTable('property_units')
            ? DB::table('property_units')->join('properties', 'properties.id', '=', 'property_units.property_id')->where('properties.agent_user_id', $user->subscriptionOwnerId())->count()
            : 0;
        $billingTerm = $this->subscriptionBillingTerm($subscription);
        $remainingDays = max(1, now()->startOfDay()->diffInDays($subscription->ends_at->copy()->startOfDay()) + 1);
        $periodDays = max(1, $subscription->starts_at->copy()->startOfDay()->diffInDays($subscription->ends_at->copy()->startOfDay()) + 1);

        return view('subscription.capacity', [
            'subscription' => $subscription,
            'allowance' => $allowance,
            'currentUnits' => $currentUnits,
            'billingTerm' => $billingTerm,
            'remainingDays' => $remainingDays,
            'periodDays' => $periodDays,
            'extraUnitRate' => (float) ($subscription->subscriptionPackage?->extra_unit_price_ksh ?? 0),
        ]);
    }

    public function checkoutCapacity(Request $request, PaystackSubscriptionService $paystack): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && $user->property_portal_role === 'agent', 403);
        abort_if($user->isScopedStaffLogin(), 403, 'Workspace employees cannot purchase unit capacity for a workspace.');
        $data = $request->validate(['additional_units' => ['required', 'integer', 'min:1', 'max:10000']]);
        if (! Schema::hasTable('agent_subscription_checkouts') || ! Schema::hasTable('subscription_usage')) {
            throw ValidationException::withMessages(['additional_units' => 'Billing is not ready for unit top-ups. Contact the platform team.']);
        }
        $subscription = AgentSubscription::query()->with('subscriptionPackage')
            ->active()->forUser($user->subscriptionOwnerId())->orderByDesc('ends_at')->firstOrFail();
        if (! $paystack->isConfigured()) {
            throw ValidationException::withMessages(['payment' => 'Secure checkout is temporarily unavailable. Please contact the platform team.']);
        }
        $allowance = $this->paidUnitAllowance($subscription);
        $package = $subscription->subscriptionPackage;
        $rate = (float) ($package?->extra_unit_price_ksh ?? 0);
        if ($rate <= 0) {
            throw ValidationException::withMessages(['additional_units' => 'Your current package has no additional-unit rate. Contact the platform team to arrange more capacity.']);
        }

        $periodStart = $subscription->starts_at->copy()->startOfDay();
        $periodEnd = $subscription->ends_at->copy()->startOfDay();
        $remainingDays = max(1, now()->startOfDay()->diffInDays($periodEnd) + 1);
        $periodDays = max(1, $periodStart->diffInDays($periodEnd) + 1);
        $billingTerm = $this->subscriptionBillingTerm($subscription);
        $billingFactor = $billingTerm === 'annual' ? 10 : 1;
        $amount = max(1.0, round($rate * (int) $data['additional_units'] * $billingFactor * $remainingDays / $periodDays, 2));
        $currentUnits = Schema::hasTable('properties') && Schema::hasTable('property_units')
            ? DB::table('property_units')->join('properties', 'properties.id', '=', 'property_units.property_id')->where('properties.agent_user_id', $user->id)->count()
            : 0;
        $newAllowance = $allowance + (int) $data['additional_units'];
        $meta = [
            'purchase_type' => 'unit_capacity_topup',
            'unit_capacity_topup' => [
                'subscription_id' => $subscription->id,
                'previous_allowance' => $allowance,
                'additional_units' => (int) $data['additional_units'],
                'new_allowance' => $newAllowance,
                'current_units_at_purchase' => $currentUnits,
                'period_start' => $periodStart->toDateString(),
                'period_end' => $periodEnd->toDateString(),
                'remaining_days' => $remainingDays,
                'period_days' => $periodDays,
                'extra_unit_rate_ksh' => $rate,
                'billing_factor' => $billingFactor,
                'quoted_at' => now()->toIso8601String(),
            ],
        ];
        $checkout = AgentSubscriptionCheckout::query()->create([
            'user_id' => $user->id,
            'subscription_package_id' => $package->id,
            'billing_term' => $billingTerm,
            'payment_method' => 'paystack_unit_topup',
            'amount' => $amount,
            'units_count' => $newAllowance,
            'status' => 'initiating',
            'meta' => $meta,
        ]);
        $result = $paystack->initialize($checkout);
        if (! $result['ok'] || ! $result['reference'] || ! $result['url']) {
            $checkout->update(['status' => 'failed', 'meta' => $meta + ['initialization_error' => $result['message'], 'gateway' => $result['body']]]);
            return redirect(URL::signedRoute('platform.checkout.status', ['checkout' => $checkout->id]))
                ->with('error', 'We could not start the capacity top-up checkout. Please retry or contact support.');
        }
        $checkout->update([
            'status' => 'pending',
            'paystack_reference' => $result['reference'],
            'meta' => $meta + ['authorization_url' => $result['url'], 'access_code' => $result['access_code']],
        ]);

        return redirect(URL::signedRoute('platform.checkout.status', ['checkout' => $checkout->id]));
    }

    private function paidUnitAllowance(AgentSubscription $subscription): int
    {
        if (Schema::hasTable('subscription_usage')) {
            $quantity = DB::table('subscription_usage')->where('agent_subscription_id', $subscription->id)
                ->where('metric', 'rentable_units')->orderByDesc('period_end')->value('quantity');
            if ($quantity !== null) return (int) $quantity;
        }
        if ($subscription->payment_reference && Schema::hasTable('agent_subscription_checkouts')) {
            $quantity = AgentSubscriptionCheckout::query()->where('user_id', $subscription->user_id)
                ->where('paystack_reference', $subscription->payment_reference)->where('status', 'paid')->value('units_count');
            if ($quantity !== null) return (int) $quantity;
        }
        return (int) ($subscription->subscriptionPackage?->included_units ?? $subscription->subscriptionPackage?->max_units ?? 0);
    }

    private function subscriptionBillingTerm(AgentSubscription $subscription): string
    {
        if ($subscription->payment_reference && Schema::hasTable('agent_subscription_checkouts')) {
            $term = AgentSubscriptionCheckout::query()->where('user_id', $subscription->user_id)
                ->where('paystack_reference', $subscription->payment_reference)->where('status', 'paid')->value('billing_term');
            if (in_array($term, ['monthly', 'annual'], true)) return $term;
        }
        if (Schema::hasTable('subscription_invoices')) {
            $snapshot = DB::table('subscription_invoices')->where('agent_subscription_id', $subscription->id)
                ->orderByDesc('id')->value('items_snapshot');
            $term = is_string($snapshot) ? data_get(json_decode($snapshot, true), 'billing_term') : null;
            if (in_array($term, ['monthly', 'annual'], true)) return $term;
        }
        return $subscription->starts_at && $subscription->ends_at
            && $subscription->starts_at->diffInDays($subscription->ends_at) > 60 ? 'annual' : 'monthly';
    }

    public function retry(Request $request, AgentSubscriptionCheckout $checkout, PaystackSubscriptionService $paystack): RedirectResponse
    {
        $checkoutStatus = strtolower(trim((string) $checkout->status));
        abort_unless($request->user()->id === $checkout->user_id && in_array($checkoutStatus, ['failed', 'initiating', 'abandoned', 'cancelled'], true), 403);
        if (! $paystack->isConfigured()) {
            return back()->with('error', 'Secure checkout is temporarily unavailable. Contact support.');
        }
        $result = $paystack->initialize($checkout);
        if (! $result['ok'] || ! $result['reference'] || ! $result['url']) {
            return back()->with('error', 'Secure checkout could not be started. Please retry or contact support.');
        }
        $meta = is_array($checkout->meta) ? $checkout->meta : [];
        $meta['authorization_url'] = $result['url'];
        $meta['access_code'] = $result['access_code'];
        $checkout->update([
            'status' => 'pending',
            'payment_method' => ($meta['purchase_type'] ?? null) === 'unit_capacity_topup' ? 'paystack_unit_topup' : 'paystack',
            'paystack_reference' => $result['reference'],
            'meta' => $meta,
        ]);
        return redirect(URL::signedRoute('platform.checkout.status', ['checkout' => $checkout->id]));
    }

    public function paystackCallback(Request $request, PaystackSubscriptionService $paystack): RedirectResponse
    {
        $reference = trim((string) $request->query('reference', ''));
        $checkout = AgentSubscriptionCheckout::query()->where('paystack_reference', $reference)->firstOrFail();
        $verified = $reference !== '' ? $paystack->verify($reference) : null;
        if ($verified && ($verified['status'] ?? null) === 'success') {
            $paystack->activateFromVerifiedData($verified);
        } elseif ($verified && in_array(($verified['status'] ?? null), ['failed', 'abandoned'], true)) {
            $checkout->update(['status' => 'failed', 'meta' => array_merge(is_array($checkout->meta) ? $checkout->meta : [], ['paystack_status' => $verified['status']])]);
        }
        $url = URL::signedRoute('platform.checkout.status', ['checkout' => $checkout->id]);
        return redirect($url);
    }
}
