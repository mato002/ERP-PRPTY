@php
    $checklist = $onboardingChecklist ?? [];
    $doneCount = collect($checklist)->where('done', true)->count();
    $canManage = $canManage ?? false;
    $lifecycleStatus = $employee->employmentStatusKey();
    $lifecycleSteps = ['Onboard', 'Employment', 'Offboard'];
    $currentLifecycleStep = match ($lifecycleStatus) {
        'onboarding' => 0,
        'terminated' => 2,
        default => 1,
    };
    $lifecycleProgress = ($currentLifecycleStep / (count($lifecycleSteps) - 1)) * 100;
@endphp

<div class="lg:col-span-2 property-compact-panel rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/80 p-4 sm:p-5 shadow-sm">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Employment lifecycle</h3>
            <p class="mt-1 text-xs text-slate-500">Track onboarding, employment, and offboarding.</p>
        </div>
        <span class="inline-flex items-center rounded-full px-3 py-1 text-xs font-semibold
            @if ($employee->isOnboarding()) bg-amber-50 text-amber-900 border border-amber-200
            @elseif ($employee->employmentStatusKey() === 'on_leave') bg-sky-50 text-sky-900 border border-sky-200
            @elseif ($employee->isOffboarded()) bg-rose-50 text-rose-900 border border-rose-200
            @else bg-emerald-50 text-emerald-900 border border-emerald-200
            @endif">{{ $employee->employmentStatusLabel() }}</span>
    </div>

    <div class="relative mt-5 grid grid-cols-3 text-xs" role="list" aria-label="Employment progress">
        <div class="absolute left-[16.666%] right-[16.666%] top-4 h-0.5 bg-slate-200 dark:bg-slate-600" aria-hidden="true">
            <div class="h-full bg-emerald-500 transition-[width]" style="width: {{ $lifecycleProgress }}%"></div>
        </div>
        @foreach ($lifecycleSteps as $index => $label)
            @php($completed = $index < $currentLifecycleStep)
            @php($current = $index === $currentLifecycleStep)
            <div role="listitem" @if ($current) aria-current="step" @endif class="relative flex flex-col items-center gap-2 text-center">
                <span @class([
                    'z-10 flex h-8 w-8 items-center justify-center rounded-full border-2 bg-white font-bold dark:bg-gray-800',
                    'border-emerald-600 bg-emerald-600 text-white dark:bg-emerald-600' => $completed,
                    'border-indigo-600 text-indigo-700 ring-4 ring-indigo-100 dark:text-indigo-300 dark:ring-indigo-950' => $current,
                    'border-slate-300 text-slate-400 dark:border-slate-600 dark:text-slate-500' => !$completed && !$current,
                ])>
                    @if ($completed)
                        <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.704 5.29a1 1 0 010 1.42l-7.2 7.2a1 1 0 01-1.415.005l-3.79-3.75a1 1 0 011.407-1.425l3.083 3.05 6.495-6.5a1 1 0 011.42 0z" clip-rule="evenodd"/></svg>
                    @else
                        {{ $index + 1 }}
                    @endif
                </span>
                <span @class([
                    'font-medium',
                    'text-emerald-700 dark:text-emerald-300' => $completed,
                    'font-bold text-indigo-800 dark:text-indigo-200' => $current,
                    'text-slate-500 dark:text-slate-400' => !$completed && !$current,
                ])>{{ $label }}</span>
            </div>
        @endforeach
    </div>

    @if ($employee->isOnboarding())
        <div class="mt-4">
            <p class="text-xs font-medium text-slate-600">Onboarding checklist ({{ $doneCount }}/{{ count($checklist) }})</p>
            <ul class="mt-2 grid gap-1 sm:grid-cols-2 text-sm">
                @foreach ($checklist as $item)
                    <li class="{{ $item['done'] ? 'text-emerald-700' : 'text-slate-500' }}">
                        {{ $item['done'] ? '✓' : '○' }} {{ $item['label'] }}
                    </li>
                @endforeach
            </ul>
            <div class="mt-4 border-t pt-4">
                <h4 class="text-sm font-semibold">Assigned onboarding tasks ({{ $onboardingTasks->whereIn('status',['complete','not_applicable'])->count() }}/{{ $onboardingTasks->count() }} complete)</h4>
                <div class="mt-2 space-y-2">
                    @forelse($onboardingTasks as $task)
                        <article class="flex flex-wrap items-center justify-between gap-2 rounded-lg border p-3 text-sm dark:border-slate-700"><div><strong>{{ $task->title }}</strong>@if($task->instructions)<p class="text-xs text-slate-500">{{ $task->instructions }}</p>@endif<p class="text-xs text-slate-500">Due {{ $task->due_date?->format('d M Y') ?? 'No due date' }} · {{ ucfirst(str_replace('_',' ',$task->status)) }}</p></div>
                            @if($canManage && !in_array($task->status,['complete','not_applicable'],true))<form method="post" action="{{ route('property.hr.employees.onboarding_tasks.update',['employee'=>$employee->id,'task'=>$task->id],false) }}" class="flex gap-1">@csrf @method('PATCH')<select name="status" class="rounded border-slate-300 text-xs dark:border-slate-600 dark:bg-gray-900"><option value="in_progress">In progress</option><option value="complete">Complete</option><option value="not_applicable">Not applicable</option></select><button class="rounded bg-blue-700 px-2 py-1 text-xs text-white">Save</button></form>@endif
                        </article>
                    @empty<p class="text-xs text-slate-500">No onboarding tasks recorded.</p>@endforelse
                </div>
                @if($canManage)<form method="post" action="{{ route('property.hr.employees.onboarding_tasks.store',$employee,false) }}" class="mt-3 grid gap-2 sm:grid-cols-[1fr_1fr_auto]">@csrf<input name="title" required placeholder="Add an onboarding task" class="min-h-10 rounded border-slate-300 text-sm dark:border-slate-600 dark:bg-gray-900"><input name="due_date" type="date" class="min-h-10 rounded border-slate-300 text-sm dark:border-slate-600 dark:bg-gray-900"><button class="rounded bg-slate-700 px-3 py-2 text-xs font-semibold text-white">Add task</button></form>@endif
            </div>
            @if ($canManage)
                <form method="post" action="{{ route('property.hr.employees.complete_onboarding', $employee) }}" class="mt-3" data-turbo-frame="_top" data-swal-title="Complete onboarding?" data-swal-confirm="Marks this employee as active staff." data-swal-confirm-text="Activate">
                    @csrf
                    <button type="submit" class="inline-flex min-h-[40px] items-center rounded-xl bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800">Complete onboarding</button>
                </form>
            @endif
        </div>
    @elseif ($employee->isOffboarded())
        <p class="mt-4 text-sm text-slate-600">
            Offboarded {{ $employee->exit_date?->format('Y-m-d') ?? '—' }}.
            Exit details and re-activation are on the Offboard tab.
        </p>
    @else
        <p class="mt-3 text-sm text-slate-600">
            Hired {{ $employee->hire_date?->format('Y-m-d') ?? '—' }}
            @if ($employee->onboarding_completed_at)
                · onboarded {{ $employee->onboarding_completed_at->format('Y-m-d') }}
            @endif
            @if ($employee->probation_ends_on)
                · probation until {{ $employee->probation_ends_on->format('Y-m-d') }}
            @endif
        </p>
        @if ($canManage && $employee->employmentStatusKey() === 'active')
            <form method="post" action="{{ route('property.hr.employees.status', $employee) }}" class="mt-2 inline-block" data-turbo-frame="_top">
                @csrf
                <input type="hidden" name="employment_status" value="on_leave" />
                <button type="submit" class="text-xs font-semibold text-sky-800 hover:underline">Mark on leave</button>
            </form>
        @endif
        @if ($canManage && $employee->employmentStatusKey() === 'on_leave')
            <form method="post" action="{{ route('property.hr.employees.status', $employee) }}" class="mt-2 inline-block" data-turbo-frame="_top">
                @csrf
                <input type="hidden" name="employment_status" value="active" />
                <button type="submit" class="text-xs font-semibold text-emerald-800 hover:underline">Return from leave</button>
            </form>
        @endif
    @endif
</div>
