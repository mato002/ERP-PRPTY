<x-property-layout>
    <x-slot name="header">System setup  -  Templates</x-slot>

    <x-property.page
        title="Template adjustments"
        subtitle="Set this agency’s default wording for new lease terms and tenant notices. Existing documents keep their saved wording."
    >
        @include('property.agent.settings.system_setup.partials.hub_nav', ['active' => 'property.settings.system_setup.templates'])
        <div class="mb-4 rounded-xl border border-teal-200 bg-teal-50 px-4 py-3 text-sm text-teal-950 dark:border-teal-800 dark:bg-teal-950/30 dark:text-teal-100">
            Preview a saved agreement or notice from its record before printing. The preview uses this agency’s letterhead and branding. Change the company logo, contact details, or colour under <a href="{{ route('property.settings.branding') }}" class="font-semibold underline">Branding</a>.
        </div>
        <form method="post" action="{{ route('property.settings.system_setup.templates.store') }}" class="max-w-3xl rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/80 p-5 shadow-sm space-y-4">
            @csrf
            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Default lease template</label>
                <textarea name="template_lease_text" rows="8" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">{{ old('template_lease_text', $leaseTemplate) }}</textarea>
                @error('template_lease_text')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Default notice template</label>
                <textarea name="template_notice_text" rows="8" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">{{ old('template_notice_text', $noticeTemplate) }}</textarea>
                @error('template_notice_text')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>

            <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700">Save template adjustments</button>
        </form>
    </x-property.page>
</x-property-layout>
