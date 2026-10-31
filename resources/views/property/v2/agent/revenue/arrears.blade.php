<x-property.workspace
    title="Arrears"
    subtitle="Open invoices by tenant."
    back-route="property.revenue.index"
    :legacy-toolbar="false"
    :show-search="false"
    :stats="[]"
    :columns="$columns"
    :table-rows="$tableRows"
    :table-footer-row="$tableFooterRow ?? null"
    empty-title="No outstanding invoices"
    empty-hint="No open invoices."
>
    <x-slot name="above">
        <div class="flex justify-end gap-2">
            <button type="button" data-open-arrears-summary class="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 shadow-sm hover:bg-slate-50">
                <i class="fa-solid fa-chart-column text-emerald-700" aria-hidden="true"></i>
                View summary
            </button>
            <button type="button" data-open-arrears-reminders class="inline-flex items-center gap-2 rounded-lg bg-emerald-700 px-3 py-2 text-sm font-semibold text-white shadow-sm hover:bg-emerald-800">
                <i class="fa-regular fa-paper-plane" aria-hidden="true"></i>
                Send reminders
            </button>
        </div>
        <form
            method="get"
            action="{{ route('property.revenue.arrears', absolute: false) }}"
            data-turbo-frame="property-main"
            class="rounded-2xl border border-slate-200 bg-white p-3 shadow-sm"
        >
            <div class="flex flex-wrap items-end gap-3">
                <div>
                    <label class="block text-xs font-medium text-slate-600">Quick range</label>
                    <select name="range_months" class="mt-1 rounded-lg border border-slate-200 bg-white text-sm px-3 py-2">
                        <option value="0" @selected((int) ($filters['range_months'] ?? 0) === 0)>All open (no limit)</option>
                        @foreach ([1 => '1 month', 2 => '2 months', 3 => '3 months', 6 => '6 months', 12 => '12 months'] as $n => $label)
                            <option value="{{ $n }}" @selected((int) ($filters['range_months'] ?? 0) === $n)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600">Ending month</label>
                    <input type="month" name="range_end" value="{{ $filters['range_end'] ?? now()->format('Y-m') }}" class="mt-1 rounded-lg border border-slate-200 bg-white text-sm px-3 py-2" />
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600">Due from</label>
                    <input type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="mt-1 rounded-lg border border-slate-200 bg-white text-sm px-3 py-2" />
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600">Due to</label>
                    <input type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="mt-1 rounded-lg border border-slate-200 bg-white text-sm px-3 py-2" />
                </div>
                <button type="submit" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">Apply dates</button>
            </div>
        </form>
        <script>
            (function () {
                const form = document.querySelector('form[action*="revenue/arrears"]');
                if (!form) return;
                const rangeMonths = form.querySelector('[name="range_months"]');
                const rangeEnd = form.querySelector('[name="range_end"]');
                const from = form.querySelector('[name="from"]');
                const to = form.querySelector('[name="to"]');
                const clearCustom = () => {
                    if (from) from.value = '';
                    if (to) to.value = '';
                };
                rangeMonths?.addEventListener('change', clearCustom);
                rangeEnd?.addEventListener('change', clearCustom);
            })();
        </script>

        <dialog id="arrears-summary-modal" class="fixed inset-0 m-auto max-h-[88vh] w-[min(96vw,1100px)] overflow-y-auto rounded-2xl border border-slate-200 bg-slate-50 p-0 shadow-2xl backdrop:bg-slate-950/60">
            <div class="sticky top-0 z-10 flex items-center justify-between border-b border-slate-200 bg-white px-5 py-4">
                <h2 class="text-base font-semibold text-slate-900">Arrears summary</h2>
                <button type="button" data-close-arrears-summary class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900" aria-label="Close summary">
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
            </div>
            <div class="space-y-5 p-5">
                @if (count($statsPrimary ?? []) > 0)
                    <section class="space-y-2">
                        <h3 class="text-xs font-semibold uppercase tracking-wide text-slate-500">Portfolio</h3>
                        <x-property.responsive.stat-card-grid :stats="collect($statsPrimary)->map(fn ($s) => array_merge($s, ['tone' => ! empty($s['emphasis']) ? 'rose' : 'emerald']))->all()" />
                    </section>
                @endif
                @if (count($statsAging ?? []) > 0)
                    <section class="space-y-2">
                        <h3 class="text-xs font-semibold uppercase tracking-wide text-slate-500">Overdue by age</h3>
                        <x-property.responsive.stat-card-grid :stats="$statsAging" />
                    </section>
                @endif
                @if (count($statsTable ?? []) > 0)
                    <x-property.responsive.stat-card-grid :stats="$statsTable" />
                @endif
            </div>
        </dialog>

        <script>
            (() => {
                const dialog = document.getElementById('arrears-summary-modal');
                if (!dialog) return;
                document.querySelector('[data-open-arrears-summary]')?.addEventListener('click', () => dialog.showModal());
                dialog.querySelector('[data-close-arrears-summary]')?.addEventListener('click', () => dialog.close());
                dialog.addEventListener('click', (event) => {
                    if (event.target === dialog) dialog.close();
                });
            })();
        </script>

        <dialog id="arrears-reminders-modal" aria-labelledby="arrears-reminders-title" @if ($errors->has('arrears_test_email') || $errors->has('selected_invoice_ids') || $errors->has('single_invoice_id')) data-auto-open @endif class="fixed inset-0 m-auto max-h-[88vh] w-[min(96vw,720px)] overflow-y-auto rounded-2xl border border-slate-200 bg-white p-0 shadow-2xl backdrop:bg-slate-950/60">
            <div class="sticky top-0 z-10 flex items-center justify-between border-b border-slate-200 bg-white px-5 py-4">
                <h2 id="arrears-reminders-title" class="text-base font-semibold text-slate-900">Send reminders</h2>
                <button type="button" data-close-arrears-reminders class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900" aria-label="Close reminders">
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
            </div>
            <div class="space-y-4 p-5">
            <form id="arrears-reminder-form" method="post" action="{{ route('property.revenue.arrears.reminders', absolute: false) }}" class="flex flex-wrap items-end gap-2">
            @csrf
            <div>
                <label class="block text-xs font-medium text-slate-600">Template</label>
                <select name="template_key" class="mt-1 rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm">
                    <option value="friendly" @selected(old('template_key', 'friendly') === 'friendly')>Friendly reminder</option>
                    <option value="firm" @selected(old('template_key') === 'firm')>Firm follow-up</option>
                    <option value="final" @selected(old('template_key') === 'final')>Final notice</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600">Channel</label>
                <select name="channel" class="mt-1 rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm">
                    <option value="sms" @selected(old('channel') === 'sms')>SMS only</option>
                    <option value="email" @selected(old('channel') === 'email')>Email only</option>
                    <option value="both" @selected(old('channel', 'both') === 'both')>SMS + Email</option>
                </select>
            </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600">Send to</label>
                    <select id="arrears-target-mode" name="target_mode" class="mt-1 rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm">
                        <option value="all" @selected(old('target_mode', 'all') === 'all')>All unpaid</option>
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
            <form method="post" action="{{ route('property.revenue.arrears.reminders.test_email', absolute: false) }}">
                @csrf
                <button type="submit" class="rounded-lg border border-indigo-300 bg-white px-3 py-2 text-sm font-medium text-indigo-700 hover:bg-indigo-50">
                    Send test email to me
                </button>
        </form>
        @error('arrears_test_email')
            <p class="text-xs text-red-600">{{ $message }}</p>
        @enderror
        @error('selected_invoice_ids')
            <p class="text-xs text-red-600">{{ $message }}</p>
        @enderror
            </div>
        </dialog>
        <script>
            (() => {
                const dialog = document.getElementById('arrears-reminders-modal');
                if (!dialog) return;
                document.querySelector('[data-open-arrears-reminders]')?.addEventListener('click', () => dialog.showModal());
                dialog.querySelector('[data-close-arrears-reminders]')?.addEventListener('click', () => dialog.close());
                dialog.addEventListener('click', (event) => {
                    if (event.target === dialog) dialog.close();
                });
                if (dialog.hasAttribute('data-auto-open')) dialog.showModal();
            })();
        </script>
    </x-slot>

    <x-slot name="table_actions">
        @if (!empty($tableRows))
            <x-property.bulk-action-bar
                mode="selection"
                row-checkbox-selector=".arrears-invoice-pick"
                sync-form="arrears-reminder-form"
                sync-input="arrears-selected-invoice-ids"
            />
        @endif
    </x-slot>

    <x-slot name="toolbar">
        @include('property.agent.partials.filter_toolbars.arrears', get_defined_vars())
    </x-slot>
    <x-slot name="footer">
        @if ((int) ($filters['range_months'] ?? 0) > 0 || ! empty($filters['from'] ?? '') || ! empty($filters['to'] ?? ''))
            <p class="mb-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900">
                Date range: {{ $dueRangeLabel ?? '' }}
            </p>
        @endif
        @isset($paginator)
            <div class="mb-2 flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-slate-600">
                    Showing {{ $paginator->firstItem() ?? 0 }}-{{ $paginator->lastItem() ?? 0 }} of {{ $paginator->total() }} tenant(s) with unpaid invoices
                    @if ($paginator->total() > $paginator->count())
                        <span class="text-slate-500">— table totals include all {{ $paginator->total() }} filtered tenants</span>
                    @endif
                </p>
                {{ $paginator->links() }}
            </div>
        @endisset
    </x-slot>
    <script>
        (function () {
            const form = document.getElementById('arrears-reminder-form');
            const mode = document.getElementById('arrears-target-mode');
            const singleWrap = document.getElementById('arrears-single-wrap');
            const selectedInput = document.getElementById('arrears-selected-invoice-ids');
            const btn = document.getElementById('arrears-send-btn');
            if (!form || !mode || !selectedInput) return;

            const toggleSingle = () => {
                if (!singleWrap) return;
                singleWrap.classList.toggle('hidden', mode.value !== 'single');
                if (btn) {
                    btn.textContent = mode.value === 'all'
                        ? 'Send reminders to all unpaid'
                        : (mode.value === 'selected' ? 'Send to selected' : 'Send to single');
                }
            };

            mode.addEventListener('change', toggleSingle);
            toggleSingle();

        })();
    </script>
</x-property.workspace>
