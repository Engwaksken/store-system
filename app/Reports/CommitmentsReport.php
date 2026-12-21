<?php

namespace App\Reports;

use App\Models\ExpenseClaim;
use App\Models\PurchaseOrder;
use Illuminate\Http\Request;

/** Open commitments: approved POs not fully received, and approved claims not yet paid. */
class CommitmentsReport extends Report
{
    public const KEY = 'commitments';

    public const TITLE = 'Open commitments';

    public const DESCRIPTION = 'Approved POs not yet received and approved claims not yet paid.';

    public const ICON = 'fa-file-signature';

    public const GROUP = 'procurement';

    public const GATE = 'view-finance-reports';

    public const ROUTE = 'reports.commitments';

    public function run(Request $request): ReportResult
    {
        $pos = PurchaseOrder::with('project', 'supplier', 'costCode', 'lines')->whereIn('status', PurchaseOrder::RECEIVABLE)->whereNotNull('project_id')
            ->tap(fn ($q) => $this->scopeProjects($q, $request, 'project_id'))->orderBy('id')->get()
            ->map(fn ($po) => [$po->project->code, 'Purchase order', $po->po_no, $po->supplier->name, ($po->cost_code_id ? $po->costCode->code : ''), $po->order_date->format('Y-m-d'), $po->openValue(),
                '_link' => $this->can($request, 'view-po', $po) ? route('pos.show', $po) : null,
                '_app' => $this->can($request, 'view-po', $po) ? '/purchasing/po/'.$po->id : null]);
        $claims = ExpenseClaim::with('project', 'claimant', 'costCode')->where('status', 'approved')
            ->tap(fn ($q) => $this->scopeProjects($q, $request, 'project_id'))->orderBy('id')->get()
            ->map(fn ($c) => [$c->project->code, 'Approved claim', $c->claim_no, $c->claimant->name, ($c->cost_code_id ? $c->costCode->code : ''), $c->incurred_on->format('Y-m-d'), (string) $c->amount,
                '_link' => $this->can($request, 'view-claim', $c) ? route('claims.show', $c) : null,
                '_app' => $this->can($request, 'view-claim', $c) ? '/claims/'.$c->id : null]);
        $rows = $pos->concat($claims)->sortBy(fn ($r) => $r[0])->values();
        $chart = RankedChart::make('commitments_by_project', 'Open commitments by project', 'Open purchase orders and approved claims not yet paid, highest first', self::sumBy($rows, 0, 6), 'money');

        return new ReportResult(self::TITLE, ['Project', 'Type', 'Document', 'Supplier / claimant', 'Cost code', 'Date', 'Open value ('.currency().')'],
            $rows, numeric: [6], totals: [6], filters: ['project'], money: [6], titleCol: 2,
            chart: $chart['app'] ?? null, webChart: $chart['web'] ?? null,
            kpis: [
                self::kpi('documents', 'Open documents', $rows->count(), 'count', 'fa-file-lines', 'navy'),
                self::kpi('pos', 'Open POs', self::total($rows->filter(fn ($r) => $r[1] === 'Purchase order'), 6), 'money', 'fa-cart-shopping'),
                self::kpi('claims', 'Approved claims', self::total($rows->filter(fn ($r) => $r[1] === 'Approved claim'), 6), 'money', 'fa-receipt', 'gold'),
                self::kpi('total', 'Total committed', self::total($rows, 6), 'money', 'fa-file-signature', 'navy'),
            ],
            card: ['title' => 2, 'subtitle' => 3, 'status' => 1, 'figures' => [6, 0, 5]]);
    }
}
