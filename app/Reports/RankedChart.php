<?php

namespace App\Reports;

use App\Services\DashboardCharts;

/**
 * Ranked horizontal bars for a report (one series): the web partial (partials.charts.ranked) and the matching
 * portable chart for the app come from one call, so both show the same ranking.
 */
class RankedChart
{
    /** Bars shown; the rest are counted in a note under the chart, never folded into a made-up bar. */
    public const MAX_BARS = 10;

    /**
     * flag: '' | 'bad' (red badge) | 'warn' (amber badge); a flag is always shown with its text from $flagText.
     *
     * @param  list<array{label: string, sub?: string, value: float|int|string, url?: ?string, flag?: ?string, tip?: list<array{0: string, 1: string}>}>  $items
     * @param  string  $format  money | percent | qty | count
     * @param  float|null  $ref  dashed reference line (e.g. 100 for "100% of budget")
     * @param  array{bad?: string, warn?: string}  $flagText
     * @param  bool  $ascending  lowest first (e.g. on-time delivery, where the worst matter most)
     * @return array{web: array{view: string, data: array<string, mixed>}, app: array<string, mixed>}|null null when there is nothing to chart
     */
    public static function make(string $key, string $title, string $subtitle, array $items, string $format, ?float $ref = null,
        array $flagText = [], bool $ascending = false, string $refLabel = ''): ?array
    {
        // Zero is a real result when the lowest come first (0% on time); otherwise a zero bar says nothing.
        $items = array_values(array_filter($items, fn ($i) => is_numeric($i['value']) && ((float) $i['value'] > 0 || ($ascending && (float) $i['value'] === 0.0))));
        if (! $items) {
            return null;
        }
        usort($items, fn ($a, $b) => $ascending ? (float) $a['value'] <=> (float) $b['value'] : (float) $b['value'] <=> (float) $a['value']);
        $shown = array_slice($items, 0, self::MAX_BARS);
        $hidden = count($items) - count($shown);

        $top = max(1.0, ...array_map(fn ($i) => (float) $i['value'], $shown));
        $axis = self::niceMax(max($top, $ref ?? 0));
        if ($format === 'percent') {
            $axis = (float) min(150, max(100, ceil($top / 25) * 25));
        }
        $display = fn ($v) => match ($format) {
            'money' => ugx($v),
            'percent' => rtrim(rtrim(number_format((float) $v, 1), '0'), '.').'%',
            'qty' => qty($v),
            default => number_format((float) $v),
        };

        $rows = array_map(fn ($i) => [
            'label' => $i['label'], 'sub' => $i['sub'] ?? '', 'url' => $i['url'] ?? null, 'flag' => $i['flag'] ?? '',
            'display' => $display($i['value']), 'width' => round(min((float) $i['value'], $axis) / $axis * 100, 2),
            'clipped' => (float) $i['value'] > $axis, 'tip' => $i['tip'] ?? [],
        ], $shown);

        $ticks = [];
        for ($t = 0; $t <= 4; $t++) {
            $ticks[] = ['at' => $t * 25, 'label' => DashboardCharts::compact($axis * $t / 4)];
        }
        if ($format === 'percent') {
            $step = $axis > 100 ? 50 : 25;
            $ticks = array_map(fn ($t) => ['at' => round($t / $axis * 100, 2), 'label' => $t.'%'], range(0, (int) $axis, $step));
        }
        $more = $hidden ? $hidden.' more '.($hidden === 1 ? 'row is' : 'rows are').' in the table below.' : '';

        return [
            'web' => ['view' => 'partials.charts.ranked', 'data' => ['chart' => [
                'key' => $key, 'title' => $title, 'subtitle' => $subtitle, 'rows' => $rows, 'ticks' => $ticks, 'more' => $more,
                'ref' => $ref === null ? null : round($ref / $axis * 100, 2), 'refLabel' => $refLabel, 'flagText' => $flagText + ['bad' => '', 'warn' => ''],
                'format' => $format,
            ]]],
            'app' => [
                'key' => $key, 'title' => $title, 'subtitle' => $subtitle.($hidden ? ' (top '.count($shown).')' : ''), 'type' => 'bar', 'format' => $format,
                'series' => array_map(fn ($i) => [
                    'label' => $i['label'],
                    'value' => $format === 'percent' ? round((float) $i['value'], 1) : (string) $i['value'],
                    'tone' => match ($i['flag'] ?? '') {
                        'bad' => 'bad', 'warn' => 'gold', default => 'navy'
                    },
                ], $shown),
            ],
        ];
    }

    /** 1, 2, 2.5 or 5 times a power of ten, at or above $v. */
    private static function niceMax(float $v): float
    {
        if ($v <= 0) {
            return 1;
        }
        $p = 10 ** floor(log10($v));
        foreach ([1, 2, 2.5, 5, 10] as $m) {
            if ($m * $p >= $v) {
                return $m * $p;
            }
        }

        return 10 * $p;
    }
}
