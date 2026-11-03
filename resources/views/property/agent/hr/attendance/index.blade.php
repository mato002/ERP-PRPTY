<x-property.workspace title="Attendance & timesheets" subtitle="Daily employee clock-in and clock-out records." back-route="property.hr.employees.index" :stats="[]" :columns="[]">
    @if (session('status'))<div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-900">{{ session('status') }}</div>@endif
    @if (session('error'))<div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-900">{{ session('error') }}</div>@endif
    <div class="grid gap-4 lg:grid-cols-3">
        @if ($ownEmployee)
            <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <h2 class="font-semibold">My time today</h2>
                <p class="mt-2 text-sm text-slate-600">{{ $todayRecord?->clock_in_at?->format('H:i') ?? 'Not clocked in' }} · {{ $todayRecord?->clock_out_at?->format('H:i') ?? 'Not clocked out' }}</p>
                @if($todayRecord?->clock_out_at)<p class="mt-3 text-sm font-semibold text-emerald-700">Shift complete</p>@else<form method="post" action="{{ route('property.hr.attendance.clock') }}" class="mt-3">@csrf<button class="min-h-10 rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white">{{ $todayRecord?->clock_in_at ? 'Clock out' : 'Clock in' }}</button></form>@endif
            </section>
        @endif
        @if ($manager)
            <section class="flex items-center justify-between gap-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm lg:col-span-2">
                <div>
                    <h2 class="font-semibold">Attendance entry</h2>
                    <p class="mt-1 text-sm text-slate-600">Record or correct a staff member’s attendance for a date.</p>
                </div>
                <button type="button" @click="$dispatch('open-attendance-record-modal')" class="min-h-10 shrink-0 rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Record attendance</button>
            </section>
        @endif
    </div>
    @if ($manager)
        <div x-data="{ attendanceRecordOpen: false }" @open-attendance-record-modal.window="attendanceRecordOpen = true" @keydown.escape.window="attendanceRecordOpen = false">
            <x-property.modal show="attendanceRecordOpen" close="attendanceRecordOpen = false" name="hr-attendance-record" title="Record or correct attendance" max-width="2xl" :close-on-escape="true">
                <form method="post" action="{{ route('property.hr.attendance.record', absolute: false) }}" class="space-y-4">
                    @csrf
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="text-xs font-medium">Employee <span class="text-rose-600">*</span><select name="employee_id" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">@foreach ($employees as $employee)<option value="{{ $employee->id }}" @selected((string) old('employee_id') === (string) $employee->id)>{{ $employee->full_name }} ({{ $employee->employee_number }})</option>@endforeach</select></label>
                        <label class="text-xs font-medium">Date <span class="text-rose-600">*</span><input type="date" name="work_date" required value="{{ old('work_date', $selectedDate) }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm"></label>
                        <label class="text-xs font-medium">Clock in <span class="font-normal text-slate-500">(optional)</span><input type="datetime-local" name="clock_in_at" value="{{ old('clock_in_at') }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm"></label>
                        <label class="text-xs font-medium">Clock out <span class="font-normal text-slate-500">(optional)</span><input type="datetime-local" name="clock_out_at" value="{{ old('clock_out_at') }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm"></label>
                        <label class="text-xs font-medium">Break (minutes) <span class="font-normal text-slate-500">(optional)</span><input type="number" name="break_minutes" min="0" value="{{ old('break_minutes', 0) }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm"></label>
                        <label class="text-xs font-medium">Status<select name="status" class="mt-1 w-full rounded-lg border-slate-300 text-sm">@foreach (['present' => 'Present', 'absent' => 'Absent', 'sick' => 'Sick', 'leave' => 'Leave', 'holiday' => 'Holiday'] as $statusValue => $statusLabel)<option value="{{ $statusValue }}" @selected(old('status', 'present') === $statusValue)>{{ $statusLabel }}</option>@endforeach</select></label>
                    </div>
                    <label class="block text-xs font-medium">Notes <span class="font-normal text-slate-500">(optional)</span><textarea name="notes" rows="3" class="mt-1 w-full rounded-lg border-slate-300 text-sm">{{ old('notes') }}</textarea></label>
                    @if ($errors->any())
                        <div class="rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800"><p class="font-semibold">Please correct the following:</p><ul class="mt-1 list-disc pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                    @endif
                    <div class="flex justify-end gap-2 border-t border-slate-200 pt-3">
                        <button type="button" @click="attendanceRecordOpen = false" class="min-h-10 rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700">Cancel</button>
                        <button type="submit" class="min-h-10 rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Save attendance</button>
                    </div>
                </form>
            </x-property.modal>
            @if ($errors->any())
                <span class="hidden" x-init="$nextTick(() => attendanceRecordOpen = true)"></span>
            @endif
        </div>
    @endif
    <form method="get" class="mt-5 flex flex-wrap items-end gap-2"><label class="text-xs font-medium">Attendance date<input type="date" name="date" value="{{ $selectedDate }}" class="mt-1 block rounded-lg border-slate-300 text-sm"></label><button class="min-h-10 rounded-lg border px-3 text-sm">View date</button></form>
    <section class="mt-3 overflow-x-auto rounded-xl border border-slate-200 bg-white"><div class="border-b p-3"><h2 class="font-semibold">Weekly timesheet · {{ $weekStart->format('d M') }} – {{ $weekEnd->format('d M Y') }}</h2><p class="text-xs text-slate-500">Hours are calculated from clock-in/out less recorded breaks.</p></div><table class="min-w-full text-sm"><thead class="bg-slate-50 text-left text-xs uppercase"><tr><th class="p-3">Employee</th><th class="p-3">Days present</th><th class="p-3">Hours recorded</th></tr></thead><tbody>@forelse($weeklySummary as $summary)<tr class="border-t"><td class="p-3">{{ $summary['employee']?->full_name ?? '—' }}</td><td class="p-3">{{ $summary['days'] }}</td><td class="p-3">{{ number_format($summary['hours'], 2) }} h</td></tr>@empty<tr><td colspan="3" class="p-6 text-center text-slate-500">No timesheet entries this week.</td></tr>@endforelse</tbody></table></section>
    <div class="mt-3 overflow-x-auto rounded-xl border border-slate-200 bg-white"><table class="min-w-full text-sm"><thead class="bg-slate-50 text-left text-xs uppercase"><tr><th class="p-3">Employee</th><th class="p-3">Status</th><th class="p-3">Clock in</th><th class="p-3">Clock out</th><th class="p-3">Break</th><th class="p-3">Hours</th><th class="p-3">Notes</th></tr></thead><tbody>
        @forelse ($rows as $row)
            @php $minutes = $row->clock_in_at && $row->clock_out_at ? max(0, $row->clock_in_at->diffInMinutes($row->clock_out_at) - (int) $row->break_minutes) : null; @endphp
            <tr class="border-t"><td class="p-3">{{ $row->employee?->full_name }}</td><td class="p-3 capitalize">{{ $row->status }}</td><td class="p-3">{{ $row->clock_in_at?->format('H:i') ?? '—' }}</td><td class="p-3">{{ $row->clock_out_at?->format('H:i') ?? '—' }}</td><td class="p-3">{{ $row->break_minutes }} min</td><td class="p-3">{{ is_null($minutes) ? '—' : number_format($minutes / 60, 2).' h' }}</td><td class="p-3">{{ $row->notes ?: '—' }}</td></tr>
        @empty<tr><td colspan="7" class="p-8 text-center text-slate-500">No attendance records for this date.</td></tr>@endforelse
    </tbody></table></div>
</x-property.workspace>
