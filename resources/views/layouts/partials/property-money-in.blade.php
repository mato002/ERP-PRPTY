@if ($portalRole === 'agent')
    <div class="relative z-[70]" data-money-in-widget data-url="{{ route('property.revenue.money_in_summary') }}">
        <button
            type="button"
            data-money-in-toggle
            aria-expanded="false"
            aria-controls="property-money-in-panel"
            title="Incoming money"
            aria-label="Incoming money summary"
            class="relative inline-flex h-10 w-10 items-center justify-center rounded-lg text-white/90 transition-colors hover:bg-white/15 hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-white/60"
        >
            <i class="fa-solid fa-bell text-lg" aria-hidden="true"></i>
            <span class="absolute bottom-[5px] right-[3px] rounded-full bg-emerald-200 px-1 text-[6px] font-black leading-[10px] text-emerald-950" aria-hidden="true">KES</span>
            <span data-money-in-count class="absolute -right-0.5 -top-0.5 hidden min-w-[1.05rem] h-[1.05rem] items-center justify-center rounded-full bg-emerald-300 px-1 text-[10px] leading-none font-bold text-emerald-950"></span>
        </button>
        <section id="property-money-in-panel" data-money-in-panel hidden class="absolute right-0 mt-2 w-[24rem] max-w-[92vw] overflow-hidden rounded-2xl border border-slate-200 bg-white text-slate-800 shadow-2xl">
            <div class="flex items-center justify-between border-b border-slate-100 px-4 py-3">
                <div>
                    <p class="text-sm font-bold text-slate-900">Money in</p>
                    <p data-money-period class="text-xs text-slate-500">Incoming payments and rent due</p>
                </div>
                <button type="button" data-money-in-refresh class="rounded-lg p-2 text-slate-500 hover:bg-slate-100 hover:text-emerald-700" aria-label="Refresh money summary" title="Refresh">
                    <i class="fa-solid fa-rotate-right" aria-hidden="true"></i>
                </button>
            </div>
            <div class="grid grid-cols-3 gap-2 bg-slate-50/80 p-3">
                <div class="rounded-xl border border-emerald-100 bg-white p-2.5">
                    <p class="text-[10px] font-bold uppercase tracking-wide text-slate-500">Received</p>
                    <p data-money-received class="mt-1 text-sm font-bold text-emerald-700">—</p>
                    <p class="text-[10px] text-slate-400">this month</p>
                </div>
                <div class="rounded-xl border border-amber-100 bg-white p-2.5">
                    <p class="text-[10px] font-bold uppercase tracking-wide text-slate-500">Still due</p>
                    <p data-money-due class="mt-1 text-sm font-bold text-amber-700">—</p>
                    <p class="text-[10px] text-slate-400">this month</p>
                </div>
                <div class="rounded-xl border border-rose-100 bg-white p-2.5">
                    <p class="text-[10px] font-bold uppercase tracking-wide text-slate-500">Outstanding</p>
                    <p data-money-outstanding class="mt-1 text-sm font-bold text-rose-700">—</p>
                    <p class="text-[10px] text-slate-400">all open bills</p>
                </div>
            </div>
            <div class="px-4 pb-1 pt-3">
                <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Recent payments</p>
            </div>
            <div data-money-recent class="max-h-56 overflow-y-auto px-4 pb-3">
                <p class="py-3 text-sm text-slate-500">Open this panel to load the latest receipts.</p>
            </div>
            <div class="flex items-center justify-between border-t border-slate-100 px-4 py-3">
                <span data-money-today class="text-xs text-slate-500">Payments received today: —</span>
                <a href="{{ route('property.revenue.overview') }}" data-turbo-frame="property-main" data-property-nav="property.revenue.overview" class="text-xs font-bold text-emerald-700 hover:text-emerald-900">Collections <i class="fa-solid fa-arrow-right ml-1" aria-hidden="true"></i></a>
            </div>
        </section>
    </div>
@endif
