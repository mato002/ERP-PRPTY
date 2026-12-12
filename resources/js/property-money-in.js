function setMoneyText(widget, selector, value) {
    const element = widget.querySelector(selector);
    if (element) element.textContent = value ?? '—';
}

function renderMoneyPayments(widget, payments) {
    const host = widget.querySelector('[data-money-recent]');
    if (!host) return;
    host.replaceChildren();

    if (!payments.length) {
        const empty = document.createElement('p');
        empty.className = 'py-3 text-sm text-slate-500';
        empty.textContent = 'No completed payments this month yet.';
        host.append(empty);
        return;
    }

    const list = document.createElement('ul');
    list.className = 'divide-y divide-slate-100';
    payments.forEach((payment) => {
        const item = document.createElement('li');
        item.className = 'flex items-center justify-between gap-3 py-2.5';

        const details = document.createElement('div');
        details.className = 'min-w-0';
        const tenant = document.createElement('p');
        tenant.className = 'truncate text-sm font-semibold text-slate-800';
        tenant.textContent = payment.tenant || 'Tenant payment';
        const date = document.createElement('p');
        date.className = 'mt-0.5 text-xs text-slate-500';
        date.textContent = payment.paid_at || '';
        details.append(tenant, date);

        const amount = document.createElement('span');
        amount.className = 'shrink-0 text-sm font-bold tabular-nums text-emerald-700';
        amount.textContent = payment.amount || '—';
        item.append(details, amount);
        list.append(item);
    });
    host.append(list);
}

async function loadMoneySummary(widget) {
    if (widget.dataset.loading === '1') return;
    const refresh = widget.querySelector('[data-money-in-refresh]');
    widget.dataset.loading = '1';
    if (refresh) refresh.disabled = true;
    setMoneyText(widget, '[data-money-recent]', 'Loading latest payments…');

    try {
        const response = await fetch(widget.dataset.url, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            cache: 'no-store',
        });
        if (!response.ok) throw new Error('Summary could not be loaded. Try refreshing.');
        const summary = await response.json();

        setMoneyText(widget, '[data-money-period]', summary.period || 'Current month');
        setMoneyText(widget, '[data-money-received]', summary.received);
        setMoneyText(widget, '[data-money-due]', summary.due);
        setMoneyText(widget, '[data-money-outstanding]', summary.outstanding);
        setMoneyText(widget, '[data-money-today]', `Payments received today: ${Number(summary.today_count || 0)}`);
        renderMoneyPayments(widget, Array.isArray(summary.recent) ? summary.recent : []);

        const badge = widget.querySelector('[data-money-in-count]');
        const count = Number(summary.today_count || 0);
        if (badge) {
            badge.textContent = count > 99 ? '99+' : String(count);
            badge.classList.toggle('hidden', count < 1);
            badge.classList.toggle('flex', count > 0);
        }
        widget.dataset.loaded = '1';
        widget.dataset.loadedAt = String(Date.now());
    } catch (error) {
        const host = widget.querySelector('[data-money-recent]');
        if (host) {
            host.replaceChildren();
            const message = document.createElement('p');
            message.className = 'py-3 text-sm text-rose-700';
            message.textContent = error instanceof Error ? error.message : 'Summary could not be loaded. Try refreshing.';
            host.append(message);
        }
    } finally {
        widget.dataset.loading = '0';
        if (refresh) refresh.disabled = false;
    }
}

document.addEventListener('click', (event) => {
    const toggle = event.target.closest?.('[data-money-in-toggle]');
    if (toggle) {
        const widget = toggle.closest('[data-money-in-widget]');
        const panel = widget?.querySelector('[data-money-in-panel]');
        if (!widget || !panel) return;
        const willOpen = panel.hidden;
        panel.hidden = !willOpen;
        toggle.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
        const lastLoaded = Number(widget.dataset.loadedAt || 0);
        if (willOpen && (widget.dataset.loaded !== '1' || Date.now() - lastLoaded > 30_000)) loadMoneySummary(widget);
        return;
    }

    const refresh = event.target.closest?.('[data-money-in-refresh]');
    if (refresh) {
        const widget = refresh.closest('[data-money-in-widget]');
        if (widget) loadMoneySummary(widget);
        return;
    }

    document.querySelectorAll('[data-money-in-widget]').forEach((widget) => {
        if (widget.contains(event.target)) return;
        const panel = widget.querySelector('[data-money-in-panel]');
        const button = widget.querySelector('[data-money-in-toggle]');
        if (panel) panel.hidden = true;
        button?.setAttribute('aria-expanded', 'false');
    });
});

document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') return;
    document.querySelectorAll('[data-money-in-widget]').forEach((widget) => {
        const panel = widget.querySelector('[data-money-in-panel]');
        const button = widget.querySelector('[data-money-in-toggle]');
        if (panel) panel.hidden = true;
        button?.setAttribute('aria-expanded', 'false');
    });
});
