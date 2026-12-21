<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\MaterialIssue;
use App\Models\StockReturn;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Data for the dashboard charts (drawn server-side in partials/charts, no chart library):
 *  - budget():  each project's actual and committed cost as a share of its own budget.
 *  - monthly(): project cost per month (materials issued net of returns, and cash expenses).
 * Same definitions as ProjectCostService, so the charts and the Budget vs cost table always agree.
 */
class DashboardCharts
{
    /** The bar axis never runs past this, so one big overrun does not squash every other project. */
    public const MAX_AXIS_PCT = 150;

    /**
     * @param  Collection<int, \stdClass>  $costRows  ProjectCostService::summary() rows
     * @return array{rows: list<array<string, mixed>>, axis: int, ticks: list<int>, no_budget: int}
     */
    public function budget(Collection $costRows): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = [];
        $noBudget = 0;
        foreach ($costRows as $c) {
            if (bccomp((string) $c->budget, '0', 2) <= 0) {
                $noBudget++;

                continue;
            }
            $actual = max(0.0, (float) $c->total / (float) $c->budget * 100);
            $committed = max(0.0, (float) $c->committed / (float) $c->budget * 100);
            $rows[] = [
                'project' => $c->project, 'flag' => $c->flag,
                'budget' => $c->budget, 'total' => $c->total, 'committed' => $c->committed, 'exposure' => $c->exposure,
                'actual_pct' => $actual, 'committed_pct' => $committed, 'exposure_pct' => $actual + $committed,
            ];
        }
        $rows = collect($rows)->sortByDesc('exposure_pct')->values()->all();
        $top = $rows ? $rows[0]['exposure_pct'] : 0;
        $axis = (int) min(self::MAX_AXIS_PCT, max(100, ceil($top / 25) * 25));
        foreach ($rows as &$r) {
            // Widths as a share of the axis; anything past the axis end is cut and keeps its real % in the label.
            $actualW = min($r['actual_pct'], $axis) / $axis * 100;
            $r['actual_w'] = round($actualW, 2);
            $r['committed_w'] = round(min($r['exposure_pct'], $axis) / $axis * 100 - $actualW, 2);
            $r['clipped'] = $r['exposure_pct'] > $axis;
        }
        unset($r);

        return ['rows' => $rows, 'axis' => $axis, 'ticks' => range(0, $axis, $axis > 100 ? 50 : 25), 'no_budget' => $noBudget];
    }

    /**
     * @param  Collection<int, mixed>  $projectIds
     * @return array{months: list<array<string, mixed>>, max: float, ticks: list<float>, total: string}
     */
    public function monthly(Collection $projectIds, int $months = 12, ?Carbon $now = null): array
    {
        $now ??= now();
        $start = $now->copy()->startOfMonth()->subMonths($months - 1);
        $ids = $projectIds->values()->all();
        $byMonth = fn ($rows, string $dateCol, string $valueCol) => collect($rows)
            ->groupBy(fn ($r) => Carbon::parse($r->{$dateCol})->format('Y-m'))
            ->map(fn ($g) => $g->reduce(fn ($sum, $r) => bcadd($sum, (string) $r->{$valueCol}, 2), '0'));

        // Grouped in PHP, not SQL, so the same code runs on MySQL/MariaDB and SQLite.
        $issued = $byMonth(MaterialIssue::whereIn('project_id', $ids)->where('issued_at', '>=', $start)->get(['issued_at', 'total_value']), 'issued_at', 'total_value');
        $returned = $byMonth(StockReturn::whereIn('project_id', $ids)->where('returned_at', '>=', $start)->get(['returned_at', 'total_value']), 'returned_at', 'total_value');
        $expenses = $byMonth(Expense::whereIn('project_id', $ids)->whereDate('incurred_on', '>=', $start->toDateString())->get(['incurred_on', 'amount']), 'incurred_on', 'amount');

        $list = [];
        $total = '0';
        for ($i = 0; $i < $months; $i++) {
            $m = $start->copy()->addMonths($i);
            $k = $m->format('Y-m');
            $mat = bcsub($issued[$k] ?? '0', $returned[$k] ?? '0', 2);
            $exp = $expenses[$k] ?? '0';
            $sum = bcadd($mat, $exp, 2);
            $total = bcadd($total, $sum, 2);
            $list[] = ['key' => $k, 'label' => $m->format('M'), 'long' => $m->format('F Y'), 'year' => $m->month === 1 || $i === 0 ? $m->format('Y') : null,
                'materials' => $mat, 'expenses' => $exp, 'total' => $sum, 'current' => $i === $months - 1];
        }
        $top = max(array_map(fn ($r) => max(0, (float) $r['materials']) + max(0, (float) $r['expenses']), $list) ?: [0]);
        [$max, $step] = self::niceScale($top);
        foreach ($list as &$r) {
            $r['materials_h'] = $max > 0 ? round(max(0, (float) $r['materials']) / $max * 100, 2) : 0;
            $r['expenses_h'] = $max > 0 ? round(max(0, (float) $r['expenses']) / $max * 100, 2) : 0;
        }
        unset($r);

        return ['months' => $list, 'max' => $max, 'ticks' => $max > 0 ? array_map(fn ($i) => $i * $step, range(0, (int) round($max / $step))) : [0], 'total' => $total];
    }

    /** A round axis top and step (1, 2, 2.5 or 5 × 10ⁿ) with four steps at most. */
    public static function niceScale(float $top): array
    {
        if ($top <= 0) {
            return [0, 1];
        }
        $raw = $top / 4;
        $mag = 10 ** floor(log10($raw));
        $step = 10 * $mag;
        foreach ([1, 2, 2.5, 5, 10] as $f) {
            if ($f * $mag >= $raw) {
                $step = $f * $mag;
                break;
            }
        }

        return [ceil($top / $step) * $step, $step];
    }

    /** 1,250 / 12.5K / 4.2M / 1.1B: for axis ticks and bar-end labels. */
    public static function compact(float|string $v): string
    {
        $v = (float) $v;
        $a = abs($v);
        [$div, $suffix] = match (true) {
            $a >= 1e9 => [1e9, 'B'], $a >= 1e6 => [1e6, 'M'], $a >= 1e4 => [1e3, 'K'], default => [1, ''],
        };
        if ($div === 1) {
            return number_format($v);
        }
        $n = $v / $div;
        $text = abs($n) < 100 ? rtrim(rtrim(number_format($n, 1), '0'), '.') : number_format($n);

        return $text.$suffix;
    }
}
