@extends('layouts.superadmin', ['title' => 'Public website content — Super Admin'])

@section('content')
<div class="mb-4 flex flex-wrap items-start justify-between gap-3">
    <div><h1 class="text-2xl font-black tracking-tight text-slate-900">Public website content</h1><p class="mt-1 text-sm text-slate-600">Edit the {{ $content['site_name'] }} marketing website, page copy, images, search preview and favicon. Package prices and unit features are managed under Subscription Packages.</p></div>
    <a href="{{ route('public.home') }}" target="_blank" rel="noopener" class="rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Preview public website ↗</a>
</div>
@if(session('success'))<div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $errors->first() }}</div>@endif
<form method="post" action="{{ route('superadmin.website_content.update') }}" class="space-y-4">
    @csrf @method('PUT')
    @foreach($sections as $section => $fields)
        <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
            <h2 class="mb-3 text-base font-bold text-slate-900">{{ $section }}</h2>
            <div class="grid gap-3 md:grid-cols-2">
                @foreach($fields as $key => $label)
                    <label class="block min-w-0 text-xs font-semibold text-slate-600 {{ str_ends_with($key, '_body') || str_ends_with($key, '_caption') || in_array($key, ['meta_description','intro_body','features_body','walkthrough_body','pricing_body','about_intro_note','about_intro_body','footer_description','hero_checkout_note','module_pills']) ? 'md:col-span-2' : '' }}">
                        {{ $label }}
                        @if(str_contains($key, 'image') || str_contains($key, 'favicon') || str_contains($key, 'poster') || str_contains($key, 'video_url') || $key === 'logo_url')
                            <input type="text" name="{{ $key }}" value="{{ old($key, $content[$key] ?? '') }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm font-normal" placeholder="https://… or /images/…">
                        @elseif(str_contains($key, 'body') || str_contains($key, 'caption') || in_array($key, ['meta_description','intro_body','features_body','walkthrough_body','pricing_body','about_intro_note','about_intro_body','footer_description','hero_checkout_note','module_pills']))
                            <textarea name="{{ $key }}" rows="2" class="mt-1 w-full rounded-lg border-slate-300 text-sm font-normal">{{ old($key, $content[$key] ?? '') }}</textarea>
                        @else
                            <input type="text" name="{{ $key }}" value="{{ old($key, $content[$key] ?? '') }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm font-normal">
                        @endif
                        @error($key)<span class="mt-1 block text-xs text-red-600">{{ $message }}</span>@enderror
                    </label>
                @endforeach
            </div>
        </section>
    @endforeach
    <div class="sticky bottom-0 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white/95 p-3 shadow-lg backdrop-blur">
        <p class="text-xs text-slate-500">Saved changes appear immediately on the public marketing pages.</p>
        <button type="submit" class="rounded-xl bg-emerald-700 px-5 py-2.5 text-sm font-bold text-white hover:bg-emerald-800">Save website content</button>
    </div>
</form>
@endsection
