@extends('layouts.superadmin', ['title' => $agent->name.' — Property Workspace — Super Admin'])

@section('content')
    <div class="mb-6">
        <a href="{{ route('superadmin.agent_workspaces', request()->only(['q', 'workspace', 'workspace_type', 'status', 'per_page'])) }}" class="text-sm font-semibold text-[#2f4f4f] hover:underline">&larr; Back to property workspaces</a>
        <div class="mt-4 flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
            <div>
                <div class="flex flex-wrap items-center gap-3">
                    <h1 class="text-2xl font-black tracking-tight text-slate-900">{{ $agent->name }}</h1>
                    @include('superadmin.console.partials.workspace_status_badge', ['status' => $summary['status'] ?? ['label' => 'Pending', 'tone' => 'orange']])
                </div>
                <p class="mt-1 text-sm text-slate-600">{{ $agent->email }}</p>
                <p class="mt-1 text-xs text-slate-500">{{ $agent->propertyWorkspaceTypeLabel() }} · Account #{{ $agent->id }} · Joined {{ optional($agent->created_at)->format('M j, Y') ?? '—' }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('superadmin.agent_workspaces.branding', $agent) }}" class="rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Edit branding</a>
                <form method="post" action="{{ route('superadmin.agent_workspaces.impersonate', $agent) }}" data-turbo="false">
                    @csrf
                    <button type="submit" class="rounded-xl bg-[#2f4f4f] px-4 py-2.5 text-sm font-bold text-white hover:bg-[#264040]">View dashboard</button>
                </form>
                <a href="{{ route('superadmin.users.edit', $agent) }}" class="rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Edit user</a>
            </div>
        </div>
    </div>

    <div class="grid gap-4 lg:grid-cols-3 mb-6">
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Properties</p>
            <p class="mt-2 text-3xl font-black text-slate-900 tabular-nums">{{ $propertyCount }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Units</p>
            <p class="mt-2 text-3xl font-black text-slate-900 tabular-nums">{{ $unitCount }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Subscription</p>
            <p class="mt-2 text-lg font-bold text-slate-900">{{ $summary['subscription'] ?? 'No plan' }}</p>
            @if ($subscription)
                <p class="mt-1 text-xs text-slate-500">Status: {{ ucfirst((string) $subscription->status) }}</p>
                @if ($subscription->subscriptionPackage)
                    <p class="mt-1 text-xs text-slate-500">Plan range: {{ $subscription->subscriptionPackage->unit_range }} · included {{ (int) ($subscription->subscriptionPackage->included_units ?? $subscription->subscriptionPackage->max_units ?? 0) }} units</p>
                @endif
                @if ($allowedUnitCount !== null)
                    <p class="mt-1 text-xs text-slate-500">Paid capacity: {{ $allowedUnitCount }} units</p>
                    @if ($unitCount > $allowedUnitCount)
                        <p class="mt-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-900">Portfolio is {{ $unitCount - $allowedUnitCount }} units over paid capacity. Increase the capacity or assign a suitable package before adding more units.</p>
                    @elseif ($unitCount < $allowedUnitCount)
                        <p class="mt-1 text-xs text-emerald-700">{{ $allowedUnitCount - $unitCount }} paid unit{{ $allowedUnitCount - $unitCount === 1 ? '' : 's' }} available.</p>
                    @endif
                @endif
            @endif
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm lg:col-span-2">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-lg font-bold text-slate-900">Property module permissions</h2>
                </div>
                <span class="rounded-full bg-emerald-100 px-3 py-1 text-xs font-bold text-emerald-800">{{ $agent->isScopedStaffLogin() ? 'Staff permissions' : 'Workspace owner · full access' }}</span>
            </div>
            @if (($propertyPermissions ?? collect())->isNotEmpty())
                <div class="mt-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    @foreach ($propertyPermissions->groupBy('group') as $group => $permissions)
                        <section class="rounded-xl border border-slate-200 p-4">
                            <h3 class="text-xs font-bold uppercase tracking-wide text-slate-500">{{ $group }}</h3>
                            <ul class="mt-3 space-y-2">
                                @foreach ($permissions as $permission)
                                    <li class="flex items-start justify-between gap-3 text-sm">
                                        <span class="text-slate-700" title="{{ $permission['key'] }}">{{ $permission['name'] }}</span>
                                        <span class="shrink-0 font-semibold {{ $permission['granted'] ? 'text-emerald-700' : 'text-slate-400' }}">{{ $permission['granted'] ? 'Granted' : 'Not granted' }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endforeach
                </div>
            @else
                <p class="mt-4 text-sm text-slate-500">Permission catalog is unavailable until property RBAC is installed.</p>
            @endif
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-lg font-bold text-slate-900">Quick actions</h2>
            <div class="mt-4 space-y-3">
                <a href="{{ route('superadmin.agent_workspaces.branding', $agent) }}" class="block rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm font-bold text-slate-800 hover:bg-slate-100">Edit workspace branding</a>
                @if (($summary['status']['key'] ?? '') === 'suspended')
                    <form method="post" action="{{ route('superadmin.agent_workspaces.toggle_status', $agent) }}">
                        @csrf
                        <input type="hidden" name="intent" value="activate">
                        <button type="submit" class="w-full rounded-xl border border-emerald-300 bg-emerald-50 px-4 py-3 text-left text-sm font-bold text-emerald-800 hover:bg-emerald-100">Activate workspace</button>
                    </form>
                @else
                    <form method="post" action="{{ route('superadmin.agent_workspaces.toggle_status', $agent) }}" data-swal-confirm="Suspend this workspace?">
                        @csrf
                        <input type="hidden" name="intent" value="suspend">
                        <button type="submit" class="w-full rounded-xl border border-rose-300 bg-rose-50 px-4 py-3 text-left text-sm font-bold text-rose-800 hover:bg-rose-100">Suspend workspace</button>
                    </form>
                @endif
                <a href="{{ route('superadmin.console.subscriptions', ['q' => $agent->email]) }}" class="block rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm font-bold text-slate-800 hover:bg-slate-100">Open subscriptions module</a>
            </div>
        </div>

        <div class="rounded-2xl border border-emerald-200 bg-white p-6 shadow-sm">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-lg font-bold text-slate-900">Adjust trial access</h2>
                    <p class="mt-1 text-sm text-slate-600">Set a new trial window for this agency or self-managed landlord workspace. This updates the trial expiry; it does not create or record a payment.</p>
                </div>
                <span class="rounded-full bg-emerald-50 px-3 py-1 text-xs font-bold text-emerald-800">Current expiry: {{ $agent->property_trial_ends_at?->format('M j, Y g:i A') ?? 'No trial scheduled' }}</span>
            </div>
            <form method="post" action="{{ route('superadmin.agent_workspaces.subscription', $agent) }}" class="mt-4 space-y-4">
                @csrf
                <div class="grid gap-4 sm:grid-cols-[minmax(0,220px)_1fr]">
                    <div>
                        <label for="trial-duration-hours" class="block text-xs font-semibold text-slate-600">Trial duration from now (hours)</label>
                        <input id="trial-duration-hours" name="trial_duration_hours" type="number" min="1" max="8760" step="1" required class="mt-1 w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-emerald-600 focus:ring-emerald-600" placeholder="e.g. 24">
                    </div>
                    <div>
                        <label for="trial-adjustment-reason" class="block text-xs font-semibold text-slate-600">Reason (required for audit)</label>
                        <input id="trial-adjustment-reason" name="reason" type="text" minlength="10" maxlength="1000" required class="mt-1 w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-emerald-600 focus:ring-emerald-600" placeholder="Why are you extending this trial?">
                    </div>
                </div>
                <button type="submit" class="rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white hover:bg-emerald-800">Set trial period</button>
            </form>
        </div>

        @if ($packages->isNotEmpty())
            <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-lg font-bold text-slate-900">Change subscription package</h2>
                <p class="mt-1 text-sm text-slate-600">Package changes update included unit capacity immediately. This admin action does not record a payment; use the subscriptions module to invoice and record payment.</p>
                <form method="post" action="{{ route('superadmin.agent_workspaces.subscription', $agent) }}" class="mt-4 space-y-4">
                    @csrf
                    <div>
                        <label class="block text-xs font-semibold text-slate-600">Package</label>
                        <select name="subscription_package_id" class="mt-1 w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                            @foreach ($packages as $package)
                                <option value="{{ $package->id }}" @selected((int) ($summary['package_id'] ?? 0) === (int) $package->id)>{{ $package->name }} · {{ $package->unit_range }} · {{ (int) ($package->included_units ?? $package->max_units ?? 0) }} included</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600">Status</label>
                        <select name="status" class="mt-1 w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                            @foreach (['active', 'inactive', 'suspended', 'cancelled'] as $statusOption)
                                <option value="{{ $statusOption }}" @selected((string) ($subscription->status ?? 'active') === $statusOption)>{{ ucfirst($statusOption) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div><label class="block text-xs font-semibold text-slate-600">Reason for entitlement adjustment</label><textarea name="reason" required minlength="10" maxlength="1000" rows="2" class="mt-1 w-full rounded-lg border-slate-300 text-sm shadow-sm" placeholder="Explain why this package or status is being changed"></textarea></div>
                    <button type="submit" class="rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-indigo-700">Save subscription</button>
                </form>
            </div>
        @endif

        <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm lg:col-span-2">
            <h2 class="text-lg font-bold text-slate-900">Transfer ownership</h2>
            <form method="post" action="{{ route('superadmin.agent_workspaces.transfer', $agent) }}" class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-end" data-swal-confirm="Transfer all scoped records to the selected workspace owner?">
                @csrf
                <div class="flex-1">
                    <label class="block text-xs font-semibold text-slate-600">Receiving workspace owner</label>
                    <select name="target_agent_id" required class="mt-1 w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">Select workspace owner…</option>
                        @foreach ($otherAgents as $peer)
                            <option value="{{ $peer->id }}">{{ $peer->name }} · {{ $peer->propertyWorkspaceTypeLabel() }} ({{ $peer->email }})</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="rounded-xl border border-amber-300 bg-amber-50 px-4 py-2.5 text-sm font-bold text-amber-900 hover:bg-amber-100">Transfer all records</button>
            </form>
        </div>
    </div>

    <div class="rounded-2xl border border-slate-200 bg-white shadow-sm overflow-hidden">
        <div class="border-b border-slate-100 px-5 py-4">
            <h2 class="text-lg font-bold text-slate-900">Properties in workspace</h2>
        </div>
        @if ($properties->isEmpty())
            <div class="px-5 py-12 text-center text-sm text-slate-500">No properties assigned to this workspace yet.</div>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-slate-600">
                        <tr>
                            <th class="px-5 py-3 text-left font-bold">Property</th>
                            <th class="px-5 py-3 text-left font-bold">Code</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($properties as $property)
                            <tr>
                                <td class="px-5 py-3 font-medium text-slate-900">{{ $property->name }}</td>
                                <td class="px-5 py-3 text-slate-500">{{ $property->code ?: '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($propertyCount > $properties->count())
                <p class="border-t border-slate-100 px-5 py-3 text-xs text-slate-500">Showing first {{ $properties->count() }} of {{ $propertyCount }} properties.</p>
            @endif
        @endif
    </div>
@endsection
