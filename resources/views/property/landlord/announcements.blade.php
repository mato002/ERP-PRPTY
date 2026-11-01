<x-property-layout>
    <x-slot name="header">Announcements</x-slot>
    <x-property.page title="Portal announcements" subtitle="Notices from your property manager.">
        @if (session('success'))<div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">{{ session('success') }}</div>@endif
        <div class="space-y-3">
            @forelse($announcements as $announcement)
                @php($read = $announcement->reads->first())
                <article class="rounded-2xl border {{ $announcement->severity === 'urgent' ? 'border-rose-300' : ($announcement->severity === 'warning' ? 'border-amber-300' : 'border-slate-200') }} bg-white p-4 shadow-sm">
                    <div class="flex flex-wrap items-start justify-between gap-3"><div><h2 class="font-semibold text-slate-900">{{ $announcement->title }}</h2><p class="mt-1 text-xs text-slate-500">{{ $announcement->property?->name ?? 'Property management' }} · {{ optional($announcement->published_at)->format('d M Y, H:i') }}</p></div>@if($announcement->requires_acknowledgement)<span class="rounded-full bg-amber-100 px-2.5 py-1 text-xs font-semibold text-amber-900">Acknowledgement required</span>@endif</div>
                    <p class="mt-3 whitespace-pre-line text-sm leading-relaxed text-slate-700">{{ $announcement->body }}</p>
                    @if($announcement->requires_acknowledgement)
                        @if($read?->acknowledged_at)<p class="mt-3 text-xs font-semibold text-emerald-700">Acknowledged {{ $read->acknowledged_at->format('d M Y, H:i') }}</p>@else<form method="post" action="{{ route('property.landlord.announcements.acknowledge', $announcement, absolute: false) }}" class="mt-3">@csrf<button class="rounded-lg bg-emerald-700 px-3 py-2 text-xs font-semibold text-white">Acknowledge notice</button></form>@endif
                    @endif
                </article>
            @empty<div class="rounded-xl border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500">No current announcements.</div>@endforelse
        </div>
        @if($announcements->hasPages())<div class="mt-4">{{ $announcements->links() }}</div>@endif
    </x-property.page>
</x-property-layout>
