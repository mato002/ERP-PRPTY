<x-public-layout
    :page-title="$publicPageTitle ?? null"
    :page-description="$publicPageDescription ?? null"
>
    <x-public.hero-search
        :available-cities="$availableCities"
        :available-unit-types="$availableUnitTypes"
        :hero-image="$heroImage ?? $listingPlaceholderImage"
        :stats="$publicStats ?? []"
    />

    {{-- Featured listings --}}
    <section class="py-10 sm:py-16 bg-white">
        <div class="public-container">
            <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4 mb-6 sm:mb-10 public-animate-in">
                <div>
                    <p class="text-xs font-bold uppercase tracking-[0.18em] text-emerald-600 mb-2">Handpicked for you</p>
                    <h2 class="public-section-title">Featured properties</h2>
                    <p class="public-section-subtitle">Verified vacant units with professional management — updated live from our operations platform.</p>
                </div>
                <a href="{{ route('public.properties', ['sort' => 'featured']) }}" class="public-btn public-btn-secondary shrink-0">
                    View all listings
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                </a>
            </div>

            @if ($featuredUnits->isNotEmpty())
                <div class="public-listing-grid">
                    @foreach ($featuredUnits as $unit)
                        <x-public.property-card :unit="$unit" :placeholder-image="$listingPlaceholderImage" :featured="true" />
                    @endforeach
                </div>
            @else
                <x-public.empty-state
                    title="New listings coming soon"
                    description="We're preparing verified properties for you. Check back shortly or contact us to get notified first."
                    action-label="Contact our team"
                    :action-url="route('public.contact')"
                />
            @endif

            {{-- Quick discovery chips --}}
            @if (! empty($availableUnitTypes))
                <div class="mt-8 sm:mt-10 public-animate-in">
                    <p class="text-xs font-bold uppercase tracking-wide text-gray-500 mb-3">Browse by type</p>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($availableUnitTypes as $typeValue => $typeLabel)
                            <a href="{{ route('public.properties', ['unit_type' => $typeValue, 'sort' => 'featured']) }}" class="inline-flex items-center rounded-full border border-gray-200 bg-gray-50 px-4 py-2 text-xs sm:text-sm font-bold text-gray-700 hover:border-emerald-300 hover:bg-emerald-50 hover:text-emerald-800 transition-colors">
                                {{ $typeLabel }}
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </section>

    <x-public.why-choose-us :stats="$publicStats ?? []" />

    <section class="public-home-next-step">
        <div class="public-container">
            <div class="public-home-next-step-inner public-animate-in">
                <div class="max-w-2xl">
                    <p class="text-emerald-700 text-xs font-bold uppercase tracking-[0.14em] mb-2">For property owners</p>
                    <h2 class="text-2xl sm:text-3xl font-bold text-gray-950 tracking-tight mb-3">Need help managing a property?</h2>
                    <p class="text-gray-600 leading-relaxed">Talk with our team about tenant placement, rent collection, and ongoing care for your property.</p>
                </div>
                <div class="flex flex-col sm:flex-row gap-3 sm:items-center">
                    <a href="{{ route('public.contact', ['intent' => 'landlord']) }}" class="public-btn public-btn-primary !rounded-xl">Talk to our team</a>
                    <a href="{{ route('public.about') }}" class="public-link-subtle">How management works <span aria-hidden="true">→</span></a>
                </div>
            </div>
        </div>
    </section>
</x-public-layout>
