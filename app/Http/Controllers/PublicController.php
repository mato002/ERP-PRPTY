<?php

namespace App\Http\Controllers;

use App\Models\PmTenant;
use App\Models\PmListingApplication;
use App\Models\PmListingLead;
use App\Models\PmMessageLog;
use App\Models\DemoBooking;
use App\Models\PlatformTestimonial;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Models\User;
use App\Support\Property\PropertyWorkspaceBranding;
use App\Support\Property\PublicApplyCatalog;
use App\Support\Property\PublicListingPage;
use App\Support\Property\BankIntegrationRegistry;
use App\Support\Property\PlatformWebsiteContent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;
use App\Services\GoogleDemoCalendar;
use App\Services\CloudflareTurnstile;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class PublicController extends Controller
{
    public const LISTING_PLACEHOLDER_IMAGE = 'https://images.unsplash.com/photo-1512917774080-9991f1c4c750?auto=format&fit=crop&w=800&q=80';

    public const APPLY_HERO_IMAGE = 'https://images.unsplash.com/photo-1600585154340-be6161a56a0c?auto=format&fit=crop&w=2400&q=80';

    /**
     * Display the public home page with hero and featured items.
     */
    public function home(): View
    {
        $mainHost = PropertyWorkspaceBranding::normalizePublicHost((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        $requestHost = PropertyWorkspaceBranding::normalizePublicHost((string) request()->getHost());
        if ($mainHost !== '' && $requestHost === $mainHost) {
            return view('platform.home', [
                'packages' => \App\Models\SubscriptionPackage::query()->active()->ordered()->get(),
                'siteContent' => PlatformWebsiteContent::all(),
                'clientLogos' => PlatformWebsiteContent::clientLogos(),
                'paymentPartners' => $this->publicPaymentPartners(),
                'testimonials' => PlatformTestimonial::query()->where('status', 'approved')->orderBy('sort_order')->orderBy('id')->limit(3)->get(),
            ]);
        }

        $featuredUnits = $this->scopePublicPropertyUnits(
            PropertyUnit::query()
        )
            ->publiclyListed()
            ->whereHas('property')
            ->with(['property', 'publicImages'])
            ->orderByDesc('public_listing_published')
            ->orderByDesc('updated_at')
            ->limit(6)
            ->get();

        $publicStats = $this->publicStats();

        return view('public.home', [
            'featuredUnits' => $featuredUnits,
            'availableCities' => $this->availableCities(),
            'availableUnitTypes' => PropertyUnit::typeOptions(),
            'listingPlaceholderImage' => self::LISTING_PLACEHOLDER_IMAGE,
            'publicPageTitle' => 'Find Verified Rentals in Kenya',
            'publicPageDescription' => 'Browse verified rental properties, compare units, and connect with trusted property professionals across Kenya.',
            'publicStats' => $publicStats,
            'heroImage' => self::LISTING_PLACEHOLDER_IMAGE,
        ]);
    }

    /** @return list<array{name:string,logo:string}> */
    private function publicPaymentPartners(): array
    {
        $partners = [[
            'name' => 'M-Pesa',
            'logo' => 'https://upload.wikimedia.org/wikipedia/commons/1/15/M-PESA_LOGO-01.svg',
        ]];

        foreach (BankIntegrationRegistry::optionsForUi() as $provider) {
            if ($provider['id'] === 'equity') {
                $partners[] = [
                    'name' => $provider['label'],
                    'logo' => 'https://www.businesslist.co.ke/img/ke/b/1630256402-46-equity-bank-limited.png',
                ];
                continue;
            }

            if ($provider['id'] === 'coop') {
                $partners[] = [
                    'name' => $provider['label'],
                    'logo' => 'https://images.seeklogo.com/logo-png/17/1/co-operative-bank-of-kenya-logo-png_seeklogo-172668.png',
                ];
                continue;
            }

            $logo = match ($provider['id']) {
                'kcb' => 'https://seeklogo.com/images/K/kcb-logo-8039CC3D07-seeklogo.com.png',
                'im' => 'https://www.theacaciamall.com/sites/default/files/business/IM%20Bank%20Logo-1.png',
                'ncba' => 'https://www.aib-axysafrica.com/newlogos/ncbalightmode.png',
                'dtb' => 'https://assets.kenyanstocks.com/symbols/dtk-logo-min.png',
                'stanbic' => 'https://www.developmentaid.org/files/organizationLogos/stanbic-bank-kenya-limited-180559.webp',
                'absa' => 'https://upload.wikimedia.org/wikipedia/commons/a/ae/Absa_Logo.svg',
                default => '',
            };

            $partners[] = [
                'name' => $provider['label'],
                'logo' => $logo,
            ];
        }

        return $partners;
    }

    /**
     * Display the searchable properties listing page.
     */
    public function properties(Request $request): View|RedirectResponse
    {
        if ($this->isPlatformMainHost()) {
            return redirect()->route('platform.pricing');
        }
        $query = $this->scopePublicPropertyUnits(
            PropertyUnit::query()
        )
            ->publiclyListed()
            ->whereHas('property')
            ->with(['property', 'publicImages']);

        if ($request->filled('city')) {
            $city = $request->string('city')->trim();
            $query->whereHas('property', function ($q) use ($city) {
                $q->where('city', 'like', '%'.$city.'%');
            });
        }

        if ($request->filled('q')) {
            $term = $request->string('q')->trim();
            $query->where(function ($q) use ($term) {
                $q->where('label', 'like', '%'.$term.'%')
                    ->orWhereHas('property', function ($pq) use ($term) {
                        $pq->where('name', 'like', '%'.$term.'%')
                            ->orWhere('city', 'like', '%'.$term.'%')
                            ->orWhere('address_line', 'like', '%'.$term.'%');
                    });
            });
        }

        if ($request->filled('min_rent') && is_numeric($request->input('min_rent'))) {
            $query->where('rent_amount', '>=', (float) $request->input('min_rent'));
        }

        if ($request->filled('max_rent') && is_numeric($request->input('max_rent'))) {
            $query->where('rent_amount', '<=', (float) $request->input('max_rent'));
        }

        $bedrooms = $request->input('bedrooms');
        if ($bedrooms !== null && $bedrooms !== '' && $bedrooms !== 'any') {
            $query->where('bedrooms', (int) $bedrooms);
        }

        $unitType = strtolower(trim($request->string('unit_type')->toString()));
        if (
            $unitType !== ''
            && Schema::hasColumn('property_units', 'unit_type')
            && array_key_exists($unitType, PropertyUnit::typeOptions())
        ) {
            $query->where('unit_type', $unitType);
        }

        $sort = $request->string('sort')->toString() ?: 'updated';
        match ($sort) {
            'rent_asc' => $query->orderBy('rent_amount')->orderBy('property_id'),
            'rent_desc' => $query->orderByDesc('rent_amount')->orderBy('property_id'),
            'featured' => $query->orderByDesc('public_listing_published')->orderByDesc('updated_at'),
            default => $query->orderByDesc('updated_at'),
        };

        $units = $query->paginate(12)->withQueryString();
        $filterCities = $this->availableCities();

        $sortLabel = match ($sort) {
            'rent_asc' => 'Rent: low to high',
            'rent_desc' => 'Rent: high to low',
            'featured' => 'Featured first',
            default => 'Recently updated',
        };

        $activeCity = trim((string) $request->string('city'));
        $seoTitle = $activeCity !== '' ? 'Properties in '.$activeCity : 'Available Properties';
        $seoDescription = $activeCity !== ''
            ? 'Explore verified rental properties in '.$activeCity.' with transparent pricing and current vacancy status.'
            : 'Explore verified property listings with up-to-date pricing, unit details, and availability.';

        return view('public.properties', [
            'units' => $units,
            'listingPlaceholderImage' => self::LISTING_PLACEHOLDER_IMAGE,
            'filterCities' => $filterCities,
            'filterUnitTypes' => PropertyUnit::typeOptions(),
            'sortLabel' => $sortLabel,
            'activeFilters' => $this->buildActiveFilters($request, $sort),
            'publicPageTitle' => $seoTitle,
            'publicPageDescription' => $seoDescription,
        ]);
    }

    /**
     * Apply public directory filters (location, type, budget, bedrooms).
     *
     * @param  Builder<PropertyUnit>  $query
     * @return Builder<PropertyUnit>
     */
    private function filterPublicListings(Builder $query, Request $request): Builder
    {
        if ($request->filled('city')) {
            $city = $request->string('city')->trim();
            $query->whereHas('property', function ($propertyQuery) use ($city) {
                $propertyQuery->where('city', $city);
            });
        }

        if ($request->filled('property_id')) {
            $query->where('property_id', $request->integer('property_id'));
        } elseif ($request->filled('area')) {
            $area = $request->string('area')->trim()->toString();
            $query->whereHas('property', function ($propertyQuery) use ($area) {
                $propertyQuery->where(function ($inner) use ($area) {
                    $inner->where('address_line', 'like', '%'.$area.'%')
                        ->orWhere('name', $area);
                });
            });
        }

        $unitType = strtolower(trim($request->string('unit_type')->toString()));
        if (
            $unitType !== ''
            && Schema::hasColumn('property_units', 'unit_type')
            && array_key_exists($unitType, PropertyUnit::typeOptions())
        ) {
            $query->where('unit_type', $unitType);
        }

        $bedrooms = $request->input('bedrooms');
        if ($bedrooms !== null && $bedrooms !== '' && $bedrooms !== 'any') {
            if ($bedrooms === '3plus' || $bedrooms === '3+') {
                $query->where('bedrooms', '>=', 3);
            } else {
                $query->where('bedrooms', (int) $bedrooms);
            }
        }

        $rentExpr = Schema::hasColumn('property_units', 'market_rent')
            ? '(CASE WHEN COALESCE(property_units.market_rent, 0) > 0 THEN property_units.market_rent ELSE property_units.rent_amount END)'
            : 'property_units.rent_amount';

        if ($request->filled('min_rent') && is_numeric($request->input('min_rent'))) {
            $query->whereRaw($rentExpr.' >= ?', [(float) $request->input('min_rent')]);
        }

        if ($request->filled('max_rent') && is_numeric($request->input('max_rent'))) {
            $query->whereRaw($rentExpr.' <= ?', [(float) $request->input('max_rent')]);
        }

        return $query;
    }

    /**
     * Get selectable city options from currently listed properties.
     */
    private function availableCities()
    {
        return $this->scopePublicProperties(
            Property::query()
        )
            ->whereHas('units', fn ($q) => $q->where('status', PropertyUnit::STATUS_VACANT))
            ->whereNotNull('city')
            ->where('city', '!=', '')
            ->distinct()
            ->orderBy('city')
            ->pluck('city')
            ->values();
    }

    /**
     * Display the details for a published vacant unit (public listing).
     */
    public function propertyDetails(int|string $id): View
    {
        abort_if($this->isPlatformMainHost(), 404);
        $unit = $this->scopePublicPropertyUnits(
            PropertyUnit::query()
        )
            ->publiclyListed()
            ->whereHas('property')
            ->whereKey($id)
            ->with(['property', 'publicImages', 'amenities'])
            ->firstOrFail();

        $publicBrand = PropertyWorkspaceBranding::publicSiteSnapshot();
        $listing = PublicListingPage::assemble(
            $unit,
            url()->current(),
            $publicBrand['company_name'],
            $publicBrand['contact_whatsapp'],
            $publicBrand['contact_phone'],
        );
        $imageUrls = $listing['gallery'];

        $similarUnits = $this->scopePublicPropertyUnits(
            PropertyUnit::query()
        )
            ->publiclyListed()
            ->whereHas('property')
            ->where('property_id', $unit->property_id)
            ->whereKeyNot($unit->id)
            ->with(['property', 'publicImages'])
            ->orderByDesc('public_listing_published')
            ->orderByDesc('updated_at')
            ->limit(3)
            ->get();

        $pageTitle = $unit->property->name.' — Unit '.$unit->label;
        $metaBits = array_filter([
            (string) $unit->property->city,
            $unit->bedrooms ? ($unit->bedrooms.' bedroom') : null,
            $unit->listedRentAmount() > 0 ? ('KES '.number_format($unit->listedRentAmount(), 0).' / month') : null,
        ]);
        $pageDescription = 'View '.$unit->label.' at '.$unit->property->name
            .(count($metaBits) ? ' in '.implode(', ', $metaBits) : '')
            .'. See photos, move-in costs, and availability before booking a visit.';
        $heroImage = ($imageUrls[0]['url'] ?? null) ?: self::LISTING_PLACEHOLDER_IMAGE;

        $companyName = $publicBrand['company_name'];
        $whatsAppDigits = $listing['whatsappDigits'];
        $phoneHref = preg_replace('/[^0-9\+]/', '', $publicBrand['contact_phone']);

        $offerSchema = [
            '@context' => 'https://schema.org',
            '@type' => 'Offer',
            'price' => $unit->listedRentAmount(),
            'priceCurrency' => 'KES',
            'availability' => 'https://schema.org/InStock',
            'url' => url()->current(),
        ];

        return view('public.property_details', [
            'unit' => $unit,
            'imageUrls' => $imageUrls,
            'listingPlaceholderImage' => self::LISTING_PLACEHOLDER_IMAGE,
            'similarUnits' => $similarUnits,
            'pageTitle' => $pageTitle,
            'publicPageTitle' => $pageTitle,
            'publicPageDescription' => $pageDescription,
            'publicPageImage' => $heroImage,
            'companyName' => $companyName,
            'whatsAppDigits' => $whatsAppDigits,
            'phoneHref' => $phoneHref,
            'offerSchema' => $offerSchema,
            'listing' => $listing,
        ]);
    }

    /**
     * Display the custom tenant/landlord signup logic landing.
     */
    public function signup(): View
    {
        return view('public.signup', [
            'publicPageTitle' => 'Create Your Account',
            'publicPageDescription' => 'Sign up to continue with property applications and tenant or landlord services.',
            'publicPageRobots' => 'noindex,nofollow',
        ]);
    }

    /**
     * Display the about us company information page.
     */
    public function about(): View
    {
        if ($this->isPlatformMainHost()) {
            return view('platform.about', [
                'siteContent' => PlatformWebsiteContent::all(),
            ]);
        }

        return view('public.about', [
            'publicPageTitle' => 'About Us',
            'publicPageDescription' => 'Learn about our property management team, our mission, and how we help landlords and tenants succeed.',
            'publicStats' => $this->publicStats(),
        ]);
    }

    /** Show platform legal pages on the platform host and agency pages on workspace hosts. */
    public function privacyPolicy(): View
    {
        if ($this->isPlatformMainHost()) {
            return view('platform.privacy', [
                'siteContent' => PlatformWebsiteContent::all(),
            ]);
        }

        return view('public.privacy');
    }

    public function termsOfService(): View
    {
        if ($this->isPlatformMainHost()) {
            return view('platform.terms', [
                'siteContent' => PlatformWebsiteContent::all(),
                'publicBrand' => PropertyWorkspaceBranding::publicSiteSnapshot(PlatformWebsiteContent::get('site_name')),
            ]);
        }

        return view('public.terms');
    }

    /**
     * Display the public contact form landing.
     */
    public function contact(Request $request): View
    {
        $propertyUnit = null;
        if ($request->filled('property_unit')) {
            $propertyUnit = $this->scopePublicPropertyUnits(
                PropertyUnit::query()
            )
                ->publiclyListed()
                ->whereHas('property')
                ->whereKey($request->integer('property_unit'))
                ->with('property')
                ->first();
        }

        $turnstile = app(CloudflareTurnstile::class);

        return view('public.contact', [
            'propertyUnit' => $propertyUnit,
            'contactIntent' => $request->string('intent')->toString() ?: 'general',
            'demoBookingConnected' => app(GoogleDemoCalendar::class)->isConnected(),
            'demoBookingTimezone' => config('demo_booking.timezone'),
            'demoBookingDaysAhead' => config('demo_booking.days_ahead'),
            'turnstileSiteKey' => $turnstile->isConfigured() ? config('services.cloudflare.turnstile.site_key') : null,
            'turnstileRequired' => $turnstile->isRequired(),
            'turnstileConfigured' => $turnstile->isConfigured(),
            'publicPageTitle' => 'Contact Us',
            'publicPageDescription' => 'Reach our property team for site visits, rental inquiries, and support with listings or applications.',
        ]);
    }

    public function feedback(): View
    {
        abort_unless($this->isPlatformMainHost(), 404);

        return view('platform.feedback', [
            'siteContent' => PlatformWebsiteContent::all(),
            'testimonials' => PlatformTestimonial::query()->where('status', 'approved')->orderBy('sort_order')->orderBy('id')->paginate(9),
        ]);
    }

    public function feedbackStore(Request $request): RedirectResponse
    {
        abort_unless($this->isPlatformMainHost(), 404);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'role' => ['nullable', 'string', 'max:160'],
            'company' => ['nullable', 'string', 'max:160'],
            'portfolio_units' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'email' => ['nullable', 'email', 'max:255'],
            'quote' => ['required', 'string', 'min:20', 'max:1500'],
            'consent_to_publish' => ['accepted'],
            'website_confirm' => ['nullable', 'max:0'],
        ]);

        PlatformTestimonial::query()->create([
            'name' => trim($data['name']),
            'role' => filled($data['role'] ?? null) ? trim($data['role']) : null,
            'company' => filled($data['company'] ?? null) ? trim($data['company']) : null,
            'portfolio_units' => $data['portfolio_units'] ?? null,
            'email' => $data['email'] ?? null,
            'quote' => trim($data['quote']),
            'consent_to_publish' => true,
            'status' => 'pending',
        ]);

        return redirect()->route('public.feedback')->with('feedback_submitted', true);
    }

    public function demoAvailability(Request $request, GoogleDemoCalendar $calendar): \Illuminate\Http\JsonResponse
    {
        abort_unless($calendar->isConnected(), 503, 'Demo booking is not connected yet.');
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d']]);

        try {
            return response()->json(['slots' => $calendar->availableSlots($data['date'])]);
        } catch (\Throwable $exception) {
            Log::error('Demo availability lookup failed.', ['exception' => $exception->getMessage()]);
            return response()->json(['message' => 'Availability is temporarily unavailable. Please try again.'], 503);
        }
    }

    /**
     * Store a public contact / newsletter / callback inquiry.
     */
    public function contactStore(Request $request): RedirectResponse
    {
        $calendar = app(GoogleDemoCalendar::class);
        $turnstile = app(CloudflareTurnstile::class);
        $data = $request->validate([
            'first_name' => ['nullable', 'string', 'max:120'],
            'last_name' => ['nullable', 'string', 'max:120'],
            'full_name' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:64'],
            'message' => ['nullable', 'string', 'max:5000'],
            'intent' => ['nullable', 'string', 'max:64'],
            'property_unit_id' => ['nullable', 'integer', 'exists:property_units,id'],
            'booking_start' => ['nullable', 'date'],
            'cf-turnstile-response' => ['nullable', 'string', 'max:2048'],
        ]);

        if ($turnstile->isRequired() && ! $turnstile->isConfigured()) {
            return back()->withErrors(['captcha' => 'Secure form verification is not configured yet. Please contact us directly.'])->withInput();
        }

        if ($turnstile->isRequired() && ! $turnstile->verify($data['cf-turnstile-response'] ?? null, $request)) {
            return back()->withErrors(['captcha' => 'Please complete the security check and submit the form again.'])->withInput();
        }

        $name = trim($data['full_name'] ?? trim(($data['first_name'] ?? '').' '.($data['last_name'] ?? '')));
        if ($name === '') {
            $name = 'Website visitor';
        }

        $intent = $data['intent'] ?? 'general';
        if ($intent === 'platform_demo' && $calendar->isConnected()) {
            if (empty($data['booking_start'])) {
                return back()->withErrors(['booking_start' => 'Choose an available demo time.'])->withInput();
            }

            $timezone = config('demo_booking.timezone');
            $start = \Illuminate\Support\Carbon::parse($data['booking_start'])->setTimezone($timezone);
            try {
                $slot = collect($calendar->availableSlots($start->toDateString()))
                    ->first(fn ($item) => \Illuminate\Support\Carbon::parse($item['start'])->equalTo($start));
            } catch (\Throwable $exception) {
                Log::error('Demo slot recheck failed.', ['exception' => $exception->getMessage()]);
                return back()->withErrors(['booking_start' => 'We could not confirm availability. Please try again.'])->withInput();
            }
            if (! $slot) {
                return back()->withErrors(['booking_start' => 'That time is no longer available. Choose another slot.'])->withInput();
            }

            $end = \Illuminate\Support\Carbon::parse($slot['end'])->setTimezone($timezone);
            try {
                $event = $calendar->createMeetEvent([
                    'name' => $name,
                    'email' => $data['email'],
                    'message' => $data['message'] ?? '',
                ], $start, $end);
            } catch (\Throwable $exception) {
                Log::error('Google Calendar demo event creation failed.', ['exception' => $exception->getMessage()]);
                return back()->withErrors(['booking_start' => 'We could not book this time. Please try another slot.'])->withInput();
            }
            $booking = DemoBooking::query()->create([
                'name' => $name,
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'message' => $data['message'] ?? null,
                'starts_at' => $start,
                'ends_at' => $end,
                'timezone' => $timezone,
                'google_event_id' => $event['event_id'],
                'meet_url' => $event['meet_url'],
                'status' => 'confirmed',
            ]);

            $timeLabel = $start->format('l, j M Y · g:i A').' '.$timezone;
            $brandName = PropertyWorkspaceBranding::publicSiteSnapshot(PlatformWebsiteContent::get('site_name'))['company_name'];
            $confirmation = "Your {$brandName} demo is booked for {$timeLabel}.".($event['meet_url'] ? " Join the Google Meet: {$event['meet_url']}" : ' Google Calendar will send the meeting invitation shortly.');
            try {
                Mail::raw($confirmation, fn ($mail) => $mail->to($booking->email)->subject("Your {$brandName} demo is confirmed"));
            } catch (\Throwable $exception) {
                Log::error('Demo booking confirmation email failed.', ['booking_id' => $booking->id, 'exception' => $exception->getMessage()]);
            }
            if (filled(config('demo_booking.notification_email'))) {
                try {
                    Mail::raw("{$name} booked a demo for {$timeLabel}.\nEmail: {$booking->email}\nPhone: ".($booking->phone ?: '—')."\nMessage: ".($booking->message ?: '—')."\nMeet: ".($booking->meet_url ?: 'pending'),
                        fn ($mail) => $mail->to(config('demo_booking.notification_email'))->subject("New {$brandName} demo booking"));
                } catch (\Throwable $exception) {
                    Log::error('Demo booking team notification failed.', ['booking_id' => $booking->id, 'exception' => $exception->getMessage()]);
                }
            }

            PmMessageLog::query()->create([
                'user_id' => null,
                'channel' => 'system',
                'to_address' => 'demo-booking',
                'subject' => "Confirmed {$brandName} demo — ".$name,
                'body' => "Booking #{$booking->id} | {$booking->email} | {$timeLabel} | ".($booking->meet_url ?: 'Meet link pending'),
                'delivery_status' => 'confirmed',
                'delivery_error' => null,
                'sent_at' => now(),
            ]);

            return redirect()->route('public.thank_you', [
                'type' => 'demo_booked', 'meeting_time' => $timeLabel, 'meet_url' => $booking->meet_url,
            ]);
        }
        $unitLabel = null;
        $publicUnit = null;
        if (! empty($data['property_unit_id'])) {
            $publicUnit = $this->scopePublicPropertyUnits(PropertyUnit::query())
                ->publiclyListed()->with('property')->whereKey($data['property_unit_id'])->first();
            abort_unless($publicUnit && $publicUnit->property, 404);
            $unitLabel = $publicUnit->property->name.' / '.$publicUnit->label;
        }

        $bodyParts = array_filter([
            'Intent: '.$intent,
            'Name: '.$name,
            'Email: '.$data['email'],
            'Phone: '.($data['phone'] ?? '—'),
            'Unit: '.($unitLabel ?? '—'),
            'Message: '.($data['message'] ?? '—'),
            'Source: public.contact',
        ]);

        PmMessageLog::query()->create([
            'user_id' => null,
            'channel' => 'system',
            'to_address' => 'agents',
            'subject' => 'Public contact inquiry — '.$intent,
            'body' => implode(' | ', $bodyParts),
            'delivery_status' => 'new',
            'delivery_error' => null,
            'sent_at' => now(),
        ]);

        if ($publicUnit && Schema::hasTable('pm_listing_leads')) {
            PmListingLead::query()->create([
                'name' => $name,
                'phone' => $data['phone'] ?? null,
                'email' => $data['email'],
                'source' => 'Public website viewing request',
                'stage' => 'new',
                'property_unit_id' => $publicUnit->id,
                'notes' => trim(($data['message'] ?? 'Viewing requested')."\nIntent: ".$intent),
            ]);
        }

        return redirect()->route('public.thank_you', ['type' => 'contact']);
    }

    /**
     * Display the application wizard: search first, then pick a vacant unit, then details.
     */
    public function apply(Request $request): View|RedirectResponse
    {
        if ($this->isPlatformMainHost()) {
            return redirect()->route('platform.signup');
        }
        $propertyUnitId = $request->integer('property_unit') ?: $request->integer('property_unit_id');
        if ($propertyUnitId <= 0 && old('property_unit_id')) {
            $propertyUnitId = (int) old('property_unit_id');
        }

        $applyUnit = null;
        if ($propertyUnitId > 0) {
            $applyUnit = $this->scopePublicPropertyUnits(
                PropertyUnit::query()
            )
                ->publiclyListed()
                ->whereHas('property')
                ->whereKey($propertyUnitId)
                ->with(['property', 'publicImages'])
                ->first();
        }

        $applyCatalog = [];
        if ($applyUnit === null) {
            $catalogUnits = $this->scopePublicPropertyUnits(
                PropertyUnit::query()
            )
                ->publiclyListed()
                ->whereHas('property')
                ->with('property:id,name,city,address_line')
                ->get();

            $applyCatalog = PublicApplyCatalog::rows($catalogUnits);
        }

        $wantsResults = $request->boolean('results');
        $hasLocation = $request->filled('city') || $request->filled('property_id');
        $matchingUnits = collect();
        if ($applyUnit === null && $wantsResults && $hasLocation) {
            $matchingUnits = $this->filterPublicListings(
                $this->scopePublicPropertyUnits(PropertyUnit::query())
                    ->publiclyListed()
                    ->whereHas('property')
                    ->with(['property', 'publicImages']),
                $request
            )
                ->orderByDesc('public_listing_published')
                ->orderByDesc('updated_at')
                ->limit(12)
                ->get();
        }

        $applyStep = $applyUnit ? 'details' : ($wantsResults && $hasLocation ? 'matches' : 'search');

        return view('public.apply', [
            'applyUnit' => $applyUnit,
            'matchingUnits' => $matchingUnits,
            'applyStep' => $applyStep,
            'applyCatalog' => $applyCatalog,
            'listingPlaceholderImage' => self::LISTING_PLACEHOLDER_IMAGE,
            'applyHeroImage' => self::APPLY_HERO_IMAGE,
            'publicPageTitle' => 'Apply for a Rental',
            'publicPageDescription' => 'Choose a location and vacant unit first, then submit your application.',
            'publicPageImage' => self::APPLY_HERO_IMAGE,
            'publicPageRobots' => 'noindex,nofollow',
        ]);
    }

    /**
     * Store a public rental application so agents can review and onboard.
     */
    public function applyStore(Request $request): RedirectResponse
    {
        if ($this->isPlatformMainHost()) {
            return redirect()->route('platform.signup');
        }
        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:64'],
            'email' => ['nullable', 'email', 'max:255'],
            'id_number' => ['nullable', 'string', 'max:64'],
            'employer' => ['nullable', 'string', 'max:255'],
            'monthly_income' => ['nullable', 'string', 'max:64'],
            'occupants' => ['nullable', 'integer', 'min:1', 'max:20'],
            'viewing_slot' => ['nullable', 'string', 'max:64'],
            'move_in_date' => ['nullable', 'date'],
            'property_unit_id' => ['required', 'integer'],
        ]);

        $listedUnit = $this->scopePublicPropertyUnits(PropertyUnit::query())
            ->publiclyListed()
            ->whereHas('property')
            ->whereKey($data['property_unit_id'])
            ->first();

        if (! $listedUnit) {
            return redirect()
                ->route('public.apply')
                ->withErrors(['property_unit_id' => 'That unit is no longer available. Choose another location or listing.']);
        }

        $notesParts = [];
        if (! empty($data['move_in_date'] ?? null)) {
            $notesParts[] = 'Move-in: '.$data['move_in_date'];
        }
        if (! empty($data['id_number'] ?? null)) {
            $notesParts[] = 'ID: '.$data['id_number'];
        }
        if (! empty($data['employer'] ?? null)) {
            $notesParts[] = 'Employer: '.$data['employer'];
        }
        if (! empty($data['monthly_income'] ?? null)) {
            $notesParts[] = 'Income: '.$data['monthly_income'];
        }
        if (! empty($data['occupants'] ?? null)) {
            $notesParts[] = 'Occupants: '.$data['occupants'];
        }
        if (! empty($data['viewing_slot'] ?? null)) {
            $notesParts[] = 'Viewing: '.$data['viewing_slot'];
        }
        $notesParts[] = 'Source: public.apply';

        $application = PmListingApplication::query()->create([
            'property_unit_id' => $data['property_unit_id'] ?? null,
            'applicant_name' => $data['full_name'],
            'applicant_phone' => $data['phone'],
            'applicant_email' => $data['email'] ?? null,
            'status' => 'received',
            'notes' => implode(' | ', $notesParts),
        ]);

        $unitLabel = null;
        if (! empty($application->property_unit_id)) {
            $unit = PropertyUnit::query()->with('property')->find($application->property_unit_id);
            if ($unit && $unit->property) {
                $unitLabel = $unit->property->name.'/'.$unit->label;
            }
        }

        PmMessageLog::query()->create([
            'user_id' => null,
            'channel' => 'system',
            'to_address' => 'agents',
            'subject' => 'New public rental application #'.$application->id,
            'body' => 'Applicant: '.$application->applicant_name
                .' | Phone: '.($application->applicant_phone ?: '—')
                .' | Email: '.($application->applicant_email ?: '—')
                .' | Unit: '.($unitLabel ?: 'Not specified')
                .' | '.$application->notes,
            'delivery_status' => 'new',
            'delivery_error' => null,
            'sent_at' => now(),
        ]);

        return redirect()->route('public.thank_you');
    }

    /**
     * Display the post-application/inquiry thank you confirmation page.
     */
    public function thankYou(Request $request): View
    {
        $type = $request->string('type')->toString() ?: 'application';

        return view('public.thank_you', [
            'thankYouType' => $type,
            'publicBrandName' => PropertyWorkspaceBranding::publicSiteSnapshot(PlatformWebsiteContent::get('site_name'))['company_name'],
            'demoMeetingTime' => $type === 'demo_booked' ? $request->query('meeting_time') : null,
            'demoMeetUrl' => $type === 'demo_booked' && parse_url((string) $request->query('meet_url'), PHP_URL_HOST) === 'meet.google.com'
                ? $request->query('meet_url') : null,
            'publicPageTitle' => match ($type) {
                'contact' => 'Message Received',
                'demo_booked' => 'Demo Booked',
                default => 'Application Received',
            },
            'publicPageDescription' => 'Thank you. Your request has been received and our team will contact you.',
            'publicPageRobots' => 'noindex,nofollow',
        ]);
    }

    /**
     * Build removable filter chip metadata for the properties index.
     *
     * @return array<int, array{label: string, removeUrl: string}>
     */
    private function buildActiveFilters(Request $request, string $sort): array
    {
        $filters = [];
        $base = collect($request->query())->except(['page']);

        if ($request->filled('city')) {
            $remaining = $base->except(['city']);
            $filters[] = [
                'label' => 'Location: '.$request->string('city'),
                'removeUrl' => route('public.properties', $remaining->all()),
            ];
        }

        if ($request->filled('unit_type')) {
            $type = PropertyUnit::typeOptions()[$request->string('unit_type')->toString()] ?? $request->string('unit_type');
            $remaining = $base->except(['unit_type']);
            $filters[] = [
                'label' => 'Type: '.$type,
                'removeUrl' => route('public.properties', $remaining->all()),
            ];
        }

        $bedrooms = $request->input('bedrooms');
        if ($bedrooms !== null && $bedrooms !== '' && $bedrooms !== 'any') {
            $label = (int) $bedrooms === 0 ? 'Studio' : (int) $bedrooms.' bed';
            $remaining = $base->except(['bedrooms']);
            $filters[] = [
                'label' => $label,
                'removeUrl' => route('public.properties', $remaining->all()),
            ];
        }

        if ($request->filled('min_rent')) {
            $remaining = $base->except(['min_rent']);
            $filters[] = [
                'label' => 'Min KES '.number_format((float) $request->input('min_rent'), 0),
                'removeUrl' => route('public.properties', $remaining->all()),
            ];
        }

        if ($request->filled('max_rent')) {
            $remaining = $base->except(['max_rent']);
            $filters[] = [
                'label' => 'Max KES '.number_format((float) $request->input('max_rent'), 0),
                'removeUrl' => route('public.properties', $remaining->all()),
            ];
        }

        if ($request->filled('q')) {
            $remaining = $base->except(['q']);
            $filters[] = [
                'label' => 'Search: '.$request->string('q'),
                'removeUrl' => route('public.properties', $remaining->all()),
            ];
        }

        if ($sort !== 'updated') {
            $remaining = $base->except(['sort']);
            $filters[] = [
                'label' => 'Sort: '.match ($sort) {
                    'rent_asc' => 'Price low',
                    'rent_desc' => 'Price high',
                    'featured' => 'Featured',
                    default => $sort,
                },
                'removeUrl' => route('public.properties', $remaining->all()),
            ];
        }

        return $filters;
    }

    private function publicSiteAgentUserId(): ?int
    {
        return PropertyWorkspaceBranding::resolvePublicSiteAgentUserId();
    }

    private function scopePublicPropertyUnits(Builder $query): Builder
    {
        $agentId = $this->publicSiteAgentUserId();
        if ($agentId !== null && Schema::hasColumn('properties', 'agent_user_id')) {
            $query->whereHas('property', fn ($q) => $q->where('properties.agent_user_id', $agentId));
        }

        return $query;
    }

    private function scopePublicProperties(Builder $query): Builder
    {
        $agentId = $this->publicSiteAgentUserId();
        if ($agentId !== null && Schema::hasColumn('properties', 'agent_user_id')) {
            $query->where('agent_user_id', $agentId);
        }

        return $query;
    }

    /**
     * @return array{properties: int, vacant_listings: int, landlords: int, tenants: int}
     */
    private function publicStats(): array
    {
        $agentId = $this->publicSiteAgentUserId();

        $propertiesQuery = $this->scopePublicProperties(Property::query());
        $vacantQuery = $this->scopePublicPropertyUnits(
            PropertyUnit::query()->where('status', PropertyUnit::STATUS_VACANT)
        );

        $tenantsQuery = PmTenant::query();
        if ($agentId !== null && Schema::hasColumn('pm_tenants', 'agent_user_id')) {
            $tenantsQuery->where('agent_user_id', $agentId);
        }

        $landlordsQuery = User::query()->where('property_portal_role', 'landlord');
        if ($agentId !== null && Schema::hasTable('property_landlord') && Schema::hasColumn('properties', 'agent_user_id')) {
            $landlordsQuery->whereIn('id', function ($q) use ($agentId) {
                $q->select('property_landlord.user_id')
                    ->from('property_landlord')
                    ->join('properties', 'properties.id', '=', 'property_landlord.property_id')
                    ->where('properties.agent_user_id', $agentId);
            });
        }

        return [
            'properties' => $propertiesQuery->count(),
            'vacant_listings' => $vacantQuery->count(),
            'landlords' => $landlordsQuery->count(),
            'tenants' => $tenantsQuery->count(),
        ];
    }

    private function isPlatformMainHost(): bool
    {
        $mainHost = PropertyWorkspaceBranding::normalizePublicHost((string) parse_url((string) config('app.url'), PHP_URL_HOST));

        return $mainHost !== '' && PropertyWorkspaceBranding::normalizePublicHost((string) request()->getHost()) === $mainHost;
    }
}
