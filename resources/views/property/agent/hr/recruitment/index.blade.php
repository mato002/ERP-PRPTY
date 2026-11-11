<x-property.workspace title="Recruitment" subtitle="Open roles and track candidates through the hiring pipeline." back-route="property.hr.employees.index" :stats="[]" :columns="[]">
    <x-slot name="pageModalsAttributes" x-data="{!! \Illuminate\Support\Js::from([
        'showPositionForm' => $errors->hasAny(['title', 'department', 'employment_type', 'closes_on', 'description']),
        'activeCandidatePositionId' => old('candidate_position_id') ? (int) old('candidate_position_id') : ($errors->hasAny(['full_name', 'email', 'phone', 'resume', 'notes']) ? (int) request('candidate_position_id', 0) : null),
    ]) !!}"></x-slot>
    @if($canManage)
        <x-slot name="actions">
            <button type="button" data-property-modal-open="showPositionForm" @click="showPositionForm = true" class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white">Open a position</button>
        </x-slot>
        <x-property.modal show="showPositionForm" close="showPositionForm = false" name="recruitment-position-create" title="Open a position" max-width="2xl">
            <form method="post" action="{{ route('property.hr.recruitment.positions.store', absolute: false) }}" class="grid gap-3 sm:grid-cols-2">@csrf
                <label class="text-xs">Job title<input name="title" value="{{ old('title') }}" required maxlength="191" class="mt-1 w-full rounded-lg border-slate-300 text-sm"></label>
                <label class="text-xs">Department<input name="department" value="{{ old('department') }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm"></label>
                <label class="text-xs">Employment type<select name="employment_type" class="mt-1 w-full rounded-lg border-slate-300 text-sm"><option value="full_time" @selected(old('employment_type', 'full_time') === 'full_time')>Full time</option><option value="part_time" @selected(old('employment_type') === 'part_time')>Part time</option><option value="contract" @selected(old('employment_type') === 'contract')>Contract</option><option value="intern" @selected(old('employment_type') === 'intern')>Intern</option></select></label>
                <label class="text-xs">Closing date<input type="date" name="closes_on" value="{{ old('closes_on') }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm"></label>
                <label class="text-xs sm:col-span-2">Description<textarea name="description" rows="3" class="mt-1 w-full rounded-lg border-slate-300 text-sm">{{ old('description') }}</textarea></label>
                <button class="min-h-10 rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white sm:col-span-2">Open position</button>
            </form>
        </x-property.modal>
    @endif
    @if(session('status'))<div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-900">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-900"><ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <div class="space-y-4">
        @forelse($positions as $position)
            <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm"><header class="flex flex-wrap items-start justify-between gap-3 border-b p-4"><div><h2 class="font-semibold">{{ $position->title }} <span class="ml-2 rounded-full bg-slate-100 px-2 py-1 text-xs capitalize">{{ $position->status }}</span></h2><p class="mt-1 text-xs text-slate-500">{{ $position->department ?: 'General' }} · {{ str_replace('_',' ',$position->employment_type) }} · {{ $position->applicants->count() }} candidate(s) @if($position->closes_on) · Closes {{ $position->closes_on->format('d M Y') }}@endif</p><p class="mt-2 whitespace-pre-line text-sm">{{ $position->description }}</p></div>@if($canManage)<form method="post" action="{{ route('property.hr.recruitment.positions.close', $position, false) }}">@csrf<button class="rounded-lg border px-3 py-2 text-xs font-semibold">{{ $position->status === 'open' ? 'Close role' : 'Reopen role' }}</button></form>@endif</header>
                @if($canManage)
                    <div class="border-b bg-slate-50 p-3"><button type="button" @click="activeCandidatePositionId = {{ (int) $position->id }}" class="rounded-lg bg-blue-600 px-3 py-2 text-xs font-semibold text-white">Add candidate</button></div>
                    <x-property.modal :show="'activeCandidatePositionId === '.(int) $position->id" close="activeCandidatePositionId = null" :name="'candidate-create-'.$position->id" title="Add candidate" max-width="xl">
                        <form method="post" enctype="multipart/form-data" action="{{ route('property.hr.recruitment.applicants.store', $position, false) }}" class="grid gap-3 sm:grid-cols-2">@csrf
                            <input type="hidden" name="candidate_position_id" value="{{ $position->id }}">
                            <label class="text-xs sm:col-span-2">Full name<input name="full_name" value="{{ old('full_name') }}" required placeholder="Full name" class="mt-1 w-full rounded-lg border-slate-300 text-sm"></label>
                            <label class="text-xs">Email<input name="email" value="{{ old('email') }}" type="email" placeholder="Email" class="mt-1 w-full rounded-lg border-slate-300 text-sm"></label>
                            <label class="text-xs">Phone<input name="phone" value="{{ old('phone') }}" placeholder="Phone" class="mt-1 w-full rounded-lg border-slate-300 text-sm"></label>
                            <label class="text-xs sm:col-span-2">Resume<input name="resume" type="file" accept=".pdf,.doc,.docx" class="mt-1 block w-full text-xs"></label>
                            <label class="text-xs sm:col-span-2">Notes<textarea name="notes" rows="2" placeholder="Notes" class="mt-1 w-full rounded-lg border-slate-300 text-sm">{{ old('notes') }}</textarea></label>
                            <button class="min-h-9 rounded-lg bg-blue-600 px-3 py-2 text-xs font-semibold text-white sm:col-span-2">Add candidate</button>
                        </form>
                    </x-property.modal>
                @endif
        <div class="overflow-x-auto"><table class="min-w-full text-sm"><thead class="bg-slate-50 text-left text-xs uppercase"><tr><th class="p-3">Candidate</th><th class="p-3">Contact</th><th class="p-3">Stage</th><th class="p-3">Notes</th>@if($canManage)<th class="p-3">Actions</th>@endif</tr></thead><tbody>@forelse($position->applicants as $applicant)<tr class="border-t"><td class="p-3 font-medium">{{ $applicant->full_name }}</td><td class="p-3">{{ $applicant->email }}<br>{{ $applicant->phone }}</td><td class="p-3 capitalize">{{ str_replace('_',' ',$applicant->stage) }}</td><td class="p-3">{{ $applicant->notes ?: '—' }}</td>@if($canManage)<td class="p-3"><form method="post" action="{{ route('property.hr.recruitment.applicants.update', ['position' => $position->id, 'applicant' => $applicant->id], false) }}" class="flex flex-wrap gap-1">@csrf @method('PATCH')<select name="stage" class="rounded border-slate-300 text-xs">@foreach(['applied','screening','interview','offer','hired','rejected'] as $stage)<option value="{{ $stage }}" @selected($applicant->stage === $stage)>{{ ucfirst($stage) }}</option>@endforeach</select><button class="rounded bg-slate-800 px-2 py-1 text-xs text-white">Save</button>@if($applicant->resume_path)<a class="px-2 py-1 text-xs text-blue-700" href="{{ route('property.hr.recruitment.applicants.resume', ['position' => $position->id, 'applicant' => $applicant->id], false) }}">Resume</a>@endif</form>@if($applicant->employee_id)<a class="mt-2 inline-block text-xs font-semibold text-emerald-700" href="{{ route('property.hr.employees.show', $applicant->employee_id, false) }}" data-turbo-frame="property-main">Open employee record</a>@elseif(in_array($applicant->stage, ['offer','hired'], true))<form method="post" action="{{ route('property.hr.recruitment.applicants.hire', ['position' => $position->id, 'applicant' => $applicant->id], false) }}" class="mt-2 flex flex-wrap items-center gap-1">@csrf<input type="date" name="hire_date" required value="{{ today()->toDateString() }}" class="rounded border-slate-300 text-xs"><button class="rounded bg-emerald-700 px-2 py-1 text-xs text-white">Hire &amp; create employee</button></form>@endif</td>@endif</tr>@empty<tr><td colspan="5" class="p-6 text-center text-slate-500">No candidates recorded.</td></tr>@endforelse</tbody></table></div>
            </section>
        @empty<div class="rounded-xl border border-slate-200 bg-white p-10 text-center text-sm text-slate-500">No recruitment positions yet.</div>@endforelse
    </div>
</x-property.workspace>
