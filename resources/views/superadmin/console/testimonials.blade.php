@extends('layouts.superadmin', ['title' => 'Customer feedback — Super Admin'])

@section('content')
<div class="space-y-4">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-black text-slate-900">Customer feedback</h1></div>
        <a href="{{ route('public.feedback') }}" target="_blank" rel="noopener" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700">Open feedback page ↗</a>
    </div>
    @if(session('success'))<div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $errors->first() }}</div>@endif
    <nav class="flex flex-wrap gap-2" aria-label="Feedback status">
        @foreach(['pending' => 'Needs review', 'approved' => 'Approved', 'rejected' => 'Rejected', 'all' => 'All'] as $key => $label)
            <a href="{{ route('superadmin.testimonials', ['status' => $key]) }}" data-turbo-frame="superadmin-main" @class(['rounded-full border px-3 py-1.5 text-sm font-semibold', 'border-emerald-700 bg-emerald-700 text-white' => $status === $key, 'border-slate-200 bg-white text-slate-700' => $status !== $key])>{{ $label }}</a>
        @endforeach
    </nav>
    @forelse($testimonials as $testimonial)
        <article class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-2"><span class="rounded-full px-3 py-1 text-xs font-bold {{ $testimonial->status === 'approved' ? 'bg-emerald-100 text-emerald-800' : ($testimonial->status === 'rejected' ? 'bg-slate-100 text-slate-600' : 'bg-amber-100 text-amber-800') }}">{{ ucfirst($testimonial->status) }}</span><span class="text-xs text-slate-500">Submitted {{ $testimonial->created_at?->format('M j, Y') }}</span></div>
            <form method="post" enctype="multipart/form-data" action="{{ route('superadmin.testimonials.update', $testimonial) }}" class="grid gap-3 md:grid-cols-2">
                @csrf @method('PATCH')
                <label class="text-xs font-semibold text-slate-600">Name<input name="name" required maxlength="120" value="{{ $testimonial->name }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm font-normal"></label>
                <label class="text-xs font-semibold text-slate-600">Role / title<input name="role" maxlength="160" value="{{ $testimonial->role }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm font-normal"></label>
                <label class="text-xs font-semibold text-slate-600">Company<input name="company" maxlength="160" value="{{ $testimonial->company }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm font-normal"></label>
                <label class="text-xs font-semibold text-slate-600">Client logo<input type="file" name="logo" accept="image/jpeg,image/png,image/webp" class="mt-1 block w-full rounded-lg border border-slate-300 p-2 text-sm font-normal"><span class="mt-1 block font-normal text-slate-500">JPG, PNG or WebP; max 2 MB. Use a logo approved for public display.</span></label>
                @if($testimonial->logo_path)<div class="flex items-center gap-3"><img src="{{ route('public.branding_media', ['path' => $testimonial->logo_path]) }}" alt="{{ $testimonial->company ?: $testimonial->name }} logo" class="h-16 w-36 rounded-lg border border-slate-200 bg-white p-2 object-contain"><label class="text-xs font-semibold text-slate-600"><input type="checkbox" name="remove_logo" value="1" class="mr-1"> Remove current logo</label></div>@endif
                <label class="text-xs font-semibold text-slate-600">Managed units (optional)<input type="number" min="0" name="portfolio_units" value="{{ $testimonial->portfolio_units }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm font-normal"></label>
                <label class="text-xs font-semibold text-slate-600 md:col-span-2">Customer quote<textarea name="quote" required minlength="15" maxlength="1500" rows="3" class="mt-1 w-full rounded-lg border-slate-300 text-sm font-normal">{{ $testimonial->quote }}</textarea></label>
                <label class="text-xs font-semibold text-slate-600">Display status<select name="status" class="mt-1 w-full rounded-lg border-slate-300 text-sm font-normal"><option value="pending" @selected($testimonial->status === 'pending')>Pending review</option><option value="approved" @selected($testimonial->status === 'approved')>Approved — publish</option><option value="rejected" @selected($testimonial->status === 'rejected')>Rejected — hide</option></select></label>
                <label class="text-xs font-semibold text-slate-600">Display order<input type="number" min="0" name="sort_order" value="{{ $testimonial->sort_order }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm font-normal"></label>
                <div class="flex flex-wrap items-center gap-3 md:col-span-2"><span class="mr-auto text-xs text-slate-500">{{ $testimonial->consent_to_publish ? 'Customer agreed to public display' : 'No publication consent recorded' }} @if($testimonial->email) · {{ $testimonial->email }} @endif</span><button class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-bold text-white">Save feedback</button></div>
            </form>
            <form method="post" action="{{ route('superadmin.testimonials.destroy', $testimonial) }}" class="mt-2 text-right" onsubmit="return confirm('Delete this feedback permanently?')">@csrf @method('DELETE')<button class="text-sm font-semibold text-red-700">Delete</button></form>
        </article>
    @empty
        <div class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-500">No feedback in this view yet.</div>
    @endforelse
    <div>{{ $testimonials->links() }}</div>
</div>
@endsection
