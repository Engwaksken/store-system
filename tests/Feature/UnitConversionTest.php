<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\InventoryUnit;
use App\Models\ItemUnitConversion;
use App\Models\MaterialRequest;
use App\Models\PurchaseOrder;
use App\Models\StockReceipt;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsFixtures;
use Tests\TestCase;

class UnitConversionTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    private InventoryUnit $truck;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildFixtures();
        $this->truck = InventoryUnit::create(['name' => 'Truck', 'abbreviation' => 'trk']);
    }

    private function addTruck(): void
    {
        $this->actingAs($this->store)->post(route('items.units.store', $this->cement), ['unit_id' => $this->truck->id, 'factor' => 600])
            ->assertSessionHasNoErrors();
    }

    public function test_storekeeper_adds_and_removes_a_unit_and_auditor_cannot(): void
    {
        $this->actingAs($this->staff)->post(route('items.units.store', $this->cement), ['unit_id' => $this->truck->id, 'factor' => 600])->assertForbidden();
        $this->addTruck();
        $this->assertSame('600.0000', (string) ItemUnitConversion::sole()->factor);

        // Not twice, and never the base unit.
        $this->actingAs($this->store)->post(route('items.units.store', $this->cement), ['unit_id' => $this->truck->id, 'factor' => 5])->assertSessionHasErrors('unit_id');
        $this->actingAs($this->store)->post(route('items.units.store', $this->cement), ['unit_id' => $this->cement->unit_id, 'factor' => 5])->assertSessionHasErrors('unit_id');

        $this->actingAs($this->store)->get(route('items.show', $this->cement))->assertOk()->assertSee('600 bag');
        $this->actingAs($this->store)->delete(route('items.units.destroy', [$this->cement, ItemUnitConversion::sole()]))->assertSessionHasNoErrors();
        $this->assertSame(0, ItemUnitConversion::count());
    }

    public function test_receipt_in_trucks_posts_bags_at_the_cost_per_bag(): void
    {
        $this->addTruck();
        $this->actingAs($this->store)->post(route('receipts.store'), [
            'type' => 'purchase', 'store_id' => Store::DEFAULT_ID, 'received_on' => now()->toDateString(), 'supplier_name' => 'Hima',
            'lines' => [['item_id' => $this->cement->id, 'qty' => 2, 'unit_cost' => 21000000, 'unit_id' => $this->truck->id]],
        ])->assertSessionHasNoErrors();

        $line = StockReceipt::sole()->lines()->sole();
        $this->assertSame('1200.000', (string) $line->qty);
        $this->assertSame('35000.0000', (string) $line->unit_cost);
        $this->assertSame('42000000.00', (string) $line->line_total);
        $this->assertSame('2 trk', $line->enteredLabel());
        $this->assertSame('1200.000', $this->onHand($this->cement));
        $this->assertSame('35000.0000', (string) $this->cement->fresh()->avg_cost);
        $this->actingAs($this->admin)->get(route('receipts.show', StockReceipt::sole()))->assertSee('(2 trk)');
        $this->artisan('cms:reconcile')->assertExitCode(0);
    }

    public function test_a_unit_not_set_up_for_the_item_is_refused(): void
    {
        $this->actingAs($this->store)->from(route('receipts.create'))->post(route('receipts.store'), [
            'type' => 'purchase', 'store_id' => Store::DEFAULT_ID, 'received_on' => now()->toDateString(), 'supplier_name' => 'Hima',
            'lines' => [['item_id' => $this->cement->id, 'qty' => 2, 'unit_cost' => 1, 'unit_id' => $this->truck->id]],
        ])->assertSessionHasErrors();
        $this->assertSame(0, StockReceipt::count());
    }

    public function test_choosing_the_base_unit_changes_nothing(): void
    {
        $this->addTruck();
        $this->actingAs($this->store)->post(route('receipts.store'), [
            'type' => 'purchase', 'store_id' => Store::DEFAULT_ID, 'received_on' => now()->toDateString(), 'supplier_name' => 'Hima',
            'lines' => [['item_id' => $this->cement->id, 'qty' => 5, 'unit_cost' => 100, 'unit_id' => $this->cement->unit_id]],
        ])->assertSessionHasNoErrors();
        $line = StockReceipt::sole()->lines()->sole();
        $this->assertSame('5.000', (string) $line->qty);
        $this->assertNull($line->enteredLabel());
    }

    public function test_request_in_trucks_is_approved_and_issued_in_bags(): void
    {
        $this->addTruck();
        $this->receive($this->cement, 1000);
        $this->actingAs($this->staff)->post(route('requests.store'), [
            'project_id' => $this->project->id, 'purpose' => 'Slab',
            'lines' => [['item_id' => $this->cement->id, 'requested_qty' => '0.5', 'unit_id' => $this->truck->id]],
        ])->assertSessionHasNoErrors();
        $line = MaterialRequest::sole()->lines()->sole();
        $this->assertSame('300.000', (string) $line->requested_qty);
        $this->assertSame('0.5 trk', $line->enteredLabel());
    }

    public function test_purchase_order_in_trucks(): void
    {
        $this->addTruck();
        $buyer = User::factory()->role(Role::Procurement)->create();
        $supplier = Supplier::create(['code' => 'HIMA', 'name' => 'Hima', 'is_active' => true]);
        $this->actingAs($buyer)->post(route('pos.store'), [
            'supplier_id' => $supplier->id, 'store_id' => Store::DEFAULT_ID, 'order_date' => now()->toDateString(),
            'lines' => [['item_id' => $this->cement->id, 'qty' => 1, 'unit_price' => 18000000, 'unit_id' => $this->truck->id]],
        ])->assertSessionHasNoErrors();
        $po = PurchaseOrder::sole();
        $line = $po->lines()->sole();
        $this->assertSame('600.000', (string) $line->qty);
        $this->assertSame('30000.0000', (string) $line->unit_price);
        $this->assertSame('18000000.00', (string) $po->total);
        $this->actingAs($this->admin)->get(route('pos.show', $po))->assertSee('(1 trk)');
    }

    public function test_forms_offer_the_units_and_the_api_lists_them(): void
    {
        $this->addTruck();
        $this->actingAs($this->store)->get(route('receipts.create'))->assertOk()->assertSee('data-units=', false)->assertSee('data-unit-select', false);
        $this->actingAs($this->staff)->get(route('requests.create'))->assertOk()->assertSee('data-units=', false);

        $token = $this->staff->createToken('t')->plainTextToken;
        $this->withToken($token)->getJson('/api/v1/items/'.$this->cement->id)->assertOk()
            ->assertJsonPath('data.units.0.abbr', 'bag')->assertJsonPath('data.units.1.abbr', 'trk')->assertJsonPath('data.units.1.factor', '600');
    }
}
