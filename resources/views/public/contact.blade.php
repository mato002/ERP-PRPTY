@php
    use App\Support\Property\PropertyWorkspaceBranding;

    $publicBrand = PropertyWorkspaceBranding::publicSiteSnapshot(\App\Support\Property\PlatformWebsiteContent::get('site_name'));
    $brandName = $publicBrand['company_name'];
    $contactEmailPrimary = $publicBrand['contact_email_primary'];
    $contactEmailSupport = $publicBrand['contact_email_support'] ?: $contactEmailPrimary;
    $contactPhone = $publicBrand['contact_phone'];
    $contactWhatsapp = $publicBrand['contact_whatsapp'];
    $contactAddress = $publicBrand['contact_address'];
    $contactMapEmbedUrl = $publicBrand['contact_map_embed_url'];
    $whatsAppDigits = PropertyWorkspaceBranding::whatsappDigitsForWeb($contactWhatsapp, $contactPhone);
    $intent = $contactIntent ?? 'general';
    $intentLabel = match ($intent) {
        'viewing' => 'Schedule a viewing',
        'landlord' => 'Landlord inquiry',
        'callback' => 'Request a callback',
        'platform_demo' => 'Book a '.$brandName.' demo',
        default => 'Get in touch',
    };
@endphp

<x-public-layout
    :page-title="$publicPageTitle ?? 'Contact Us'"
    :page-description="$publicPageDescription ?? null"
>
    <x-public.page-hero
        :eyebrow="$brandName"
        :title="$intentLabel"
        :icon="$intent === 'platform_demo' ? 'fa-calendar-check' : 'fa-envelope-open-text'"
        subtitle="{{ $intent === 'platform_demo' ? 'Tell us about your portfolio and the workflows you want to see. Our team will follow up to arrange a walkthrough.' : 'Our property team responds within 24 hours. Reach us by form, phone, or WhatsApp.' }}"
    >
        <x-slot:background>
            <img src="https://images.unsplash.com/photo-1560518883-ce09059eeffa?auto=format&fit=crop&w=2200&q=80" alt="Modern property" class="w-full h-full object-cover">
            <div class="absolute inset-0 bg-gradient-to-b from-slate-950/70 via-slate-900/60 to-slate-950/75"></div>
        </x-slot:background>
    </x-public.page-hero>

    <div class="public-container py-6 sm:py-9">
        <div class="grid grid-cols-1 lg:grid-cols-5 gap-6 lg:gap-8">
            <div class="lg:col-span-2 space-y-3">
                <h2 class="text-xl font-black text-gray-900">Contact information</h2>

                @foreach ([
                    ['label' => 'Office', 'value' => $contactAddress, 'icon' => 'M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z'],
                    ['label' => 'Email', 'value' => $contactEmailPrimary, 'icon' => 'M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z'],
                    ['label' => 'Phone', 'value' => $contactPhone, 'icon' => 'M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z'],
                ] as $item)
                    <div class="rounded-xl border border-emerald-100 bg-emerald-50/50 p-3 flex gap-3">
                        <svg class="w-5 h-5 text-emerald-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $item['icon'] }}"/></svg>
                        <div>
                            <p class="text-[10px] font-black uppercase tracking-wide text-emerald-700">{{ $item['label'] }}</p>
                            <p class="text-sm font-bold text-gray-800 break-words">{!! nl2br(e($item['value'])) !!}</p>
                        </div>
                    </div>
                @endforeach

                @if ($whatsAppDigits !== '')
                    <a href="https://wa.me/{{ $whatsAppDigits }}" target="_blank" rel="noopener noreferrer" class="public-btn w-full bg-[#25D366] hover:bg-[#1ebe57] text-white !rounded-xl">
                        Chat on WhatsApp
                    </a>
                @endif
            </div>

            <div class="lg:col-span-3">
                <div class="rounded-2xl border border-gray-100 bg-white p-5 sm:p-6 shadow-[0_12px_40px_rgb(0,0,0,0.06)] public-animate-in">
                    @if ($propertyUnit ?? null)
                        <div class="mb-5 rounded-xl bg-emerald-50 border border-emerald-100 p-4">
                            <p class="text-xs font-bold uppercase tracking-wide text-emerald-700 mb-1">Inquiring about</p>
                            <p class="font-black text-gray-900">{{ $propertyUnit->property->name }} — Unit {{ $propertyUnit->label }}</p>
                        </div>
                    @endif

                    <form action="{{ route('public.contact.store') }}" method="POST" class="space-y-3">
                        @csrf
                        <input type="hidden" name="intent" value="{{ $intent }}">
                        @if ($intent === 'platform_demo' && !empty($demoBookingConnected))
                            <div class="rounded-xl border border-emerald-100 bg-emerald-50 p-4">
                                <p class="text-sm font-bold text-emerald-900">Choose a demo time</p>
                                <p class="mt-1 text-xs text-emerald-800">Times are shown in {{ $demoBookingTimezone }}. Your Google Calendar invitation and Meet link will be sent automatically.</p>
                            </div>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <div>
                                    <label for="demo-date" class="block text-xs font-bold text-gray-700 mb-1">Date</label>
                                    <input id="demo-date" type="date" min="{{ now($demoBookingTimezone)->addDay()->toDateString() }}" max="{{ now($demoBookingTimezone)->addDays((int) $demoBookingDaysAhead)->toDateString() }}" class="w-full min-h-[2.75rem] rounded-xl border-gray-200 text-sm" required>
                                </div>
                                <div>
                                    <label for="booking-start" class="block text-xs font-bold text-gray-700 mb-1">Available time</label>
                                    <select id="booking-start" name="booking_start" class="w-full min-h-[2.75rem] rounded-xl border-gray-200 text-sm" required disabled>
                                        <option value="">Select a date first</option>
                                    </select>
                                    @error('booking_start')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                                </div>
                            </div>
                        @elseif ($intent === 'platform_demo')
                            <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                                Online booking is being connected. Send your request and our team will arrange the demo by email.
                            </div>
                        @endif
                        @if ($propertyUnit ?? null)
                            <input type="hidden" name="property_unit_id" value="{{ $propertyUnit->id }}">
                        @endif

                        <div class="grid grid-cols-2 gap-2.5">
                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1">First name</label>
                                <input type="text" name="first_name" class="w-full min-h-[2.75rem] rounded-xl border-gray-200 text-sm focus:border-emerald-500 focus:ring-emerald-500" required>
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1">Last name</label>
                                <input type="text" name="last_name" class="w-full min-h-[2.75rem] rounded-xl border-gray-200 text-sm focus:border-emerald-500 focus:ring-emerald-500" required>
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-1">Email</label>
                            <input type="email" name="email" class="w-full min-h-[2.75rem] rounded-xl border-gray-200 text-sm focus:border-emerald-500 focus:ring-emerald-500" required>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-1">Phone <span class="text-gray-400 font-medium">(recommended)</span></label>
                            <input type="tel" name="phone" placeholder="07XXXXXXXX" class="w-full min-h-[2.75rem] rounded-xl border-gray-200 text-sm focus:border-emerald-500 focus:ring-emerald-500">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-1">Message</label>
                            <textarea name="message" rows="4" class="w-full rounded-xl border-gray-200 text-sm focus:border-emerald-500 focus:ring-emerald-500" placeholder="{{ $intent === 'platform_demo' ? 'How many units do you manage, and what would you like us to demonstrate?' : 'Tell us about your preferred location, budget, or viewing times...' }}" required></textarea>
                        </div>
                        @if (!empty($turnstileRequired) && !empty($turnstileConfigured))
                            <div class="space-y-1">
                                <div class="cf-turnstile" data-sitekey="{{ $turnstileSiteKey }}" data-action="contact_form" data-theme="light"></div>
                                @error('captcha')<p class="text-xs font-semibold text-red-600">{{ $message }}</p>@enderror
                            </div>
                            <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
                        @elseif (!empty($turnstileRequired))
                            <p class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">Secure form verification is temporarily unavailable. Please contact us by phone or email.</p>
                        @endif
                        @error('captcha')
                            @if (empty($turnstileConfigured))<p class="text-xs font-semibold text-red-600">{{ $message }}</p>@endif
                        @enderror
                        <button type="submit" @disabled(!empty($turnstileRequired) && empty($turnstileConfigured)) class="public-btn public-btn-primary w-full !py-3.5 !rounded-xl disabled:cursor-not-allowed disabled:opacity-50">
                            {{ $intent === 'platform_demo' && !empty($demoBookingConnected) ? 'Book demo' : 'Send message' }}
                        </button>
                    </form>
                    @if ($intent === 'platform_demo' && !empty($demoBookingConnected))
                        <script>
                            (() => {
                                const dateInput = document.getElementById('demo-date');
                                const slotInput = document.getElementById('booking-start');
                                const endpoint = @json(route('public.demo_booking.availability'));
                                dateInput.addEventListener('change', async () => {
                                    slotInput.disabled = true;
                                    slotInput.innerHTML = '<option value="">Loading available times…</option>';
                                    try {
                                        const response = await fetch(`${endpoint}?date=${encodeURIComponent(dateInput.value)}`, { headers: { Accept: 'application/json' } });
                                        const payload = await response.json();
                                        if (!response.ok) throw new Error(payload.message || 'Unable to load times.');
                                        slotInput.innerHTML = '<option value="">Choose a time</option>';
                                        payload.slots.forEach((slot) => {
                                            const option = document.createElement('option');
                                            option.value = slot.start;
                                            option.textContent = new Intl.DateTimeFormat(undefined, { hour: 'numeric', minute: '2-digit', timeZone: @json($demoBookingTimezone) }).format(new Date(slot.start));
                                            slotInput.appendChild(option);
                                        });
                                        if (!payload.slots.length) slotInput.innerHTML = '<option value="">No times available</option>';
                                        slotInput.disabled = !payload.slots.length;
                                    } catch (error) {
                                        slotInput.innerHTML = `<option value="">${error.message}</option>`;
                                    }
                                });
                            })();
                        </script>
                    @endif
                </div>
            </div>
        </div>

        @if ($contactMapEmbedUrl)
            <div class="mt-7 rounded-2xl overflow-hidden border border-gray-200 h-48 sm:h-60">
                <iframe title="{{ $brandName }} office" src="{{ $contactMapEmbedUrl }}" class="w-full h-full" loading="lazy"></iframe>
            </div>
        @endif
    </div>
</x-public-layout>
