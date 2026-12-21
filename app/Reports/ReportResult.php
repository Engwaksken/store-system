<?php

namespace App\Reports;

use Illuminate\Support\Collection;

/**
 * One run of a report: the table, its totals, headline figures and chart. The web page, the Excel / PDF / CSV
 * exports and the mobile API all read the same object, so the figures cannot disagree.
 */
class ReportResult
{
    /** Headers shown as badges, and percentage headers shown with a bar (screen and app only). */
    public const BADGE_COLUMNS = ['Status', 'Flag', 'Rating'];

    public const PERCENT_COLUMNS = ['Used', 'Actual+committed'];

    /** @var Collection<int, list<mixed>> */
    public Collection $rows;

    /** @var array<int, string> column index => decimal total */
    public array $sum = [];

    /** @var list<int> */
    public array $percent;

    /** @var array<int, string> row index => URL of the record the row is about (screen only, never exported) */
    public array $links = [];

    /** @var array<int, string> row index => the record's screen in the app, e.g. /item/5 (never exported) */
    public array $appLinks = [];

    /** @var list<int> */
    public array $badge;

    /**
     * @param  list<string>  $headers
     * @param  iterable<int, array<int|string, mixed>>  $rows  each row may carry a "_link" (see $links)
     * @param  list<int>  $numeric  right-aligned number columns (quantities unless also in $money)
     * @param  list<int>  $totals  columns summed into the footer
     * @param  list<string>  $filters  filter fields offered: project, store, item, type, dates
     * @param  list<int>  $money
     * @param  list<array{key: string, label: string, value: mixed, format: string, tone: string, icon: string}>|null  $kpis  headline figures (format: money | count | text); null = the web's generic ones
     * @param  array<string, mixed>|null  $chart  portable chart for the app: key, title, subtitle, type (bar|column|donut), format, series[label, value, tone]
     * @param  array{view: string, data: array<string, mixed>}|null  $webChart  richer chart partial for the web page
     * @param  array{title: int, subtitle?: int, badge?: int, status?: int, figures: list<int>}|null  $card  how the app shows a row as a card (column indexes)
     * @param  int  $titleCol  the column that names the row: the card title on a phone, and the link to the record
     */
    public function __construct(
        public string $title,
        public array $headers,
        iterable $rows,
        public array $numeric = [],
        public array $totals = [],
        public array $filters = [],
        public ?string $note = null,
        public array $money = [],
        public ?array $kpis = null,
        public ?array $chart = null,
        public ?array $webChart = null,
        public ?array $card = null,
        public int $titleCol = 0,
    ) {
        // A row may carry '_link' (web page of its record) and '_app' (its screen in the app). Both are lifted out,
        // so exports and the row data never carry them.
        $this->rows = collect($rows)->values()->map(function ($r, $i) {
            foreach (['_link' => 'links', '_app' => 'appLinks'] as $key => $into) {
                if (array_key_exists($key, $r)) {
                    if ($r[$key]) {
                        $this->{$into}[$i] = $r[$key];
                    }
                    unset($r[$key]);
                }
            }

            return array_values($r);
        });
        if ($card !== null) {
            $this->titleCol = $card['title'];
        }
        foreach ($totals as $i) {
            $this->sum[$i] = $this->rows->reduce(fn ($c, $r) => bcadd($c, (string) ($r[$i] ?: '0'), 2), '0');
        }
        $this->percent = array_keys(array_intersect($headers, self::PERCENT_COLUMNS));
        $this->badge = array_keys(array_intersect($headers, self::BADGE_COLUMNS));
    }

    /** text | money | qty | percent | badge, per column. */
    public function kind(int $i): string
    {
        return match (true) {
            in_array($i, $this->money, true) => 'money',
            in_array($i, $this->numeric, true) => 'qty',
            in_array($i, $this->percent, true) => 'percent',
            in_array($i, $this->badge, true) => 'badge',
            default => 'text',
        };
    }

    /**
     * Web stat cards ([label, value, icon, tone]) from the structured figures.
     *
     * @return list<array{0: string, 1: string, 2: string, 3: string}>
     */
    public function webKpis(): array
    {
        return array_map(fn ($k) => [
            $k['label'].($k['format'] === 'money' ? ' ('.currency().')' : ''),
            match ($k['format']) {
                'money' => ugx($k['value']),
                'count' => number_format((float) $k['value']),
                default => (string) $k['value'],
            },
            $k['icon'], $k['tone'],
        ], $this->kpis ?? []);
    }

    /** JSON for the app. Money stays a decimal string, percentages become numbers. @return array<string, mixed> */
    public function toApi(): array
    {
        $kinds = array_map(fn ($i) => $this->kind($i), array_keys($this->headers));

        return [
            'title' => $this->title,
            'note' => $this->note,
            'columns' => array_map(fn ($h, $i) => ['label' => $h, 'kind' => $kinds[$i]], $this->headers, array_keys($this->headers)),
            'rows' => $this->rows->map(fn ($r) => array_map(fn ($v, $i) => match ($kinds[$i]) {
                'percent' => $v === '' || $v === null ? null : (float) rtrim((string) $v, '%'),
                'money', 'qty' => $v === '' || $v === null ? null : (string) $v,
                default => (string) $v,
            }, $r, array_keys($r)))->all(),
            'totals' => (object) $this->sum,
            'links' => (object) $this->appLinks,
            'kpis' => $this->kpis ?? [],
            'chart' => $this->chart,
            'card' => $this->card,
            'filters' => $this->filters,
        ];
    }
}
