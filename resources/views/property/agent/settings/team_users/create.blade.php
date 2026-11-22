@if ($inPropertyFormModal ?? false)
    <turbo-frame id="{{ \App\Support\Property\PropertyFormModal::FRAME_ID }}">
        <div class="property-form-modal-content">
            @include('property.agent.settings.team_users.partials.form')
        </div>
    </turbo-frame>
@else
    <x-property-layout>
        <x-slot name="header">{{ isset($teamUser) ? __('Edit team member') : __('Add team member') }}</x-slot>
        <x-property.page
            :title="isset($teamUser) ? __('Edit team member') : __('Add team member')"
            :subtitle="isset($teamUser) ? __('Update this team member profile and access roles.') : __('Creates a property agent login with the roles you select. Login requires an email address.')"
        >
            <div class="mb-4 flex flex-wrap gap-2">
                <a href="{{ route('property.settings.roles') }}" class="rounded-lg border border-slate-200 dark:border-slate-600 px-3 py-1.5 text-sm text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700/50">← {{ __('Property users') }}</a>
            </div>
            @include('property.agent.settings.team_users.partials.form')
        </x-property.page>
    </x-property-layout>
@endif
