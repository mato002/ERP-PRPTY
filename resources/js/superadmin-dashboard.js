const chartInstances = new Set();

function readValues(canvas, attribute) {
    try {
        const value = JSON.parse(canvas.dataset[attribute] || '[]');
        return Array.isArray(value) ? value : [];
    } catch {
        return [];
    }
}

export function initSuperAdminDashboardCharts(Chart) {
    if (!Chart) return;

    for (const chart of chartInstances) {
        if (!chart.canvas.isConnected) {
            chart.destroy();
            chartInstances.delete(chart);
        }
    }

    document.querySelectorAll('canvas[data-superadmin-chart]').forEach((canvas) => {
        if (Chart.getChart(canvas)) return;

        const labels = readValues(canvas, 'chartLabels');
        const values = readValues(canvas, 'chartValues').map((value) => Number(value) || 0);
        const kind = canvas.dataset.superadminChart;
        const currency = (value) => `KSh ${Number(value).toLocaleString('en-KE', { minimumFractionDigits: 0, maximumFractionDigits: 0 })}`;
        let chart;

        if (kind === 'collections') {
            chart = new Chart(canvas, {
                type: 'line',
                data: { labels, datasets: [{ label: 'Collections', data: values, borderColor: '#059669', backgroundColor: 'rgba(16, 185, 129, .14)', pointBackgroundColor: '#047857', pointRadius: 4, pointHoverRadius: 6, borderWidth: 3, fill: true, tension: .35 }] },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: { intersect: false, mode: 'index' },
                    plugins: { legend: { display: false }, tooltip: { callbacks: { label: (context) => currency(context.raw) } } },
                    scales: {
                        y: { beginAtZero: true, grid: { color: '#eef2f7' }, ticks: { callback: (value) => currency(value), maxTicksLimit: 5 } },
                        x: { grid: { display: false } },
                    },
                },
            });
        } else if (kind === 'plans') {
            chart = new Chart(canvas, {
                type: 'doughnut',
                data: { labels, datasets: [{ data: values, backgroundColor: ['#059669', '#4f46e5', '#0891b2', '#d97706', '#db2777', '#64748b'], borderColor: '#fff', borderWidth: 3, hoverOffset: 7 }] },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '66%',
                    plugins: { legend: { position: 'bottom', labels: { usePointStyle: true, pointStyle: 'circle', padding: 16 } }, tooltip: { callbacks: { label: (context) => `${context.label}: ${context.raw} subscription(s)` } } },
                },
            });
        } else if (kind === 'growth') {
            chart = new Chart(canvas, {
                type: 'bar',
                data: { labels, datasets: [{ label: 'New agents', data: values, backgroundColor: '#6366f1', hoverBackgroundColor: '#4f46e5', borderRadius: 7, maxBarThickness: 52 }] },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { display: false }, tooltip: { callbacks: { label: (context) => `${context.raw} new agent(s)` } } },
                    scales: { y: { beginAtZero: true, ticks: { precision: 0, stepSize: 1 }, grid: { color: '#eef2f7' } }, x: { grid: { display: false } } },
                },
            });
        }

        if (chart) chartInstances.add(chart);
    });
}
