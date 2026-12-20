<?php

namespace App\Services;

use App\Models\BoqItem;
use App\Models\InventoryItem;
use App\Models\Project;
use App\Models\PurchaseOrder;
use App\Models\StockAdjustment;
use App\Models\Supplier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Analysis behind the "Insights" reports: wastage against the BOQ, stock losses, supplier performance and reorder
 * suggestions. Quantities are in each item's stock unit; arithmetic uses bcmath. Date maths happens in PHP so the
 * same code runs on MySQL and SQLite.
 */
class InsightsService
{
    /** Net use above BOQ by more than this share is flagged OVER; from 90% of the BOQ it is NEAR. */
    public const WASTAGE_TOLERANCE_PCT = 5;

    public const USAGE_DAYS = 90;

    public const COVER_DAYS = 30;

    public const DEFAULT_LEAD_DAYS = 7;

    /**
     * Issued (less returns) against the BOQ quantity, per project and item. Items issued to a project with no BOQ line
     * for them are listed too ("NOT IN BOQ"): they are where unplanned use, waste or theft shows first.
     *
     * @param  array<int>|null  $projectIds  null = every project
     */
    public function wastage(?array $projectIds): Collection
    {
        $boq = BoqItem::with('project', 'item.unit', 'item.conversions.unit')->whereNotNull('item_id')
            ->when($projectIds !== null, fn ($q) => $q->whereIn('project_id', $projectIds))->get()
            ->groupBy(fn ($b) => $b->project_id.':'.$b->item_id)
            ->map(function ($lines) {
                $item = $lines->first()->item;
                $qty = $lines->reduce(fn ($c, $b) => bcadd($c, $this->boqQtyInStockUnit($b, $item), 3), '0');

                return ['project' => $lines->first()->project, 'item' => $item, 'boq_qty' => $qty];
            });

        $issued = DB::table('material_issue_lines as il')->join('material_issues as i', 'i.id', '=', 'il.material_issue_id')
            ->when($projectIds !== null, fn ($q) => $q->whereIn('i.project_id', $projectIds))->whereNotNull('i.project_id')
            ->groupBy('i.project_id', 'il.item_id')->selectRaw('i.project_id as p, il.item_id as it, SUM(il.qty) as q, SUM(il.line_value) as v')->get()
            ->keyBy(fn ($r) => $r->p.':'.$r->it);
        $returned = DB::table('stock_return_lines as rl')->join('stock_returns as r', 'r.id', '=', 'rl.stock_return_id')
            ->when($projectIds !== null, fn ($q) => $q->whereIn('r.project_id', $projectIds))->whereNotNull('r.project_id')
            ->groupBy('r.project_id', 'rl.item_id')->selectRaw('r.project_id as p, rl.item_id as it, SUM(rl.qty) as q, SUM(rl.line_value) as v')->get()
            ->keyBy(fn ($r) => $r->p.':'.$r->it);

        $keys = $boq->keys()->merge($issued->keys())->unique();
        $missing = $keys->diff($boq->keys());
        $projects = Project::whereIn('id', $missing->map(fn ($k) => (int) explode(':', $k)[0])->unique())->get()->keyBy('id');
        $items = InventoryItem::with('unit')->whereIn('id', $missing->map(fn ($k) => (int) explode(':', $k)[1])->unique())->get()->keyBy('id');

        return $keys->map(function ($k) use ($boq, $issued, $returned, $projects, $items) {
            [$p, $it] = array_map('intval', explode(':', $k));
            $planned = $boq[$k] ?? null;
            $issuedQty = $this->dec($issued[$k]->q ?? 0, 3);
            $returnedQty = $this->dec($returned[$k]->q ?? 0, 3);
            $net = bcsub($issuedQty, $returnedQty, 3);
            $netValue = bcsub($this->dec($issued[$k]->v ?? 0, 2), $this->dec($returned[$k]->v ?? 0, 2), 2);
            $boqQty = $planned['boq_qty'] ?? null;
            $pct = $boqQty !== null && bccomp($boqQty, '0', 3) > 0 ? (int) round((float) bcdiv(bcmul($net, '100', 3), $boqQty, 3)) : null;
            $flag = match (true) {
                $boqQty === null => 'NOT IN BOQ',
                $pct !== null && $pct > 100 + self::WASTAGE_TOLERANCE_PCT => 'OVER',
                $pct !== null && $pct >= 90 => 'NEAR',
                default => 'OK',
            };

            return (object) [
                'project' => $planned['project'] ?? $projects[$p] ?? null, 'item' => $planned['item'] ?? $items[$it] ?? null,
                'boq_qty' => $boqQty, 'issued' => $issuedQty, 'returned' => $returnedQty, 'net' => $net, 'net_value' => $netValue,
                'variance' => $boqQty === null ? null : bcsub($net, $boqQty, 3), 'pct' => $pct, 'flag' => $flag,
            ];
        })->filter(fn ($r) => $r->project && $r->item)
            ->sortBy([fn ($a, $b) => $this->flagRank($a->flag) <=> $this->flagRank($b->flag), fn ($a, $b) => strcmp($a->project->code.$a->item->sku, $b->project->code.$b->item->sku)])
            ->values();
    }

    /**
     * Stock gained or lost outside the normal flow, per store and item: count variances and manual adjustments.
     */
    public function shrinkage(?int $storeId, ?Carbon $from, ?Carbon $to): Collection
    {
        return StockAdjustment::with('item.unit', 'store')
            ->when($storeId, fn ($q) => $q->where('store_id', $storeId))
            ->when($from, fn ($q) => $q->whereDate('created_at', '>=', $from->toDateString()))
            ->when($to, fn ($q) => $q->whereDate('created_at', '<=', $to->toDateString()))
            ->get()->groupBy(fn ($a) => $a->store_id.':'.$a->item_id)
            ->map(function ($rows) {
                $sum = fn ($filter) => $rows->filter($filter)->reduce(fn ($c, $a) => bcadd($c, (string) $a->qty_delta, 3), '0');
                $countLoss = $sum(fn ($a) => $a->stock_count_id && bccomp((string) $a->qty_delta, '0', 3) < 0);
                $countGain = $sum(fn ($a) => $a->stock_count_id && bccomp((string) $a->qty_delta, '0', 3) > 0);
                $writeOff = $sum(fn ($a) => ! $a->stock_count_id && bccomp((string) $a->qty_delta, '0', 3) < 0);
                $added = $sum(fn ($a) => ! $a->stock_count_id && bccomp((string) $a->qty_delta, '0', 3) > 0);
                $net = bcadd(bcadd($countLoss, $countGain, 3), bcadd($writeOff, $added, 3), 3);
                $first = $rows->first();

                return (object) [
                    'store' => $first->store, 'item' => $first->item, 'count_loss' => $countLoss, 'count_gain' => $countGain,
                    'write_off' => $writeOff, 'added' => $added, 'net' => $net, 'events' => $rows->count(),
                    'net_value' => bcmul($net, (string) $first->item->avg_cost, 2),
                    'flag' => bccomp($net, '0', 3) < 0 ? 'LOSS' : (bccomp($net, '0', 3) > 0 ? 'GAIN' : 'OK'),
                ];
            })->sortBy(fn ($r) => (float) $r->net_value)->values();
    }

    /**
     * Delivery and price performance per supplier for orders placed in the period.
     */
    public function supplierScorecard(?Carbon $from, ?Carbon $to): Collection
    {
        $today = today();
        $pos = PurchaseOrder::with(['lines', 'receipts:id,purchase_order_id,received_on', 'invoices.lines.orderLine'])
            ->whereIn('status', ['approved', 'partially_received', 'received', 'closed'])
            ->when($from, fn ($q) => $q->whereDate('order_date', '>=', $from->toDateString()))
            ->when($to, fn ($q) => $q->whereDate('order_date', '<=', $to->toDateString()))
            ->get()->groupBy('supplier_id');
        $suppliers = Supplier::whereIn('id', $pos->keys())->get()->keyBy('id');

        return $pos->map(function ($orders, $supplierId) use ($suppliers, $today) {
            $due = $orders->filter(fn ($po) => $po->expected_on && ($po->expected_on->lt($today) || in_array($po->status, ['received', 'closed'], true)));
            $late = [];
            $onTime = 0;
            foreach ($due as $po) {
                $done = in_array($po->status, ['received', 'closed'], true);
                $last = $po->receipts->max('received_on');
                $arrived = $done && $last ? Carbon::parse($last) : null;
                if ($arrived && $arrived->lte($po->expected_on)) {
                    $onTime++;
                } else {
                    $late[] = (int) $po->expected_on->diffInDays($arrived ?? $today);
                }
            }
            $ordered = '0';
            $received = '0';
            foreach ($orders->filter(fn ($po) => $due->contains($po) || in_array($po->status, ['received', 'closed'], true)) as $po) {
                foreach ($po->lines as $l) {
                    $ordered = bcadd($ordered, (string) $l->qty, 3);
                    $received = bcadd($received, (string) $l->received_qty, 3);
                }
            }
            $priceVar = '0';
            foreach ($orders as $po) {
                foreach ($po->invoices as $inv) {
                    foreach ($inv->lines as $il) {
                        if ($il->orderLine) {
                            $priceVar = bcadd($priceVar, bcmul(bcsub((string) $il->unit_price, (string) $il->orderLine->unit_price, 4), (string) $il->qty, 4), 4);
                        }
                    }
                }
            }
            $onTimePct = $due->isEmpty() ? null : (int) round($onTime * 100 / $due->count());
            $fillPct = bccomp($ordered, '0', 3) > 0 ? min(100, (int) round((float) bcdiv(bcmul($received, '100', 3), $ordered, 3))) : null;
            $shortClosed = $orders->filter(fn ($po) => $po->status === 'closed' && $po->lines->contains(fn ($l) => bccomp((string) $l->received_qty, (string) $l->qty, 3) < 0))->count();
            $scores = array_filter([$onTimePct, $fillPct], fn ($v) => $v !== null);
            $score = $scores ? (int) round(array_sum($scores) / count($scores)) : null;

            return (object) [
                'supplier' => $suppliers[$supplierId], 'orders' => $orders->count(),
                'value' => $orders->reduce(fn ($c, $po) => bcadd($c, (string) $po->total, 2), '0'),
                'on_time_pct' => $onTimePct, 'avg_days_late' => $late ? round(array_sum($late) / count($late), 1) : null,
                'fill_pct' => $fillPct, 'short_closed' => $shortClosed, 'price_variance' => bcadd($priceVar, '0', 2), 'score' => $score,
                'rating' => $score === null ? 'NEW' : ($score >= 90 ? 'GOOD' : ($score >= 75 ? 'FAIR' : 'POOR')),
            ];
        })->sortBy(fn ($r) => $r->score ?? 101)->values();
    }

    /**
     * What to order now: average daily use over the last USAGE_DAYS, cover in days, open orders and the supplier lead
     * time, giving a suggested quantity that covers lead time + COVER_DAYS above the minimum level.
     */
    public function reorder(?int $storeId): Collection
    {
        $since = now()->subDays(self::USAGE_DAYS);
        $used = DB::table('stock_movements')->whereIn('movement_type', ['issue', 'return'])->where('created_at', '>=', $since)
            ->when($storeId, fn ($q) => $q->where('store_id', $storeId))
            ->groupBy('item_id')->selectRaw('item_id, SUM(qty_delta) as d')->pluck('d', 'item_id');
        $onOrder = DB::table('purchase_order_lines as l')->join('purchase_orders as po', 'po.id', '=', 'l.purchase_order_id')
            ->whereIn('po.status', PurchaseOrder::RECEIVABLE)->when($storeId, fn ($q) => $q->where('po.store_id', $storeId))
            ->groupBy('l.item_id')->selectRaw('l.item_id, SUM(l.qty - l.received_qty) as q')->pluck('q', 'item_id');
        $leads = DB::table('stock_receipt_lines as rl')->join('stock_receipts as r', 'r.id', '=', 'rl.stock_receipt_id')
            ->join('purchase_orders as po', 'po.id', '=', 'r.purchase_order_id')->where('r.received_on', '>=', now()->subYear()->toDateString())
            ->select('rl.item_id', 'r.received_on', 'po.order_date')->get()->groupBy('item_id')
            ->map(fn ($rows) => (int) round($rows->avg(fn ($r) => max(0, Carbon::parse($r->order_date)->diffInDays(Carbon::parse($r->received_on))))));

        return InventoryItem::with('unit', 'balances')->where('is_active', true)->orderBy('name')->get()
            ->map(function ($item) use ($used, $onOrder, $leads, $storeId) {
                $usedQty = bcmul($this->dec($used[$item->id] ?? 0, 3), '-1', 3); // issues are negative, returns positive
                if (bccomp($usedQty, '0', 3) < 0) {
                    $usedQty = '0';
                }
                $daily = bcdiv($usedQty, (string) self::USAGE_DAYS, 4);
                $onHand = $item->onHand($storeId);
                $open = $this->dec($onOrder[$item->id] ?? 0, 3);
                $lead = $leads[$item->id] ?? self::DEFAULT_LEAD_DAYS;
                $min = $storeId ? '0' : (string) $item->min_level;
                $cover = bccomp($daily, '0', 4) > 0 ? (int) floor((float) bcdiv($onHand, $daily, 4)) : null;
                $need = bcadd(bcmul($daily, (string) ($lead + self::COVER_DAYS), 4), $min, 4);
                $suggest = bcsub($need, bcadd($onHand, $open, 3), 4);
                $suggest = bccomp($suggest, '0', 4) > 0 ? (string) ceil((float) $suggest) : '0';
                $atRisk = bcadd(bcmul($daily, (string) $lead, 4), $min, 4);
                $flag = match (true) {
                    bccomp(bcadd($onHand, $open, 3), $atRisk, 4) < 0 => 'ORDER NOW',
                    $suggest !== '0' => 'ORDER SOON',
                    default => 'OK',
                };

                return (object) [
                    'item' => $item, 'on_hand' => $onHand, 'used' => $usedQty, 'daily' => bcadd($daily, '0', 2), 'cover_days' => $cover,
                    'on_order' => $open, 'lead_days' => $lead, 'min' => $min, 'suggest' => $suggest, 'flag' => $flag,
                ];
            })
            ->filter(fn ($r) => bccomp($r->used, '0', 3) > 0 || $r->flag !== 'OK')
            ->sortBy([fn ($a, $b) => $this->flagRank($a->flag) <=> $this->flagRank($b->flag), fn ($a, $b) => ($a->cover_days ?? PHP_INT_MAX) <=> ($b->cover_days ?? PHP_INT_MAX)])
            ->values();
    }

    // ---------------------------------------------------------------- helpers

    /** BOQ lines may be written in a bigger unit (e.g. tonnes of steel): convert when it matches one of the item's units. */
    private function boqQtyInStockUnit(BoqItem $b, InventoryItem $item): string
    {
        $unit = mb_strtolower(trim((string) $b->unit));
        if ($unit !== '' && $unit !== mb_strtolower($item->unit->abbreviation) && $unit !== mb_strtolower($item->unit->name)) {
            $conv = $item->conversions->first(fn ($c) => in_array($unit, [mb_strtolower($c->unit->abbreviation), mb_strtolower($c->unit->name)], true));
            if ($conv) {
                return bcmul((string) $b->qty, (string) $conv->factor, 3);
            }
        }

        return bcadd((string) $b->qty, '0', 3);
    }

    private function flagRank(string $flag): int
    {
        return ['OVER' => 0, 'ORDER NOW' => 0, 'NOT IN BOQ' => 1, 'ORDER SOON' => 1, 'NEAR' => 2][$flag] ?? 3;
    }

    private function dec(mixed $v, int $scale): string
    {
        return bcadd(is_numeric($v) ? (string) $v : '0', '0', $scale);
    }
}
