<x-property-layout>
    <x-slot name="header">Maintenance</x-slot>

    <x-property.page title="Maintenance &amp; approvals" subtitle="Review repair work, approve quotes and track maintenance spending.">
        <div x-data="{ showThresholdForm: @js($errors->has('approval_threshold')), showRequestForm: @js($errors->hasAny(['property_unit_id', 'category', 'description', 'urgency'])) }" class="space-y-4">
        <x-property.modal show="showThresholdForm" close="showThresholdForm = false" name="landlord-maintenance-threshold" title="Approval threshold" max-width="md">
        <form method="post" action="{{ route('property.landlord.maintenance.threshold.store') }}" class="rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/70 p-4 flex flex-wrap items-end gap-3" data-swal-confirm="Save this approval threshold setting?">
            @csrf
            <div>
                <label class="block text-xs font-medium text-slate-500 mb-1">Approval threshold ({{ $workspaceCurrency }})</label>
                <input type="number" name="approval_threshold" min="0" step="1" value="{{ (int) $approvalThreshold }}" class="rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 px-3 py-2 text-sm" />
            </div>
            <label class="inline-flex items-center gap-2 text-sm">
                <input type="checkbox" name="pending_only" value="1" class="rounded border-slate-300" @checked($pendingOnly) />
                Pending approvals/open jobs only
            </label>
            <button type="submit" class="rounded-xl border border-slate-200 dark:border-slate-600 px-3 py-2 text-sm font-medium hover:bg-slate-50 dark:hover:bg-slate-700/60">Save + apply</button>
        </form>
        </x-property.modal>

        @if (($units ?? collect())->isNotEmpty())
            <x-property.modal show="showRequestForm" close="showRequestForm = false" name="landlord-maintenance-request" title="New maintenance request" max-width="2xl">
            <form method="post" action="{{ route('property.landlord.maintenance.requests.store') }}" class="rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/70 p-4 space-y-3 mb-4">
                @csrf
                <h3 class="text-sm font-semibold">New request</h3>
                <div class="grid grid-cols-2 gap-2 sm:gap-3">
                    <div>
                        <label class="block text-xs text-slate-500 mb-1">Unit</label>
                        <select name="property_unit_id" required class="w-full rounded-lg border px-3 py-2 text-sm">
                            @foreach ($units as $u)
                                <option value="{{ $u->id }}">{{ $u->property?->name }} / {{ $u->label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs text-slate-500 mb-1">Category</label>
                        <select name="category" required class="w-full rounded-lg border px-3 py-2 text-sm">@foreach (($maintenanceCategories ?? config('property_maintenance.categories', [])) as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select>
                    </div>
                    <div class="col-span-2">
                        <label class="block text-xs text-slate-500 mb-1">Description</label>
                        <textarea name="description" rows="2" required class="w-full rounded-lg border px-3 py-2 text-sm"></textarea>
                    </div>
                </div>
                <div><label class="block text-xs text-slate-500 mb-1">Urgency</label><select name="urgency" class="w-full rounded-lg border px-3 py-2 text-sm"><option value="normal">Normal</option><option value="urgent">Urgent</option><option value="emergency">Emergency</option></select></div>
                <button type="submit" class="rounded-lg bg-emerald-600 text-white px-4 py-2 text-sm">Submit request</button>
            </form>
            </x-property.modal>
        @endif

        <x-property.landlord.kpi-grid cols="3">
            @foreach ($stats as $s)
                <x-property.landlord.kpi-card :label="$s['label']" :value="$s['value']" />
            @endforeach
        </x-property.landlord.kpi-grid>

        <div class="flex flex-wrap items-center justify-end gap-2">
            @if (($units ?? collect())->isNotEmpty())
                <button type="button" @click="showRequestForm = true" class="inline-flex min-h-11 items-center gap-2 rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-800">Log maintenance request <span aria-hidden="true">+</span></button>
            @endif
            <button type="button" @click="showThresholdForm = true" class="inline-flex min-h-11 items-center rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:border-emerald-400 hover:bg-emerald-50 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-emerald-950/30">Approval settings</button>
        </div>

        <div class="rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/70 p-4 sm:p-6">
            <div class="flex items-center justify-between gap-3 mb-4">
                <h2 class="text-sm font-semibold text-slate-900 dark:text-white">Jobs and approvals</h2>
                <span class="text-xs text-slate-500">Threshold: {{ \App\Services\Property\PropertyMoney::kes((float) $approvalThreshold) }}</span>
            </div>
            @if ($jobs->isEmpty())
                <p class="text-sm text-slate-500">No maintenance activity.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full table-auto text-sm">
                        <thead class="text-left text-xs uppercase tracking-wide text-slate-500 border-b border-slate-200 dark:border-slate-700">
                            <tr>
                                <th class="py-2 pr-3 whitespace-normal break-words">Job</th>
                                <th class="py-2 pr-3 whitespace-normal break-words">Property / unit</th>
                                <th class="py-2 pr-3 whitespace-normal break-words">Vendor</th>
                                <th class="py-2 pr-3 whitespace-normal break-words">Quote / actual</th>
                                <th class="py-2 pr-3 whitespace-normal break-words">Status</th>
                                <th class="py-2 whitespace-normal break-words">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($jobs as $job)
                                <tr class="border-b border-slate-100 dark:border-slate-700/70">
                                    <td class="py-2 pr-3 font-medium"><a href="{{ route('property.landlord.maintenance.jobs.show', $job) }}" class="text-emerald-700 hover:underline">#{{ $job->id }}</a></td>
                                    <td class="py-2 pr-3">{{ $job->request?->unit?->property?->name ?? '—' }} / {{ $job->request?->unit?->label ?? '—' }}</td>
                                    <td class="py-2 pr-3">{{ $job->vendor?->name ?? '—' }}</td>
                                    <td class="py-2 pr-3"><span>{{ \App\Services\Property\PropertyMoney::kes((float) ($job->quote_amount ?? 0)) }}</span><span class="block text-xs text-slate-500">Actual: {{ $job->actual_amount !== null ? \App\Services\Property\PropertyMoney::kes((float) $job->actual_amount) : 'Pending' }}</span></td>
                                    <td class="py-2 pr-3">{{ ucfirst(str_replace('_', ' ', (string) $job->status)) }}</td>
                                    <td class="py-2">
                                        <form method="post" action="{{ route('property.landlord.maintenance.jobs.approval', $job) }}" class="flex flex-wrap items-center gap-2" data-swal-confirm="Confirm this maintenance decision?">
                                            @csrf
                                            <input type="hidden" name="approval_threshold" value="{{ (float) $approvalThreshold }}" />
                                            <input type="text" name="note" placeholder="Optional note" class="min-w-[150px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 px-2 py-1 text-xs" />
                                            <button type="submit" name="decision" value="approve" class="rounded-lg bg-emerald-600 text-white px-2 py-1 text-xs font-medium hover:bg-emerald-700">Approve</button>
                                            <button type="submit" name="decision" value="reject" class="rounded-lg bg-rose-600 text-white px-2 py-1 text-xs font-medium hover:bg-rose-700">Reject</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        </div>
    </x-property.page>
</x-property-layout>
