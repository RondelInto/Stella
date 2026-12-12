/**
 * Charts for the Sales Analysis pages (module 8, decision AN8).
 * Chart.js is bundled by Vite (no outside CDN) and loaded only on pages that need it:
 *   @vite('resources/js/charts.js')
 *
 * A page draws a chart with a <canvas> whose data-chart attribute holds a Chart.js config as JSON:
 *   <canvas data-chart="{{ json_encode($config) }}"></canvas>
 * Points may carry a "name" (e.g. the product) that is shown in the tooltip.
 */
import Chart from 'chart.js/auto';

const charts = new Map();

/**
 * Axis text, grid lines and the gap between bars follow the current theme (light/dark), using the
 * --sc-chart-* tokens in app.css. Series colours from the server are left as they are.
 */
function applyTheme(config) {
    const css = getComputedStyle(document.documentElement);
    const text = css.getPropertyValue('--sc-chart-text').trim();
    const grid = css.getPropertyValue('--sc-chart-grid').trim();
    const surface = css.getPropertyValue('--sc-surface').trim();
    if (!text) return;

    const legendLabels = config.options?.plugins?.legend?.labels;
    if (legendLabels) legendLabels.color = text;

    Object.values(config.options?.scales ?? {}).forEach((scale) => {
        scale.ticks = { ...scale.ticks, color: text };
        if (scale.title) scale.title.color = text;
        if (scale.grid && scale.grid.display !== false) scale.grid.color = grid;
    });

    const dark = document.documentElement.getAttribute('data-bs-theme') === 'dark';

    (config.data?.datasets ?? []).forEach((dataset) => {
        if (typeof dataset.borderColor === 'string' && dataset.borderColor.toLowerCase() === '#ffffff') {
            dataset.borderColor = surface;
        }
        if (!dark) return;

        // Dark mode uses the dark palette; each series keeps its slot, so a branch keeps its colour.
        ['borderColor', 'backgroundColor'].forEach((key) => {
            const mapped = DARK_SERIES[String(dataset[key]).toLowerCase()];
            if (mapped) dataset[key] = mapped;
        });
        // Line charts get a faint fill under each line.
        if (config.type === 'line' && typeof dataset.borderColor === 'string' && dataset.borderColor.startsWith('#')) {
            dataset.fill = 'origin';
            dataset.backgroundColor = `${dataset.borderColor}14`;
        }
    });

    if (dark) {
        config.options ??= {};
        config.options.plugins ??= {};
        config.options.plugins.tooltip = {
            ...config.options.plugins.tooltip,
            backgroundColor: css.getPropertyValue('--sc-surface-2').trim(),
            borderColor: css.getPropertyValue('--sc-border').trim(),
            borderWidth: 1,
            titleColor: css.getPropertyValue('--sc-text-strong').trim(),
            bodyColor: css.getPropertyValue('--sc-text').trim(),
        };
    }
}

/** Server series colours (app/Support/Charts::COLORS) and their dark-mode versions. */
const DARK_SERIES = {
    '#257de0': '#22c55e', // emerald
    '#f47230': '#f97316', // orange
    '#00b894': '#14b8a6', // teal
    '#f2a600': '#eab308', // amber
};

function draw(canvas) {
    const config = JSON.parse(canvas.dataset.chart);
    applyTheme(config);

    config.options ??= {};
    config.options.maintainAspectRatio = false;
    config.options.plugins ??= {};
    config.options.plugins.tooltip ??= {};
    config.options.plugins.tooltip.callbacks = {
        label(context) {
            const raw = context.raw ?? {};
            if (raw.name !== undefined) {
                return `${raw.name}: ${context.dataset.xLabel ?? 'x'} ${raw.x}, ${context.dataset.yLabel ?? 'y'} ${raw.y}`;
            }
            return `${context.dataset.label}: ${context.formattedValue}`;
        },
    };

    charts.get(canvas)?.destroy();
    charts.set(canvas, new Chart(canvas, config));
}

// Redraw with the new colours when the user switches between light and dark.
document.addEventListener('sc:themechange', () => {
    charts.forEach((chart, canvas) => draw(canvas));
});

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('canvas[data-chart]').forEach(draw);

    // A <select data-chart-switch="#canvasId"> whose options carry data-chart configs swaps the chart shown.
    document.querySelectorAll('select[data-chart-switch]').forEach((select) => {
        const canvas = document.querySelector(select.dataset.chartSwitch);
        select.addEventListener('change', () => {
            canvas.dataset.chart = select.selectedOptions[0].dataset.chart;
            draw(canvas);
        });
    });
});
