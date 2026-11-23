<x-property.action-menu label="Actions" width="w-56">
    <a href="{{ route('property.tenants.show', ['tenant' => $tenant->id], false) }}" data-turbo-frame="property-main" class="block px-3 py-2.5 text-xs font-semibold text-indigo-700 hover:bg-indigo-50 dark:text-indigo-300 dark:hover:bg-indigo-950/40">Open tenant workspace</a>
    @if ($hasTenantManagePermission)
        <a href="{{ route('property.tenants.edit', ['tenant' => $tenant->id], false) }}" data-turbo-frame="property-main" class="block border-t border-slate-100 px-3 py-2.5 text-xs text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-700/50">Edit profile</a>
    @endif
    <a href="{{ route('property.tenants.statement', ['tenant' => $tenant->id], false) }}" data-turbo-frame="property-main" class="block border-t border-slate-100 px-3 py-2.5 text-xs text-emerald-700 hover:bg-emerald-50 dark:border-slate-700 dark:text-emerald-300 dark:hover:bg-emerald-950/40">Tenant statement</a>
    <a href="{{ route('property.tenants.leases', ['pm_tenant_id' => $tenant->id], false) }}" data-turbo-frame="property-main" class="block px-3 py-2.5 text-xs text-slate-700 hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-700/50">Leases</a>
    @if ($hasTenantManagePermission || auth()->user()?->hasPmPermission('leases.manage'))
        <a href="{{ route('property.tenants.leases', ['pm_tenant_id' => $tenant->id, 'open_create' => 1], false) }}" data-turbo-frame="property-main" class="block border-t border-slate-100 px-3 py-2.5 text-xs text-blue-700 hover:bg-blue-50 dark:border-slate-700 dark:text-blue-300 dark:hover:bg-blue-950/40">Create lease</a>
    @endif
    <a href="{{ route('property.revenue.invoices', ['tenant_id' => $tenant->id], false) }}" data-turbo-frame="property-main" class="block px-3 py-2.5 text-xs text-slate-700 hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-700/50">Invoices</a>
    <a href="{{ route('property.revenue.payments', ['tenant_id' => $tenant->id], false) }}" data-turbo-frame="property-main" class="block px-3 py-2.5 text-xs text-slate-700 hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-700/50">Payments</a>
    <a href="{{ route('property.tenants.notices', ['tenant_id' => $tenant->id], false) }}" data-turbo-frame="property-main" class="block px-3 py-2.5 text-xs text-slate-700 hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-700/50">Notices</a>
    <a href="{{ route('property.tenants.utility.statement', ['tenant' => $tenant->id], false) }}" data-turbo-frame="property-main" class="block px-3 py-2.5 text-xs text-slate-700 hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-700/50">Utility statement</a>
    <a href="{{ route('property.tenants.credit.ledger', ['tenant' => $tenant->id], false) }}" data-turbo-frame="property-main" class="block px-3 py-2.5 text-xs text-slate-700 hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-700/50">Credit ledger</a>
    @if (trim((string) $tenant->email) !== '')
        <a href="mailto:{{ $tenant->email }}" class="block border-t border-slate-100 px-3 py-2.5 text-xs text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-700/50">Email tenant</a>
    @endif
    @if ($hasTenantManagePermission)
        <form method="post" action="{{ route('property.tenants.destroy', ['tenant' => $tenant->id], false) }}" data-turbo="false" data-swal-title="Delete tenant?" data-swal-confirm="Delete {{ $tenant->name }} and all related records? This cannot be undone." data-swal-confirm-text="Delete tenant">
            @csrf
            @method('DELETE')
            <button type="submit" class="block w-full border-t border-slate-100 px-3 py-2.5 text-left text-xs font-medium text-rose-700 hover:bg-rose-50 dark:border-slate-700 dark:text-rose-300 dark:hover:bg-rose-950/40">Delete tenant</button>
        </form>
    @endif
</x-property.action-menu>
