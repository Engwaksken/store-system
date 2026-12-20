<?php

namespace Tests\Feature;

use App\Models\StockCount;
use App\Models\Store;
use App\Support\Code128;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsFixtures;
use Tests\TestCase;

class BarcodeScanningTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildFixtures();
        $this->cement->update(['barcode' => '6001234567890']);
    }

    public function test_code128_checksum_and_structure(): void
    {
        // "PJJ123C": (104 + 48x1 + 42x2 + 42x3 + 17x4 + 18x5 + 19x6 + 35x7) mod 103 = 55, same as the python-barcode reference.
        $values = Code128::values('PJJ123C');
        $this->assertSame(104, $values[0]);
        $this->assertSame(55, $values[count($values) - 2]);
        $this->assertSame(106, end($values));
        $this->assertStringStartsWith('211214', Code128::modules('PJJ123C'));   // start B
        $this->assertStringEndsWith('2331112', Code128::modules('PJJ123C'));    // stop
        $this->assertStringContainsString('<rect', Code128::svg('CEM'));
    }

    public function test_lookup_by_barcode_or_sku_in_any_case(): void
    {
        $this->actingAs($this->staff)->getJson(route('items.lookup', ['code' => '6001234567890']))->assertOk()->assertJsonPath('id', $this->cement->id);
        $this->actingAs($this->staff)->getJson(route('items.lookup', ['code' => 'y12']))->assertOk()->assertJsonPath('id', $this->steel->id);
        $this->actingAs($this->staff)->getJson(route('items.lookup', ['code' => 'NOPE']))->assertNotFound();
    }

    public function test_scan_opens_the_item_or_falls_back_to_search(): void
    {
        $this->actingAs($this->staff)->get(route('scan.open', ['code' => '6001234567890']))->assertRedirect(route('items.show', $this->cement));
        $this->actingAs($this->staff)->get(route('scan.open', ['code' => 'zzz']))->assertRedirect(route('items.index', ['q' => 'zzz']));
    }

    public function test_barcode_is_unique_and_editable_on_the_item(): void
    {
        $this->actingAs($this->store)->put(route('items.update', $this->steel), [
            'sku' => 'Y12', 'name' => 'Steel Y12', 'category_id' => $this->steel->category_id, 'unit_id' => $this->steel->unit_id,
            'min_level' => 0, 'is_active' => 1, 'barcode' => '6001234567890',
        ])->assertSessionHasErrors('barcode');
        $this->actingAs($this->store)->put(route('items.update', $this->steel), [
            'sku' => 'Y12', 'name' => 'Steel Y12', 'category_id' => $this->steel->category_id, 'unit_id' => $this->steel->unit_id,
            'min_level' => 0, 'is_active' => 1, 'barcode' => 'STEEL-Y12',
        ])->assertSessionHasNoErrors();
        $this->assertSame('STEEL-Y12', $this->steel->fresh()->barcode);
    }

    public function test_label_sheet_for_storekeepers_only(): void
    {
        $this->actingAs($this->staff)->get(route('items.labels'))->assertForbidden();
        $this->actingAs($this->store)->get(route('items.labels', ['ids' => [$this->cement->id], 'copies' => 2]))->assertOk()
            ->assertSee('6001234567890')->assertSee('aria-label="Barcode 6001234567890"', false)
            ->assertDontSee('Steel Y12');
        // Items without a product barcode are labelled with the SKU.
        $this->actingAs($this->store)->get(route('items.labels'))->assertSee('aria-label="Barcode Y12"', false);
    }

    public function test_forms_and_count_sheet_have_scan_boxes(): void
    {
        $this->actingAs($this->store)->get(route('receipts.create'))->assertSee('data-scan="lines"', false);
        $this->actingAs($this->staff)->get(route('requests.create'))->assertSee('data-scan="lines"', false);
        $this->actingAs($this->staff)->get(route('items.index'))->assertSee('data-scan="open"', false);

        $this->receive($this->cement, 10);
        $this->actingAs($this->store)->post(route('counts.store'), ['store_id' => Store::DEFAULT_ID])->assertSessionHasNoErrors();
        $this->actingAs($this->store)->get(route('counts.show', StockCount::sole()))->assertOk()
            ->assertSee('data-scan="count"', false)->assertSee('data-count-codes="cem|6001234567890"', false);
    }

    public function test_camera_is_allowed_for_this_site_only(): void
    {
        $this->actingAs($this->staff)->get(route('items.index'))->assertHeader('Permissions-Policy', 'camera=(self), microphone=(), geolocation=(), payment=()');
    }

    public function test_mobile_api_finds_an_item_by_scanned_code(): void
    {
        $token = $this->staff->createToken('t')->plainTextToken;
        $this->withToken($token)->getJson('/api/v1/items?code=6001234567890')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->cement->id)->assertJsonPath('data.0.barcode', '6001234567890');
    }
}
