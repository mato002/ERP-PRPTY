<x-property.workspace title="Attendance & timesheets" subtitle="Daily employee clock-in, shift coverage, and timesheet records." back-route="property.hr.employees.index" :stats="$attendanceStats ?? []" :columns="[]">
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
                    <input type="hidden" name="form_context" value="attendance">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="text-xs font-medium">Employee <span class="text-rose-600">*</span><select name="employee_id" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">@foreach ($employees as $employee)<option value="{{ $employee->id }}" data-properties="@json($employee->assignedProperties->map(fn ($property) => ['id' => $property->id, 'name' => $property->name])->values())" @selected((string) old('employee_id') === (string) $employee->id)>{{ $employee->full_name }} ({{ $employee->employee_number }})</option>@endforeach</select></label>
                        <label class="text-xs font-medium">Date <span class="text-rose-600">*</span><input type="date" name="work_date" data-attendance-date required value="{{ old('work_date', $selectedDate) }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm"></label>
                        <label class="text-xs font-medium">Scheduled shift (optional)<select name="shift_id" data-attendance-shift class="mt-1 w-full rounded-lg border-slate-300 text-sm"><option value="">No scheduled shift</option>@foreach($shifts as $shift)<option value="{{ $shift->id }}" data-employee="{{ $shift->employee_id }}" data-date="{{ $shift->shift_date->toDateString() }}" data-property="{{ $shift->property_id }}" @selected((string) old('shift_id') === (string) $shift->id)>{{ $shift->property?->name }} · {{ $shift->employee?->full_name }} · {{ \Illuminate\Support\Carbon::parse($shift->starts_at)->format('H:i') }}–{{ \Illuminate\Support\Carbon::parse($shift->ends_at)->format('H:i') }}</option>@endforeach</select></label>
                        <label class="text-xs font-medium">Assigned property <span class="font-normal text-slate-500">(optional)</span><select name="property_id" data-attendance-property class="mt-1 w-full rounded-lg border-slate-300 text-sm"><option value="">Not property-specific</option></select></label>
                        <label class="text-xs font-medium">Clock in <span class="font-normal text-slate-500">(optional)</span><input type="time" name="clock_in_at" value="{{ old('clock_in_at') ? \Illuminate\Support\Carbon::parse(old('clock_in_at'))->format('H:i') : '' }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm"></label>
                        <label class="text-xs font-medium">Clock out <span class="font-normal text-slate-500">(optional)</span><input type="time" name="clock_out_at" value="{{ old('clock_out_at') ? \Illuminate\Support\Carbon::parse(old('clock_out_at'))->format('H:i') : '' }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm"></label>
                        <label class="text-xs font-medium">Break (minutes) <span class="font-normal text-slate-500">(optional)</span><input type="number" name="break_minutes" min="0" value="{{ old('break_minutes', 0) }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm"></label>
                        <label class="text-xs font-medium">Status <span class="font-normal text-slate-500">(optional)</span><select name="status" class="mt-1 w-full rounded-lg border-slate-300 text-sm">@foreach (['present' => 'Present', 'absent' => 'Absent', 'sick' => 'Sick', 'leave' => 'Leave', 'holiday' => 'Holiday'] as $statusValue => $statusLabel)<option value="{{ $statusValue }}" @selected(old('status', 'present') === $statusValue)>{{ $statusLabel }}</option>@endforeach</select></label>
                    </div>
                    <label class="block text-xs font-medium">Notes <span class="font-normal text-slate-500">(optional)</span><textarea name="notes" rows="3" class="mt-1 w-full rounded-lg border-slate-300 text-sm">{{ old('notes') }}</textarea></label>
                    @if ($errors->any())
                        <div class="rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800"><p class="font-semibold">Please correct the following:</p><ul class="mt-1 list-disc pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                    @endif
                    <div data-property-modal-actions class="flex justify-end gap-2 border-t border-slate-200 pt-3">
                        <button type="button" @click="attendanceRecordOpen = false" class="min-h-10 rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700">Cancel</button>
                        <button type="submit" class="min-h-10 rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Save attendance</button>
                    </div>
                </form>
            </x-property.modal>
            <script>
                (() => {
                    const modal = document.currentScript?.previousElementSibling;
                    const employee = modal?.querySelector('[name="employee_id"]');
                    const property = modal?.querySelector('[data-attendance-property]');
                    const date = modal?.querySelector('[data-attendance-date]');
                    const shift = modal?.querySelector('[data-attendance-shift]');
                    if (!employee || !property || !date || !shift) return;
                    const update = () => {
                        let assigned = [];
                        try { assigned = JSON.parse(employee.selectedOptions[0]?.dataset.properties || '[]'); } catch { assigned = []; }
                        const wanted = property.value || @json((string) old('property_id'));
                        property.replaceChildren(new Option('Not property-specific', ''));
                        assigned.forEach((item) => property.add(new Option(item.name, item.id)));
                        [...shift.options].forEach((option, index) => {
                            if (index === 0) return;
                            option.hidden = option.dataset.employee !== employee.value || option.dataset.date !== date.value;
                        });
                        const selectedShift = shift.selectedOptions[0];
                        if (selectedShift?.value) {
                            property.value = selectedShift.dataset.property;
                            property.disabled = true;
                        } else {
                            property.disabled = false;
                            if ([...property.options].some((option) => option.value === String(wanted))) property.value = String(wanted);
                        }
                    };
                    employee.addEventListener('change', () => { shift.value = ''; update(); });
                    date.addEventListener('change', () => { shift.value = ''; update(); });
                    shift.addEventListener('change', update);
                    update();
                })();
            </script>
            @if ($errors->any() && old('form_context', 'attendance') === 'attendance')
                <span class="hidden" x-init="$nextTick(() => attendanceRecordOpen = true)"></span>
            @endif
        </div>
        <details class="mt-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm" @if(old('form_context') === 'shift') open @endif>
            <summary class="cursor-pointer font-semibold">Schedule property shifts and relief coverage</summary>
            <p class="mt-1 text-sm text-slate-600">Assign an active staff member to an assigned property, set their shift, and record a relief person for handover.</p>
            @if ($errors->any() && old('form_context') === 'shift')
                <div class="mt-3 rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800"><ul class="list-disc pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            @endif
            <form method="post" action="{{ route('property.hr.shifts.store', absolute: false) }}" class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4" data-hr-shift-form>
                @csrf
                <input type="hidden" name="form_context" value="shift">
                <label class="text-xs font-medium">Staff member<select name="employee_id" required data-shift-employee class="mt-1 w-full rounded-lg border-slate-300 text-sm"><option value="">Select staff</option>@foreach($employees as $employee)<option value="{{ $employee->id }}" data-properties="@json($employee->assignedProperties->map(fn ($p) => ["id" => $p->id, "name" => $p->name])->values())" @selected((string) old('employee_id') === (string) $employee->id)>{{ $employee->full_name }} · {{ $employee->employee_number }}</option>@endforeach</select></label>
                <label class="text-xs font-medium">Property<select name="property_id" required data-shift-property class="mt-1 w-full rounded-lg border-slate-300 text-sm"><option value="">Select property</option></select></label>
                <label class="text-xs font-medium">Relief / cover staff<select name="relief_employee_id" data-shift-relief class="mt-1 w-full rounded-lg border-slate-300 text-sm"><option value="">No relief assigned</option>@foreach($employees as $employee)<option value="{{ $employee->id }}" data-properties="@json($employee->assignedProperties->map(fn ($p) => ["id" => $p->id, "name" => $p->name])->values())">{{ $employee->full_name }} · {{ $employee->employee_number }}</option>@endforeach</select></label>
                <label class="text-xs font-medium">Date<input type="date" required name="shift_date" value="{{ old('shift_date', $selectedDate) }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm"></label>
                <label class="text-xs font-medium">Starts at<input type="time" required name="starts_at" value="{{ old('starts_at', '08:00') }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm"></label>
                <label class="text-xs font-medium">Ends at<input type="time" required name="ends_at" value="{{ old('ends_at', '17:00') }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm"></label>
                <label class="text-xs font-medium">Break minutes<input type="number" min="0" max="720" name="break_minutes" value="{{ old('break_minutes', 60) }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm"></label>
                <label class="text-xs font-medium sm:col-span-2">Handover / shift notes<input name="notes" maxlength="1000" value="{{ old('notes') }}" placeholder="Keys, meter readings, site instructions…" class="mt-1 w-full rounded-lg border-slate-300 text-sm"></label>
                <button class="min-h-10 self-end rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white">Schedule shift</button>
            </form>
            <div class="mt-4 overflow-x-auto"><table class="min-w-full text-sm"><thead class="bg-slate-50 text-left text-xs uppercase"><tr><th class="p-2">Property</th><th class="p-2">Shift</th><th class="p-2">Assigned staff</th><th class="p-2">Relief</th><th class="p-2">Status</th><th class="p-2">Action</th></tr></thead><tbody>
                @forelse($shifts as $shift)
                    <tr class="border-t"><td class="p-2">{{ $shift->property?->name ?? '—' }}</td><td class="p-2">{{ \Illuminate\Support\Carbon::parse($shift->starts_at)->format('H:i') }}–{{ \Illuminate\Support\Carbon::parse($shift->ends_at)->format('H:i') }}</td><td class="p-2">{{ $shift->employee?->full_name ?? '—' }}</td><td class="p-2">{{ $shift->reliefEmployee?->full_name ?? '—' }}</td><td class="p-2 capitalize">{{ $shift->status }}</td><td class="p-2">@if($shift->status === 'scheduled')<form method="post" action="{{ route('property.hr.shifts.cancel', $shift, false) }}">@csrf<button class="text-xs font-medium text-rose-700">Cancel shift</button></form>@else—@endif</td></tr>
                @empty<tr><td colspan="6" class="p-4 text-center text-slate-500">No shifts scheduled for {{ \Illuminate\Support\Carbon::parse($selectedDate)->format('d M Y') }}.</td></tr>@endforelse
            </tbody></table></div>
        </details>
        <script>
            (() => {
                const form = document.currentScript?.previousElementSibling;
                const employee = form?.querySelector('[data-shift-employee]');
                const property = form?.querySelector('[data-shift-property]');
                const relief = form?.querySelector('[data-shift-relief]');
                if (!form || !employee || !property || !relief || form.dataset.ready) return;
                form.dataset.ready = '1';
                const oldProperty = @json((string) old('property_id'));
                const oldRelief = @json((string) old('relief_employee_id'));
                const update = () => {
                    let assigned = [];
                    try { assigned = JSON.parse(employee.selectedOptions[0]?.dataset.properties || '[]'); } catch { assigned = []; }
                    property.replaceChildren(new Option('Select property', ''));
                    assigned.forEach((item) => property.add(new Option(item.name, item.id)));
                    if ([...property.options].some((option) => option.value === String(oldProperty))) property.value = String(oldProperty);
                    const propertyId = property.value;
                    [...relief.options].forEach((option, index) => {
                        if (index === 0) return;
                        let ids = [];
                        try { ids = JSON.parse(option.dataset.properties || '[]').map((item) => String(item.id)); } catch {}
                        option.hidden = option.value === employee.value || !ids.includes(String(propertyId));
                    });
                    if ([...relief.options].some((option) => option.value === String(oldRelief) && !option.hidden)) relief.value = String(oldRelief);
                    else if (relief.selectedOptions[0]?.hidden) relief.value = '';
                };
                employee.addEventListener('change', update);
                property.addEventListener('change', update);
                update();
            })();
        </script>
    @endif
    <form method="get" class="mt-5 flex flex-wrap items-end gap-2"><label class="text-xs font-medium">Attendance date<input type="date" name="date" value="{{ $selectedDate }}" class="mt-1 block rounded-lg border-slate-300 text-sm"></label><button class="min-h-10 rounded-lg border px-3 text-sm">View date</button></form>
    <section class="mt-3 overflow-x-auto rounded-xl border border-slate-200 bg-white"><div class="border-b p-3"><h2 class="font-semibold">Weekly timesheet · {{ $weekStart->format('d M') }} – {{ $weekEnd->format('d M Y') }}</h2><p class="text-xs text-slate-500">Hours are calculated from clock-in/out less recorded breaks.</p></div><table class="min-w-full text-sm"><thead class="bg-slate-50 text-left text-xs uppercase"><tr><th class="p-3">Employee</th><th class="p-3">Days present</th><th class="p-3">Hours recorded</th></tr></thead><tbody>@forelse($weeklySummary as $summary)<tr class="border-t"><td class="p-3">{{ $summary['employee']?->full_name ?? '—' }}</td><td class="p-3">{{ $summary['days'] }}</td><td class="p-3">{{ number_format($summary['hours'], 2) }} h</td></tr>@empty<tr><td colspan="3" class="p-6 text-center text-slate-500">No timesheet entries this week.</td></tr>@endforelse</tbody></table></section>
    <div class="mt-3 overflow-x-auto rounded-xl border border-slate-200 bg-white"><table class="min-w-full text-sm"><thead class="bg-slate-50 text-left text-xs uppercase"><tr><th class="p-3">Employee</th><th class="p-3">Property</th><th class="p-3">Scheduled shift</th><th class="p-3">Status</th><th class="p-3">Clock in</th><th class="p-3">Clock out</th><th class="p-3">Break</th><th class="p-3">Hours</th><th class="p-3">Notes</th></tr></thead><tbody>
        @forelse ($rows as $row)
            @php $minutes = $row->clock_in_at && $row->clock_out_at ? max(0, $row->clock_in_at->diffInMinutes($row->clock_out_at) - (int) $row->break_minutes) : null; @endphp
            <tr class="border-t"><td class="p-3">{{ $row->employee?->full_name }}</td><td class="p-3">{{ $row->property?->name ?? '—' }}</td><td class="p-3">{{ $row->shift ? \Illuminate\Support\Carbon::parse($row->shift->starts_at)->format('H:i').'–'.\Illuminate\Support\Carbon::parse($row->shift->ends_at)->format('H:i') : '—' }}</td><td class="p-3 capitalize">{{ $row->status }}</td><td class="p-3">{{ $row->clock_in_at?->format('H:i') ?? '—' }}</td><td class="p-3">{{ $row->clock_out_at?->format('H:i') ?? '—' }}</td><td class="p-3">{{ $row->break_minutes }} min</td><td class="p-3">{{ is_null($minutes) ? '—' : number_format($minutes / 60, 2).' h' }}</td><td class="p-3">{{ $row->notes ?: '—' }}</td></tr>
        @empty<tr><td colspan="9" class="p-8 text-center text-slate-500">No attendance records for this date.</td></tr>@endforelse
    </tbody></table></div>
</x-property.workspace>
