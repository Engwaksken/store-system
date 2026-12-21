<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\DocumentPhoto;
use App\Models\Equipment;
use App\Models\EquipmentMovement;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\MaterialRequest;
use App\Models\PurchaseOrder;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Services\PurchaseInvoiceService;
use App\Services\PurchasingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsFixtures;
use Tests\TestCase;

/** Owner/Admin select-and-delete: only records nothing depends on; the rest are skipped with the reason. */
class RecordDeletionTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildFixtures();
    }

    private function expense(string $text): Expense
    {
        return Expense::create(['project_id' => $this->project->id, 'category_id' => ExpenseCategory::firstOrCreate(['name' => 'Transport'])->id,
            'incurred_on' => now()->toDateString(), 'amount' => 1000, 'payment_mode' => 'cash', 'description' => $text, 'recorded_by' => $this->accountant->id]);
    }

    private function order(): PurchaseOrder
    {
        $supplier = Supplier::firstOrCreate(['code' => 'SUP'], ['name' => 'Supplier Ltd']);
        $p = app(PurchasingService::class);
        $po = $p->createOrder(User::factory()->role(Role::Procurement)->create(), ['supplier_id' => $supplier->id, 'store_id' => Store::DEFAULT_ID],
            [['item_id' => $this->cement->id, 'qty' => 10, 'unit_price' => 30000]]);

        return $p->decideOrder($this->overall, $po, 'approved', null, $po->lock_version);
    }

    public function test_only_the_admin_can_bulk_delete(): void
    {
        $e = $this->expense('Boda');
        $this->actingAs($this->accountant)->post(route('expenses.bulk'), ['action' => 'delete', 'ids' => [$e->id]])->assertForbidden();
        $this->actingAs($this->accountant)->get(route('expenses.index'))->assertDontSee('data-row-check', false);
        $this->actingAs($this->admin)->get(route('expenses.index'))->assertSee('data-row-check', false);
    }

    public function test_expenses_with_photos_are_skipped(): void
    {
        $plain = $this->expense('Plain');
        $proof = $this->expense('With photo');
        DocumentPhoto::create(['attachable_type' => $proof->getMorphClass(), 'attachable_id' => $proof->id, 'kind' => 'receipt', 'path' => 'x.jpg',
            'original_name' => 'x.jpg', 'mime' => 'image/jpeg', 'size' => 10, 'uploaded_by' => $this->admin->id]);

        $this->actingAs($this->admin)->post(route('expenses.bulk'), ['action' => 'delete', 'ids' => [$plain->id, $proof->id]])
            ->assertSessionHas('status')->assertSessionHasErrors('bulk');
        $this->assertModelMissing($plain);
        $this->assertModelExists($proof);
        $this->assertTrue(ActivityLog::where('action', 'record.deleted')->where('description', 'like', 'Expense #'.$plain->id.'%')->exists());
    }

    public function test_deleting_an_unpaid_invoice_puts_back_the_invoiced_quantity(): void
    {
        $po = $this->order();
        $line = $po->lines()->first();
        $svc = app(PurchaseInvoiceService::class);
        $unpaid = $svc->record($this->accountant, $po, ['supplier_invoice_no' => 'INV-1', 'invoice_date' => now()->toDateString()], [$line->id => ['qty' => 4]]);
        $paid = $svc->record($this->accountant, $po, ['supplier_invoice_no' => 'INV-2', 'invoice_date' => now()->toDateString()], [$line->id => ['qty' => 3]]);
        SupplierPayment::create(['payment_no' => 'PAY-1', 'purchase_invoice_id' => $paid->id, 'amount' => 1000, 'paid_on' => now()->toDateString(),
            'method' => 'cash', 'recorded_by' => $this->accountant->id]);
        $paid->forceFill(['amount_paid' => 1000])->save();
        $this->assertSame('7.000', (string) $line->fresh()->invoiced_qty);

        $this->actingAs($this->admin)->post(route('invoices.bulk'), ['action' => 'delete', 'ids' => [$unpaid->id, $paid->id]])
            ->assertSessionHasErrors('bulk');
        $this->assertModelMissing($unpaid);
        $this->assertModelExists($paid);
        $this->assertSame('3.000', (string) $line->fresh()->invoiced_qty);
        $this->assertSame(0, \DB::table('purchase_invoice_lines')->where('purchase_invoice_id', $unpaid->id)->count());
    }

    public function test_only_rejected_or_cancelled_orders_without_deliveries_are_deleted(): void
    {
        $approved = $this->order();
        $cancelled = app(PurchasingService::class)->cancelOrder(User::factory()->role(Role::Procurement)->create(), $this->order(), 'Wrong supplier');

        $this->actingAs($this->admin)->post(route('pos.bulk'), ['action' => 'delete', 'ids' => [$approved->id, $cancelled->id]])
            ->assertSessionHasErrors('bulk');
        $this->assertModelExists($approved);
        $this->assertModelMissing($cancelled);
    }

    public function test_equipment_with_history_is_kept(): void
    {
        $new = Equipment::create(['asset_no' => 'EQ-1', 'name' => 'Mixer', 'condition' => 'good', 'home_store_id' => Store::DEFAULT_ID, 'created_by' => $this->admin->id]);
        $used = Equipment::create(['asset_no' => 'EQ-2', 'name' => 'Drill', 'condition' => 'good', 'home_store_id' => Store::DEFAULT_ID, 'created_by' => $this->admin->id]);
        EquipmentMovement::create(['equipment_id' => $used->id, 'type' => 'check_out', 'holder_name' => 'Joe', 'actor_id' => $this->admin->id]);

        $this->actingAs($this->admin)->post(route('equipment.bulk'), ['action' => 'delete', 'ids' => [$new->id, $used->id]]);
        $this->assertModelMissing($new);
        $this->assertModelExists($used);
    }

    public function test_users_with_audit_history_or_self_are_kept_and_the_audit_chain_stays_intact(): void
    {
        $mistake = User::factory()->create(['name' => 'Typo Account']);
        $this->actingAs($this->staff);
        ActivityLog::record('test.action', 'Something the staff member did');
        $this->actingAs($this->admin)->post(route('users.bulk'), ['action' => 'delete', 'ids' => [$mistake->id, $this->staff->id, $this->admin->id]])
            ->assertSessionHasErrors('bulk');

        $this->assertModelMissing($mistake);
        $this->assertModelExists($this->staff);
        $this->assertModelExists($this->admin);
        $this->artisan('cms:verify-audit')->assertExitCode(0);
    }

    public function test_cancelled_requests_without_approvals_can_be_deleted(): void
    {
        $req = $this->submittedRequest();
        $this->wf()->cancel($req->requester, $req);

        $this->actingAs($this->admin)->post(route('requests.bulk'), ['action' => 'delete', 'ids' => [$req->id]])->assertSessionHasNoErrors();
        $this->assertNull(MaterialRequest::find($req->id));
    }
}
