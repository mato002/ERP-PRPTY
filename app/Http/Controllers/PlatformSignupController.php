<?php

namespace App\Http\Controllers;

use App\Models\AgentSubscriptionCheckout;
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
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PlatformSignupController extends Controller
{
    public function pricing(): View
    {
        return view('platform.pricing', ['packages' => SubscriptionPackage::query()->active()->ordered()->get()]);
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
            'password' => ['required', 'string', 'min:10', 'confirmed'],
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
            throw ValidationException::withMessages(['payment' => 'Paystack checkout is not configured yet. Please contact the platform team.']);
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
                ->with('error', 'We could not start Paystack checkout. Please try again or contact support.');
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
            throw ValidationException::withMessages(['payment' => 'Paystack checkout is not configured yet. Please contact the platform team.']);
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
                ->with('error', 'We could not start Paystack checkout. Please retry or contact support.');
        }

        $checkout->update([
            'status' => 'pending',
            'paystack_reference' => $result['reference'],
            'meta' => ['authorization_url' => $result['url'], 'access_code' => $result['access_code'], 'pricing_snapshot' => $quote + ['package_name' => $package->name, 'package_id' => $package->id, 'billing_term' => $data['billing_term'], 'quoted_at' => now()->toIso8601String()]],
        ]);

        return redirect(URL::signedRoute('platform.checkout.status', ['checkout' => $checkout->id]));
    }

    public function retry(Request $request, AgentSubscriptionCheckout $checkout, PaystackSubscriptionService $paystack): RedirectResponse
    {
        $checkoutStatus = strtolower(trim((string) $checkout->status));
        abort_unless($request->user()->id === $checkout->user_id && in_array($checkoutStatus, ['failed', 'initiating', 'abandoned', 'cancelled'], true), 403);
        if (! $paystack->isConfigured()) {
            return back()->with('error', 'Paystack checkout is not configured. Contact support.');
        }
        $result = $paystack->initialize($checkout);
        if (! $result['ok'] || ! $result['reference'] || ! $result['url']) {
            return back()->with('error', 'Paystack checkout could not be started. Check your payment configuration and retry.');
        }
        $checkout->update(['status' => 'pending', 'payment_method' => 'paystack', 'paystack_reference' => $result['reference'], 'meta' => ['authorization_url' => $result['url'], 'access_code' => $result['access_code'], 'pricing_snapshot' => $checkout->meta['pricing_snapshot'] ?? null]]);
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
