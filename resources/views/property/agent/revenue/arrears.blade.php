<x-property.workspace
    title="Arrears management"
    subtitle="Overdue invoices with open balance — aging from due date."
    back-route="property.revenue.index"
    :legacy-toolbar="false"
    :show-search="false"
    :stats="$stats ?? $statsPrimary ?? []"
    :columns="$columns"
    :table-rows="$tableRows"
    empty-title="No arrears cases"
    empty-hint="When due date passes and balance remains, rows appear here automatically."
>
    <x-slot name="above">
        <section class="property-compact-panel rounded-xl sm:rounded-2xl border border-indigo-200 dark:border-indigo-800 bg-indigo-50/70 dark:bg-indigo-950/20 shadow-sm p-3 sm:p-4 print-hide">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <h2 class="text-sm font-semibold text-slate-900 dark:text-white">Collection follow-ups</h2>
                    <p class="mt-1 text-xs text-slate-600 dark:text-slate-300">Callbacks and payment promises due or scheduled in the next 7 days.</p>
                </div>
                <span class="rounded-full bg-white dark:bg-gray-800 px-2.5 py-1 text-xs font-semibold text-indigo-700 dark:text-indigo-300">{{ ($followUps ?? collect())->count() }} open</span>
            </div>
            @if (($followUps ?? collect())->isNotEmpty())
                <div class="mt-3 divide-y divide-indigo-100 dark:divide-indigo-900">
                    @foreach ($followUps as $followUp)
                        @php($isPastDue = $followUp->follow_up_at->lt(today()))
                        @php($followUpCanClose = $followUp->outcome !== 'promise_to_pay' || ! $followUp->follow_up_at->isFuture() || in_array($followUp->promise_status, ['broken', 'needs_review'], true))
                        <article class="flex flex-wrap items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <a href="{{ route('property.revenue.arrears.tenant', ['tenant' => $followUp->pm_tenant_id], false) }}" class="text-sm font-semibold text-slate-900 hover:text-indigo-700 dark:text-white">{{ $followUp->tenant?->name ?? 'Tenant' }}</a>
                                    <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $isPastDue ? 'bg-rose-100 text-rose-700 dark:bg-rose-950/50 dark:text-rose-300' : 'bg-white text-indigo-700 dark:bg-gray-800 dark:text-indigo-300' }}">
                                        {{ $isPastDue ? 'Overdue' : ($followUp->follow_up_at->isToday() ? 'Due today' : 'Upcoming') }} · {{ $followUp->follow_up_at->format('d M') }}
                                    </span>
                                    <span class="text-xs text-slate-500">{{ str_replace('_', ' ', ucfirst($followUp->outcome)) }}</span>
                                    @if ($followUp->outcome === 'promise_to_pay')
                                        @php($promiseLabel = match ($followUp->promise_status) { 'broken' => 'Promise missed', 'pending' => 'Awaiting payment', 'needs_review' => 'Amount needs review', default => 'Promise recorded' })
                                        <span class="rounded-full bg-white px-2 py-0.5 text-[11px] font-semibold text-amber-800 dark:bg-gray-800 dark:text-amber-300">{{ $promiseLabel }}@if ($followUp->promised_amount !== null) · {{ \App\Services\Property\PropertyMoney::kes((float) $followUp->promise_paid_amount) }} / {{ \App\Services\Property\PropertyMoney::kes((float) $followUp->promised_amount) }}@endif</span>
                                    @endif
                                </div>
                                <p class="mt-1 truncate text-xs text-slate-600 dark:text-slate-300">{{ $followUp->notes }}</p>
                            </div>
                            @if (auth()->user()?->hasPmPermission('communications.manage') && $followUpCanClose)
                                <form method="post" action="{{ route('property.tenants.collection_contacts.complete', ['contact' => $followUp->id], false) }}" data-turbo="false">
                                    @csrf
                                    <button type="submit" class="rounded-lg border border-indigo-300 bg-white px-3 py-2 text-xs font-semibold text-indigo-800 hover:bg-indigo-100 dark:border-indigo-700 dark:bg-gray-800 dark:text-indigo-200 dark:hover:bg-indigo-950/40">Mark follow-up done</button>
                                </form>
                            @endif
                        </article>
                    @endforeach
                </div>
            @else
                <p class="mt-3 rounded-lg bg-white/70 px-3 py-3 text-center text-sm text-slate-500 dark:bg-gray-800/60 dark:text-slate-400">No open follow-ups due this week.</p>
            @endif
        </section>
        <div class="property-compact-panel rounded-xl sm:rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/90 shadow-sm p-3 sm:p-4 print-hide space-y-2">
            <p class="text-sm font-semibold text-slate-900 dark:text-white">Send reminders</p>
            <div class="flex flex-wrap items-end gap-2">
            <form id="arrears-reminder-form" method="post" action="{{ route('property.revenue.arrears.reminders', absolute: false) }}" class="flex flex-wrap items-end gap-2">
            @csrf
            <div>
                <label class="block text-xs font-medium text-slate-600">Template</label>
                <select name="template_key" class="mt-1 rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm">
                    <option value="friendly">Friendly reminder</option>
                    <option value="firm">Firm follow-up</option>
                    <option value="final">Final notice</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600">Channel</label>
                <select name="channel" class="mt-1 rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm">
                    <option value="sms">SMS only</option>
                    <option value="email">Email only</option>
                    <option value="both" selected>SMS + Email</option>
                </select>
            </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600">Send to</label>
                    <select id="arrears-target-mode" name="target_mode" class="mt-1 rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm">
                        <option value="all" @selected(old('target_mode', 'all') === 'all')>All arrears</option>
                        <option value="selected" @selected(old('target_mode') === 'selected')>Selected rows</option>
                        <option value="single" @selected(old('target_mode') === 'single')>Single invoice</option>
                    </select>
                </div>
                <div id="arrears-single-wrap" class="@if(old('target_mode') !== 'single') hidden @endif">
                    <label class="block text-xs font-medium text-slate-600">Invoice</label>
                    <select name="single_invoice_id" class="mt-1 rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm min-w-[20rem]">
                        <option value="">Select one...</option>
                        @foreach (($reminderTargets ?? []) as $target)
                            <option value="{{ $target['id'] }}" @selected((int) old('single_invoice_id') === (int) $target['id'])>{{ $target['label'] }}</option>
                        @endforeach
                    </select>
                    @error('single_invoice_id')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <input type="hidden" name="selected_invoice_ids_raw" id="arrears-selected-invoice-ids" value="">
                @include('property.agent.revenue.partials.reminder-preview')
                <button id="arrears-send-btn" type="submit" class="rounded-lg bg-emerald-700 px-3 py-2 text-sm font-medium text-white hover:bg-emerald-800">Send reminders</button>
            </form>
            <div class="flex items-end gap-2">
                <button type="button" id="arrears-select-all" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Select all on page</button>
                <button type="button" id="arrears-clear" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Clear selection</button>
            </div>
            <form method="post" action="{{ route('property.revenue.arrears.reminders.test_email', absolute: false) }}">
                @csrf
                <button type="submit" class="rounded-lg border border-indigo-300 bg-white px-3 py-2 text-sm font-medium text-indigo-700 hover:bg-indigo-50">
                    Send test email to me
                </button>
        </form>
        </div>
        @error('arrears_test_email')
            <p class="text-xs text-red-600">{{ $message }}</p>
        @enderror
        @error('selected_invoice_ids')
            <p class="text-xs text-red-600">{{ $message }}</p>
        @enderror
        </div>
    </x-slot>

    <x-slot name="toolbar">
        @include('property.agent.partials.filter_toolbars.arrears', get_defined_vars())
    </x-slot>
    <x-slot name="footer">
        @isset($paginator)
            <div class="mb-2 flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-slate-600">
                    Showing {{ $paginator->firstItem() ?? 0 }}-{{ $paginator->lastItem() ?? 0 }} of {{ $paginator->total() }} tenant(s) in arrears
                </p>
                {{ $paginator->links() }}
            </div>
        @endisset
        <p class="font-medium text-slate-700 dark:text-slate-300">Tip</p>
        <p class="mt-1">Each row rolls up all overdue invoices for that tenant. Use <span class="font-medium">Actions</span> to view invoices, record a payment, send a reminder, or open notices.</p>
    </x-slot>
    <script>
        (function () {
            const form = document.getElementById('arrears-reminder-form');
            const mode = document.getElementById('arrears-target-mode');
            const singleWrap = document.getElementById('arrears-single-wrap');
            const selectedInput = document.getElementById('arrears-selected-invoice-ids');
            const btn = document.getElementById('arrears-send-btn');
            const selectAll = document.getElementById('arrears-select-all');
            const clearBtn = document.getElementById('arrears-clear');
            if (!form || !mode || !selectedInput) return;

            const toggleSingle = () => {
                if (!singleWrap) return;
                singleWrap.classList.toggle('hidden', mode.value !== 'single');
                if (btn) {
                    btn.textContent = mode.value === 'all'
                        ? 'Send reminders to all arrears'
                        : (mode.value === 'selected' ? 'Send to selected' : 'Send to single');
                }
            };

            mode.addEventListener('change', toggleSingle);
            toggleSingle();

            form.addEventListener('submit', function () {
                const ids = Array.from(document.querySelectorAll('.arrears-invoice-pick:checked'))
                    .map((el) => (el.value || '').toString().trim())
                    .filter((v) => v !== '');
                selectedInput.value = ids.join(',');
            });

            const getCheckboxes = () => Array.from(document.querySelectorAll('.arrears-invoice-pick'));
            if (selectAll) {
                selectAll.addEventListener('click', function () {
                    getCheckboxes().forEach((el) => { el.checked = true; });
                });
            }
            if (clearBtn) {
                clearBtn.addEventListener('click', function () {
                    getCheckboxes().forEach((el) => { el.checked = false; });
                });
            }
        })();
    </script>
</x-property.workspace>
