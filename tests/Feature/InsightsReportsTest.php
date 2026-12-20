<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\BoqItem;
use App\Models\CostCode;
use App\Models\InventoryUnit;
use App\Models\ItemUnitConversion;
use App\Models\PurchaseOrder;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;
use App\Services\GoodsReceiptService;
use App\Services\InsightsService;
use App\Services\IssueService;
use App\Services\PurchasingService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsFixtures;
use Tests\TestCase;

class InsightsReportsTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildFixtures();
        app(StockService::class)->receive($this->store, ['type' => 'opening', 'store_id' => Store::DEFAULT_ID, 'received_on' => now()->toDateString()],
            [['item_id' => $this->cement->id, 'qty' => 500, 'unit_cost' => 30000], ['item_id' => $this->steel->id, 'qty' => 500, 'unit_cost' => 5000]]);
    }

    private function issue(int $qty, $item = null): void
    {
        $req = $this->approvedRequest($qty, $item);
        app(IssueService::class)->issue($this->store, $req, [$req->lines()->first()->id => $qty], 'Site');
    }

    public function test_wastage_flags_over_use_and_items_not_in_the_boq(): void
    {
        $cc = CostCode::create(['code' => '03', 'name' => 'Concrete', 'category' => 'materials']);
        BoqItem::create(['project_id' => $this->project->id, 'cost_code_id' => $cc->id, 'ref' => '3.1', 'description' => 'Slab cement',
            'unit' => $this->cement->unit->abbreviation, 'qty' => 100, 'rate' => 30000, 'amount' => 3000000, 'item_id' => $this->cement->id]);
        $this->issue(110); // 110% of BOQ: over the 5% tolerance
        $this->issue(20, $this->steel); // steel has no BOQ line

        $rows = app(InsightsService::class)->wastage([$this->project->id]);
        $cement = $rows->first(fn ($r) => $r->item->is($this->cement));
        $this->assertSame('OVER', $cement->flag);
        $this->assertSame(110, $cement->pct);
        $this->assertSame('10.000', $cement->variance);
        $this->assertSame('NOT IN BOQ', $rows->first(fn ($r) => $r->item->is($this->steel))->flag);

        $this->actingAs($this->admin)->get(route('reports.wastage'))->assertOk()->assertSee('NOT IN BOQ')->assertSee('OVER');
        // PMs see only their projects; the landing page lists the Insights group.
        $this->actingAs($this->otherPm)->get(route('reports.wastage'))->assertOk()->assertDontSee($this->cement->sku);
        $this->actingAs($this->admin)->get(route('reports.index'))->assertSee('Insights')->assertSee('Supplier scorecard');
    }

    public function test_boq_in_a_bigger_unit_is_converted(): void
    {
        $tonne = InventoryUnit::create(['name' => 'Tonne', 'abbreviation' => 't']);
        ItemUnitConversion::create(['item_id' => $this->steel->id, 'unit_id' => $tonne->id, 'factor' => 100]);
        $cc = CostCode::create(['code' => '04', 'name' => 'Steel', 'category' => 'materials']);
        BoqItem::create(['project_id' => $this->project->id, 'cost_code_id' => $cc->id, 'ref' => '4.1', 'description' => 'Rebar',
            'unit' => 't', 'qty' => 2, 'rate' => 1, 'amount' => 2, 'item_id' => $this->steel->id]);
        $this->issue(190, $this->steel);

        $row = app(InsightsService::class)->wastage([$this->project->id])->sole();
        $this->assertSame('200.000', $row->boq_qty);
        $this->assertSame('NEAR', $row->flag);
    }

    public function test_stock_losses_split_counts_and_manual_write_offs(): void
    {
        app(StockService::class)->adjust($this->store, $this->cement->id, '-5', 'Bags burst in the rain');
        app(StockService::class)->adjust($this->store, $this->cement->id, '2', 'Found behind the shelf');

        $row = app(InsightsService::class)->shrinkage(null, null, null)->sole();
        $this->assertSame('-5.000', $row->write_off);
        $this->assertSame('2.000', $row->added);
        $this->assertSame('LOSS', $row->flag);
        $this->assertSame('-90000.00', $row->net_value);

        $this->actingAs($this->store)->get(route('reports.shrinkage'))->assertOk()->assertSee('LOSS');
        $this->actingAs($this->staff)->get(route('reports.shrinkage'))->assertForbidden();
    }

    public function test_supplier_scorecard_on_time_fill_rate_and_rating(): void
    {
        $buyer = User::factory()->role(Role::Procurement)->create();
        $s = Supplier::create(['code' => 'S1', 'name' => 'Late Hardware']);
        $p = app(PurchasingService::class);
        $mk = function (string $expected) use ($p, $buyer, $s) {
            $po = $p->createOrder($buyer, ['supplier_id' => $s->id, 'store_id' => Store::DEFAULT_ID, 'expected_on' => $expected],
                [['item_id' => $this->cement->id, 'qty' => 100, 'unit_price' => 30000]]);

            return $p->decideOrder($this->overall, $po, 'approved', null, $po->lock_version);
        };
        $onTime = $mk(now()->addDays(3)->toDateString());
        app(GoodsReceiptService::class)->receive($this->store, $onTime, [$onTime->lines()->sole()->id => 100], ['received_on' => now()->toDateString()]);
        $late = $mk(now()->addDay()->toDateString());
        app(GoodsReceiptService::class)->receive($this->store, $late, [$late->lines()->sole()->id => 50], ['received_on' => now()->toDateString()]);
        $this->travel(5)->days();

        $row = app(InsightsService::class)->supplierScorecard(null, null)->sole();
        $this->assertSame(2, $row->orders);
        $this->assertSame(50, $row->on_time_pct);
        $this->assertSame(75, $row->fill_pct); // 150 of 200
        $this->assertSame('POOR', $row->rating);
        $this->assertSame(4.0, $row->avg_days_late);

        $this->actingAs($this->accountant)->get(route('reports.suppliers', ['format' => 'csv']))->assertOk();
        $this->assertSame('partially_received', PurchaseOrder::find($late->id)->status);
    }

    public function test_reorder_suggests_what_runs_out_before_delivery(): void
    {
        $this->cement->update(['min_level' => 50]);
        $this->issue(450); // 450 used in 90 days: 5 a day; 50 left = 10 days, lead time 7 + min 50 => order now

        $row = app(InsightsService::class)->reorder(null)->first(fn ($r) => $r->item->is($this->cement));
        $this->assertSame('ORDER NOW', $row->flag);
        $this->assertSame('5.00', $row->daily);
        $this->assertSame(10, $row->cover_days);
        // 5/day × (7 + 30) + 50 min − 50 on hand = 185
        $this->assertSame('185', $row->suggest);
        $this->assertNull(app(InsightsService::class)->reorder(null)->first(fn ($r) => $r->item->is($this->steel)));

        $this->actingAs($this->store)->get(route('reports.reorder'))->assertOk()->assertSee('ORDER NOW');
    }
}
