@props([
    'stats' => [],
])

<section {{ $attributes->merge(['class' => 'public-operations-section']) }}>
    <div class="public-container">
        <div class="public-operations-heading public-animate-in">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.14em] text-emerald-700 mb-2">Property, properly managed</p>
                <h2 class="public-section-title">A clearer way to rent and manage</h2>
            </div>
            <p class="public-section-subtitle">Find an available home, apply online, or speak with our team about managing your property.</p>
        </div>

        <div class="public-operations-list">
            @foreach ([
                ['number' => '01', 'title' => 'Find a home', 'desc' => 'Search current vacancies by location, property type, rent, and bedrooms.', 'icon' => 'M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z'],
                ['number' => '02', 'title' => 'Apply and arrange a viewing', 'desc' => 'Send an application or contact the team to discuss a property and next steps.', 'icon' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'],
                ['number' => '03', 'title' => 'Get support from the management team', 'desc' => 'Tenants and owners can reach the team about payments, maintenance, and property management.', 'icon' => 'M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z'],
            ] as $item)
                <article class="public-operation-item">
                    <span class="public-operation-number">{{ $item['number'] }}</span>
                    <div class="public-operation-icon">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $item['icon'] }}"/></svg>
                    </div>
                    <div>
                        <h3 class="text-base sm:text-lg font-semibold text-gray-900 mb-1">{{ $item['title'] }}</h3>
                        <p class="text-sm text-gray-600 leading-relaxed">{{ $item['desc'] }}</p>
                    </div>
                </article>
            @endforeach
        </div>

        @if (collect($stats)->contains(fn ($value) => (int) $value > 0))
            <div class="public-stats-bar mt-10 sm:mt-14 public-animate-in">
                @foreach ([
                    'properties' => 'Properties managed',
                    'vacant_listings' => 'Available now',
                    'landlords' => 'Landlord partners',
                    'tenants' => 'Active tenants',
                ] as $key => $label)
                    @if ((int) ($stats[$key] ?? 0) > 0)
                        <div class="text-center">
                            <p class="public-stat-value">{{ number_format((int) $stats[$key]) }}</p>
                            <p class="public-stat-label">{{ $label }}</p>
                        </div>
                    @endif
                @endforeach
            </div>
        @endif
    </div>
</section>
