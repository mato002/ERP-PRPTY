@php
    $listing = $listing ?? [];
    $title = $pageTitle ?? $unit->property->name.' — Unit '.$unit->label;
    $addr = $listing['neighborhood']['address'] ?? trim(collect([$unit->property->address_line, $unit->property->city])->filter()->implode(', '));
    $rentDisplay = 'KES '.number_format($listing['rent'] ?? $unit->listedRentAmount(), 0);
    $desc = $listing['description'] ?? $unit->public_listing_description;
    $facts = $listing['facts'] ?? [];
    $mapsUrl = $listing['neighborhood']['maps_url'] ?? ('https://www.google.com/maps/search/?api=1&query='.rawurlencode($addr !== '' ? $addr : $unit->property->name));
    $mapEmbedUrl = $listing['neighborhood']['embed_url'] ?? ('https://maps.google.com/maps?q='.rawurlencode($addr !== '' ? $addr : $unit->property->name).'&t=&z=15&ie=UTF8&iwloc=&output=embed');
    $currentPage = $listing['listingUrl'] ?? url()->current();
    $listingQrCode = (new \chillerlan\QRCode\QRCode())->render($currentPage);
    $listingImage = $publicPageImage
        ?? (is_array($imageUrls[0] ?? null) ? ($imageUrls[0]['url'] ?? null) : ($imageUrls[0] ?? null))
        ?? $listingPlaceholderImage;
    $whatsAppDigits = $listing['whatsappDigits'] ?? ($whatsAppDigits ?? '');
    $whatsappUrl = $listing['whatsappUrl'] ?? '';
    $shareText = $listing['shareText'] ?? $title;
    $availableLabel = $listing['availableLabel'] ?? 'Available now';
    $breadcrumbSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'BreadcrumbList',
        'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => url('/')],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Properties', 'item' => route('public.properties')],
            ['@type' => 'ListItem', 'position' => 3, 'name' => $title, 'item' => $currentPage],
        ],
    ];
    $residenceSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'Apartment',
        'name' => $title,
        'description' => $publicPageDescription ?? null,
        'url' => $currentPage,
        'image' => $listingImage,
        'numberOfRooms' => max(1, (int) $unit->bedrooms),
        'address' => [
            '@type' => 'PostalAddress',
            'streetAddress' => (string) ($unit->property->address_line ?? ''),
            'addressLocality' => (string) ($unit->property->city ?? ''),
            'addressCountry' => 'KE',
        ],
        'offers' => $offerSchema ?? null,
    ];
@endphp
<x-public-layout
    :page-title="$title"
    :page-description="$publicPageDescription ?? null"
    :page-image="$listingImage"
>
    @push('head')
        <script type="application/ld+json">{!! json_encode($breadcrumbSchema, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) !!}</script>
        <script type="application/ld+json">{!! json_encode($residenceSchema, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) !!}</script>
    @endpush

    <div class="public-container py-4 sm:py-6 public-animate-in" x-data="listingShareSave(@js($currentPage), @js($shareText))">
        <nav class="text-xs text-gray-500 mb-4 flex flex-wrap items-center gap-1.5" aria-label="Breadcrumb">
            <a href="{{ route('public.home') }}" class="hover:text-emerald-600">Home</a>
            <span>/</span>
            <a href="{{ route('public.properties') }}" class="hover:text-emerald-600">Properties</a>
            <span>/</span>
            <span class="text-gray-800 font-semibold truncate">{{ $unit->property->name }}</span>
        </nav>

        <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-3 mb-4">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2 mb-2">
                    <span class="public-badge public-badge-available">{{ $availableLabel }}</span>
                    @if ($unit->public_listing_published)
                        <span class="public-badge public-badge-verified">Verified listing</span>
                    @endif
                    <span class="text-xs text-gray-500">Updated {{ $unit->updated_at->diffForHumans() }}</span>
                </div>
                <h1 class="text-2xl sm:text-3xl lg:text-4xl font-black text-gray-900 tracking-tight">{{ $unit->property->name }}</h1>
                <p class="text-base text-gray-600 mt-1">Unit {{ $unit->label }} · {{ $unit->unitTypeLabel() }} · {{ $unit->bedroomsLabel() }}</p>
                @if ($addr !== '')
                    <p class="text-sm text-gray-500 mt-2 flex items-start gap-1.5">
                        <svg class="w-4 h-4 text-emerald-500 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        {{ $addr }}
                    </p>
                @endif
            </div>
            <div class="flex flex-col items-start lg:items-end gap-2 shrink-0">
                <p class="text-2xl sm:text-3xl font-black text-emerald-700">{{ $rentDisplay }}<span class="text-sm font-semibold text-gray-500">{{ !empty($listing['isSale']) ? ' asking' : ' /mo' }}</span></p>
                <div class="flex flex-wrap gap-2">
                    <button type="button" @click="$store.publicFavorites.toggle('{{ $unit->id }}')" class="public-btn public-btn-secondary !min-h-[2.25rem] !text-xs !rounded-lg">
                        <span x-text="$store.publicFavorites.isSaved('{{ $unit->id }}') ? 'Saved' : 'Save'"></span>
                    </button>
                    <button type="button" @click="shareListing()" class="public-btn public-btn-secondary !min-h-[2.25rem] !text-xs !rounded-lg">Share</button>
                    @if ($whatsappUrl)
                        <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener noreferrer" class="public-btn !min-h-[2.25rem] !text-xs !rounded-lg bg-[#25D366] text-white">Chat on WhatsApp</a>
                    @endif
                </div>
                <p x-show="copied" x-cloak class="text-xs font-semibold text-emerald-700">Link copied</p>
                @if ($unit->public_listing_published)
                    <details class="mt-2 rounded-xl border border-gray-200 bg-white p-3 text-left">
                        <summary class="cursor-pointer text-xs font-bold text-emerald-800">QR code for this listing</summary>
                        <div class="mt-3 flex items-center gap-3">
                            <img src="{{ $listingQrCode }}" alt="QR code linking to {{ $title }}" class="h-24 w-24 rounded border border-gray-100 bg-white p-1">
                            <div><p class="text-xs text-gray-600">Scan to open this public listing.</p><button type="button" data-property-qr-print data-qr-image="{{ $listingQrCode }}" data-qr-title="{{ $title }}" class="mt-2 rounded-lg bg-emerald-700 px-3 py-2 text-xs font-bold text-white">Print QR code</button></div>
                        </div>
                    </details>
                @endif
            </div>
        </div>

        <x-public.property-gallery
            :images="$imageUrls ?? []"
            :title="$title"
            :placeholder="$listingPlaceholderImage"
            :has-uploaded-media="$listing['hasUploadedMedia'] ?? false"
        />
    </div>
    <section class="public-container pb-8" id="book-viewing">
        <div class="max-w-3xl rounded-2xl border border-gray-200 bg-white p-5 shadow-sm sm:p-7">
            <h2 class="text-xl font-black text-gray-900">Book a viewing</h2>
            <p class="mt-1 text-sm text-gray-600">Send your details and the agent will follow up to arrange a visit for {{ $unit->property->name }} / {{ $unit->label }}.</p>
            <form method="POST" action="{{ route('public.contact.store') }}" class="mt-5 grid gap-4 sm:grid-cols-2">
                @csrf
                <input type="hidden" name="intent" value="viewing">
                <input type="hidden" name="property_unit_id" value="{{ $unit->id }}">
                <label class="text-sm font-semibold text-gray-700">Your name<input name="full_name" required maxlength="255" class="mt-1 w-full rounded-xl border-gray-200 text-sm" autocomplete="name"></label>
                <label class="text-sm font-semibold text-gray-700">Phone number<input name="phone" required maxlength="64" class="mt-1 w-full rounded-xl border-gray-200 text-sm" autocomplete="tel" placeholder="07xx xxx xxx"></label>
                <label class="text-sm font-semibold text-gray-700 sm:col-span-2">Email<input type="email" name="email" required maxlength="255" class="mt-1 w-full rounded-xl border-gray-200 text-sm" autocomplete="email"></label>
                <label class="text-sm font-semibold text-gray-700 sm:col-span-2">Preferred viewing time / message<textarea name="message" rows="3" maxlength="5000" class="mt-1 w-full rounded-xl border-gray-200 text-sm" placeholder="Tell the agent when you would like to visit."></textarea></label>
                <button type="submit" class="public-btn public-btn-primary sm:col-span-2 sm:justify-self-start">Request a viewing</button>
            </form>
        </div>
    </section>
    <script>
        document.querySelectorAll('[data-property-qr-print]').forEach(button => button.addEventListener('click', () => {
            const image = button.dataset.qrImage;
            const title = button.dataset.qrTitle;
            const popup = window.open('', '_blank', 'width=520,height=640');
            if (!popup) return;
            popup.document.write(`<!doctype html><html><head><title>Listing QR code</title><style>body{font:16px Arial,sans-serif;text-align:center;padding:36px;color:#102e2a}img{width:280px;height:280px}h1{font-size:22px}</style></head><body><h1>${title.replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]))}</h1><img src="${image}" alt="Listing QR code"><p>Scan to view this property listing</p></body></html>`);
            popup.document.close();
            popup.onload = () => { popup.focus(); popup.print(); };
        }));
    </script>

    <x-public.mobile-action-bar
        :unit="$unit"
        :whats-app-digits="$whatsAppDigits"
        :phone-href="$phoneHref ?? ''"
        :whatsapp-url="$whatsappUrl"
    />

    <div class="public-container pb-12 sm:pb-16">
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 lg:gap-10">
            <div class="lg:col-span-2 space-y-8 sm:space-y-10 order-2 lg:order-1">
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                    @foreach ($facts as $stat)
                        <div class="rounded-xl border border-gray-100 bg-gray-50 p-3 sm:p-4 text-center">
                            <p class="text-[10px] font-bold uppercase tracking-wide text-gray-500">{{ $stat['label'] }}</p>
                            <p class="text-sm sm:text-base font-black text-gray-900 mt-1">{{ $stat['value'] }}</p>
                        </div>
                    @endforeach
                </div>

                @if (! empty($listing['moveInLines']))
                    <section>
                        <h2 class="text-xl font-black text-gray-900 mb-4">Move-in cost</h2>
                        <div class="rounded-2xl border border-gray-100 overflow-hidden">
                            <table class="w-full text-sm">
                                <tbody>
                                    @foreach ($listing['moveInLines'] as $line)
                                        <tr class="border-b border-gray-50">
                                            <td class="px-4 py-3 text-gray-700">
                                                {{ $line['label'] }}
                                                @if (! empty($line['hint']))
                                                    <span class="block text-xs text-gray-400">{{ $line['hint'] }}</span>
                                                @endif
                                            </td>
                                            <td class="px-4 py-3 text-right font-bold text-gray-900">KES {{ number_format($line['amount'], 0) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                                <tfoot>
                                    <tr class="bg-emerald-50">
                                        <td class="px-4 py-3 font-black text-gray-900">Estimated to move in</td>
                                        <td class="px-4 py-3 text-right font-black text-emerald-800">KES {{ number_format($listing['moveInTotal'] ?? 0, 0) }}</td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                        @if (! empty($listing['monthlyExtras']))
                            <p class="mt-3 text-xs font-bold uppercase tracking-wide text-gray-500">Ongoing monthly charges</p>
                            <ul class="mt-2 space-y-1 text-sm text-gray-700">
                                @foreach ($listing['monthlyExtras'] as $extra)
                                    <li class="flex justify-between gap-3">
                                        <span>{{ $extra['label'] }}</span>
                                        <span class="font-semibold">KES {{ number_format($extra['amount'], 0) }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </section>
                @endif

                <section>
                    <h2 class="text-xl font-black text-gray-900 mb-4">About this unit</h2>
                    <div class="prose prose-sm sm:prose-base text-gray-600 max-w-none">
                        <div class="leading-relaxed whitespace-pre-line">{{ $desc }}</div>
                    </div>
                </section>

                @if (! empty($listing['videos']))
                    <section>
                        <h2 class="text-xl font-black text-gray-900 mb-4">Walkthrough</h2>
                        <div class="space-y-4">
                            @foreach ($listing['videos'] as $video)
                                <video src="{{ $video['url'] }}" class="w-full rounded-2xl bg-black max-h-[28rem]" controls playsinline preload="metadata"></video>
                            @endforeach
                        </div>
                    </section>
                @endif
                @if (! empty($listing['videoEmbedUrl']))
                    <section>
                        <h2 class="text-xl font-black text-gray-900 mb-4">Video tour</h2>
                        <div class="aspect-video overflow-hidden rounded-2xl bg-black"><iframe src="{{ $listing['videoEmbedUrl'] }}" title="Property video tour" class="h-full w-full" loading="lazy" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" allowfullscreen></iframe></div>
                    </section>
                @endif

                @if (! empty($listing['floorPlans']))
                    <section>
                        <h2 class="text-xl font-black text-gray-900 mb-4">Floor plan</h2>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            @foreach ($listing['floorPlans'] as $plan)
                                <img src="{{ $plan['url'] }}" alt="Floor plan" class="w-full rounded-2xl border border-gray-100 object-contain bg-slate-50">
                            @endforeach
                        </div>
                    </section>
                @endif

                <section>
                    <h2 class="text-xl font-black text-gray-900 mb-4">Features</h2>
                    @if (! empty($listing['amenities']))
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            @foreach ($listing['amenities'] as $amenity)
                                <div class="flex items-start gap-2 text-sm font-semibold text-gray-700">
                                    <svg class="w-5 h-5 text-emerald-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                    <span>{{ $amenity }}</span>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <p class="text-sm text-gray-500">Ask us on WhatsApp for water, parking, and what is included with rent.</p>
                    @endif
                </section>

                <section>
                    <h2 class="text-xl font-black text-gray-900 mb-4">Neighborhood</h2>
                    @if (! empty($listing['neighborhood']['city']))
                        <p class="text-sm text-gray-600 mb-3">This unit is in {{ $listing['neighborhood']['city'] }}@if ($addr) — {{ $addr }}@endif. Ask us about commute, schools, and nearby shops when you book a viewing.</p>
                    @endif
                    <div class="rounded-2xl overflow-hidden border border-gray-200 mb-3 h-48 sm:h-64">
                        <iframe title="Property location map" src="{{ $mapEmbedUrl }}" class="w-full h-full" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
                    </div>
                    <a href="{{ $mapsUrl }}" target="_blank" rel="noopener noreferrer" class="public-btn public-btn-secondary !text-sm">
                        Open pin in Google Maps
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                    </a>
                </section>

                @if (($similarUnits ?? collect())->isNotEmpty())
                    <section>
                        <h2 class="text-xl font-black text-gray-900 mb-4">More units in this building</h2>
                        <div class="public-listing-grid">
                            @foreach ($similarUnits as $su)
                                <x-public.property-card :unit="$su" :placeholder-image="$listingPlaceholderImage" />
                            @endforeach
                        </div>
                    </section>
                @endif
            </div>

            <div class="order-1 lg:order-2">
                <x-public.inquiry-panel
                    :unit="$unit"
                    :whats-app-digits="$whatsAppDigits"
                    :phone-href="$phoneHref ?? ''"
                    :company-name="$companyName ?? ''"
                    :whatsapp-url="$whatsappUrl"
                    :move-in-total="$listing['moveInTotal'] ?? 0"
                    :available-label="$availableLabel"
                    :trust-lines="$listing['trust'] ?? []"
                />
            </div>
        </div>
    </div>
</x-public-layout>
