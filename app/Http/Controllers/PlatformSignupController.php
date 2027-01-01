<?php

namespace App\Http\Controllers;

use App\Models\AgentSubscriptionCheckout;
use App\Models\AgentSubscription;
use App\Models\PropertyPortalSetting;
use App\Models\SubscriptionPackage;
use App\Models\PmLandlordPortalProfile;
use App\Models\User;
use App\Models\UserModuleAccess;
use App\Services\Payments\PaystackSubscriptionService;
use App\Services\Payments\SubscriptionGatewayManager;
use App\Services\Integrations\MpesaDarajaService;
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
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PlatformSignupController extends Controller
{
    private function checkoutStatusUrl(AgentSubscriptionCheckout $checkout): string
    {
        $parameters = ['checkout' => $checkout->id];
        if ((bool) data_get($checkout->meta, 'workspace_modal_checkout')) {
            $parameters['embed'] = 1;
        }

        return URL::signedRoute('platform.checkout.status', $parameters);
    }

    /** @return array{ok:bool,message:?string} */
    private function startGatewayCheckout(AgentSubscriptionCheckout $checkout, string $gateway, PaystackSubscriptionService $paystack, MpesaDarajaService $daraja, SubscriptionGatewayManager $gateways): array
    {
        $meta = is_array($checkout->meta) ? $checkout->meta : [];
        if ($gateway === 'paystack') {
            $result = $paystack->initialize($checkout);
            if (! $result['ok'] || ! $result['reference'] || ! $result['url']) {
                $meta['initialization_error'] = $result['message'];
                $meta['gateway_response'] = $result['body'];
                $checkout->update(['status' => 'failed', 'meta' => $meta]);
                return ['ok' => false, 'message' => $result['message']];
            }
            $meta['authorization_url'] = $result['url'];
            $meta['access_code'] = $result['access_code'];
            $checkout->update(['status' => 'pending', 'paystack_reference' => $result['reference'], 'meta' => $meta]);
            return ['ok' => true, 'message' => null];
        }

        if (in_array($gateway, ['pesapal', 'intasend', 'flutterwave', 'tingg', 'dpo'], true)) {
            $result = app(\App\Services\Payments\HostedSubscriptionGatewayService::class)->initiate($checkout, $gateway);
            if (! $result['ok'] || ! filled($result['url'] ?? null)) {
                $meta['initialization_error'] = $result['message'] ?? 'Provider did not return a checkout URL.';
                $checkout->update(['status' => 'failed', 'meta' => $meta]);
                return ['ok' => false, 'message' => $meta['initialization_error']];
            }
            $meta = array_replace_recursive($meta, $result['meta'] ?? []);
            $meta['authorization_url'] = $result['url'];
            $checkout->update(['status' => 'pending', 'paystack_reference' => $result['reference'] ?? null, 'meta' => $meta]);
            return ['ok' => true, 'message' => null];
        }
        if ($gateway !== 'daraja') return ['ok' => false, 'message' => 'This payment gateway is not available yet.'];
        $config = $gateways->darajaConfiguration();
        $daraja = new MpesaDarajaService($config);
        $phone = $daraja->normalizeMsisdn((string) $checkout->phone);
        $shortcode = trim((string) ($config['stk_shortcode'] ?? ''));
        if (! $phone || ! $shortcode) return ['ok' => false, 'message' => 'Daraja checkout needs a valid M-Pesa phone and configured shortcode.'];
        $result = $daraja->stkPush([
            'BusinessShortCode' => $shortcode,
            'TransactionType' => 'CustomerPayBillOnline',
            'Amount' => (int) round((float) $checkout->amount),
            'PartyA' => $phone,
            'PartyB' => $shortcode,
            'PhoneNumber' => $phone,
            'AccountReference' => 'SUB-'.$checkout->id,
            'TransactionDesc' => 'Property ERP subscription',
        ]);
        if (! $result['ok']) {
            $meta['initialization_error'] = $result['message'];
            $meta['gateway_response'] = $result['body'];
            $checkout->update(['status' => 'failed', 'meta' => $meta]);
            return ['ok' => false, 'message' => $result['message']];
        }
        $body = $result['body'] ?? [];
        $checkoutRequestId = (string) ($body['CheckoutRequestID'] ?? '');
        if ($checkoutRequestId === '') {
            $checkout->update(['status' => 'failed', 'meta' => $meta + ['initialization_error' => 'Daraja did not return a checkout request ID.']]);
            return ['ok' => false, 'message' => 'Daraja did not return a checkout request ID.'];
        }
        $meta['daraja'] = ['checkout_request_id' => $checkoutRequestId, 'merchant_request_id' => $body['MerchantRequestID'] ?? null, 'response_description' => $body['CustomerMessage'] ?? null, 'initialized_at' => now()->toIso8601String()];
        $checkout->update(['status' => 'pending', 'payment_method' => 'daraja', 'phone' => $phone, 'checkout_request_id' => $checkoutRequestId, 'merchant_request_id' => $body['MerchantRequestID'] ?? null, 'meta' => $meta]);
        return ['ok' => true, 'message' => null];
    }

    public function pricing(Request $request): View
    {
        return view('platform.pricing', [
            'packages' => SubscriptionPackage::query()->active()->ordered()->get(),
            'siteContent' => \App\Support\Property\PlatformWebsiteContent::all(),
            'audience' => $request->query('audience') === 'landlord' ? 'landlord' : 'manager',
        ]);
    }

    public function create(SubscriptionGatewayManager $gateways, ?SubscriptionPackage $package = null): View
    {
        abort_if($package && ! $package->is_active, 404);
        return view('platform.signup', ['package' => $package, 'paymentGateway' => $gateways->selected(), 'workspaceType' => 'agency']);
    }

    public function createLandlord(SubscriptionGatewayManager $gateways, ?SubscriptionPackage $package = null): View
    {
        abort_if($package && ! $package->is_active, 404);
        return view('platform.signup', ['package' => $package, 'paymentGateway' => $gateways->selected(), 'workspaceType' => 'self_managed_landlord']);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->storeWorkspace($request, 'agency');
    }

    public function storeLandlord(Request $request): RedirectResponse
    {
        return $this->storeWorkspace($request, 'self_managed_landlord');
    }

    private function storeWorkspace(Request $request, string $workspaceType): RedirectResponse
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
            'phone' => ['nullable', 'string', 'max:32'],
        ]);
        $package = SubscriptionPackage::query()->active()->findOrFail($data['package_id']);
        $this->ensurePackageMinimumUnits($package, (int) $data['units']);
        if ($data['billing_term'] === 'annual' && $package->annual_price_ksh === null) {
            throw ValidationException::withMessages(['billing_term' => 'Annual pricing for this package is negotiated. Contact the platform team for a quote.']);
        }
        app(HybridPricing::class)->quote($package, (int) $data['units'], $data['billing_term'], (bool) ($data['onboarding'] ?? false));
        $user = DB::transaction(function () use ($data, $workspaceType): User {
            $user = User::create([
                'name' => $data['name'], 'email' => $data['email'],
                'password' => Hash::make($data['password']), 'property_portal_role' => 'agent',
                'property_workspace_type' => $workspaceType,
            ]);
            $user->forceFill([
                'property_trial_ends_at' => now()->addHour(),
                'property_trial_package_id' => (int) $data['package_id'],
                'property_trial_units' => (int) $data['units'],
                'property_trial_billing_term' => $data['billing_term'],
                'property_trial_onboarding' => (bool) ($data['onboarding'] ?? false),
            ])->save();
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

            // Self-managed landlords own their properties, so seed a default
            // landlord profile for the workspace owner to avoid an empty/confusing
            // landlord setup step.
            if ($workspaceType === 'self_managed_landlord') {
                PmLandlordPortalProfile::forUser($user);
            }

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();
        StaffModuleRedirect::rememberModule($request, 'property');

        return redirect()->route('property.dashboard')->with('status', 'Your one-hour free trial has started. Choose a plan before it ends to keep using your workspace.');
    }

    public function status(Request $request, AgentSubscriptionCheckout $checkout): View|\Illuminate\Http\JsonResponse
    {
        abort_unless(! $request->user() || $request->user()->id === $checkout->user_id, 403);

        $user = $request->user();
        if ($user && ! $request->boolean('embed') && $user->property_portal_role === 'agent'
            && (int) $user->subscriptionOwnerId() === (int) $checkout->user_id
            && in_array(strtolower(trim((string) $checkout->status)), ['pending', 'initiating'], true)) {
            $trialEndsAt = $user->property_trial_ends_at;
            $trialHasEnded = $trialEndsAt && $trialEndsAt->isPast()
                && ! AgentSubscription::getActiveSubscriptionForUser($user->subscriptionOwnerId());
            if ((bool) data_get($checkout->meta, 'workspace_modal_checkout') || $trialHasEnded) {
                // A top-level visit to an in-progress workspace checkout should
                // return to the property shell, which embeds its payment status.
                return redirect()->route('property.dashboard');
            }
        }

        if ($request->expectsJson()) {
            return response()->json(['status' => strtolower(trim((string) $checkout->status))]);
        }

        $checkout->load('package');
        $authorizationUrl = data_get($checkout->meta, 'authorization_url');
        $accessCode = data_get($checkout->meta, 'access_code');

        return view('platform.checkout', [
            'checkout' => $checkout,
            'checkoutStatus' => strtolower(trim((string) $checkout->status)),
            'authorizationUrl' => is_string($authorizationUrl) && str_starts_with($authorizationUrl, 'https://') ? $authorizationUrl : null,
            'accessCode' => is_string($accessCode) ? $accessCode : null,
            'paymentGateway' => (string) $checkout->payment_method,
            'retryUrl' => URL::signedRoute('platform.checkout.retry', array_filter([
                'checkout' => $checkout->id,
                'embed' => (bool) data_get($checkout->meta, 'workspace_modal_checkout') ? 1 : null,
            ], fn ($value) => $value !== null)),
        ]);
    }

    public function resume(Request $request, PaystackSubscriptionService $paystack, MpesaDarajaService $daraja, SubscriptionGatewayManager $gateways): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && $user->property_portal_role === 'agent', 403);
        abort_if($user->isScopedStaffLogin(), 403, 'Workspace employees use their employer’s subscription.');

        $data = $request->validate([
            'package_id' => ['required', 'integer', 'exists:subscription_packages,id'],
            'billing_term' => ['required', 'in:monthly,annual'],
            'units' => ['required', 'integer', 'min:1'],
            'onboarding' => ['nullable', 'boolean'],
            'phone' => [Rule::requiredIf(in_array($gateways->selected(), ['daraja', 'tingg'], true)), 'nullable', 'string', 'max:32'],
            'embed' => ['sometimes', 'boolean'],
        ]);
        $package = SubscriptionPackage::query()->active()->findOrFail($data['package_id']);
        $this->ensurePackageMinimumUnits($package, (int) $data['units']);
        if ($data['billing_term'] === 'annual' && $package->annual_price_ksh === null) {
            throw ValidationException::withMessages(['billing_term' => 'Annual pricing for this package is negotiated. Contact the platform team for a quote.']);
        }
        $gateway = $gateways->selected();
        if (! $gateways->isReady($gateway)) throw ValidationException::withMessages(['payment' => 'The configured subscription payment gateway is not ready. Please contact the platform team.']);

        $quote = app(HybridPricing::class)->quote($package, (int) $data['units'], $data['billing_term'], (bool) ($data['onboarding'] ?? false));
        $amount = $quote['first_payment'];
        if ($gateway === 'daraja' && abs($amount - round($amount)) >= 0.005) throw ValidationException::withMessages(['payment' => 'Daraja STK supports whole-shilling amounts only. Contact the platform team to adjust this quote or select another configured gateway.']);
        if ($amount <= 0) {
            throw ValidationException::withMessages(['package_id' => 'This package does not have a valid price for the selected billing term.']);
        }

        $checkout = AgentSubscriptionCheckout::query()->create([
            'user_id' => $user->id,
            'subscription_package_id' => $package->id,
            'billing_term' => $data['billing_term'],
            'payment_method' => $gateway,
            'amount' => $amount,
            'units_count' => (int) $data['units'],
            'status' => 'initiating',
            'phone' => $data['phone'] ?? null,
            'meta' => ['gateway' => $gateway, 'workspace_modal_checkout' => (bool) ($data['embed'] ?? false), 'pricing_snapshot' => $quote + ['package_name' => $package->name, 'package_id' => $package->id, 'billing_term' => $data['billing_term'], 'quoted_at' => now()->toIso8601String()]],
        ]);
        $started = $this->startGatewayCheckout($checkout, $gateway, $paystack, $daraja, $gateways);
        if (! $started['ok']) {
            return redirect($this->checkoutStatusUrl($checkout))
                ->with('error', $started['message'] ?: 'We could not start secure checkout. Please retry or contact support.');
        }

        return redirect($this->checkoutStatusUrl($checkout));
    }

    public function capacityPage(Request $request, SubscriptionGatewayManager $gateways): View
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
            'paymentGateway' => $gateways->selected(),
        ]);
    }

    public function checkoutCapacity(Request $request, PaystackSubscriptionService $paystack, MpesaDarajaService $daraja, SubscriptionGatewayManager $gateways): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && $user->property_portal_role === 'agent', 403);
        abort_if($user->isScopedStaffLogin(), 403, 'Workspace employees cannot purchase unit capacity for a workspace.');
        $data = $request->validate(['additional_units' => ['required', 'integer', 'min:1', 'max:10000'], 'phone' => [Rule::requiredIf(in_array($gateways->selected(), ['daraja', 'tingg'], true)), 'nullable', 'string', 'max:32']]);
        if (! Schema::hasTable('agent_subscription_checkouts') || ! Schema::hasTable('subscription_usage')) {
            throw ValidationException::withMessages(['additional_units' => 'Billing is not ready for unit top-ups. Contact the platform team.']);
        }
        $subscription = AgentSubscription::query()->with('subscriptionPackage')
            ->active()->forUser($user->subscriptionOwnerId())->orderByDesc('ends_at')->firstOrFail();
        $gateway = $gateways->selected();
        if (! $gateways->isReady($gateway)) throw ValidationException::withMessages(['payment' => 'The configured subscription gateway is temporarily unavailable. Please contact the platform team.']);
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
        if ($gateway === 'daraja' && abs($amount - round($amount)) >= 0.005) throw ValidationException::withMessages(['payment' => 'Daraja STK supports whole-shilling amounts only. Select another configured gateway or contact support.']);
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
            'payment_method' => $gateway,
            'amount' => $amount,
            'units_count' => $newAllowance,
            'status' => 'initiating',
            'phone' => $data['phone'] ?? null,
            'meta' => $meta,
        ]);
        $started = $this->startGatewayCheckout($checkout, $gateway, $paystack, $daraja, $gateways);
        if (! $started['ok']) {
            return redirect(URL::signedRoute('platform.checkout.status', ['checkout' => $checkout->id]))
                ->with('error', $started['message'] ?: 'We could not start the capacity top-up checkout. Please retry or contact support.');
        }

        return redirect($this->checkoutStatusUrl($checkout));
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

    private function ensurePackageMinimumUnits(SubscriptionPackage $package, int $units): void
    {
        $minimum = (int) $package->min_units;
        if ($units >= $minimum) {
            return;
        }

        throw ValidationException::withMessages([
            'package_id' => "The {$package->name} package starts at {$minimum} units; your portfolio has {$units}. Choose a package for a smaller portfolio.",
        ]);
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

    public function retry(Request $request, AgentSubscriptionCheckout $checkout, PaystackSubscriptionService $paystack, MpesaDarajaService $daraja, SubscriptionGatewayManager $gateways): RedirectResponse
    {
        $checkoutStatus = strtolower(trim((string) $checkout->status));
        abort_unless($request->user()->id === $checkout->user_id && in_array($checkoutStatus, ['failed', 'initiating', 'abandoned', 'cancelled'], true), 403);
        $meta = is_array($checkout->meta) ? $checkout->meta : [];
        $supportedGateways = ['daraja', 'paystack', 'pesapal', 'intasend', 'flutterwave', 'tingg', 'dpo'];
        $gateway = in_array($checkout->payment_method, $supportedGateways, true) ? $checkout->payment_method : $gateways->selected();
        if (in_array($gateway, ['daraja', 'tingg'], true) && ! $checkout->phone) return back()->with('error', 'Add a mobile phone number to your profile before retrying.');
        $checkout->update(['status' => 'initiating']);
        $result = $this->startGatewayCheckout($checkout, $gateway, $paystack, $daraja, $gateways);
        if (! $result['ok']) return back()->with('error', $result['message'] ?: 'Secure checkout could not be started. Please retry or contact support.');
        return redirect($this->checkoutStatusUrl($checkout));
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
        $url = $this->checkoutStatusUrl($checkout);
        return redirect($url);
    }
}
