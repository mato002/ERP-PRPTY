<x-property-layout>
    <x-slot name="header">Portal announcements</x-slot>
    <div data-property-page-modals x-data="{ showAnnouncementForm: @js($errors->hasAny(['title', 'body', 'audience', 'property_id', 'severity', 'expires_at', 'requires_acknowledgement'])) }">
    <x-property.page title="Portal announcements" subtitle="Publish notices to tenant and landlord portals and track acknowledgements." workspace="communications">
        @if (session('success'))
            <div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">{{ session('success') }}</div>
        @endif
        @if ($errors->any())
            <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900">{{ $errors->first() }}</div>
        @endif

        <x-slot name="actions">
            <button type="button" data-property-modal-open="showAnnouncementForm" @click="showAnnouncementForm = true" class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800">New announcement</button>
        </x-slot>
        <x-property.modal show="showAnnouncementForm" close="showAnnouncementForm = false" name="announcement-create" title="Publish announcement" max-width="2xl">
                <form method="post" action="{{ route('property.communications.announcements.store', absolute: false) }}" class="grid gap-3 md:grid-cols-2">
                    @csrf
                    <label class="md:col-span-2"><span class="block text-xs font-semibold text-slate-600">Headline</span><input name="title" value="{{ old('title') }}" maxlength="180" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" placeholder="e.g. Water maintenance this Friday"></label>
                    <label class="md:col-span-2"><span class="block text-xs font-semibold text-slate-600">Message</span><textarea name="body" rows="4" maxlength="20000" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" placeholder="Write the notice shown in the portal">{{ old('body') }}</textarea></label>
                    <label><span class="block text-xs font-semibold text-slate-600">Audience</span><select name="audience" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"><option value="all_portal_users" @selected(old('audience', 'all_portal_users') === 'all_portal_users')>All tenant and landlord portal users</option><option value="tenants" @selected(old('audience') === 'tenants')>Tenants</option><option value="landlords" @selected(old('audience') === 'landlords')>Landlords</option></select></label>
                    <label><span class="block text-xs font-semibold text-slate-600">Property (optional)</span><select name="property_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"><option value="">All properties in audience</option>@foreach($properties as $property)<option value="{{ $property->id }}" @selected((string) old('property_id') === (string) $property->id)>{{ $property->name }}</option>@endforeach</select></label>
                    <label><span class="block text-xs font-semibold text-slate-600">Priority</span><select name="severity" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"><option value="info" @selected(old('severity', 'info') === 'info')>Information</option><option value="warning" @selected(old('severity') === 'warning')>Important</option><option value="urgent" @selected(old('severity') === 'urgent')>Urgent</option></select></label>
                    <label><span class="block text-xs font-semibold text-slate-600">Expires (optional)</span><input type="date" name="expires_at" value="{{ old('expires_at') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></label>
                    <label class="flex items-center gap-2 text-sm text-slate-700 md:col-span-2"><input type="checkbox" name="requires_acknowledgement" value="1" @checked(old('requires_acknowledgement')) class="rounded border-slate-300"> Require portal users to acknowledge this notice</label>
                    <div class="md:col-span-2"><button class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800">Publish announcement</button></div>
                </form>
        </x-property.modal>

        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-200 px-4 py-3"><h2 class="font-semibold text-slate-900">Published notices</h2></div>
            <div class="overflow-x-auto"><table class="w-full min-w-[760px] text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-4 py-3">Notice</th><th class="px-4 py-3">Audience</th><th class="px-4 py-3">Property</th><th class="px-4 py-3">Read</th><th class="px-4 py-3">Acknowledged</th><th class="px-4 py-3">Published</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($announcements as $announcement)
                        <tr><td class="px-4 py-3"><div class="font-semibold text-slate-900">{{ $announcement->title }}</div><div class="mt-1 max-w-xl text-xs text-slate-500">{{ \Illuminate\Support\Str::limit($announcement->body, 130) }}</div>@if($announcement->requires_acknowledgement)<span class="mt-1 inline-flex rounded-full bg-amber-50 px-2 py-0.5 text-[10px] font-semibold text-amber-800">Acknowledgement required</span>@endif</td><td class="px-4 py-3">{{ ['all_portal_users' => 'All portal users', 'tenants' => 'Tenants', 'landlords' => 'Landlords'][$announcement->audience] ?? ucfirst($announcement->audience) }}</td><td class="px-4 py-3">{{ $announcement->property?->name ?? 'All properties' }}</td><td class="px-4 py-3">{{ $announcement->reads_count }}</td><td class="px-4 py-3">{{ $announcement->acknowledgement_count }}</td><td class="px-4 py-3 whitespace-nowrap">{{ optional($announcement->published_at)->format('d M Y, H:i') }}</td></tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-10 text-center text-slate-500">No announcements published yet.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
            @if($announcements->hasPages())<div class="border-t border-slate-200 p-4">{{ $announcements->links() }}</div>@endif
        </section>
    </x-property.page>
    </div>
</x-property-layout>
