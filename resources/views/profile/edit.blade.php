{{-- Always use the same shell as the rest of the app (loan / property) so chrome stays consistent.
     A separate Super Admin layout here caused the main header bar to render in the wrong place. --}}
@php
    $layoutName = ($activeSystem ?? 'property') . '-layout';
@endphp
<x-dynamic-component :component="$layoutName">
    <x-slot name="header">
        {{ __('Profile & subscription') }}
    </x-slot>

    @include('profile.partials.profile-content')
</x-dynamic-component>
