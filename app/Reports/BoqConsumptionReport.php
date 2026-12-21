<?php

namespace App\Reports;

use App\Services\ProjectCostService;
use Illuminate\Http\Request;

class BoqConsumptionReport extends Report
{
    public const KEY = 'boq';

    public const TITLE = 'Material consumption per BOQ line';

    public const DESCRIPTION = 'Materials used against each bill-of-quantities line.';

    public const ICON = 'fa-list-check';

    public const GROUP = 'finance';

    public const GATE = 'view-finance-reports';

    public const ROUTE = 'reports.boq';

    public function __construct(private ProjectCostService $costs) {}

    public function run(Request $request): ReportResult
    {
        $rows = [];
        foreach ($this->projects($request)->orderBy('code')->get() as $p) {
            foreach ($this->costs->boqConsumption($p) as $r) {
                $rows[] = [
                    $p->code, $r->boq->ref, $r->boq->description, $r->boq->costCode->code, (string) $r->boq->qty, $r->boq->unit,
                    (string) $r->boq->amount, $r->consumed_value, $r->pct === null ? '' : $r->pct.'%',
                ];
            }
        }
        $items = [];
        foreach ($rows as $r) {
            if ($r[8] !== '') {
                $pct = (float) rtrim($r[8], '%');
                $items[] = ['label' => $r[0].' '.$r[1], 'sub' => $r[2], 'value' => rtrim($r[8], '%'),
                    'flag' => $pct > 100 ? 'bad' : ($pct >= ProjectCostService::WARN_PCT ? 'warn' : ''),
                    'tip' => [['BOQ amount', ugx($r[6])], ['Materials used', ugx($r[7])]]];
            }
        }
        $chart = RankedChart::make('boq_used', 'Most used BOQ lines', 'Materials used as a share of each line\'s BOQ amount, highest first',
            $items, 'percent', ref: 100, refLabel: 'BOQ amount (100%)', flagText: ['bad' => 'Over BOQ', 'warn' => 'Near BOQ']);
        $amount = self::total($rows, 6);
        $used = self::total($rows, 7);

        return new ReportResult(self::TITLE, ['Project', 'Ref', 'Description', 'Cost code', 'BOQ qty', 'Unit', 'BOQ amount', 'Materials used (net)', 'Used'],
            $rows, numeric: [4, 6, 7], totals: [6, 7], filters: ['project'], money: [6, 7], titleCol: 2,
            chart: $chart['app'] ?? null, webChart: $chart['web'] ?? null,
            kpis: [
                self::kpi('lines', 'BOQ lines', count($rows), 'count', 'fa-list-check', 'navy'),
                self::kpi('amount', 'BOQ amount', $amount, 'money', 'fa-wallet'),
                self::kpi('used', 'Materials used', $used, 'money', 'fa-cubes', 'gold'),
                self::kpi('overall', 'Overall used', bccomp($amount, '0', 2) > 0 ? number_format((float) bcdiv(bcmul($used, '100', 2), $amount, 2), 1).'%' : '-', 'text', 'fa-percent'),
            ],
            card: ['title' => 2, 'subtitle' => 1, 'figures' => [6, 7, 8, 4]]);
    }
}
