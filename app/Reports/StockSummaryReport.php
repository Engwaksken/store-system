<?php

namespace App\Reports;

use App\Models\InventoryItem;
use Illuminate\Http\Request;

class StockSummaryReport extends Report
{
    public const KEY = 'stock';

    public const TITLE = 'Stock summary';

    public const DESCRIPTION = 'Balances, minimum levels and stock value per item.';

    public const ICON = 'fa-boxes-stacked';

    public const GROUP = 'stock';

    public const GATE = 'view-reports';

    public const ROUTE = 'reports.stock';

    public function run(Request $request): ReportResult
    {
        $showValue = $this->can($request, 'view-stock-value');
        $storeId = $request->filled('store_id') ? $request->integer('store_id') : null;
        $link = $this->can($request, 'view-stock');
        $rows = InventoryItem::with('category', 'unit', 'balances')->orderBy('name')->get()->map(function ($i) use ($showValue, $storeId, $link) {
            $row = [$i->sku, $i->name, $i->category->name, $i->unit->abbreviation, $i->onHand($storeId), (string) $i->min_level, $i->isLowStock() ? 'LOW' : ''];
            if ($showValue) {
                $row[] = (string) $i->avg_cost;
                $row[] = bcmul($i->onHand($storeId), (string) $i->avg_cost, 2);
            }

            return $row + ['_link' => $link ? route('items.show', $i) : null, '_app' => $link ? '/item/'.$i->id : null];
        });
        $headers = ['SKU', 'Item', 'Category', 'Unit', 'On hand', 'Min level', 'Status'];
        if ($showValue) {
            array_push($headers, 'Avg cost ('.currency().')', 'Stock value ('.currency().')');
        }
        $low = self::countWhere($rows, 6, 'LOW');

        return new ReportResult(self::TITLE, $headers, $rows, numeric: [4, 5, 7, 8], totals: $showValue ? [8] : [], money: [7, 8], filters: ['store'],
            note: 'Without a store filter, quantities are company-wide. Minimum level and LOW status always use company-wide stock.',
            kpis: [
                self::kpi('items', 'Items', $rows->count(), 'count', 'fa-boxes-stacked', 'navy'),
                self::kpi('low', 'Below minimum level', $low, 'count', 'fa-triangle-exclamation', $low ? 'bad' : ''),
                ...($showValue ? [self::kpi('value', 'Stock value', self::total($rows, 8), 'money', 'fa-coins', 'gold')] : []),
            ],
            card: ['title' => 1, 'subtitle' => 0, 'badge' => 6, 'figures' => $showValue ? [4, 5, 8] : [4, 5]]);
    }
}
