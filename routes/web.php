<?php

use App\Http\Controllers\Auth\ChooseModuleController;
use App\Support\Auth\StaffModuleRedirect;
use App\Http\Controllers\Integrations\MpesaDarajaWebhookController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Property\CoopIpnWebhookController;
use App\Http\Controllers\Property\PropertyCommunicationWebhookController;
use App\Http\Controllers\Property\PropertyPaymentWebhookController;
use App\Http\Controllers\Api\V1\PropertyApiController;
use App\Http\Middleware\AuthenticatePropertyApiToken;
use App\Http\Controllers\PublicController;
use App\Http\Controllers\PublicListingMediaController;
use App\Models\Property;
use Carbon\Carbon;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

Route::middleware([AuthenticatePropertyApiToken::class.':properties:read', 'throttle:60,1'])
    ->prefix('api/v1')
    ->name('api.v1.')
    ->group(function (): void {
        Route::get('/properties', [PropertyApiController::class, 'properties'])->name('properties.index');
        Route::get('/properties/{property}/units', [PropertyApiController::class, 'propertyUnits'])
            ->whereNumber('property')->name('properties.units');
        Route::get('/units', [PropertyApiController::class, 'units'])
            ->middleware(AuthenticatePropertyApiToken::class.':units:read')->name('units.index');
    });

// Public, no-auth invoice share / download. Token is a random 40-char
// opaque string stored on pm_invoices.share_token. The controller resolves
// outside of agent global scopes so tenants without portal accounts can
// still view / download their bill via SMS or email link.
Route::get('/invoices/p/{token}', [\App\Http\Controllers\Property\Agent\PmInvoiceController::class, 'publicShow'])
    ->where('token', '[A-Za-z0-9]{20,80}')
    ->name('property.invoices.public.show');
Route::get('/invoices/p/{token}/pdf', [\App\Http\Controllers\Property\Agent\PmInvoiceController::class, 'publicPdf'])
    ->where('token', '[A-Za-z0-9]{20,80}')
    ->name('property.invoices.public.pdf');
Route::get('/invoices/consolidated/{token}', [\App\Http\Controllers\Property\Agent\PmInvoiceController::class, 'publicGroup'])
    ->where('token', '[A-Za-z0-9]{20,80}')
    ->name('property.invoices.group.public');
Route::get('/vendor-quotes/respond/{token}', [\App\Http\Controllers\Property\VendorQuoteResponseController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{40,80}')
    ->middleware('throttle:30,1')->name('property.vendors.rfq.respond');
Route::post('/vendor-quotes/respond/{token}', [\App\Http\Controllers\Property\VendorQuoteResponseController::class, 'store'])
    ->where('token', '[A-Za-z0-9]{40,80}')
    ->middleware('throttle:10,1')->name('property.vendors.rfq.respond.store');

Route::get('/manifest.webmanifest', [\App\Http\Controllers\PwaManifestController::class, 'public'])->name('pwa.manifest');
Route::get('/brand/favicon.svg', \App\Http\Controllers\PlatformFaviconController::class)->name('platform.favicon');
Route::get('/property/manifest.webmanifest', [\App\Http\Controllers\PwaManifestController::class, 'portal'])->name('pwa.manifest.portal');
Route::get('/property/field/manifest.webmanifest', [\App\Http\Controllers\PwaManifestController::class, 'field'])->name('pwa.manifest.field');

// The live site serves an older public folder. These files live in the app
// checkout, so send them through PHP when Apache does not have a copy.
Route::get('/pwa/meters-{size}.png', [\App\Http\Controllers\PwaManifestController::class, 'meterIcon'])
    ->where('size', '192|512');
Route::get('/js/field-readings.js', [\App\Http\Controllers\PwaManifestController::class, 'fieldScript']);
Route::get('/js/maintenance-media.js', [\App\Http\Controllers\PwaManifestController::class, 'maintenanceMediaScript']);
Route::get('/build/{path}', [\App\Http\Controllers\PublicViteBuildController::class, 'show'])
    ->where('path', '.*')
    ->name('public.vite_build');

Route::get('/', [PublicController::class, 'home'])->middleware(\App\Http\Middleware\EnsureResolvedPublicWorkspaceHost::class)->name('public.home');
Route::get('/pricing', [\App\Http\Controllers\PlatformSignupController::class, 'pricing'])->name('platform.pricing');
Route::get('/agent-signup/{package?}', [\App\Http\Controllers\PlatformSignupController::class, 'create'])->name('platform.signup');
Route::post('/agent-signup', [\App\Http\Controllers\PlatformSignupController::class, 'store'])->middleware('throttle:5,1')->name('platform.signup.store');
Route::get('/landlord-signup/{package?}', [\App\Http\Controllers\PlatformSignupController::class, 'createLandlord'])->name('platform.landlord_signup');
Route::post('/landlord-signup', [\App\Http\Controllers\PlatformSignupController::class, 'storeLandlord'])->middleware('throttle:5,1')->name('platform.landlord_signup.store');
Route::get('/subscription/checkout/{checkout}', [\App\Http\Controllers\PlatformSignupController::class, 'status'])->middleware('signed')->name('platform.checkout.status');
Route::post('/subscription/checkout/{checkout}/retry', [\App\Http\Controllers\PlatformSignupController::class, 'retry'])->middleware(['auth', 'signed', 'throttle:5,1'])->name('platform.checkout.retry');
Route::get('/payments/paystack/callback', [\App\Http\Controllers\PlatformSignupController::class, 'paystackCallback'])->name('platform.paystack.callback');
Route::match(['get', 'post'], '/webhooks/subscriptions/{provider}', [\App\Http\Controllers\Integrations\SubscriptionGatewayWebhookController::class, 'handle'])
    ->whereIn('provider', ['pesapal', 'intasend', 'flutterwave', 'tingg', 'dpo'])
    ->withoutMiddleware([PreventRequestForgery::class])->name('webhooks.subscription_gateway');
Route::post('/webhooks/paystack/subscriptions', [\App\Http\Controllers\Integrations\PaystackWebhookController::class, 'handle'])
    ->withoutMiddleware([PreventRequestForgery::class])->name('webhooks.paystack.subscriptions');
Route::get('/media/unit-listings/{path}', [PublicListingMediaController::class, 'show'])
    ->where('path', '.*')
    ->name('public.unit_listing_media');
Route::get('/media/branding/{path}', [\App\Http\Controllers\PublicBrandingMediaController::class, 'show'])
    ->where('path', '.*')
    ->name('public.branding_media');
Route::get('/media/public/{path}', [\App\Http\Controllers\PublicStorageMediaController::class, 'show'])
    ->where('path', '.*')
    ->name('public.storage_media');
Route::get('/properties', [PublicController::class, 'properties'])->middleware(\App\Http\Middleware\EnsureResolvedPublicWorkspaceHost::class)->name('public.properties');
Route::get('/properties/{id}', [PublicController::class, 'propertyDetails'])->middleware(\App\Http\Middleware\EnsureResolvedPublicWorkspaceHost::class)->name('public.property_details');
Route::get('/about', [PublicController::class, 'about'])->middleware(\App\Http\Middleware\EnsureResolvedPublicWorkspaceHost::class)->name('public.about');
Route::get('/feedback', [PublicController::class, 'feedback'])->name('public.feedback');
Route::post('/feedback', [PublicController::class, 'feedbackStore'])->middleware('throttle:5,1')->name('public.feedback.store');
Route::get('/contact', [PublicController::class, 'contact'])->middleware(\App\Http\Middleware\EnsureResolvedPublicWorkspaceHost::class)->name('public.contact');
Route::get('/demo-booking/availability', [PublicController::class, 'demoAvailability'])->middleware('throttle:30,1')->name('public.demo_booking.availability');
Route::post('/contact', [PublicController::class, 'contactStore'])->middleware(['throttle:10,1', \App\Http\Middleware\EnsureResolvedPublicWorkspaceHost::class])->name('public.contact.store');
Route::get('/apply', [PublicController::class, 'apply'])->middleware(\App\Http\Middleware\EnsureResolvedPublicWorkspaceHost::class)->name('public.apply');
Route::post('/apply', [PublicController::class, 'applyStore'])
    ->middleware(['throttle:5,1', \App\Http\Middleware\EnsureResolvedPublicWorkspaceHost::class])
    ->name('public.apply.store');
Route::get('/thank-you', [PublicController::class, 'thankYou'])->middleware(\App\Http\Middleware\EnsureResolvedPublicWorkspaceHost::class)->name('public.thank_you');
Route::get('/privacy-policy', [PublicController::class, 'privacyPolicy'])->middleware(\App\Http\Middleware\EnsureResolvedPublicWorkspaceHost::class)->name('public.privacy');
Route::get('/terms-of-service', [PublicController::class, 'termsOfService'])->middleware(\App\Http\Middleware\EnsureResolvedPublicWorkspaceHost::class)->name('public.terms');
Route::get('/seo/health', function () {
    $sitemapUrl = url('/sitemap.xml');
    $robotsUrl = url('/robots.txt');
    $health = [
        'sitemap_url' => $sitemapUrl,
        'robots_url' => $robotsUrl,
        'sitemap_route_exists' => Route::has('seo.sitemap'),
        'robots_route_exists' => Route::has('seo.robots'),
        'public_routes' => [
            'home' => route('public.home'),
            'properties' => route('public.properties'),
            'about' => route('public.about'),
            'contact' => route('public.contact'),
        ],
    ];

    return view('seo.health', ['health' => $health]);
})->name('seo.health');

Route::get('/robots.txt', function () {
    $lines = [
        'User-agent: *',
        'Allow: /',
        'Disallow: /dashboard/',
        'Disallow: /property/',
        'Disallow: /property$',
        'Disallow: /superadmin/',
        'Sitemap: '.url('/sitemap.xml'),
    ];

    return response(implode("\n", $lines)."\n", 200)
        ->header('Content-Type', 'text/plain; charset=UTF-8');
})->name('seo.robots');

Route::get('/sitemap.xml', function () {
    $viewLastMod = function (string $viewPath, string $fallback): string {
        $full = resource_path('views/'.str_replace('.', '/', $viewPath).'.blade.php');
        if (is_file($full)) {
            $mtime = @filemtime($full);
            if (is_int($mtime) && $mtime > 0) {
                return Carbon::createFromTimestamp($mtime)->toAtomString();
            }
        }

        return $fallback;
    };
    $now = now()->toAtomString();

    $urls = [
        ['loc' => url('/'), 'lastmod' => $viewLastMod('public.home', $now), 'changefreq' => 'daily', 'priority' => '1.0'],
        ['loc' => route('platform.pricing'), 'lastmod' => $viewLastMod('platform.pricing', $now), 'changefreq' => 'weekly', 'priority' => '0.9'],
        ['loc' => url('/properties'), 'lastmod' => $viewLastMod('public.properties', $now), 'changefreq' => 'daily', 'priority' => '0.9'],
        ['loc' => url('/about'), 'lastmod' => $viewLastMod('public.about', $now), 'changefreq' => 'monthly', 'priority' => '0.7'],
        ['loc' => url('/contact'), 'lastmod' => $viewLastMod('public.contact', $now), 'changefreq' => 'monthly', 'priority' => '0.7'],
        ['loc' => url('/privacy-policy'), 'lastmod' => $viewLastMod('public.privacy', $now), 'changefreq' => 'yearly', 'priority' => '0.4'],
        ['loc' => url('/terms-of-service'), 'lastmod' => $viewLastMod('public.terms', $now), 'changefreq' => 'yearly', 'priority' => '0.4'],
    ];

    if (class_exists(Property::class) && Schema::hasTable('property_units')) {
        try {
            \App\Models\PropertyUnit::query()
                ->publiclyListed()
                ->whereHas('property')
                ->select(['id', 'updated_at'])
                ->orderByDesc('updated_at')
                ->limit(500)
                ->get()
                ->each(function ($unit) use (&$urls) {
                    $urls[] = [
                        'loc' => route('public.property_details', ['id' => $unit->id]),
                        'lastmod' => optional($unit->updated_at)->toAtomString() ?: now()->toAtomString(),
                        'changefreq' => 'weekly',
                        'priority' => '0.8',
                    ];
                });
        } catch (Throwable) {
            // Keep sitemap generation resilient even if schema differs.
        }
    }

    $xml = view('seo.sitemap', ['urls' => $urls])->render();

    return response($xml, 200)->header('Content-Type', 'application/xml; charset=UTF-8');
})->name('seo.sitemap');
Route::post('/webhooks/property/payments/stk-callback', [PropertyPaymentWebhookController::class, 'stkCallback'])
    ->withoutMiddleware([PreventRequestForgery::class])
    ->name('webhooks.property.payments.stk_callback');
Route::post('/webhooks/property/payments/sms-ingest', [PropertyPaymentWebhookController::class, 'smsIngest'])
    ->withoutMiddleware([PreventRequestForgery::class])
    ->name('webhooks.property.payments.sms_ingest');
Route::post('/webhooks/property/payments/sms-ingest/heartbeat', [PropertyPaymentWebhookController::class, 'smsForwarderHeartbeat'])
    ->withoutMiddleware([PreventRequestForgery::class])
    ->middleware('throttle:120,1')
    ->name('webhooks.property.payments.sms_ingest.heartbeat');
Route::post('/webhooks/property/communications/sms-delivery', [PropertyCommunicationWebhookController::class, 'smsDelivery'])
    ->withoutMiddleware([PreventRequestForgery::class])
    ->name('webhooks.property.communications.sms_delivery');
Route::post('/webhooks/property/communications/sms-inbound', [PropertyCommunicationWebhookController::class, 'smsInbound'])
    ->withoutMiddleware([PreventRequestForgery::class])
    ->name('webhooks.property.communications.sms_inbound');
Route::post('/webhooks/property/communications/email-inbound', [PropertyCommunicationWebhookController::class, 'emailInbound'])
    ->withoutMiddleware([PreventRequestForgery::class])
    ->middleware('throttle:120,1')
    ->name('webhooks.property.communications.email_inbound');
Route::match(['get', 'post'], '/webhooks/property/communications/whatsapp', [PropertyCommunicationWebhookController::class, 'whatsapp'])
    ->withoutMiddleware([PreventRequestForgery::class])
    ->name('webhooks.property.communications.whatsapp');
Route::post('/webhooks/property/communications/pradytec', [PropertyCommunicationWebhookController::class, 'pradytec'])
    ->withoutMiddleware([PreventRequestForgery::class])
    ->name('webhooks.property.communications.pradytec');

// Safaricom Daraja STK callback (raw Daraja format)
Route::post('/webhooks/mpesa/stk-callback', [MpesaDarajaWebhookController::class, 'stkCallback'])
    ->withoutMiddleware([PreventRequestForgery::class])
    ->name('webhooks.mpesa.stk_callback');

Route::post('/webhooks/mpesa/c2b-validation', [MpesaDarajaWebhookController::class, 'c2bValidation'])
    ->withoutMiddleware([PreventRequestForgery::class])
    ->name('webhooks.mpesa.c2b_validation');
Route::post('/webhooks/mpesa/c2b-confirmation', [MpesaDarajaWebhookController::class, 'c2bConfirmation'])
    ->withoutMiddleware([PreventRequestForgery::class])
    ->name('webhooks.mpesa.c2b_confirmation');

// Safaricom Daraja B2C Result URL callback
Route::post('/webhooks/mpesa/b2c-result', [MpesaDarajaWebhookController::class, 'b2cResultCallback'])
    ->withoutMiddleware([PreventRequestForgery::class])
    ->name('webhooks.mpesa.b2c_result');
Route::post('/webhooks/mpesa/transaction-status', [MpesaDarajaWebhookController::class, 'transactionStatusCallback'])
    ->withoutMiddleware([PreventRequestForgery::class])
    ->name('webhooks.mpesa.transaction_status');
Route::post('/webhooks/mpesa/reversal-result', [MpesaDarajaWebhookController::class, 'reversalResultCallback'])
    ->withoutMiddleware([PreventRequestForgery::class])
    ->name('webhooks.mpesa.reversal_result');
Route::match(['get', 'post'], '/webhooks/property/payments/coop/ipn', [CoopIpnWebhookController::class, 'handle'])
    ->withoutMiddleware([PreventRequestForgery::class])
    ->name('webhooks.property.payments.coop_ipn');
Route::post('/webhooks/property/payments/bank/{provider}', [PropertyPaymentWebhookController::class, 'bankCallback'])
    ->whereIn('provider', ['kcb', 'equity', 'coop', 'im'])
    ->withoutMiddleware([PreventRequestForgery::class])
    ->name('webhooks.property.payments.bank_callback');

Route::middleware(['auth', 'auth.session', 'verified'])->group(function () {
    Route::get('/dashboard', function () {
        $user = auth()->user();
        $system = request()->session()->get('active_system');

        if ($system !== 'property') {
            $preferred = StaffModuleRedirect::preferredModule(request());
            if ($preferred !== null && $user && StaffModuleRedirect::isModuleAllowed($user, $preferred)) {
                StaffModuleRedirect::rememberModule(request(), $preferred);
                $system = $preferred;
            }
        }

        if ($system === 'property' && $user) {
            return redirect()->route(StaffModuleRedirect::destinationRouteName($user, 'property'));
        }

        if ($system === 'superadmin' && $user && StaffModuleRedirect::isModuleAllowed($user, 'superadmin')) {
            return redirect()->route('superadmin.dashboard');
        }

        return redirect()->route('choose_module');
    })->name('dashboard');

    Route::get('/choose-module', [ChooseModuleController::class, 'show'])->name('choose_module');
    Route::get('/switch-module/{module}', [ChooseModuleController::class, 'activate'])
        ->whereIn('module', ['property', 'superadmin'])
        ->name('module.switch');

    Route::get('/subscription/required', function () {
        $user = auth()->user();
        if ($user?->property_portal_role === 'agent' && !request()->boolean('embed')) {
            $trialEndsAt = $user->property_trial_ends_at;
            if ($trialEndsAt && $trialEndsAt->isPast()
                && !\App\Models\AgentSubscription::getActiveSubscriptionForUser($user->subscriptionOwnerId())) {
                // Expired workspaces return to the property shell so the plan
                // chooser is presented in its blocking workspace modal.
                return redirect()->route('property.dashboard');
            }
        }

        $isWorkspaceStaff = (bool) ($user?->isScopedStaffLogin() ?? false);
        $subscriptionOwnerId = $user?->subscriptionOwnerId() ?? (int) auth()->id();
        $activeSubscription = $user?->property_portal_role === 'agent'
            ? \App\Models\AgentSubscription::query()->with('subscriptionPackage')->active()->forUser($subscriptionOwnerId)->orderByDesc('ends_at')->first()
            : null;
        $workspaceOwnerName = $isWorkspaceStaff
            ? \App\Models\Employee::query()->with('agentUser')->where('user_id', $user->id)->first()?->agentUser?->name
            : null;
        return view('subscription.none', [
            'packages' => \App\Models\SubscriptionPackage::query()->active()->ordered()->get(),
            'activeSubscription' => $activeSubscription,
            'isWorkspaceStaff' => $isWorkspaceStaff,
            'workspaceOwnerName' => $workspaceOwnerName,
            'trialPackageId' => $user?->property_trial_package_id,
            'trialUnits' => $user?->property_trial_units,
            'trialBillingTerm' => $user?->property_trial_billing_term,
            'trialOnboarding' => $user?->property_trial_onboarding,
            'trialOnboarding' => $user?->property_trial_onboarding,
            'trialEndsAt' => $user?->property_trial_ends_at,
            'trialActive' => $user?->property_trial_ends_at?->isFuture() ?? false,
            'paymentGateway' => app(\App\Services\Payments\SubscriptionGatewayManager::class)->selected(),
        ]);
    })->name('subscription.required');
    Route::post('/subscription/checkout', [\App\Http\Controllers\PlatformSignupController::class, 'resume'])
        ->middleware('throttle:5,1')->name('platform.checkout.resume');
    Route::get('/subscription/capacity', [\App\Http\Controllers\PlatformSignupController::class, 'capacityPage'])->name('platform.capacity');
    Route::post('/subscription/capacity/checkout', [\App\Http\Controllers\PlatformSignupController::class, 'checkoutCapacity'])
        ->middleware('throttle:5,1')->name('platform.capacity.checkout');

    Route::get('/subscription/expired', function () {
        return view('subscription.expired');
    })->name('subscription.expired');

    Route::get('/subscription/payment', function () {
        return view('subscription.payment_pending');
    })->name('subscription.payment');

    Route::get('/subscription/renewal', function () {
        return view('subscription.renewal');
    })->name('subscription.renewal');

    require __DIR__.'/groups/superadmin.php';

});

Route::middleware(['auth', 'auth.session'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::get('/profile/billing-receipts/{source}/{id}', [ProfileController::class, 'subscriptionReceipt'])
        ->whereIn('source', ['invoice', 'checkout'])
        ->whereNumber('id')
        ->name('profile.billing.receipt');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile/devices/others', [ProfileController::class, 'removeOtherDevices'])->name('profile.devices.others.destroy');
    Route::delete('/profile/devices/{sessionId}', [ProfileController::class, 'removeDevice'])->name('profile.devices.destroy');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
