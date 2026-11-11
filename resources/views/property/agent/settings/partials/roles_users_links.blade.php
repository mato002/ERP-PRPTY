<div class="flex w-full flex-nowrap items-center gap-1 overflow-x-auto rounded-lg border border-slate-200 bg-white p-1 shadow-sm dark:border-slate-700 dark:bg-slate-900/60" role="tablist" aria-label="Roles and users">
    <a
        href="{{ route('property.settings.roles') }}"
        data-turbo-frame="property-main"
        role="tab"
        aria-selected="true"
        class="inline-flex min-h-[40px] shrink-0 items-center rounded-md bg-blue-600 px-3 py-2 text-sm font-semibold text-white whitespace-nowrap"
    >Roles</a>
    <a
        href="{{ route('property.settings.roles', ['panel' => 'users']) }}"
        data-turbo-frame="property-main"
        role="tab"
        class="inline-flex min-h-[40px] shrink-0 items-center rounded-md px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800 whitespace-nowrap"
    >Users</a>
</div>
