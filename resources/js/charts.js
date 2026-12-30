import {
    Chart,
    BarController,
    BarElement,
    LineController,
    LineElement,
    PointElement,
    CategoryScale,
    LinearScale,
    Filler,
    Tooltip,
} from 'chart.js';

Chart.register(
    BarController, BarElement,
    LineController, LineElement, PointElement,
    CategoryScale, LinearScale, Filler, Tooltip,
);

const GOLD = '#c9a153';
const GRID = 'rgba(255,255,255,.06)';
const TICK = '#9a9ab0';

Chart.defaults.color = TICK;
Chart.defaults.font.family = "'Cairo', sans-serif";

const instances = new WeakMap();

const minutes = (seconds) => Math.round(seconds / 60);

function readJson(el, attr, fallback) {
    try {
        return JSON.parse(el.dataset[attr]);
    } catch (e) {
        return fallback;
    }
}

function buildHours(canvas) {
    const values = readJson(canvas, 'values', []).map(minutes);
    const labels = values.map((_, h) => `${String(h).padStart(2, '0')}`);

    return {
        type: 'bar',
        data: {
            labels,
            datasets: [{
                data: values,
                backgroundColor: GOLD,
                borderRadius: 4,
                maxBarThickness: 14,
            }],
        },
        options: {
            responsive: true,
            plugins: { legend: { display: false } },
            scales: {
                x: { grid: { display: false }, ticks: { autoSkip: true, maxRotation: 0 } },
                y: { grid: { color: GRID }, beginAtZero: true, ticks: { precision: 0 } },
            },
        },
    };
}

function buildTrend(canvas) {
    const labels = readJson(canvas, 'labels', []);
    const values = readJson(canvas, 'values', []).map(minutes);

    return {
        type: 'line',
        data: {
            labels,
            datasets: [{
                data: values,
                borderColor: GOLD,
                backgroundColor: 'rgba(201,161,83,.14)',
                fill: true,
                tension: 0.35,
                pointRadius: 0,
                borderWidth: 2,
            }],
        },
        options: {
            responsive: true,
            plugins: { legend: { display: false } },
            scales: {
                x: { grid: { display: false }, ticks: { autoSkip: true, maxTicksLimit: 6, maxRotation: 0 } },
                y: { grid: { color: GRID }, beginAtZero: true, ticks: { precision: 0 } },
            },
        },
    };
}

// Visits over time on the admin's light surface: everyone who came, and those who listened.
function buildVisits(canvas) {
    const { labels, series, unit = '#' } = readJson(canvas, 'values', { labels: [], series: [] });
    const measured = (value) => unit.replace('#', value.toLocaleString('en'));
    const rtl = document.documentElement.dir === 'rtl';
    const font = { family: "'IBM Plex Sans Arabic', system-ui, sans-serif", size: 11 };

    return {
        type: 'line',
        data: {
            labels,
            datasets: series.map(({ label, color, values }) => ({
                label,
                data: values,
                borderColor: color,
                backgroundColor: `${color}1a`,
                fill: unit === '#',
                cubicInterpolationMode: 'monotone',
                spanGaps: true,
                borderWidth: 2,
                pointRadius: values.filter((value) => value !== null).length < 2 ? 4 : 0,
                pointHoverRadius: 5,
                pointBackgroundColor: color,
                pointBorderColor: '#fff',
                pointBorderWidth: 2,
            })),
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { intersect: false, mode: 'index' },
            plugins: {
                legend: { display: false },
                tooltip: {
                    rtl,
                    textDirection: rtl ? 'rtl' : 'ltr',
                    backgroundColor: '#fff',
                    titleColor: '#66726b',
                    bodyColor: '#141a16',
                    borderColor: '#e6e9e3',
                    borderWidth: 1,
                    padding: 10,
                    cornerRadius: 8,
                    titleFont: font,
                    bodyFont: { ...font, size: 13, weight: 600 },
                    boxWidth: 12,
                    boxHeight: 2,
                    callbacks: { label: ({ dataset, parsed }) => `${dataset.label}: ${measured(parsed.y)}` },
                },
            },
            scales: {
                x: { reverse: rtl, grid: { display: false }, border: { color: '#e6e9e3' }, ticks: { color: '#66726b', font, autoSkip: true, maxTicksLimit: 10, maxRotation: 0 } },
                y: { position: rtl ? 'right' : 'left', beginAtZero: true, grid: { color: '#f0f2ec' }, border: { display: false }, ticks: { color: '#66726b', font, precision: unit === '#' ? 0 : undefined, maxTicksLimit: 6, callback: measured } },
            },
        },
    };
}

const builders = { hours: buildHours, trend: buildTrend, visits: buildVisits };

function drawChart(canvas) {
    instances.get(canvas)?.destroy();
    instances.set(canvas, new Chart(canvas, (builders[canvas.dataset.chart] ?? buildTrend)(canvas)));
}

// For charts that Livewire puts on the page after it has loaded.
window.drawChart = drawChart;

function initCharts() {
    document.querySelectorAll('canvas[data-chart]').forEach(drawChart);
}

document.addEventListener('DOMContentLoaded', initCharts);
document.addEventListener('livewire:navigated', initCharts);
