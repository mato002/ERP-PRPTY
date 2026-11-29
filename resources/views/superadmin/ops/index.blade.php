@php($title = (($tab ?? '') === 'maintenance' ? 'Maintenance center' : 'Operations console').' — Super Admin')
@extends('layouts.superadmin', ['title' => $title])

@section('content')
    <div class="mb-6">
        <h1 class="text-2xl font-black tracking-tight text-slate-900">{{ $tab === 'maintenance' ? 'System maintenance' : ($tab === 'property-assignment' ? 'Assign a property' : 'Operations console') }}</h1>
        <p class="mt-1 text-sm text-slate-600 max-w-3xl">
            {{ $tab === 'maintenance' ? 'Copy a command and run it from the application server.' : ($tab === 'property-assignment' ? 'Move one property and its connected records from your Super Admin workspace to an agent workspace.' : 'Super-admin tools for assigning landlords, moving properties, and system operations.') }}
        </p>
    </div>

    <div class="mb-6 flex flex-wrap gap-2">
        <a
            href="{{ route('superadmin.ops.index', ['tab' => 'landlord-scope']) }}"
            class="inline-flex rounded-xl px-4 py-2 text-sm font-bold transition {{ $tab === 'landlord-scope' ? 'bg-emerald-600 text-white' : 'bg-white border border-slate-200 text-slate-700 hover:bg-slate-50' }}"
        >
            Landlord assignments
        </a>
        <a
            href="{{ route('superadmin.ops.index', ['tab' => 'property-assignment']) }}"
            class="inline-flex rounded-xl px-4 py-2 text-sm font-bold transition {{ $tab === 'property-assignment' ? 'bg-emerald-600 text-white' : 'bg-white border border-slate-200 text-slate-700 hover:bg-slate-50' }}"
        >
            Assign a property
        </a>
        <a
            href="{{ route('superadmin.ops.index', ['tab' => 'commands']) }}"
            class="inline-flex rounded-xl px-4 py-2 text-sm font-bold transition {{ $tab === 'commands' ? 'bg-emerald-600 text-white' : 'bg-white border border-slate-200 text-slate-700 hover:bg-slate-50' }}"
        >
            Command reference
        </a>
        <a
            href="{{ route('superadmin.ops.index', ['tab' => 'maintenance']) }}"
            class="inline-flex rounded-xl px-4 py-2 text-sm font-bold transition {{ $tab === 'maintenance' ? 'bg-emerald-600 text-white' : 'bg-white border border-slate-200 text-slate-700 hover:bg-slate-50' }}"
        >
            Maintenance
        </a>
    </div>

    @if (in_array($tab, ['commands', 'maintenance'], true))
        @if ($tab === 'maintenance')
            <div class="mb-4 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-600">
                <span>Commands run on the app server. Review repair or backfill commands before running.</span>
                <span class="font-semibold text-slate-500">Select Copy to place a command on your clipboard.</span>
            </div>

            <div class="space-y-4">
                @forelse ($maintenanceCommandGroups as $group)
                    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                        <h2 class="border-b border-slate-200 bg-slate-50 px-4 py-3 text-sm font-black text-slate-800">{{ $group['name'] }}</h2>
                        <div class="overflow-x-auto">
                            <table class="min-w-full text-sm">
                                <thead class="bg-white text-left text-xs uppercase tracking-wide text-slate-500">
                                    <tr>
                                        <th class="px-4 py-2">Command</th>
                                        <th class="px-4 py-2">Purpose</th>
                                        <th class="px-4 py-2 text-right">Action</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @foreach ($group['commands'] as $command)
                                        <tr>
                                            <td class="whitespace-nowrap px-4 py-2.5"><code class="text-xs font-semibold text-slate-900">{{ $command['command'] }}</code></td>
                                            <td class="min-w-[16rem] px-4 py-2.5 text-slate-600">{{ $command['purpose'] }}</td>
                                            <td class="whitespace-nowrap px-4 py-2.5 text-right">
                                                <button type="button" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-bold text-slate-700 hover:bg-slate-50" data-copy-command="{{ $command['command'] }}">Copy</button>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </section>
                @empty
                    <p class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">Command reference is not available.</p>
                @endforelse
            </div>
        @endif
        @if ($tab === 'commands')
            <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm prose prose-slate max-w-none">
                {!! $commandReferenceHtml !!}
            </div>
        @endif
        @if ($tab === 'maintenance')
            <script>
                document.querySelectorAll('[data-copy-command]').forEach((button) => {
                    button.addEventListener('click', async () => {
                        const original = button.textContent;
                        try {
                            await navigator.clipboard.writeText(button.dataset.copyCommand || '');
                            button.textContent = 'Copied';
                        } catch (error) {
                            button.textContent = 'Copy failed';
                        }
                        window.setTimeout(() => { button.textContent = original; }, 1400);
                    });
                });
            </script>
        @endif
    @elseif ($tab === 'property-assignment')
        <section class="max-w-3xl rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
            <h2 class="text-lg font-black text-slate-900">Move a property to an agent</h2>
            <p class="mt-2 text-sm text-slate-600">Choose a property currently managed by you or another agent. Its units and property-linked records will move with it, including tenants, leases, invoices, payments, maintenance, utilities, landlord records and accounting entries.</p>
            <p class="mt-2 text-sm text-amber-800">If a tenant already exists in the receiving workspace, the property records will be linked to that tenant profile. Check the property and agent before confirming.</p>

            @if ($propertyAssignmentProperties->isEmpty())
                <p class="mt-5 rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm text-slate-600">There are no properties available to assign.</p>
            @else
                <form method="post" action="{{ route('superadmin.ops.properties.assign') }}" class="mt-5 space-y-4" onsubmit="return confirm('Move this property and its linked records to the selected agent?')">
                    @csrf
                    <label class="block text-sm font-semibold text-slate-700">Property
                        <select name="property_id" required class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2.5">
                            <option value="">Choose a property…</option>
                            @foreach ($propertyAssignmentProperties as $property)
                                <option value="{{ $property->id }}">{{ $property->name }}{{ $property->code ? ' · '.$property->code : '' }}{{ $property->city ? ' · '.$property->city : '' }}{{ $property->managing_agent_name ? ' · Currently: '.$property->managing_agent_name : ' · Currently: Super Admin' }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block text-sm font-semibold text-slate-700">Assign to agent
                        <select name="agent_id" required class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2.5">
                            <option value="">Choose an agent…</option>
                            @foreach ($agents as $agent)
                                <option value="{{ $agent->id }}">{{ $agent->name }}{{ $agent->email ? ' · '.$agent->email : '' }}</option>
                            @endforeach
                        </select>
                    </label>
                    @error('property_id')<p class="text-sm text-rose-700">{{ $message }}</p>@enderror
                    @error('agent_id')<p class="text-sm text-rose-700">{{ $message }}</p>@enderror
                    <button type="submit" class="rounded-xl bg-emerald-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-emerald-700">Move property to agent</button>
                </form>
            @endif
        </section>
    @else
        <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
            <div class="xl:col-span-1 space-y-6">
                <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                        <h2 class="text-sm font-black uppercase tracking-wide text-slate-500">Choose an agent</h2>
                    <form method="get" action="{{ route('superadmin.ops.index') }}" class="mt-3 space-y-3">
                        <input type="hidden" name="tab" value="landlord-scope">
                        <label class="block text-xs font-semibold text-slate-600">See which landlords this agent can access</label>
                        <select name="agent_id" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm" onchange="this.form.submit()">
                            <option value="">Select agent…</option>
                            @foreach ($agents as $agent)
                                <option value="{{ $agent->id }}" @selected($selectedAgentId === (int) $agent->id)>
                                    {{ $agent->name }}
                                </option>
                            @endforeach
                        </select>
                    </form>
                </div>

                <div class="rounded-2xl border border-amber-200 bg-amber-50/70 p-5 shadow-sm">
                    <h2 class="text-sm font-black uppercase tracking-wide text-amber-800">Landlords not assigned to an agent</h2>
                    <p class="mt-1 text-xs text-amber-900/80">These landlords are only visible to you until assigned or linked to a property.</p>
                    <p class="mt-2 text-2xl font-black text-amber-950">{{ $orphans->count() }}</p>
                </div>

                <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <h2 class="text-sm font-black uppercase tracking-wide text-slate-500">Find a landlord</h2>
                    <form method="get" action="{{ route('superadmin.ops.index') }}" class="mt-3 flex gap-2">
                        <input type="hidden" name="tab" value="landlord-scope">
                        @if ($selectedAgentId > 0)
                            <input type="hidden" name="agent_id" value="{{ $selectedAgentId }}">
                        @endif
                        <select
                            name="inspect_landlord_id"
                            required
                            aria-label="Select a landlord"
                            class="min-w-0 flex-1 rounded-xl border border-slate-200 px-3 py-2 text-sm"
                        >
                            <option value="">Select a landlord…</option>
                            @foreach ($landlords as $landlord)
                                <option value="{{ $landlord->id }}" @selected((int) ($inspectLandlord?->id ?? 0) === (int) $landlord->id)>
                                    {{ $landlord->name }} — {{ $landlord->email ?: $landlord->phone ?: 'No contact' }}
                                </option>
                            @endforeach
                        </select>
                        <button type="submit" class="rounded-xl bg-slate-800 px-4 py-2 text-sm font-bold text-white hover:bg-slate-900">View details</button>
                    </form>
                </div>
            </div>

            <div class="xl:col-span-2 space-y-6">
                @if ($inspectLandlord)
                    <div class="rounded-2xl border border-indigo-200 bg-indigo-50/50 p-5 shadow-sm">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h2 class="text-lg font-black text-slate-900">{{ $inspectLandlord->name }}</h2>
                                <p class="text-sm text-slate-600">{{ $inspectLandlord->email ?: $inspectLandlord->phone ?: 'No contact' }}</p>
                            </div>
                        </div>

                        @if ($inspectReasons === [])
                            <p class="mt-4 text-sm font-semibold text-emerald-800">This landlord is currently visible only to you.</p>
                        @else
                            <div class="mt-4 overflow-x-auto">
                                <table class="min-w-full text-sm">
                                    <thead>
                                        <tr class="text-left text-xs uppercase tracking-wide text-slate-500">
                                            <th class="py-2 pr-4">Connection</th>
                                            <th class="py-2">Details</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-indigo-100">
                                        @foreach ($inspectReasons as $row)
                                            <tr>
                                                <td class="py-2 pr-4 font-semibold text-slate-800">{{ $row['reason'] }}</td>
                                                <td class="py-2 text-slate-700">{{ $row['detail'] }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif

                        <div class="mt-5 grid grid-cols-1 md:grid-cols-2 gap-4">
                            <form method="post" action="{{ route('superadmin.ops.landlord_scope.assign') }}" class="rounded-xl border border-slate-200 bg-white p-4 space-y-3">
                                @csrf
                                <input type="hidden" name="landlord_id" value="{{ $inspectLandlord->id }}">
                                <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Assign landlord to an agent</p>
                                <select name="agent_id" required class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm">
                                    <option value="">Select agent…</option>
                                    @foreach ($agents as $agent)
                                        <option value="{{ $agent->id }}">{{ $agent->name }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="w-full rounded-lg bg-emerald-600 px-3 py-2 text-sm font-bold text-white hover:bg-emerald-700">Save assignment</button>
                            </form>

                            <form method="post" action="{{ route('superadmin.ops.landlord_scope.release') }}" class="rounded-xl border border-slate-200 bg-white p-4 space-y-3">
                                @csrf
                                <input type="hidden" name="landlord_id" value="{{ $inspectLandlord->id }}">
                                <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Remove agent access</p>
                                <select name="from_agent_id" class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm">
                                    <option value="">All agents (only you can access)</option>
                                    @foreach ($agents as $agent)
                                        <option value="{{ $agent->id }}">{{ $agent->name }} only</option>
                                    @endforeach
                                </select>
                                <label class="flex items-center gap-2 text-xs text-slate-600">
                                    <input type="checkbox" name="keep_property_links" value="1" class="rounded border-slate-300">
                                    Keep access through linked properties
                                </label>
                                <button type="submit" class="w-full rounded-lg bg-rose-600 px-3 py-2 text-sm font-bold text-white hover:bg-rose-700">Release</button>
                            </form>
                        </div>
                    </div>
                @endif

                @if ($selectedAgentId > 0)
                    <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                        <h2 class="text-lg font-black text-slate-900">
                            Landlords this agent can access
                            @if ($selectedAgent)
                                <span class="font-semibold text-slate-500">({{ $selectedAgent->name }})</span>
                            @endif
                        </h2>
                        <p class="text-sm text-slate-500 mt-1">{{ $agentLandlords->count() }} landlord account(s)</p>

                        @if ($agentLandlords->isEmpty())
                            <p class="mt-4 text-sm text-slate-600">No landlords are currently linked to this agent.</p>
                        @else
                            <div class="mt-4 overflow-x-auto">
                                <table class="min-w-full text-sm">
                                    <thead>
                                        <tr class="text-left text-xs uppercase tracking-wide text-slate-500 border-b border-slate-100">
                                            <th class="py-2 pr-3">Name</th>
                                            <th class="py-2 pr-3">Contact</th>
                                            <th class="py-2 pr-3">Why this agent has access</th>
                                            <th class="py-2">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        @foreach ($agentLandlords as $landlord)
                                            <tr>
                                                <td class="py-3 pr-3 font-semibold text-slate-900">{{ $landlord->name }}</td>
                                                <td class="py-3 pr-3 text-slate-600">{{ $landlord->email ?: $landlord->phone ?: '—' }}</td>
                                                <td class="py-3 pr-3 text-xs text-slate-600">{{ $landlordScope->summarizeLandlordAgentLinks((int) $landlord->id, $selectedAgentId) }}</td>
                                                <td class="py-3">
                                                    <a
                                                        href="{{ route('superadmin.ops.index', ['tab' => 'landlord-scope', 'agent_id' => $selectedAgentId, 'inspect_landlord_id' => $landlord->id]) }}"
                                                        class="text-xs font-bold text-emerald-700 hover:underline"
                                                    >
                                                        View details
                                                    </a>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                @endif

                <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <h2 class="text-lg font-black text-slate-900">Landlords not assigned to an agent</h2>
                    <p class="text-sm text-slate-500 mt-1">Only you can access these accounts until you assign them or link them to a property.</p>

                    @if ($orphans->isEmpty())
                        <p class="mt-4 text-sm text-slate-600">There are no unassigned landlords.</p>
                    @else
                        <div class="mt-4 overflow-x-auto">
                            <table class="min-w-full text-sm">
                                <thead>
                                    <tr class="text-left text-xs uppercase tracking-wide text-slate-500 border-b border-slate-100">
                                        <th class="py-2 pr-3">Name</th>
                                        <th class="py-2 pr-3">Contact</th>
                                        <th class="py-2 pr-3">Added</th>
                                        <th class="py-2">Action</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @foreach ($orphans as $landlord)
                                        <tr>
                                            <td class="py-3 pr-3 font-semibold text-slate-900">{{ $landlord->name }}</td>
                                            <td class="py-3 pr-3 text-slate-600">{{ $landlord->email ?: $landlord->phone ?: '—' }}</td>
                                            <td class="py-3 pr-3 text-xs text-slate-500">{{ $landlord->created_at }}</td>
                                            <td class="py-3">
                                                <a
                                                    href="{{ route('superadmin.ops.index', ['tab' => 'landlord-scope', 'inspect_landlord_id' => $landlord->id]) }}"
                                                    class="text-xs font-bold text-emerald-700 hover:underline"
                                                >
                                                    View and assign
                                                </a>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    @endif
@endsection
