@extends('layouts.superadmin', ['title' => 'Public website content — Super Admin'])

@section('content')
<div class="mb-4 flex flex-wrap items-start justify-between gap-3">
    <div><h1 class="text-2xl font-black tracking-tight text-slate-900">Public website content</h1><p class="mt-1 text-sm text-slate-600">Edit the {{ $content['site_name'] }} marketing website, page copy, images, search preview and favicon. Package prices and unit features are managed under Subscription Packages.</p></div>
    <a href="{{ route('public.home') }}" target="_blank" rel="noopener" class="rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Preview public website ↗</a>
</div>
@if(session('success'))<div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $errors->first() }}</div>@endif
<nav aria-label="Website content sections" class="sticky top-0 z-20 mb-4 overflow-x-auto rounded-xl border border-slate-200 bg-white/95 p-2 shadow-sm backdrop-blur">
    <div class="flex min-w-max gap-2">
        @foreach($sections as $section => $fields)
            @php($sectionId = 'website-content-'.\Illuminate\Support\Str::slug($section))
            <a href="#{{ $sectionId }}" onclick="document.getElementById('{{ $sectionId }}').open = true" class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-semibold text-slate-700 hover:border-emerald-300 hover:bg-emerald-50 hover:text-emerald-800">{{ $section }}</a>
        @endforeach
    </div>
</nav>
<form method="post" action="{{ route('superadmin.website_content.update') }}" class="space-y-4">
    @csrf @method('PUT')
    @foreach($sections as $section => $fields)
        @php($sectionId = 'website-content-'.\Illuminate\Support\Str::slug($section))
        <details id="{{ $sectionId }}" class="group scroll-mt-20 rounded-2xl border border-slate-200 bg-white shadow-sm" data-website-content-section @if($loop->first || $errors->hasAny(array_keys($fields))) open @endif>
            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 rounded-2xl px-4 py-4 hover:bg-slate-50 sm:px-5 [&::-webkit-details-marker]:hidden">
                <span class="min-w-0"><span class="block text-base font-bold text-slate-900">{{ $section }}</span><span class="mt-1 block text-xs font-medium text-slate-500">{{ count($fields) }} fields · click to {{ $loop->first ? 'collapse' : 'edit' }}</span></span>
                <span aria-hidden="true" class="shrink-0 text-xl leading-none text-slate-400 transition group-open:rotate-45">+</span>
            </summary>
            <div class="border-t border-slate-100 p-4 sm:p-5">
              <div class="grid gap-3 md:grid-cols-2">
                @foreach($fields as $key => $label)
                    <label class="block min-w-0 text-xs font-semibold text-slate-600 {{ str_ends_with($key, '_body') || str_ends_with($key, '_caption') || in_array($key, ['meta_description','terms_intro','intro_body','features_body','walkthrough_body','pricing_body','about_intro_note','about_intro_body','footer_description','hero_checkout_note','module_pills','public_font_family','public_font_size']) ? 'md:col-span-2' : '' }}">
                        {{ $label }}
                        @if($key === 'public_font_family')
                            <select id="public-font-family" name="public_font_family" class="mt-1 w-full rounded-lg border-slate-300 bg-white text-sm font-normal">
                                @foreach(\App\Support\Property\PlatformWebsiteContent::publicFontOptions() as $fontKey => $fontLabel)
                                    <option value="{{ $fontKey }}" data-font-family="{{ $fontLabel === 'System default' ? 'system-ui, sans-serif' : $fontLabel.', sans-serif' }}" @selected(old('public_font_family', $content['public_font_family'] ?? 'dm_sans') === $fontKey)>{{ $fontLabel }}</option>
                                @endforeach
                            </select>
                            <span id="public-font-preview" class="mt-2 block rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-base font-semibold text-slate-800">The quick brown fox jumps over a property portfolio.</span>
                            <span class="mt-1 block font-normal text-slate-500">Applies to the public marketing site and agency public websites.</span>
                        @elseif($key === 'public_font_size')
                            <select name="public_font_size" class="mt-1 w-full rounded-lg border-slate-300 bg-white text-sm font-normal">
                                @foreach(\App\Support\Property\PlatformWebsiteContent::publicFontSizeOptions() as $sizeKey => $sizeLabel)
                                    <option value="{{ $sizeKey }}" @selected(old('public_font_size', $content['public_font_size'] ?? 'large') === $sizeKey)>{{ $sizeLabel }}</option>
                                @endforeach
                            </select>
                            <span class="mt-1 block font-normal text-slate-500">Controls body, plan and supporting text sizes on public pages. Headings keep their visual hierarchy.</span>
                        @elseif(str_contains($key, 'image') || str_contains($key, 'favicon') || str_contains($key, 'poster') || str_contains($key, 'video_url') || $key === 'logo_url')
                            <input type="text" name="{{ $key }}" value="{{ old($key, $content[$key] ?? '') }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm font-normal" placeholder="https://… or /images/…">
                        @elseif(str_contains($key, 'body') || str_contains($key, 'caption') || in_array($key, ['meta_description','terms_intro','intro_body','features_body','walkthrough_body','pricing_body','about_intro_note','about_intro_body','footer_description','hero_checkout_note','module_pills']))
                            <textarea name="{{ $key }}" rows="{{ str_starts_with($key, 'terms_') ? 5 : 2 }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm font-normal">{{ old($key, $content[$key] ?? '') }}</textarea>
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
        <p class="text-xs text-slate-500">Saved changes appear immediately on the public marketing pages.</p>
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
