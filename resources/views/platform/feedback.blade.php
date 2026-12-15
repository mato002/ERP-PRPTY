@extends('platform.layout')
@section('title', 'Customer feedback | '.($siteContent['site_name'] ?? 'Property ERP'))
@section('content')
@include('platform.partials.public-content-hero', ['eyebrow' => 'CUSTOMER FEEDBACK', 'title' => 'Experiences from property professionals', 'lead' => 'Read feedback from customers, or share how the platform supports your work.', 'meta' => 'Stories from people managing properties every day', 'cardTitle' => 'Real voices', 'cardText' => 'Property teams sharing their experience'])
<main class="wrap" style="max-width:1120px;padding-top:42px">
    @if(session('feedback_submitted'))<div role="status" class="card" style="margin-bottom:24px;border-left:4px solid var(--green)"><strong>Thanks for sharing your experience.</strong><p style="margin:6px 0 0">Our team will review your submission before it appears publicly.</p></div>@endif
    <section aria-label="Approved customer feedback" class="grid" style="grid-template-columns:repeat(auto-fit,minmax(min(100%,300px),1fr));gap:18px;margin-bottom:44px">
        @forelse($testimonials as $testimonial)
            <article class="card feedback-card" style="display:flex;flex-direction:column;min-height:230px">@if($testimonial->logo_path)<div style="height:72px;display:flex;align-items:center;margin-bottom:12px"><img src="{{ route('public.branding_media', ['path' => $testimonial->logo_path]) }}" alt="{{ $testimonial->company ?: $testimonial->name }} logo" loading="lazy" style="display:block;max-width:190px;max-height:64px;width:auto;height:auto;object-fit:contain"></div>@endif<span aria-hidden="true" style="font-size:25px;color:var(--accent-coral)"><i class="fa-solid fa-quote-left"></i></span><blockquote style="margin:8px 0 24px;line-height:1.7;color:var(--ink);flex:1">{{ $testimonial->quote }}</blockquote><div style="font-weight:800"><i class="fa-solid fa-user-tie" aria-hidden="true" style="color:#0ea5e9;margin-right:5px"></i>{{ $testimonial->name }}</div><div style="font-size:13px;color:var(--muted)">{{ collect([$testimonial->role, $testimonial->company])->filter()->join(', ') }}@if($testimonial->portfolio_units) · {{ number_format($testimonial->portfolio_units) }} units @endif</div></article>
        @empty
            <div class="card"><h2>Be one of the first to share</h2><p>Customer stories will appear here after they are reviewed and approved.</p></div>
        @endforelse
    </section>
    @if($testimonials->hasPages())<div style="margin:-24px 0 40px">{{ $testimonials->links() }}</div>@endif
    <section class="card" style="max-width:760px;margin:0 auto">
        <h2 style="margin-top:0"><i class="fa-solid fa-comment-dots" aria-hidden="true" style="color:#0ea5e9;margin-right:8px"></i>Share your experience</h2><p>Submissions are private until reviewed. We publish only feedback with your permission.</p>
        @if($errors->any())<div role="alert" style="margin:14px 0;padding:12px;border:1px solid #fecaca;border-radius:10px;background:#fef2f2;color:#991b1b">{{ $errors->first() }}</div>@endif
        <form method="post" action="{{ route('public.feedback.store') }}" style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;margin-top:20px">
            @csrf
            <label style="font-weight:700">Your name *<input required maxlength="120" name="name" value="{{ old('name') }}" autocomplete="name" style="display:block;width:100%;margin-top:6px;padding:12px;border:1px solid var(--line);border-radius:9px"></label>
            <label style="font-weight:700">Role / title<input maxlength="160" name="role" value="{{ old('role') }}" style="display:block;width:100%;margin-top:6px;padding:12px;border:1px solid var(--line);border-radius:9px"></label>
            <label style="font-weight:700">Company<input maxlength="160" name="company" value="{{ old('company') }}" autocomplete="organization" style="display:block;width:100%;margin-top:6px;padding:12px;border:1px solid var(--line);border-radius:9px"></label>
            <label style="font-weight:700">Portfolio size (units)<input type="number" min="0" max="10000000" name="portfolio_units" value="{{ old('portfolio_units') }}" style="display:block;width:100%;margin-top:6px;padding:12px;border:1px solid var(--line);border-radius:9px"></label>
            <label style="font-weight:700;grid-column:1/-1">Email (private, optional)<input type="email" maxlength="255" name="email" value="{{ old('email') }}" autocomplete="email" style="display:block;width:100%;margin-top:6px;padding:12px;border:1px solid var(--line);border-radius:9px"></label>
            <label style="font-weight:700;grid-column:1/-1">Your feedback *<textarea required minlength="20" maxlength="1500" rows="5" name="quote" style="display:block;width:100%;margin-top:6px;padding:12px;border:1px solid var(--line);border-radius:9px">{{ old('quote') }}</textarea></label>
            <label aria-hidden="true" style="position:absolute;left:-10000px">Leave this field empty<input tabindex="-1" autocomplete="off" name="website_confirm"></label>
            <label style="grid-column:1/-1;display:flex;align-items:flex-start;gap:9px;font-size:14px"><input type="checkbox" required name="consent_to_publish" value="1" @checked(old('consent_to_publish')) style="margin-top:4px"><span>I give permission for this feedback and the name/role/company details above to be published on the Property ERP website. My email will remain private.</span></label>
            <button class="button" style="grid-column:1/-1;justify-self:start" type="submit"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i> Submit feedback</button>
        </form>
    </section>
</main>
<style>.feedback-card:nth-child(3n + 1){border-top:3px solid #fb7185;background:linear-gradient(160deg,#fff 76%,#fff1f2)}.feedback-card:nth-child(3n + 2){border-top:3px solid #38bdf8;background:linear-gradient(160deg,#fff 76%,#eff8ff)}.feedback-card:nth-child(3n){border-top:3px solid #fbbf24;background:linear-gradient(160deg,#fff 76%,#fff8e5)}@media(max-width:600px){.wrap form{grid-template-columns:1fr!important}.wrap form label{grid-column:1/-1!important}}</style>
@endsection
