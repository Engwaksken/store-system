<?php

namespace App\Reports;

use App\Services\InsightsService;
use Illuminate\Http\Request;

class ReorderReport extends Report
{
    public const KEY = 'reorder';

    public const TITLE = 'Reorder suggestions';

    public const DESCRIPTION = 'Daily use, days of stock left, lead time and how much to order now.';

    public const ICON = 'fa-cart-arrow-down';

    public const GROUP = 'insights';

    public const GATE = 'view-reports';

    public const ROUTE = 'reports.reorder';

    public function __construct(private InsightsService $insights) {}

    public function run(Request $request): ReportResult
    {
        $link = $this->can($request, 'view-stock');
        $rows = $this->insights->reorder($request->filled('store_id') ? $request->integer('store_id') : null)->map(fn ($r) => [
            $r->item->sku, $r->item->name, $r->item->unit->abbreviation, $r->on_hand, $r->used, $r->daily, $r->cover_days ?? '', $r->on_order, $r->lead_days, $r->min, $r->suggest, $r->flag,
            '_link' => $link ? route('items.show', $r->item) : null, '_app' => $link ? '/item/'.$r->item->id : null,
        ])->values();
        $now = self::countWhere($rows, 11, 'ORDER NOW');

        return new ReportResult(self::TITLE, ['SKU', 'Item', 'Unit', 'On hand', 'Used ('.InsightsService::USAGE_DAYS.' days)', 'Per day', 'Days left', 'On order', 'Lead time (days)', 'Min level', 'Suggested order', 'Flag'],
            $rows, numeric: [3, 4, 5, 6, 7, 8, 9, 10], filters: ['store'], titleCol: 1,
            note: 'Use is issues less returns over the last '.InsightsService::USAGE_DAYS.' days. Lead time is the average from order to delivery on past purchase orders ('.InsightsService::DEFAULT_LEAD_DAYS.' days when unknown). '
                .'The suggestion covers the lead time plus '.InsightsService::COVER_DAYS.' days above the minimum level, less stock on hand and on order. ORDER NOW: stock and open orders run out before a new delivery could arrive.',
            kpis: [
                self::kpi('items', 'Items', $rows->count(), 'count', 'fa-cubes', 'navy'),
                self::kpi('order_now', 'Order now', $now, 'count', 'fa-cart-arrow-down', $now ? 'bad' : ''),
                self::kpi('to_order', 'Items to order', $rows->filter(fn ($r) => is_numeric($r[10]) && (float) $r[10] > 0)->count(), 'count', 'fa-cart-plus', 'gold'),
            ],
            card: ['title' => 1, 'subtitle' => 0, 'badge' => 11, 'figures' => [3, 6, 10, 7]]);
    }
}
