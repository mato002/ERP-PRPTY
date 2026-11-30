<x-property.workspace title="Report history" subtitle="Recent report runs and recurring email delivery for your agency workspace." back-route="property.reports.center">
    <x-slot name="actions"><a href="{{ route('property.reports.builder') }}" class="rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white">Open report builder</a></x-slot>
    @if(session('success'))<div class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-900">{{ session('success') }}</div>@endif
    <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
        <h2 class="text-lg font-semibold text-slate-900">Scheduled delivery</h2>
        <p class="mt-1 text-sm text-slate-600">Scheduled CSVs are sent to the staff member’s account email. Check scheduler and mail configuration if deliveries do not arrive.</p>
        <div class="mt-4 overflow-x-auto"><table class="min-w-full text-left text-sm"><thead class="bg-slate-100 text-slate-700"><tr><th class="p-3">Report</th><th class="p-3">Frequency</th><th class="p-3">Recipient</th><th class="p-3">Next send</th><th class="p-3">Last result</th><th class="p-3">Action</th></tr></thead><tbody class="divide-y divide-slate-200">
            @forelse($schedules as $schedule)<tr><td class="p-3 font-medium">{{ $schedule->report_name }}</td><td class="p-3 capitalize">{{ $schedule->frequency }}</td><td class="p-3">{{ $schedule->recipient_email }}</td><td class="p-3">{{ $schedule->next_run_at }}</td><td class="p-3">{{ $schedule->last_status ?: 'Not sent yet' }}@if($schedule->last_error)<div class="text-xs text-rose-700">{{ $schedule->last_error }}</div>@endif</td><td class="p-3"><form method="post" action="{{ route('property.reports.schedules.destroy') }}" onsubmit="return confirm('Remove this schedule?')">@csrf @method('DELETE')<input type="hidden" name="id" value="{{ $schedule->id }}"><button class="font-semibold text-rose-700 underline">Remove</button></form></td></tr>
            @empty<tr><td colspan="6" class="p-5 text-center text-slate-500">No scheduled reports. Open the builder, save a report, then schedule it there.</td></tr>@endforelse
        </tbody></table></div>
    </section>
    <section class="mt-5 rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
        <h2 class="text-lg font-semibold text-slate-900">Recent runs</h2>
        <div class="mt-4 overflow-x-auto"><table class="min-w-full text-left text-sm"><thead class="bg-slate-100 text-slate-700"><tr><th class="p-3">When</th><th class="p-3">Run by</th><th class="p-3">Dataset</th><th class="p-3">Action</th><th class="p-3">Format</th><th class="p-3">Filters</th></tr></thead><tbody class="divide-y divide-slate-200">
            @forelse($runs as $run)<tr><td class="p-3">{{ $run->created_at }}</td><td class="p-3">{{ $run->run_by ?: 'Staff account' }}</td><td class="p-3">{{ str($run->dataset)->replace('_',' ')->title() }}</td><td class="p-3 capitalize">{{ $run->action }}</td><td class="p-3">{{ strtoupper($run->format ?: '—') }}</td><td class="p-3 text-xs">{{ collect(json_decode($run->filters_summary ?: '{}', true))->map(fn ($value, $key) => str($key)->replace('_',' ')->title().': '.$value)->implode(' · ') ?: 'None' }}</td></tr>
            @empty<tr><td colspan="6" class="p-5 text-center text-slate-500">No report runs have been recorded yet.</td></tr>@endforelse
        </tbody></table></div><div class="mt-4">{{ $runs->links() }}</div>
    </section>
</x-property.workspace>
