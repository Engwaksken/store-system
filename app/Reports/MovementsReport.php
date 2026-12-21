<?php

namespace App\Reports;

use App\Models\StockMovement;
use Illuminate\Http\Request;

class MovementsReport extends Report
{
    public const KEY = 'movements';

    public const TITLE = 'Stock movement ledger';

    public const DESCRIPTION = 'Every receipt, issue, transfer and adjustment, with the running store balance.';

    public const ICON = 'fa-right-left';

    public const GROUP = 'stock';

    public const GATE = 'view-stock-ledger';

    public const ROUTE = 'reports.movements';

    public function run(Request $request): ReportResult
    {
        $showCost = $this->can($request, 'view-stock-value');
        $format = $request->query('format');
        // Screens show the latest movements; exports go further, PDF least (dompdf is memory-hungry).
        $limit = match ($format) {
            'csv', 'xlsx' => 5000, 'pdf' => 500, default => 1000
        };
        $q = StockMovement::with('item:id,sku,name', 'project:id,code', 'actor:id,name', 'store:id,code')
            ->when($request->filled('store_id'), fn ($q) => $q->where('store_id', $request->integer('store_id')))
            ->when($request->filled('item_id'), fn ($q) => $q->where('item_id', $request->integer('item_id')))
            ->when($request->filled('project_id'), fn ($q) => $q->where('project_id', $request->integer('project_id')))
            ->when($request->filled('type'), fn ($q) => $q->where('movement_type', $request->type))
            ->tap(fn ($q) => $this->dateRange($q, $request, 'created_at'));
        $total = (clone $q)->count();
        $link = $this->can($request, 'view-stock');
        // Latest $limit movements, listed oldest first so the running balance reads downwards.
        $rows = $q->orderByDesc('id')->limit($limit)->get()->reverse()->map(function ($m) use ($showCost, $link) {
            $row = [
                local_time($m->created_at, 'Y-m-d H:i'), $m->store->code, $m->item->sku, $m->item->name,
                $m->movement_type, (string) $m->qty_delta, (string) $m->balance_after,
            ];
            if ($showCost) {
                $row[] = (string) $m->unit_cost;
            }

            return [...$row, $m->project_id ? $m->project->code : '', strtoupper(str_replace('_', ' ', (string) $m->source_type)).' #'.$m->source_id, $m->actor->name,
                '_link' => $link ? route('items.show', $m->item_id) : null, '_app' => $link ? '/item/'.$m->item_id : null];
        });
        $headers = ['Date', 'Store', 'SKU', 'Item', 'Type', 'Qty change', 'Store balance after'];
        if ($showCost) {
            $headers[] = 'Unit cost';
        }
        array_push($headers, 'Project', 'Source', 'By');
        $note = $total > $limit
            ? 'Showing the latest '.number_format($limit).' of '.number_format($total).' movements. Narrow the period, store or item'
                .($format === 'pdf' ? ', or download Excel / CSV for up to 5,000 rows.' : ' to see older ones.')
            : null;
        $project = $showCost ? 8 : 7;

        return new ReportResult(self::TITLE, $headers, $rows, numeric: $showCost ? [5, 6, 7] : [5, 6], filters: ['store', 'item', 'project', 'type', 'dates'],
            money: $showCost ? [7] : [], note: $note, titleCol: 3,
            kpis: [
                self::kpi('movements', 'Movements', $rows->count(), 'count', 'fa-right-left', 'navy'),
                self::kpi('items', 'Items moved', $rows->pluck(2)->unique()->count(), 'count', 'fa-cubes'),
                self::kpi('stores', 'Stores', $rows->pluck(1)->unique()->count(), 'count', 'fa-warehouse', 'gold'),
            ],
            card: ['title' => 3, 'subtitle' => 0, 'status' => 4, 'figures' => [5, 6, 1, $project]]);
    }
}
