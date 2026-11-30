@php
    use App\Support\Property\PropertyWorkspaceBranding;

    $publicBrand = PropertyWorkspaceBranding::publicSiteSnapshot(\App\Support\Property\PlatformWebsiteContent::get('site_name'));
    $companyName = $publicBrand['company_name'];
    $contactEmail = $publicBrand['contact_email_primary'];
@endphp

<x-public-layout :page-title="__('Privacy Policy')">
    <main class="mx-auto max-w-7xl px-4 py-10 sm:px-6 sm:py-16 lg:px-8">
        <section class="relative isolate overflow-hidden rounded-3xl border border-emerald-100 bg-gradient-to-br from-emerald-50 via-white to-teal-50 px-6 py-10 sm:px-10 sm:py-14 public-animate-in">
            <div class="relative z-10 max-w-3xl">
                <p class="mb-4 text-xs font-bold uppercase tracking-[.18em] text-emerald-700">{{ $companyName }} <span class="px-1 text-emerald-300">·</span> Privacy & data</p>
                <h1 class="text-4xl font-black tracking-tight text-slate-900 sm:text-6xl">Privacy, explained<br><span class="text-emerald-700">with clarity.</span></h1>
                <p class="mt-5 max-w-2xl text-base leading-7 text-slate-600 sm:text-lg">How {{ $companyName }} handles personal information when you visit our website, contact our team, apply for a rental, or use our property services.</p>
                <p class="mt-6 flex items-center gap-2 text-xs font-semibold text-slate-500"><span class="h-2 w-2 rounded-full bg-emerald-500 ring-4 ring-emerald-100"></span> Last updated 30 November 2026 <span class="text-slate-300">·</span> About 6 min read</p>
            </div>
            <div class="pointer-events-none absolute -right-12 top-5 hidden h-72 w-96 items-center justify-center sm:flex" aria-hidden="true"><div class="absolute h-44 w-72 -rotate-12 rounded-[50%] border border-emerald-200"></div><div class="absolute h-64 w-48 rotate-12 rounded-[50%] border border-teal-200"></div><div class="relative flex items-center gap-3 rounded-2xl border border-white bg-white/90 px-5 py-4 shadow-xl shadow-emerald-900/10"><span class="grid h-10 w-10 place-items-center rounded-xl bg-emerald-100 text-xl font-bold text-emerald-700">✓</span><span><b class="block text-sm text-slate-800">Your information</b><small class="text-xs text-slate-500">Handled with care</small></span></div></div>
        </section>

        <div class="mx-auto mt-8 grid max-w-6xl gap-10 lg:grid-cols-[210px_minmax(0,1fr)] lg:gap-16">
            <nav class="flex gap-2 overflow-x-auto border-b border-slate-200 pb-3 lg:sticky lg:top-6 lg:block lg:h-fit lg:overflow-visible lg:border-0 lg:border-l lg:pl-4" aria-label="On this page">
                <span class="hidden pb-2 text-[10px] font-extrabold tracking-[.16em] text-slate-400 lg:block">ON THIS PAGE</span>
                <a class="shrink-0 rounded-full bg-slate-100 px-3 py-2 text-xs font-semibold text-slate-600 hover:text-emerald-700 lg:block lg:rounded-none lg:bg-transparent lg:px-0" href="#overview">At a glance</a>
                <a class="shrink-0 rounded-full bg-slate-100 px-3 py-2 text-xs font-semibold text-slate-600 hover:text-emerald-700 lg:block lg:rounded-none lg:bg-transparent lg:px-0 lg:py-2" href="#collect">Information we collect</a>
                <a class="shrink-0 rounded-full bg-slate-100 px-3 py-2 text-xs font-semibold text-slate-600 hover:text-emerald-700 lg:block lg:rounded-none lg:bg-transparent lg:px-0 lg:py-2" href="#use">How we use it</a>
                <a class="shrink-0 rounded-full bg-slate-100 px-3 py-2 text-xs font-semibold text-slate-600 hover:text-emerald-700 lg:block lg:rounded-none lg:bg-transparent lg:px-0 lg:py-2" href="#share">Sharing</a>
                <a class="shrink-0 rounded-full bg-slate-100 px-3 py-2 text-xs font-semibold text-slate-600 hover:text-emerald-700 lg:block lg:rounded-none lg:bg-transparent lg:px-0 lg:py-2" href="#rights">Your choices</a>
                <a class="shrink-0 rounded-full bg-slate-100 px-3 py-2 text-xs font-semibold text-slate-600 hover:text-emerald-700 lg:block lg:rounded-none lg:bg-transparent lg:px-0 lg:py-2" href="#contact">Contact</a>
            </nav>

            <article class="mx-auto w-full max-w-3xl text-slate-600 public-animate-in">
                <section id="overview" class="scroll-mt-8 rounded-2xl border border-emerald-100 bg-emerald-50/70 p-5 sm:p-6">
                    <h2 class="text-lg font-bold tracking-tight text-slate-900">The short version</h2>
                    <p class="mb-0 mt-2 text-sm leading-6">We use information to respond to you and deliver property services. We do not sell personal information. If we manage a property or tenancy for you, we may also handle information needed to manage that relationship.</p>
                </section>

                <section id="collect" class="scroll-mt-8 border-b border-slate-200 py-9">
                    <p class="text-[10px] font-extrabold tracking-[.16em] text-emerald-700">01 · INFORMATION</p><h2 class="mt-2 text-2xl font-extrabold tracking-tight text-slate-900">Information we collect</h2>
                    <p class="mt-4 text-sm leading-7">The information we handle depends on your interaction with {{ $companyName }}. It may include your name, contact details, messages and enquiry history; rental application and identity details you choose or are required to provide; and information needed to manage a tenancy, property, payment, maintenance request, or service appointment.</p>
                    <p class="mt-3 text-sm leading-7">We may receive information directly from you, from an authorised representative, or from records and references provided as part of a requested property service. Website and account access may also create basic technical and security records, such as session, browser, and access information.</p>
                    <p class="mt-3 text-sm leading-7">Some information is necessary to respond to an enquiry, assess an application, or provide a requested service. If required information is not provided, we may be unable to complete that step or provide the related service.</p>
                </section>

                <section id="use" class="scroll-mt-8 border-b border-slate-200 py-9">
                    <p class="text-[10px] font-extrabold tracking-[.16em] text-emerald-700">02 · PURPOSE</p><h2 class="mt-2 text-2xl font-extrabold tracking-tight text-slate-900">How we use it</h2>
                    <ul class="mt-4 grid gap-3 text-sm leading-6"><li class="flex gap-3"><span class="font-bold text-emerald-700">✓</span><span>Respond to questions, enquiries, rental applications, and service requests.</span></li><li class="flex gap-3"><span class="font-bold text-emerald-700">✓</span><span>Manage properties, units, tenancies, rent and other payments, maintenance, and related communications.</span></li><li class="flex gap-3"><span class="font-bold text-emerald-700">✓</span><span>Keep records, provide statements or notices, and meet contractual, legal, and accounting obligations.</span></li><li class="flex gap-3"><span class="font-bold text-emerald-700">✓</span><span>Protect our people, customers, services, and systems; address misuse and resolve disputes.</span></li></ul>
                    <p class="mt-4 text-sm leading-7">Where a lawful basis is required, it depends on the context and may include steps you request, a contract, a legal obligation, a legitimate operational interest, or consent where required. You can withdraw consent for consent-based processing, subject to applicable limits.</p>
                </section>

                <section id="share" class="scroll-mt-8 border-b border-slate-200 py-9">
                    <p class="text-[10px] font-extrabold tracking-[.16em] text-emerald-700">03 · SHARING & SAFEGUARDS</p><h2 class="mt-2 text-2xl font-extrabold tracking-tight text-slate-900">When information is shared</h2>
                    <p class="mt-4 text-sm leading-7">We do not sell personal information. We may share relevant information with authorised staff and representatives, service providers helping us operate our website or deliver property services, payment providers when a transaction is involved, professional advisers, or public authorities where the law requires it or where needed to protect rights and safety. We limit sharing to what is relevant to the purpose.</p>
                    <p class="mt-3 text-sm leading-7">A service provider may process information outside Kenya. Where applicable, we use safeguards required by law. We take reasonable technical and organisational steps to protect information, but no internet service can guarantee absolute security. We keep information for as long as needed for the purpose, a customer relationship, dispute handling, or legal and accounting requirements.</p>
                    <p class="mt-3 text-sm leading-7">Essential browser storage may support sign-in, security, or basic site functions. You can manage cookies in your browser; disabling them may affect some functions.</p>
                </section>

                <section id="rights" class="scroll-mt-8 border-b border-slate-200 py-9">
                    <p class="text-[10px] font-extrabold tracking-[.16em] text-emerald-700">04 · YOUR CHOICES</p><h2 class="mt-2 text-2xl font-extrabold tracking-tight text-slate-900">Your choices and rights</h2>
                    <p class="mt-4 text-sm leading-7">Depending on applicable law and the circumstances, you may ask to be informed about how your information is used, access it, object to some processing, correct inaccurate information, or request deletion of false or misleading information. You may also withdraw consent where processing is based on consent.</p>
                    <p class="mt-3 text-sm leading-7">We may need to verify your identity and clarify the request before acting. You may also raise a concern with the Office of the Data Protection Commissioner in Kenya.</p>
                </section>

                <section id="contact" class="scroll-mt-8 py-9">
                    <p class="text-[10px] font-extrabold tracking-[.16em] text-emerald-700">05 · CONTACT & UPDATES</p><h2 class="mt-2 text-2xl font-extrabold tracking-tight text-slate-900">Questions or requests?</h2>
                    @if ($contactEmail !== '')<p class="mt-4 text-sm leading-7">Contact {{ $companyName }} at <a class="font-semibold text-emerald-700 underline decoration-emerald-300 underline-offset-4" href="mailto:{{ $contactEmail }}">{{ $contactEmail }}</a> about this policy or to make a privacy request.</p>@else<p class="mt-4 text-sm leading-7">Contact {{ $companyName }} through the details on our <a class="font-semibold text-emerald-700 underline decoration-emerald-300 underline-offset-4" href="{{ route('public.contact') }}">contact page</a> about this policy or to make a privacy request.</p>@endif
                    <p class="mt-3 text-sm leading-7">We may update this policy as our services or practices change. The revision date above identifies the current version. We will provide additional notice where required for a material change.</p>
                </section>
            </article>
        </div>
    </main>
    <script>
        (() => {
            const nav = document.querySelector('nav[aria-label="On this page"]');
            if (!nav) return;
            const links = [...nav.querySelectorAll('a[href^="#"]')];
            const sections = links.map(link => document.getElementById(decodeURIComponent(link.hash.slice(1)))).filter(Boolean);
            const activate = id => links.forEach(link => {
                if (decodeURIComponent(link.hash.slice(1)) === id) link.setAttribute('aria-current', 'location');
                else link.removeAttribute('aria-current');
            });
            links.forEach(link => link.addEventListener('click', () => activate(decodeURIComponent(link.hash.slice(1)))));
            if ('IntersectionObserver' in window) {
                const observer = new IntersectionObserver(entries => {
                    const visible = entries.filter(entry => entry.isIntersecting).sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top);
                    if (visible[0]) activate(visible[0].target.id);
                }, { rootMargin: '-16% 0px -72% 0px', threshold: 0 });
                sections.forEach(section => observer.observe(section));
            }
            if (sections[0]) activate(sections[0].id);
        })();
    </script>
</x-public-layout>
