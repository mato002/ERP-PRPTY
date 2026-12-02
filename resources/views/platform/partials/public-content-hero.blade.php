@php
    $heroEyebrow = $eyebrow ?? 'BOMALLEDGER PMS';
    $heroTitle = $title ?? '';
    $heroLead = $lead ?? '';
    $heroCardTitle = $cardTitle ?? 'One clear workspace';
    $heroCardText = $cardText ?? 'Property work, brought together.';
@endphp
<section class="public-content-hero" aria-labelledby="public-content-hero-title">
    <div class="public-content-hero-inner">
        <div class="public-content-hero-copy">
            <div class="eyebrow"><span aria-hidden="true"></span>{{ $heroEyebrow }}</div>
            <h1 id="public-content-hero-title">{{ $heroTitle }}</h1>
            @if($heroLead !== '')<p>{{ $heroLead }}</p>@endif
            @isset($meta)<div class="public-content-hero-meta"><i aria-hidden="true"></i>{{ $meta }}</div>@endisset
        </div>
        <div class="public-content-hero-art" aria-hidden="true">
            <span class="public-content-orbit public-content-orbit-one"></span>
            <span class="public-content-orbit public-content-orbit-two"></span>
            <span class="public-content-orbit-dot"></span>
            <div class="public-content-hero-card"><span class="public-content-hero-icon"><i class="fa-solid fa-building-circle-check" aria-hidden="true"></i></span><span><b>{{ $heroCardTitle }}</b><small>{{ $heroCardText }}</small></span></div>
        </div>
    </div>
</section>
