<?php

namespace App\Support;

/**
 * Builds Chart.js configs for resources/js/charts.js (decision OQ10 = A).
 * Pages pass the result to <canvas data-chart="{{ json_encode($config) }}">.
 *
 * Colours: a fixed categorical order (checked for colour-blind separation). A series keeps its
 * colour by its position in a fixed list (e.g. locations by id), never by rank, so filtering
 * does not repaint the others. Every chart has a table with the same numbers next to it.
 */
class Charts
{
    public const COLORS = ['#257de0', '#f47230', '#00b894', '#f2a600'];

    private const GRID = '#e9ecef';
    private const TEXT = '#6c757d';

    public static function color(int $slot): string
    {
        return self::COLORS[$slot % count(self::COLORS)];
    }

    /**
     * Line chart over time (one line per series).
     *
     * @param  array<int, string>  $labels
     * @param  array<int, array{label: string, data: array<int, float|int>, slot: int}>  $series
     */
    public static function line(array $labels, array $series, string $yLabel): array
    {
        return [
            'type' => 'line',
            'data' => [
                'labels' => $labels,
                'datasets' => array_map(fn ($s) => [
                    'label' => $s['label'],
                    'data' => $s['data'],
                    'borderColor' => self::color($s['slot']),
                    'backgroundColor' => self::color($s['slot']),
                    'borderWidth' => 2,
                    'pointRadius' => 0,
                    'pointHoverRadius' => 4,
                    'tension' => 0.25,
                ], $series),
            ],
            'options' => self::options($yLabel, stacked: false, legend: count($series) > 1) + [
                'interaction' => ['mode' => 'index', 'intersect' => false],
            ],
        ];
    }

    /**
     * Bar chart (one bar group per label). Stacked bars show parts of one total.
     *
     * @param  array<int, string>  $labels
     * @param  array<int, array{label: string, data: array<int, float|int>, slot: int}>  $series
     */
    public static function bar(array $labels, array $series, string $yLabel, bool $stacked = false): array
    {
        return [
            'type' => 'bar',
            'data' => [
                'labels' => $labels,
                'datasets' => array_map(fn ($s) => [
                    'label' => $s['label'],
                    'data' => $s['data'],
                    'backgroundColor' => self::color($s['slot']),
                    'borderColor' => '#ffffff',   // 2px surface gap between adjacent fills
                    'borderWidth' => 2,
                    'borderRadius' => 4,
                    'maxBarThickness' => 40,
                ], $series),
            ],
            'options' => self::options($yLabel, $stacked, legend: count($series) > 1),
        ];
    }

    private static function options(string $yLabel, bool $stacked, bool $legend): array
    {
        return [
            'responsive' => true,
            'plugins' => [
                'legend' => ['display' => $legend, 'position' => 'bottom', 'labels' => ['color' => self::TEXT, 'boxWidth' => 12]],
            ],
            'scales' => [
                'x' => ['stacked' => $stacked, 'grid' => ['display' => false], 'ticks' => ['color' => self::TEXT, 'maxRotation' => 0, 'autoSkip' => true]],
                'y' => [
                    'stacked' => $stacked,
                    'beginAtZero' => true,
                    'grid' => ['color' => self::GRID],
                    'ticks' => ['color' => self::TEXT, 'precision' => 0],
                    'title' => ['display' => true, 'text' => $yLabel, 'color' => self::TEXT],
                ],
            ],
        ];
    }
}
