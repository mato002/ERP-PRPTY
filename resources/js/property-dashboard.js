import Chart from 'chart.js/auto';

const HEAVY_METRICS_HEADER = 'X-Property-Dashboard-Metrics';
const FETCH_TIMEOUT_MS = 20000;

let heavyMetricsAbort = null;

function lineDataset(label, data, color) {
    return {
        label,
        data,
        fill: true,
        borderColor: color,
        backgroundColor: `${color}2a`,
        tension: 0.35,
        borderWidth: 2,
        pointRadius: 2,
        pointHoverRadius: 5,
    };
}

function baseOptions() {
    return {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { intersect: false, mode: 'index' },
        plugins: {
            legend: { display: true, position: 'top', labels: { boxWidth: 12, font: { size: 11 } } },
            tooltip: {
                callbacks: {
                    label(ctx) {
                        const v = ctx.parsed.y ?? 0;
                        const s = Number(v).toLocaleString(undefined, {
                            minimumFractionDigits: 0,
                            maximumFractionDigits: 0,
                        });
                        return `${ctx.dataset.label}: KES ${s}`;
                    },
                },
            },
        },
        scales: {
            y: {
                beginAtZero: true,
                ticks: {
                    callback(value) {
                        const n = Number(value);
                        if (n >= 1e6) return `${(n / 1e6).toFixed(1)}M`;
                        if (n >= 1000) return `${(n / 1000).toFixed(0)}k`;
                        return n;
                    },
                },
            },
        },
    };
}

function destroyChartOnCanvas(canvasId, root = document) {
    const canvas = root.querySelector?.(`#${CSS.escape(canvasId)}`) ?? document.getElementById(canvasId);
    if (!canvas) {
        return;
    }
    const existing = Chart.getChart(canvas);
    if (existing) {
        existing.destroy();
    }
}

function findHeavyMetricsHost(scope = document) {
    const root = scope instanceof Document ? scope : scope;
    return root.querySelector?.('[data-property-heavy-metrics]')
        ?? document.querySelector('[data-property-heavy-metrics]');
}

function cancelHeavyDashboardMetrics() {
    heavyMetricsAbort?.abort();
    heavyMetricsAbort = null;
}

function showHeavyMetricsError(host, message) {
    if (!(host instanceof HTMLElement)) {
        return;
    }

    const text = message || 'Could not load dashboard metrics. Please try again.';
    host.innerHTML = `
        <div class="mt-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-5 text-sm text-rose-900" role="alert">
            <p class="font-semibold">Dashboard metrics could not load</p>
            <p class="mt-1 text-rose-800">${text}</p>
            <button
                type="button"
                class="mt-3 inline-flex items-center gap-2 rounded-lg bg-rose-700 px-3 py-2 text-xs font-semibold text-white hover:bg-rose-800"
                data-property-dashboard-metrics-retry
            >
                Try again
            </button>
        </div>
    `;
    host.dataset.loaded = '0';
    host.dataset.loading = '0';
}

function wireHeavyMetricsRetry(host) {
    if (!(host instanceof HTMLElement)) {
        return;
    }

    const retryBtn = host.querySelector('[data-property-dashboard-metrics-retry]');
    if (!(retryBtn instanceof HTMLButtonElement) || retryBtn.dataset.wired === '1') {
        return;
    }

    retryBtn.dataset.wired = '1';
    retryBtn.addEventListener('click', () => {
        host.dataset.loaded = '0';
        host.dataset.loading = '0';
        loadHeavyDashboardMetrics(host);
    });
}

function shouldAbortHeavyMetricsForClick(event) {
    const link = event.target?.closest?.('a[href]');
    if (!link) {
        return false;
    }

    const host = findHeavyMetricsHost();
    if (!(host instanceof HTMLElement) || host.dataset.loading !== '1') {
        return false;
    }

    let href = '';
    try {
        href = new URL(link.getAttribute('href') || '', window.location.href).pathname;
    } catch {
        return true;
    }

    if (/\/property\/dashboard(?:\/|$)/.test(href)) {
        return false;
    }

    return true;
}

/**
 * Fetch heavy dashboard HTML outside Turbo so navigation is never blocked.
 */
async function loadHeavyDashboardMetrics(host) {
    if (!(host instanceof HTMLElement)) {
        return;
    }

    const url = host.dataset.metricsUrl;
    if (!url || host.dataset.loaded === '1' || host.dataset.loading === '1') {
        return;
    }

    host.dataset.loading = '1';
    cancelHeavyDashboardMetrics();
    heavyMetricsAbort = new AbortController();
    const timeoutId = window.setTimeout(() => {
        heavyMetricsAbort?.abort();
    }, FETCH_TIMEOUT_MS);

    try {
        const response = await fetch(url, {
            method: 'GET',
            credentials: 'same-origin',
            signal: heavyMetricsAbort.signal,
            headers: {
                [HEAVY_METRICS_HEADER]: '1',
                Accept: 'text/html',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        const html = await response.text();
        if (heavyMetricsAbort?.signal.aborted) {
            return;
        }

        if (!response.ok) {
            if (html.trim() !== '') {
                host.innerHTML = html;
                wireHeavyMetricsRetry(host);
            } else {
                showHeavyMetricsError(host, `Server returned ${response.status}.`);
            }
            return;
        }

        if (!html.includes('property-dashboard-charts') && !html.includes('dashboard-chart-invoices')) {
            showHeavyMetricsError(host, 'Unexpected response from the server.');
            return;
        }

        host.innerHTML = html;
        host.dataset.loaded = '1';
        wireHeavyMetricsRetry(host);
        initPropertyDashboardCharts(host);
    } catch (error) {
        if (error?.name === 'AbortError') {
            if (host.isConnected && host.dataset.loaded !== '1') {
                showHeavyMetricsError(host, 'Loading timed out or was interrupted. Try again.');
            }
            return;
        }

        showHeavyMetricsError(host, error?.message || 'Network error while loading dashboard metrics.');
    } finally {
        window.clearTimeout(timeoutId);
        host.dataset.loading = '0';
        if (heavyMetricsAbort?.signal.aborted) {
            heavyMetricsAbort = null;
        }
    }
}

function chartColors() {
    if (document.documentElement.dataset.brandPalette === 'real-estate-dashboard') {
        const style = getComputedStyle(document.documentElement);
        const color = (token, fallback) => style.getPropertyValue(token).trim() || fallback;
        const blue = color('--brand-chart-blue', '#2697F3');
        const red = color('--brand-chart-red', '#EF4B55');
        const teal = color('--brand-chart-teal', '#20B4B2');
        const orange = color('--brand-chart-orange', '#FF8A00');
        const yellow = color('--brand-chart-yellow', '#FFCC45');

        return {
            charge: red,
            collection: blue,
            invoices: orange,
            occupancy: [teal, red, blue, yellow],
        };
    }

    return {
        charge: '#ef4444',
        collection: '#94a3b8',
        invoices: '#059669',
        occupancy: ['#059669', '#f59e0b', '#0d9488', '#6366f1'],
    };
}

function horizontalMoneyBarOptions() {
    const options = baseOptions();
    options.indexAxis = 'y';
    options.scales.x = {
        beginAtZero: true,
        ticks: {
            callback(value) {
                const n = Number(value);
                if (n >= 1e6) return `${(n / 1e6).toFixed(1)}M`;
                if (n >= 1000) return `${(n / 1000).toFixed(0)}k`;
                return n;
            },
        },
    };
    options.scales.y = { beginAtZero: true };
    options.plugins.tooltip.callbacks.label = (ctx) => {
        const value = Number(ctx.parsed.x ?? 0);
        return `${ctx.dataset.label}: KES ${value.toLocaleString(undefined, { maximumFractionDigits: 0 })}`;
    };
    return options;
}

function renderHorizontalMoneyBars(canvasId, labels, datasets, root = document) {
    destroyChartOnCanvas(canvasId, root);
    const canvas = root.querySelector?.(`#${CSS.escape(canvasId)}`) ?? document.getElementById(canvasId);
    const hasData = Boolean(labels?.length && datasets?.some((dataset) => (dataset.data ?? []).some((value) => Number(value) > 0)));
    const empty = root.querySelector?.(`#${CSS.escape(canvasId)}-empty`) ?? document.getElementById(`${canvasId}-empty`);
    if (canvas instanceof HTMLCanvasElement) canvas.classList.toggle('hidden', !hasData);
    if (empty instanceof HTMLElement) empty.classList.toggle('hidden', hasData);
    if (!canvas?.getContext || !hasData) {
        return null;
    }
    return new Chart(canvas.getContext('2d'), {
        type: 'bar',
        data: { labels, datasets },
        options: horizontalMoneyBarOptions(),
    });
}

function initPropertyDashboardCharts(root = document) {
    const holder = root.querySelector?.('#property-dashboard-charts') ?? document.getElementById('property-dashboard-charts');
    if (!holder) {
        return;
    }

    destroyChartOnCanvas('dashboard-chart-rent-comparison', root);
    destroyChartOnCanvas('dashboard-chart-invoices', root);
    destroyChartOnCanvas('dashboard-chart-payments', root);
    destroyChartOnCanvas('dashboard-chart-commission-properties', root);
    destroyChartOnCanvas('dashboard-chart-commission-split', root);
    destroyChartOnCanvas('dashboard-chart-occupancy', root);
    destroyChartOnCanvas('dashboard-chart-collection-rate', root);

    let labels = [];
    let rentCharges = [];
    let rentCollections = [];
    let commissionByProperty = { labels: [], values: [] };
    let commissionSplit = { labels: [], values: [] };
    let occupancy = { labels: [], values: [] };
    let collectionRate = [];
    try {
        labels = JSON.parse(holder.dataset.labels || '[]');
        rentCharges = JSON.parse(holder.dataset.rentCharges || '[]');
        rentCollections = JSON.parse(holder.dataset.rentCollections || '[]');
        commissionByProperty = JSON.parse(holder.dataset.commissionByProperty || '{"labels":[],"values":[]}');
        commissionSplit = JSON.parse(holder.dataset.commissionSplit || '{"labels":[],"values":[]}');
        occupancy = JSON.parse(holder.dataset.occupancy || '{"labels":[],"values":[]}');
        collectionRate = JSON.parse(holder.dataset.collectionRate || '[]');
    } catch {
        return;
    }

    const colors = chartColors();
    const rentCanvas = root.querySelector?.('#dashboard-chart-rent-comparison') ?? document.getElementById('dashboard-chart-rent-comparison');
    const rentEmpty = root.querySelector?.('#dashboard-chart-rent-comparison-empty') ?? document.getElementById('dashboard-chart-rent-comparison-empty');
    const hasRentActivity = [...rentCharges, ...rentCollections].some((value) => Number(value) > 0);
    if (rentCanvas instanceof HTMLCanvasElement) rentCanvas.classList.toggle('hidden', !hasRentActivity);
    if (rentEmpty instanceof HTMLElement) rentEmpty.classList.toggle('hidden', hasRentActivity);
    if (rentCanvas?.getContext && hasRentActivity) {
        new Chart(rentCanvas.getContext('2d'), {
            type: 'bar',
            data: {
                labels,
                datasets: [
                    {
                        label: 'Rent billed',
                        data: rentCharges,
                        backgroundColor: colors.charge,
                        borderRadius: 2,
                        maxBarThickness: 22,
                    },
                    {
                        label: 'Rent collected',
                        data: rentCollections,
                        backgroundColor: colors.collection,
                        borderRadius: 2,
                        maxBarThickness: 22,
                    },
                ],
            },
            options: baseOptions(),
        });
    }

    renderHorizontalMoneyBars('dashboard-chart-commission-properties', commissionByProperty.labels, [{
        label: commissionByProperty.fallback === 'collections' ? 'Collections' : 'Commission',
        data: commissionByProperty.values,
        backgroundColor: colors.invoices,
        borderRadius: 4,
        maxBarThickness: 24,
    }], root);
    renderHorizontalMoneyBars('dashboard-chart-commission-split', commissionSplit.labels, [{
        label: 'This month',
        data: commissionSplit.values,
        backgroundColor: [colors.collection, colors.invoices],
        borderRadius: 4,
        maxBarThickness: 30,
    }], root);

    const occupancyCanvas = root.querySelector?.('#dashboard-chart-occupancy') ?? document.getElementById('dashboard-chart-occupancy');
    const occupancyValues = [
        ...(occupancy.occupied ?? []),
        ...(occupancy.vacant ?? []),
        ...(occupancy.ownerOccupied ?? []),
        ...(occupancy.notice ?? []),
    ];
    const occupancyHasData = Boolean(occupancy.labels?.length && occupancyValues.some((value) => Number(value) > 0));
    const occupancyEmpty = root.querySelector?.('#dashboard-chart-occupancy-empty') ?? document.getElementById('dashboard-chart-occupancy-empty');
    if (occupancyCanvas instanceof HTMLCanvasElement) occupancyCanvas.classList.toggle('hidden', !occupancyHasData);
    if (occupancyEmpty instanceof HTMLElement) occupancyEmpty.classList.toggle('hidden', occupancyHasData);
    if (occupancyCanvas?.getContext && occupancyHasData) {
        new Chart(occupancyCanvas.getContext('2d'), {
            type: 'bar',
            data: {
                labels: occupancy.labels,
                datasets: [
                    { label: 'Occupied units', data: occupancy.occupied, backgroundColor: colors.occupancy[0], borderRadius: 3, maxBarThickness: 20 },
                    { label: 'Vacant units', data: occupancy.vacant, backgroundColor: colors.occupancy[1], borderRadius: 3, maxBarThickness: 20 },
                    { label: 'Owner occupied', data: occupancy.ownerOccupied, backgroundColor: colors.occupancy[2], borderRadius: 3, maxBarThickness: 20 },
                    { label: 'Notice given', data: occupancy.notice, backgroundColor: colors.occupancy[3], borderRadius: 3, maxBarThickness: 20 },
                ],
            },
            options: {
                ...baseOptions(),
                indexAxis: 'y',
                scales: { x: { beginAtZero: true, stacked: true, ticks: { precision: 0 } }, y: { stacked: true } },
                plugins: { ...baseOptions().plugins, tooltip: { callbacks: { label: (ctx) => `${ctx.dataset.label}: ${ctx.parsed.x}` } } },
            },
        });
    }

    const rateCanvas = root.querySelector?.('#dashboard-chart-collection-rate') ?? document.getElementById('dashboard-chart-collection-rate');
    const rateEmpty = root.querySelector?.('#dashboard-chart-collection-rate-empty') ?? document.getElementById('dashboard-chart-collection-rate-empty');
    const hasRentBills = rentCharges.some((value) => Number(value) > 0);
    if (rateCanvas instanceof HTMLCanvasElement) rateCanvas.classList.toggle('hidden', !hasRentBills);
    if (rateEmpty instanceof HTMLElement) rateEmpty.classList.toggle('hidden', hasRentBills);
    if (rateCanvas?.getContext && hasRentBills) {
        new Chart(rateCanvas.getContext('2d'), {
            type: 'line',
            data: { labels, datasets: [lineDataset('Collected against billed rent', collectionRate, colors.collection)] },
            options: {
                ...baseOptions(),
                scales: { ...baseOptions().scales, y: { beginAtZero: true, max: 100, ticks: { callback: (value) => `${value}%` } } },
                plugins: { ...baseOptions().plugins, tooltip: { callbacks: { label: (ctx) => `${ctx.dataset.label}: ${ctx.parsed.y}%` } } },
            },
        });
    }
}

export function bootPropertyDashboard(scope = document) {
    const host = findHeavyMetricsHost(scope);
    if (host instanceof HTMLElement) {
        if (host.dataset.loaded !== '1' && host.dataset.loading !== '1') {
            loadHeavyDashboardMetrics(host);
        }
    }
    initPropertyDashboardCharts(scope);
}

document.addEventListener('click', (event) => {
    const retryBtn = event.target?.closest?.('[data-property-dashboard-metrics-retry]');
    if (!(retryBtn instanceof HTMLButtonElement)) {
        return;
    }

    const host = retryBtn.closest('[data-property-heavy-metrics]');
    if (host instanceof HTMLElement) {
        event.preventDefault();
        host.dataset.loaded = '0';
        host.dataset.loading = '0';
        loadHeavyDashboardMetrics(host);
    }
}, true);

document.addEventListener('DOMContentLoaded', () => {
    bootPropertyDashboard(document);
});

document.addEventListener('turbo:load', () => {
    bootPropertyDashboard(document);
});

document.addEventListener('turbo:click', (event) => {
    if (shouldAbortHeavyMetricsForClick(event)) {
        cancelHeavyDashboardMetrics();
    }
}, true);

document.addEventListener('turbo:before-visit', () => {
    cancelHeavyDashboardMetrics();
});

document.addEventListener('turbo:frame-load', (e) => {
    if (!(e.target instanceof HTMLElement)) {
        return;
    }

    if (e.target.id === 'property-main') {
        bootPropertyDashboard(e.target);
    }
});
