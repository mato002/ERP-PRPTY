<div class="relative z-[80] shrink-0" x-data="{ quickActionsOpen: false }" @click.outside="quickActionsOpen = false">
    <button
        type="button"
        @click="quickActionsOpen = !quickActionsOpen"
        :aria-expanded="quickActionsOpen.toString()"
        aria-haspopup="menu"
        class="inline-flex min-h-10 items-center gap-2 rounded-xl border border-white/25 bg-white/10 px-2.5 sm:px-3 text-xs sm:text-sm font-semibold text-white hover:bg-white/20 focus:outline-none focus-visible:ring-2 focus-visible:ring-white/60"
    >
        <i class="fa-solid fa-plus" aria-hidden="true"></i>
        <span>Quick Action</span>
        <i class="fa-solid fa-chevron-down text-[10px]" aria-hidden="true"></i>
    </button>
    <div x-show="quickActionsOpen" x-transition x-cloak role="menu" class="absolute left-0 mt-2 w-64 overflow-hidden rounded-xl border border-slate-200 bg-white py-1 text-slate-800 shadow-xl lg:left-auto lg:right-0">
        @if (auth()->user()?->hasPmPermission('payments.record'))
        <a role="menuitem" href="{{ route('property.revenue.payments', ['form' => 'invoice'], false) }}" data-turbo-frame="property-main" class="flex items-center gap-3 px-4 py-3 text-sm hover:bg-emerald-50">
            <i class="fa-solid fa-money-bill-transfer w-4 text-center text-emerald-700" aria-hidden="true"></i> Record payment
        </a>
        @endif
        @if (auth()->user()?->hasPmPermission('utilities.readings.capture') || auth()->user()?->hasPmPermission('revenue.utilities.manage'))
        <a role="menuitem" href="{{ route('property.field.readings', [], false) }}" data-turbo-frame="property-main" class="flex items-center gap-3 px-4 py-3 text-sm hover:bg-emerald-50">
            <i class="fa-solid fa-gauge w-4 text-center text-emerald-700" aria-hidden="true"></i> Enter meter reading
        </a>
        @endif
        @if (auth()->user()?->hasPmPermission('tenants.manage'))
        <a role="menuitem" href="{{ route('property.tenants.directory', ['new' => 1], false) }}" data-turbo-frame="property-main" class="flex items-center gap-3 px-4 py-3 text-sm hover:bg-emerald-50">
            <i class="fa-solid fa-user-plus w-4 text-center text-emerald-700" aria-hidden="true"></i> Add tenant
        </a>
        @endif
        @if (auth()->user()?->hasPmPermission('leases.manage'))
        <a role="menuitem" href="{{ route('property.tenants.leases', ['open_create' => 1], false) }}" data-turbo-frame="property-main" class="flex items-center gap-3 px-4 py-3 text-sm hover:bg-emerald-50">
            <i class="fa-solid fa-file-signature w-4 text-center text-emerald-700" aria-hidden="true"></i> Add lease
        </a>
        @endif
        @if (! auth()->user()?->isSelfManagedLandlordWorkspace() && auth()->user()?->hasPmPermission('accounting.entries.manage'))
        <a role="menuitem" href="{{ route('property.accounting.payables.landlord_settlements', [], false) }}" data-turbo-frame="property-main" class="flex items-center gap-3 px-4 py-3 text-sm hover:bg-emerald-50">
            <i class="fa-solid fa-file-invoice-dollar w-4 text-center text-emerald-700" aria-hidden="true"></i> Landlord statement
        </a>
        @endif
    </div>
</div>
