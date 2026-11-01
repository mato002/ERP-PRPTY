<x-property-layout>
    <x-slot name="header">Conversation Inbox</x-slot>

    <x-property.page
        title="Conversation Inbox"
        workspace="communications"
    >
        @if (session('success'))
            <div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">{{ session('success') }}</div>
        @endif
        <div class="mb-4 grid gap-3 sm:grid-cols-3">@foreach(($inboxStats ?? []) as $stat)<div class="rounded-xl border border-slate-200 bg-white px-4 py-3"><p class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $stat['label'] }}</p><p class="mt-1 text-2xl font-bold text-slate-900">{{ $stat['value'] }}</p></div>@endforeach</div>
        <form method="get" action="{{ route('property.communications.conversations', absolute: false) }}" class="mb-4 grid gap-3 rounded-xl border border-slate-200 bg-white p-4 sm:grid-cols-2 lg:grid-cols-6">
            <label class="lg:col-span-2"><span class="block text-xs font-semibold text-slate-600">Search conversations</span><input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Tenant, topic, message…" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></label>
            <label><span class="block text-xs font-semibold text-slate-600">Status</span><select name="status" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"><option value="open" @selected(($filters['status'] ?? 'open') === 'open')>Open</option><option value="closed" @selected(($filters['status'] ?? '') === 'closed')>Closed</option><option value="all" @selected(($filters['status'] ?? '') === 'all')>All statuses</option></select></label>
            <label><span class="block text-xs font-semibold text-slate-600">Assigned</span><select name="assigned" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"><option value="all" @selected(($filters['assigned'] ?? 'all') === 'all')>Anyone</option><option value="mine" @selected(($filters['assigned'] ?? '') === 'mine')>Assigned to me</option><option value="unassigned" @selected(($filters['assigned'] ?? '') === 'unassigned')>Unassigned</option></select></label>
            <label><span class="block text-xs font-semibold text-slate-600">Channel</span><select name="channel" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"><option value="" @selected(($filters['channel'] ?? '') === '')>All channels</option><option value="sms" @selected(($filters['channel'] ?? '') === 'sms')>SMS</option><option value="email" @selected(($filters['channel'] ?? '') === 'email')>Email</option><option value="whatsapp" @selected(($filters['channel'] ?? '') === 'whatsapp')>WhatsApp</option></select></label>
            <label><span class="block text-xs font-semibold text-slate-600">Contact type</span><select name="contact_type" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"><option value="">All contacts</option>@foreach(['tenant'=>'Tenant','landlord'=>'Landlord','staff'=>'Staff','prospect'=>'Prospect','vendor'=>'Vendor'] as $key=>$label)<option value="{{ $key }}" @selected(($filters['contact_type'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></label>
            <div class="flex items-end gap-2 lg:col-span-6"><button class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white">Apply filters</button><a href="{{ route('property.communications.conversations', absolute: false) }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700">Clear</a><span class="ml-auto self-center text-xs text-slate-500">{{ $rows->total() }} conversation(s)</span></div>
        </form>
        <div class="grid gap-4 lg:grid-cols-2">
            @forelse($rows as $conversation)
                <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="text-sm font-semibold text-slate-900">{{ $conversation->topic ?: 'Untitled conversation' }}</p>
                            <p class="text-xs text-slate-500">{{ $conversation->contact_name ?: $conversation->tenant?->name ?: 'Unknown contact' }} · {{ ucfirst($conversation->contact_type ?: 'tenant') }} · {{ str_replace('_', ' ', (string) $conversation->category) }}</p>
                        </div>
                        <span class="rounded-full px-2 py-1 text-[11px] font-semibold uppercase {{ $conversation->status === 'open' ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-700' }}">{{ $conversation->status }}</span>
                    </div>
                    <p class="mt-1 text-[11px] text-slate-500">Priority: {{ ucfirst($conversation->priority) }} · Assigned: {{ $assignees->firstWhere('id', $conversation->assigned_to_user_id)?->name ?? 'Unassigned' }} · Last inbound: {{ $conversation->last_inbound_at?->diffForHumans() ?? '—' }} @if($conversation->status === 'open' && $conversation->last_inbound_at && ! $conversation->first_response_at && $conversation->last_inbound_at->lt(now()->subHours(4)))<span class="font-semibold text-rose-700">· Response overdue</span>@endif</p>
                    <div class="mt-3 max-h-48 space-y-2 overflow-auto rounded-lg border border-slate-100 bg-slate-50 p-2">
                        @forelse($conversation->messages as $message)
                            <div class="rounded-md bg-white p-2 text-xs">
                                <p class="font-semibold text-slate-700">
                                    {{ strtoupper((string) $message->direction) }}  -  {{ strtoupper((string) $message->channel) }}
                                    <span class="font-normal text-slate-500"> -  {{ optional($message->sent_at)->format('Y-m-d H:i') }}</span>
                                </p>
                                <p class="mt-1 text-slate-700">{{ \Illuminate\Support\Str::limit((string) $message->body, 180) }}</p>
                            </div>
                        @empty
                            <p class="text-xs text-slate-500">No thread messages yet.</p>
                        @endforelse
                    </div>
                    <form method="post" action="{{ route('property.communications.conversations.manage', $conversation, absolute: false) }}" class="mt-3 grid gap-2 rounded-lg bg-slate-50 p-3 sm:grid-cols-4">
                        @csrf
                        <label class="text-[11px] font-semibold text-slate-600">Status<select name="status" class="mt-1 w-full rounded border border-slate-300 bg-white px-2 py-1.5 text-xs"><option value="open" @selected($conversation->status === 'open')>Open</option><option value="closed" @selected($conversation->status === 'closed')>Closed</option></select></label>
                        <label class="text-[11px] font-semibold text-slate-600">Priority<select name="priority" class="mt-1 w-full rounded border border-slate-300 bg-white px-2 py-1.5 text-xs">@foreach (['low', 'normal', 'high', 'urgent'] as $priority)<option value="{{ $priority }}" @selected($conversation->priority === $priority)>{{ ucfirst($priority) }}</option>@endforeach</select></label>
                        <label class="text-[11px] font-semibold text-slate-600 sm:col-span-2">Assign to<select name="assigned_to_user_id" class="mt-1 w-full rounded border border-slate-300 bg-white px-2 py-1.5 text-xs"><option value="">Unassigned</option>@foreach ($assignees as $assignee)<option value="{{ $assignee->id }}" @selected((int) $conversation->assigned_to_user_id === (int) $assignee->id)>{{ $assignee->name }}</option>@endforeach</select></label>
                        <div class="sm:col-span-4"><button class="rounded-lg border border-emerald-300 px-3 py-1.5 text-xs font-semibold text-emerald-800 hover:bg-emerald-50">Save triage</button></div>
                    </form>
                    <form class="conversation-reply-form mt-3 space-y-2" data-conversation-id="{{ $conversation->id }}">
                        @csrf
                        <div class="grid gap-2 sm:grid-cols-2">
                            <select name="channel" class="rounded-lg border border-slate-200 px-3 py-2 text-xs" required>
                                <option value="sms">SMS</option>
                                <option value="email">Email</option>
                                <option value="whatsapp">WhatsApp</option>
                            </select>
                            <input type="text" name="to_address" placeholder="Auto if blank" class="rounded-lg border border-slate-200 px-3 py-2 text-xs" />
                        </div>
                        <input type="text" name="subject" placeholder="Subject (optional)" class="w-full rounded-lg border border-slate-200 px-3 py-2 text-xs" />
                        <textarea name="body" rows="2" required placeholder="Write reply..." class="w-full rounded-lg border border-slate-200 px-3 py-2 text-xs"></textarea>
                        <div class="reply-attachments"><input type="file" name="attachments[]" multiple class="w-full text-xs" /></div>
                        <button type="submit" class="rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-indigo-700">
                            Send reply
                        </button>
                        <p class="reply-feedback text-xs text-slate-500"></p>
                        <p class="text-[10px] text-slate-500">WhatsApp replies require Cloud API credentials and a recent inbound message (24-hour reply window).</p>
                    </form>
                </div>
            @empty
                <div class="rounded-xl border border-dashed border-slate-300 bg-slate-50 p-6 text-sm text-slate-600 lg:col-span-2">
                    No conversations yet. Inbound SMS or message replies will appear here.
                </div>
            @endforelse
        </div>
        @if ($rows->hasPages())
            <div class="mt-4">{{ $rows->links() }}</div>
        @endif

        <script>
            (function () {
                const forms = document.querySelectorAll('.conversation-reply-form');
                forms.forEach((form) => {
                    const channel = form.querySelector('[name="channel"]');
                    const attachments = form.querySelector('.reply-attachments');
                    const updateChannelFields = () => {
                        const isWhatsApp = channel.value === 'whatsapp';
                        attachments.hidden = isWhatsApp;
                        if (isWhatsApp) attachments.querySelector('input').value = '';
                    };
                    channel.addEventListener('change', updateChannelFields);
                    updateChannelFields();
                    form.addEventListener('submit', async (event) => {
                        event.preventDefault();
                        const conversationId = form.getAttribute('data-conversation-id');
                        const feedback = form.querySelector('.reply-feedback');
                        const data = new FormData(form);
                        feedback.textContent = 'Sending...';
                        try {
                            const response = await fetch(`{{ rtrim(route('property.communications.conversations', absolute: false), '/') }}/${conversationId}/reply`, {
                                method: 'POST',
                                headers: {
                                    'X-CSRF-TOKEN': data.get('_token'),
                                    'Accept': 'application/json',
                                },
                                body: data,
                            });
                            const payload = await response.json();
                            if (!response.ok || !payload.ok) {
                                throw new Error(payload.error || 'Failed to send reply.');
                            }
                            feedback.textContent = 'Reply queued successfully.';
                            form.reset();
                            setTimeout(() => window.location.reload(), 500);
                        } catch (error) {
                            feedback.textContent = error.message || 'Failed to send reply.';
                        }
                    });
                });
            })();
        </script>
    </x-property.page>
</x-property-layout>
