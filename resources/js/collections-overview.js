import Chart from 'chart.js/auto';

const COLORS = ['#0f9f6e', '#0ea5e9', '#f59e0b', '#8b5cf6', '#f43f5e', '#14b8a6', '#64748b', '#e879f9'];

function canvas(root, id) {
    return root.querySelector?.(`#${id}`) ?? document.getElementById(id);
}

function setChartVisibility(root, id, hasData) {
    const chartCanvas = canvas(root, id);
    const emptyState = canvas(root, `${id.replace('-chart', '')}-empty`);
    if (chartCanvas instanceof HTMLCanvasElement) chartCanvas.classList.toggle('hidden', !hasData);
    if (emptyState instanceof HTMLElement) emptyState.classList.toggle('hidden', hasData);
    return chartCanvas;
}

function parseChartData(holder) {
    try {
        return {
            labels: JSON.parse(holder.dataset.labels || '[]'),
            billed: JSON.parse(holder.dataset.billed || '[]').map((value) => Number(value) || 0),
            collected: JSON.parse(holder.dataset.collected || '[]').map((value) => Number(value) || 0),
        };
    } catch {
        return { labels: [], billed: [], collected: [] };
    }
}

function initCollectionsOverviewCharts(root = document) {
    const holder = root.querySelector?.('#collections-overview-chart-data')
        ?? document.getElementById('collections-overview-chart-data');
    if (!holder) return;

    const { labels, billed, collected } = parseChartData(holder);
    const billedCollectedCanvas = setChartVisibility(root, 'collections-billed-collected-chart', labels.length > 0 && [...billed, ...collected].some((amount) => amount > 0));
    const chargeMixCanvas = setChartVisibility(root, 'collections-charge-mix-chart', labels.length > 0 && billed.some((amount) => amount > 0));

    for (const chartCanvas of [billedCollectedCanvas, chargeMixCanvas]) {
        const existing = chartCanvas instanceof HTMLCanvasElement ? Chart.getChart(chartCanvas) : null;
        existing?.destroy();
    }

    const textColor = document.documentElement.classList.contains('dark') ? '#cbd5e1' : '#475569';
    const gridColor = document.documentElement.classList.contains('dark') ? '#334155' : '#e2e8f0';

    if (billedCollectedCanvas?.getContext && !billedCollectedCanvas.classList.contains('hidden')) {
        new Chart(billedCollectedCanvas.getContext('2d'), {
            type: 'bar',
            data: {
                labels,
                datasets: [
                    { label: 'Billed', data: billed, backgroundColor: '#0f9f6e', borderRadius: 5, maxBarThickness: 28 },
                    { label: 'Collected', data: collected, backgroundColor: '#0ea5e9', borderRadius: 5, maxBarThickness: 28 },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { display: false },
                    tooltip: { callbacks: { label: (context) => `${context.dataset.label}: KES ${Number(context.parsed.y || 0).toLocaleString(undefined, { maximumFractionDigits: 2 })}` } },
                },
                scales: {
                    x: { grid: { display: false }, ticks: { color: textColor } },
                    y: {
                        beginAtZero: true,
                        grid: { color: gridColor },
                        ticks: {
                            color: textColor,
                            callback(value) {
                                const amount = Number(value);
                                if (amount >= 1_000_000) return `KES ${(amount / 1_000_000).toFixed(1)}m`;
                                if (amount >= 1_000) return `KES ${(amount / 1_000).toFixed(0)}k`;
                                return `KES ${amount}`;
                            },
                        },
                    },
                },
            },
        });
    }

    if (chargeMixCanvas?.getContext && !chargeMixCanvas.classList.contains('hidden')) {
        new Chart(chargeMixCanvas.getContext('2d'), {
            type: 'doughnut',
            data: {
                labels,
                datasets: [{ data: billed, backgroundColor: labels.map((_, index) => COLORS[index % COLORS.length]), borderColor: document.documentElement.classList.contains('dark') ? '#1f2937' : '#fff', borderWidth: 3, hoverOffset: 6 }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '66%',
                plugins: {
                    legend: { position: 'bottom', labels: { color: textColor, boxWidth: 10, boxHeight: 10, padding: 14, usePointStyle: true } },
                    tooltip: { callbacks: { label: (context) => `${context.label}: KES ${Number(context.parsed || 0).toLocaleString(undefined, { maximumFractionDigits: 2 })}` } },
                },
            },
        });
    }
}

document.addEventListener('DOMContentLoaded', () => initCollectionsOverviewCharts(document));
document.addEventListener('turbo:load', () => initCollectionsOverviewCharts(document));
document.addEventListener('turbo:frame-load', (event) => {
    if (event.target instanceof HTMLElement) initCollectionsOverviewCharts(event.target);
});
