<x-property-layout>
    <x-slot name="header">Communication automations</x-slot>
    <div data-property-page-modals x-data="{ showAutomationForm: @js((bool) $editingRule || $errors->any()) }">
    <x-property.page title="Communication automations" subtitle="Send reminders when a lease, rent, or maintenance event meets your rule." workspace="communications">
        <x-slot name="actions">
            @if (! $editingRule)
                <button type="button" data-property-modal-open="showAutomationForm" @click="showAutomationForm = true" class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800">Add automation</button>
            @endif
        </x-slot>
        @if (session('success'))<div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">{{ session('success') }}</div>@endif
        @if ($errors->any())<div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900">{{ $errors->first() }}</div>@endif
        <div class="mb-4 rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900">Rules are checked every five minutes. Each matching lease, invoice, or maintenance status change is sent once per event. Messages respect saved communication preferences.</div>

        <x-property.modal show="showAutomationForm" close="showAutomationForm = false" name="communication-automation" :title="$editingRule ? 'Edit automation' : 'New automation'" max-width="4xl">
        @if($editingRule)
            <form method="post" action="{{ route('property.communications.automations.update', $editingRule, absolute: false) }}" class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                @csrf @method('PUT')
                <div class="md:col-span-2 xl:col-span-3 flex items-center justify-between gap-3"><h2 class="font-semibold text-slate-900">Edit automation: {{ $editingRule->name }}</h2><a href="{{ route('property.communications.automations', absolute: false) }}" class="text-sm font-semibold text-slate-600 hover:underline">Cancel</a></div>
                <label><span class="block text-xs font-semibold text-slate-600">Rule name</span><input name="name" value="{{ old('name', $editingRule->name) }}" required maxlength="120" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></label>
                <label><span class="block text-xs font-semibold text-slate-600">Trigger</span><select name="trigger_key" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">@foreach(['lease_expiring' => 'Lease expires in…', 'rent_overdue' => 'Rent is overdue by…', 'maintenance_status' => 'Maintenance request changes status'] as $key => $label)<option value="{{ $key }}" @selected(old('trigger_key', $editingRule->trigger_key) === $key)>{{ $label }}</option>@endforeach</select></label>
                <label><span class="block text-xs font-semibold text-slate-600">Audience</span><select name="audience" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"><option value="tenant" @selected(old('audience', $editingRule->audience) === 'tenant')>Tenant</option><option value="landlord" @selected(old('audience', $editingRule->audience) === 'landlord')>Landlord</option></select></label>
                <label><span class="block text-xs font-semibold text-slate-600">Send through</span><select name="channel" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"><option value="email" @selected(old('channel', $editingRule->channel) === 'email')>Email</option><option value="sms" @selected(old('channel', $editingRule->channel) === 'sms')>SMS</option></select></label>
                <label><span class="block text-xs font-semibold text-slate-600">Days before / after event</span><input type="number" name="days_offset" value="{{ old('days_offset', $editingRule->days_offset) }}" min="0" max="90" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></label>
                <label><span class="block text-xs font-semibold text-slate-600">Maintenance status</span><select name="maintenance_status" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">@foreach(['open','assigned','in_progress','on_hold','resolved','closed'] as $status)<option value="{{ $status }}" @selected(old('maintenance_status', data_get($editingRule->settings, 'maintenance_status')) === $status)>{{ ucfirst(str_replace('_',' ',$status)) }}</option>@endforeach</select></label>
                <label class="md:col-span-2 xl:col-span-3"><span class="block text-xs font-semibold text-slate-600">Template (optional)</span><select name="template_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"><option value="">Use message body below</option>@foreach($templates as $template)<option value="{{ $template->id }}" @selected((string) old('template_id', $editingRule->template_id) === (string) $template->id)>{{ $template->name }} ({{ strtoupper($template->channel) }})</option>@endforeach</select></label>
                <label class="md:col-span-2 xl:col-span-3"><span class="block text-xs font-semibold text-slate-600">Message body</span><textarea name="body" rows="3" maxlength="5000" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">{{ old('body', data_get($editingRule->settings, 'body')) }}</textarea></label>
                <div class="md:col-span-2 xl:col-span-3"><button class="rounded-lg bg-indigo-700 px-4 py-2 text-sm font-semibold text-white">Save automation</button></div>
            </form>
        @else
        <form method="post" action="{{ route('property.communications.automations.store', absolute: false) }}" class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
            @csrf
            <label><span class="block text-xs font-semibold text-slate-600">Rule name</span><input name="name" value="{{ old('name') }}" required maxlength="120" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" placeholder="Lease renewal reminder"></label>
            <label><span class="block text-xs font-semibold text-slate-600">Trigger</span><select name="trigger_key" id="comm-trigger" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"><option value="lease_expiring">Lease expires in…</option><option value="rent_overdue">Rent is overdue by…</option><option value="maintenance_status">Maintenance request changes status</option></select></label>
            <label><span class="block text-xs font-semibold text-slate-600">Audience</span><select name="audience" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"><option value="tenant">Tenant</option><option value="landlord">Landlord</option></select></label>
            <label><span class="block text-xs font-semibold text-slate-600">Send through</span><select name="channel" id="comm-channel" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"><option value="email">Email</option><option value="sms">SMS</option></select></label>
            <label id="comm-offset-wrap"><span class="block text-xs font-semibold text-slate-600">Days</span><div class="mt-1 flex items-center gap-2"><span class="text-sm text-slate-500">Send</span><input type="number" name="days_offset" value="{{ old('days_offset', 3) }}" min="0" max="90" class="w-24 rounded-lg border border-slate-300 px-3 py-2 text-sm"><span id="comm-offset-label" class="text-sm text-slate-500">days before expiry</span></div></label>
            <label id="comm-status-wrap" class="hidden"><span class="block text-xs font-semibold text-slate-600">When status becomes</span><select name="maintenance_status" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">@foreach(['open','assigned','in_progress','on_hold','resolved','closed'] as $status)<option value="{{ $status }}">{{ ucfirst(str_replace('_',' ',$status)) }}</option>@endforeach</select></label>
            <label><span class="block text-xs font-semibold text-slate-600">Template (optional)</span><select name="template_id" id="comm-template" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"><option value="">Write message below</option>@foreach($templates as $template)<option value="{{ $template->id }}" data-channel="{{ $template->channel }}">{{ $template->name }} ({{ strtoupper($template->channel) }})</option>@endforeach</select></label>
            <label class="md:col-span-2 xl:col-span-3"><span class="block text-xs font-semibold text-slate-600">Message body</span><textarea name="body" rows="3" maxlength="5000" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" placeholder="You can use {{ '{{tenant_name}}' }}, {{ '{{lease_end_date}}' }}, {{ '{{invoice_amount}}' }}, {{ '{{property_name}}' }}, or {{ '{{maintenance_status}}' }}">{{ old('body') }}</textarea></label>
            <div class="md:col-span-2 xl:col-span-3"><button class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white">Create automation</button></div>
        </form>
        @endif
        </x-property.modal>

        <section class="space-y-3">
            @forelse($rules as $rule)
                <article class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                    <div class="flex flex-wrap items-start justify-between gap-3"><div><div class="flex flex-wrap items-center gap-2"><h2 class="font-semibold text-slate-900">{{ $rule->name }}</h2><span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $rule->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">{{ $rule->is_active ? 'Active' : 'Paused' }}</span></div><p class="mt-1 text-sm text-slate-600">{{ ['lease_expiring' => 'Lease expiration', 'rent_overdue' => 'Rent overdue', 'maintenance_status' => 'Maintenance status update'][$rule->trigger_key] ?? $rule->trigger_key }} · {{ ucfirst($rule->audience) }} · {{ strtoupper($rule->channel) }}{{ $rule->trigger_key !== 'maintenance_status' ? ' · '.$rule->days_offset.' days' : '' }}</p><p class="mt-1 text-xs text-slate-500">{{ $rule->template?->name ?? \Illuminate\Support\Str::limit((string) data_get($rule->settings, 'body'), 140) }} · Last checked {{ $rule->last_run_at?->diffForHumans() ?? 'not yet' }}</p></div><div class="flex gap-2"><a href="{{ route('property.communications.automations', ['edit' => $rule->id], absolute: false) }}" class="rounded-lg border border-indigo-200 px-3 py-1.5 text-xs font-semibold text-indigo-700">Edit</a><form method="post" action="{{ route('property.communications.automations.toggle', $rule, absolute: false) }}">@csrf<button class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-semibold">{{ $rule->is_active ? 'Pause' : 'Enable' }}</button></form><form method="post" action="{{ route('property.communications.automations.destroy', $rule, absolute: false) }}" data-swal-confirm="Delete this automation rule?">@csrf @method('DELETE')<button class="rounded-lg border border-rose-200 px-3 py-1.5 text-xs font-semibold text-rose-700">Delete</button></form></div></div>
                </article>
            @empty<div class="rounded-xl border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500">No automation rules yet.</div>@endforelse
        </section>
        @if($rules->hasPages())<div class="mt-4">{{ $rules->links() }}</div>@endif
        <section class="mt-6 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <div class="mb-3"><h2 class="font-semibold text-slate-900">Recent automation activity</h2><p class="text-xs text-slate-500">Queue outcome and errors from the latest scheduled rule runs.</p></div>
            <div class="overflow-x-auto"><table class="w-full min-w-[620px] text-left text-sm"><thead class="text-xs uppercase text-slate-500"><tr><th class="border-b px-2 py-2">Time</th><th class="border-b px-2 py-2">Rule</th><th class="border-b px-2 py-2">Event</th><th class="border-b px-2 py-2">Result</th><th class="border-b px-2 py-2">Details</th></tr></thead><tbody class="divide-y divide-slate-100">
                @forelse($runs as $run)<tr><td class="px-2 py-2">{{ $run->created_at?->format('M j, H:i') }}</td><td class="px-2 py-2">{{ $run->rule?->name ?? 'Rule removed' }}</td><td class="px-2 py-2">{{ ucfirst($run->subject_type) }} #{{ $run->subject_id }}</td><td class="px-2 py-2"><span class="rounded-full px-2 py-0.5 text-xs {{ $run->status === 'failed' ? 'bg-rose-100 text-rose-700' : ($run->status === 'skipped' ? 'bg-amber-100 text-amber-700' : 'bg-emerald-100 text-emerald-700') }}">{{ ucfirst($run->status) }}</span></td><td class="max-w-sm px-2 py-2 text-xs text-slate-500">{{ $run->error ?: ($run->message_id ? 'Message #'.$run->message_id : 'Message queued') }}</td></tr>
                @empty<tr><td colspan="5" class="px-2 py-5 text-center text-slate-500">No rule activity has been recorded yet.</td></tr>@endforelse
            </tbody></table></div>
        </section>
        <script>
            (() => {
                const trigger = document.getElementById('comm-trigger');
                const offsetWrap = document.getElementById('comm-offset-wrap');
                const offsetLabel = document.getElementById('comm-offset-label');
                const statusWrap = document.getElementById('comm-status-wrap');
                const channel = document.getElementById('comm-channel');
                const template = document.getElementById('comm-template');
                const sync = () => {
                    const maintenance = trigger?.value === 'maintenance_status';
                    offsetWrap?.classList.toggle('hidden', maintenance);
                    statusWrap?.classList.toggle('hidden', !maintenance);
                    if (offsetLabel) offsetLabel.textContent = trigger?.value === 'rent_overdue' ? 'days after due date' : 'days before expiry';
                    Array.from(template?.options || []).forEach(option => { if (option.dataset.channel) option.hidden = option.dataset.channel !== channel?.value; });
                    if (template?.selectedOptions?.[0]?.hidden) template.value = '';
                };
                trigger?.addEventListener('change', sync); channel?.addEventListener('change', sync); sync();
            })();
        </script>
    </x-property.page>
    </div>
</x-property-layout>
