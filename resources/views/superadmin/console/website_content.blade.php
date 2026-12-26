@extends('layouts.superadmin', ['title' => 'Public website content — Super Admin'])

@section('content')
<div class="mb-4 flex flex-wrap items-start justify-between gap-3">
    <div><h1 class="text-2xl font-black tracking-tight text-slate-900">Public website content</h1></div>
    <a href="{{ route('public.home') }}" target="_blank" rel="noopener" class="rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Preview public website ↗</a>
</div>
@if(session('success'))<div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $errors->first() }}</div>@endif
<nav aria-label="Website content sections" class="sticky top-0 z-20 mb-4 overflow-x-auto rounded-xl border border-slate-200 bg-white/95 p-2 shadow-sm backdrop-blur">
    <div class="flex min-w-max gap-2">
        @foreach($sections as $section => $fields)
            @php($sectionId = 'website-content-'.\Illuminate\Support\Str::slug($section))
            <button type="button" data-section-target="{{ $sectionId }}" onclick="const section = document.getElementById(this.dataset.sectionTarget); if (section) { section.open = true; section.scrollIntoView({ behavior: 'smooth', block: 'start' }); }" class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-semibold text-slate-700 hover:border-emerald-300 hover:bg-emerald-50 hover:text-emerald-800">{{ $section }}</button>
        @endforeach
    </div>
</nav>
<form method="post" action="{{ route('superadmin.website_content.update') }}" enctype="multipart/form-data" class="space-y-4">
    @csrf @method('PUT')
    @foreach($sections as $section => $fields)
        @php($sectionId = 'website-content-'.\Illuminate\Support\Str::slug($section))
        <details id="{{ $sectionId }}" class="group scroll-mt-20 rounded-2xl border border-slate-200 bg-white shadow-sm" data-website-content-section @if($loop->first || $errors->hasAny(array_keys($fields))) open @endif>
            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 rounded-2xl px-4 py-4 hover:bg-slate-50 sm:px-5 [&::-webkit-details-marker]:hidden">
                <span class="min-w-0"><span class="block text-base font-bold text-slate-900">{{ $section }}</span></span>
                <span aria-hidden="true" class="shrink-0 text-xl leading-none text-slate-400 transition group-open:rotate-45">+</span>
            </summary>
            <div class="border-t border-slate-100 p-4 sm:p-5">
              <div class="grid gap-3 md:grid-cols-2">
                @foreach($fields as $key => $label)
                    <label class="block min-w-0 text-xs font-semibold text-slate-600 {{ str_ends_with($key, '_body') || str_ends_with($key, '_caption') || in_array($key, ['meta_description','terms_intro','intro_body','features_body','walkthrough_body','pricing_body','about_intro_note','about_intro_body','footer_description','hero_checkout_note','module_pills','client_logos','public_font_family','public_font_size']) ? 'md:col-span-2' : '' }}">
                        {{ $label }}
                        @if($key === 'logo_url' || $key === 'favicon_url')
                            @php($assetUrl = old($key, $content[$key] ?? ''))
                            @php($isLogo = $key === 'logo_url')
                            <input type="file" name="{{ $isLogo ? 'logo_file' : 'favicon_file' }}" accept="{{ $isLogo ? 'image/png,image/jpeg,image/webp' : 'image/x-icon,image/png,image/jpeg,image/webp' }}" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white text-sm font-normal file:mr-3 file:rounded-md file:border-0 file:bg-emerald-50 file:px-3 file:py-2 file:font-semibold file:text-emerald-800 hover:file:bg-emerald-100" @if($isLogo) aria-label="Upload public website logo" @else aria-label="Upload public website favicon" @endif>
                            @if($assetUrl)
                                <span class="mt-2 flex items-center gap-3 rounded-lg border border-slate-200 bg-slate-50 p-2">
                                    @if($isLogo)<img src="{{ $assetUrl }}" alt="Current public website logo" class="h-12 max-w-40 object-contain">@else<img src="{{ $assetUrl }}" alt="Current public website favicon" class="h-8 w-8 object-contain">@endif
                                    <span class="text-xs font-normal text-slate-600">Current {{ $isLogo ? 'logo' : 'favicon' }} is active.</span>
                                </span>
                                <span class="mt-2 flex items-center gap-2 font-normal text-slate-600"><input type="checkbox" name="{{ $isLogo ? 'remove_logo' : 'remove_favicon' }}" value="1" class="rounded border-slate-300 text-emerald-700 focus:ring-emerald-600">Remove current {{ $isLogo ? 'logo' : 'favicon' }}</span>
                            @elseif($isLogo)
                                <span class="mt-1 block text-xs font-normal text-slate-500">PNG, JPG or WebP, up to 5 MB.</span>
                            @else
                                <span class="mt-1 block text-xs font-normal text-slate-500">ICO, PNG, JPG or WebP, up to 2 MB. Leave empty to use the website name monogram.</span>
                            @endif
                        @elseif($key === 'public_font_family')
                            <select id="public-font-family" name="public_font_family" class="mt-1 w-full rounded-lg border-slate-300 bg-white text-sm font-normal">
                                @foreach(\App\Support\Property\PlatformWebsiteContent::publicFontOptions() as $fontKey => $fontLabel)
                                    <option value="{{ $fontKey }}" data-font-family="{{ $fontLabel === 'System default' ? 'system-ui, sans-serif' : $fontLabel.', sans-serif' }}" @selected(old('public_font_family', $content['public_font_family'] ?? 'dm_sans') === $fontKey)>{{ $fontLabel }}</option>
                                @endforeach
                            </select>
                            <span id="public-font-preview" class="mt-2 block rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-base font-semibold text-slate-800">The quick brown fox jumps over a property portfolio.</span>
                        @elseif($key === 'public_font_size')
                            <select name="public_font_size" class="mt-1 w-full rounded-lg border-slate-300 bg-white text-sm font-normal">
                                @foreach(\App\Support\Property\PlatformWebsiteContent::publicFontSizeOptions() as $sizeKey => $sizeLabel)
                                    <option value="{{ $sizeKey }}" @selected(old('public_font_size', $content['public_font_size'] ?? 'large') === $sizeKey)>{{ $sizeLabel }}</option>
                                @endforeach
                            </select>
                        @elseif(str_ends_with($key, '_url') && str_starts_with($key, 'footer_'))
                            <input type="url" name="{{ $key }}" value="{{ old($key, $content[$key] ?? '') }}" placeholder="https://..." class="mt-1 w-full rounded-lg border-slate-300 text-sm font-normal">
                            <span class="mt-1 block text-xs font-normal text-slate-500">Paste the full public profile URL. Leave blank to hide this link from the website.</span>
                        @elseif(str_contains($key, 'image') || str_contains($key, 'favicon') || str_contains($key, 'poster') || str_contains($key, 'video_url') || $key === 'logo_url')
                            <input type="text" name="{{ $key }}" value="{{ old($key, $content[$key] ?? '') }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm font-normal" @if($key === 'favicon_url') placeholder="https://example.com/favicon.svg or /storage/brand/favicon.png" @endif>
                            @if($key === 'favicon_url')<span class="mt-1 block text-xs text-slate-500">Leave blank to generate a matching monogram from the website name.</span>@endif
                        @elseif(str_contains($key, 'body') || str_contains($key, 'caption') || in_array($key, ['meta_description','terms_intro','intro_body','features_body','walkthrough_body','pricing_body','about_intro_note','about_intro_body','footer_description','hero_checkout_note','module_pills','client_logos']))
                            <textarea name="{{ $key }}" rows="{{ str_starts_with($key, 'terms_') ? 5 : ($key === 'client_logos' ? 6 : 2) }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm font-normal">{{ old($key, $content[$key] ?? '') }}</textarea>
                            @if($key === 'client_logos')<span class="mt-1 block text-xs font-normal text-slate-500">Publish only customer logos you have permission to use. One row per customer. Use a public image URL or a path such as /storage/brand/customer.png.</span>@endif
                        @else
                            <input type="text" name="{{ $key }}" value="{{ old($key, $content[$key] ?? '') }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm font-normal">
                        @endif
                        @error($key)<span class="mt-1 block text-xs text-red-600">{{ $message }}</span>@enderror
                    </label>
                @endforeach
              </div>
            </div>
        </details>
    @endforeach
    <div class="sticky bottom-0 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white/95 p-3 shadow-lg backdrop-blur">
        <button type="submit" class="rounded-xl bg-emerald-700 px-5 py-2.5 text-sm font-bold text-white hover:bg-emerald-800">Save website content</button>
    </div>
</form>
<link id="public-font-preview-stylesheet" rel="stylesheet" href="{{ \App\Support\Property\PlatformWebsiteContent::publicFontStylesheet(old('public_font_family', $content['public_font_family'] ?? 'dm_sans')) }}">
<script>
    (() => {
        const select = document.getElementById('public-font-family');
        const preview = document.getElementById('public-font-preview');
        const stylesheet = document.getElementById('public-font-preview-stylesheet');
        if (!select || !preview || !stylesheet) return;
        const update = () => {
            const option = select.selectedOptions[0];
            preview.style.fontFamily = option.dataset.fontFamily;
            const family = option.value === 'system' ? null : option.textContent.trim().replaceAll(' ', '+');
            if (family) stylesheet.href = `https://fonts.googleapis.com/css2?family=${family}:wght@400;500;600;700;800&display=swap`;
            else stylesheet.removeAttribute('href');
        };
        select.addEventListener('change', update);
        update();
    })();
</script>
@endsection
