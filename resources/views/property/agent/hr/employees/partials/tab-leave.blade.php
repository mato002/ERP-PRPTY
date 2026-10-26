<div class="property-compact-panel rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/80 p-4 sm:p-5 shadow-sm max-w-3xl">
    <div class="flex items-center justify-between gap-2">
        <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Leave</h3>
        <div class="flex items-center gap-3">
            @if ((($canManage ?? false) || (int) $employee->user_id === (int) auth()->id()) && ! $employee->isOffboarded())
                <a href="{{ route('property.hr.leaves.create', ['employee_id' => $employee->id], false) }}" data-turbo-frame="property-main" class="text-xs font-medium text-blue-600 hover:underline">Request leave</a>
            @endif
            <a href="{{ route('property.hr.leaves.index', ['employee_id' => $employee->id], false) }}" data-turbo-frame="property-main" class="text-xs font-medium text-blue-600 hover:underline">View all</a>
        </div>
    </div>
    <div class="mt-3 space-y-2 text-sm">
        @forelse ($recentLeaves as $leave)
            <div class="rounded-lg border border-slate-200 dark:border-slate-700 px-3 py-2">
                <div class="font-medium text-slate-900 dark:text-white">{{ $leave->leave_type }}</div>
                <div class="text-xs text-slate-500">{{ $leave->start_date?->format('Y-m-d') }} → {{ $leave->end_date?->format('Y-m-d') }} · {{ ucfirst((string) $leave->status) }}</div>
            </div>
        @empty
            <p class="text-slate-500">No leave requests recorded.</p>
        @endforelse
    </div>
</div>

<div class="property-compact-panel mt-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-gray-800/80 sm:p-5 max-w-3xl">
    <div class="flex flex-wrap justify-between gap-2"><h3 class="text-sm font-semibold text-slate-900 dark:text-white">Leave balance · {{ $leaveYear ?? now()->year }}</h3><span class="text-xs text-slate-500">Approved calendar days used</span></div>
    <div class="mt-3 grid gap-2 sm:grid-cols-2">
        @forelse($leaveBalances ?? [] as $balance)
            <div class="rounded-lg border border-slate-200 p-3 text-sm dark:border-slate-700"><div class="font-medium">{{ $balance['leave_type'] }}</div><div class="mt-1 text-xs text-slate-500">{{ $balance['remaining'] }} days remaining · {{ $balance['used'] }} used of {{ $balance['entitled'] + $balance['carried'] }}</div></div>
        @empty<p class="text-sm text-slate-500">No entitlement has been set for this employee and year.</p>@endforelse
    </div>
    @if($canManage ?? false)
        <form method="post" action="{{ route('property.hr.employees.leave_entitlements.save', $employee, false) }}" class="mt-4 grid gap-2 sm:grid-cols-2">@csrf
            <label class="text-xs">Leave type<select name="leave_type" required class="mt-1 w-full rounded border-slate-300 text-sm">@foreach(\App\Services\Property\PropertyHrEmployeeService::LEAVE_TYPES as $type)<option value="{{ $type }}">{{ $type }}</option>@endforeach</select></label>
            <label class="text-xs">Year<input type="number" name="year" min="2020" max="2100" value="{{ $leaveYear ?? now()->year }}" required class="mt-1 w-full rounded border-slate-300 text-sm"></label>
            <label class="text-xs">Entitled days<input type="number" name="entitled_days" min="0" max="365" step="0.5" required class="mt-1 w-full rounded border-slate-300 text-sm"></label>
            <label class="text-xs">Carried forward<input type="number" name="carried_days" min="0" max="365" step="0.5" value="0" class="mt-1 w-full rounded border-slate-300 text-sm"></label>
            <label class="text-xs sm:col-span-2">Notes<input name="notes" class="mt-1 w-full rounded border-slate-300 text-sm"></label>
            <button class="min-h-10 rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white sm:col-span-2">Save entitlement</button>
        </form>
    @endif
</div>
