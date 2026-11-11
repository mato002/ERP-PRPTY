@if ($inPropertyFormModal ?? false)
    <turbo-frame id="{{ \App\Support\Property\PropertyFormModal::FRAME_ID }}">
        <div class="property-form-modal-content">
            @include('property.workspace.partials.draft_form_fields')
        </div>
    </turbo-frame>
@else
    <x-property-layout>
        <x-slot name="header">{{ $title }}</x-slot>
        <x-property.page :title="$title" :subtitle="$subtitle">
            <div class="flex flex-wrap items-center gap-3">
                <a href="{{ route($backRoute) }}" class="inline-flex items-center text-sm font-medium text-blue-600 dark:text-blue-400 hover:underline">{{ $backLabel }}</a>
            </div>
            @include('property.workspace.partials.draft_form_fields')
        </x-property.page>
    </x-property-layout>
@endif
