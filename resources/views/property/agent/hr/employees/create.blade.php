<x-property.crud-shell
    :in-property-form-modal="$inPropertyFormModal ?? false"
    :title="($defaultIsFieldOfficer ?? false) && auth()->user()?->isSelfManagedLandlordWorkspace() ? 'Add caretaker' : 'Add employee'"
    :subtitle="($defaultIsFieldOfficer ?? false) && auth()->user()?->isSelfManagedLandlordWorkspace() ? 'Add a caretaker and choose the property or properties they will manage.' : 'Register property staff. They start in onboarding; activate them from the profile when they begin work. Enable field officer to link portfolio assignments.'"
    :back-route="($defaultIsFieldOfficer ?? false) && auth()->user()?->isSelfManagedLandlordWorkspace() ? 'property.field_officers.index' : 'property.hr.employees.index'"
    :stats="[]"
    :columns="[]"
>
    <form method="post" enctype="multipart/form-data" action="{{ route('property.hr.employees.store', absolute: false) }}" class="property-compact-panel rounded-xl sm:rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/80 p-4 sm:p-5 shadow-sm space-y-4 max-w-3xl w-full min-w-0">
        @csrf
        @include('property.agent.hr.employees.partials.form_fields')
        <div class="flex flex-col sm:flex-row gap-2 pt-1">
            <button type="submit" class="inline-flex min-h-[44px] items-center justify-center rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-medium text-white hover:bg-emerald-800">{{ ($defaultIsFieldOfficer ?? false) && auth()->user()?->isSelfManagedLandlordWorkspace() ? 'Save caretaker' : 'Save employee' }}</button>
            <a href="{{ route(($defaultIsFieldOfficer ?? false) && auth()->user()?->isSelfManagedLandlordWorkspace() ? 'property.field_officers.index' : 'property.hr.employees.index', absolute: false) }}" data-turbo-frame="property-main" class="inline-flex min-h-[44px] items-center justify-center rounded-xl border border-slate-300 dark:border-slate-600 px-4 py-2.5 text-sm font-medium text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700/50">Cancel</a>
        </div>
    </form>
</x-property.crud-shell>
