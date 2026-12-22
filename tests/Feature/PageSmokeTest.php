<?php

namespace Tests\Feature;

use App\Models\ExpenseClaim;
use App\Models\InventoryItem;
use App\Models\MaterialIssue;
use App\Models\MaterialRequest;
use App\Models\Project;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequisition;
use App\Models\SiteReport;
use App\Models\StockCount;
use App\Models\StockReceipt;
use App\Models\StockReturn;
use App\Models\StockTransfer;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\BaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Seeds the demo data set and renders every screen for every role: catches template and permission regressions. */
class PageSmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_page_renders_for_every_role_with_demo_data(): void
    {
        $this->seed([BaseSeeder::class, DemoSeeder::class]);
        $pages = ['dashboard', 'projects.index', 'requests.index', 'issues.index', 'items.index', 'receipts.index', 'catalog.setup', 'approvals.index',
            'expenses.index', 'expenses.create', 'reports.index', 'reports.stock', 'reports.movements', 'reports.pending', 'reports.issued', 'reports.expenses',
            'reports.project-cost', 'users.index', 'users.create', 'activity.index', 'settings.edit', 'projects.create', 'items.create', 'receipts.create',
            'adjustments.create', 'requests.create', 'password.change',
            'stores.index', 'stores.create', 'transfers.index', 'transfers.create', 'returns.index', 'counts.index', 'counts.create',
            'prs.index', 'prs.create', 'pos.index', 'pos.create', 'suppliers.index', 'suppliers.create', 'invoices.index',
            'claims.index', 'claims.create', 'site-reports.index', 'cost-codes.index', 'reports.cost-codes', 'reports.boq', 'reports.commitments', 'notifications.index'];
        $detail = [
            fn () => route('projects.show', Project::first()),
            fn () => route('requests.show', MaterialRequest::first()),
            fn () => route('issues.show', MaterialIssue::first()),
            fn () => route('items.show', InventoryItem::first()),
            fn () => route('receipts.show', StockReceipt::first()),
            fn () => route('stores.show', Store::first()),
            fn () => route('transfers.show', StockTransfer::first()),
            fn () => route('returns.show', StockReturn::first()),
            fn () => route('counts.show', StockCount::first()),
            fn () => route('prs.show', PurchaseRequisition::first()),
            fn () => route('pos.show', PurchaseOrder::first()),
            fn () => route('pos.show', PurchaseOrder::latest('id')->first()),
            fn () => route('suppliers.show', Supplier::first()),
            fn () => route('invoices.show', PurchaseInvoice::first()),
            fn () => route('projects.controls', Project::first()),
            fn () => route('site-reports.create', ['type' => 'monthly']), // today's daily one is already started in the demo data
            fn () => route('site-reports.show', SiteReport::first()),
            fn () => route('site-reports.edit', SiteReport::latest('id')->first()),
            fn () => route('claims.show', ExpenseClaim::first()),
            fn () => route('claims.show', ExpenseClaim::latest('id')->first()),
        ];
        foreach (['owner', 'overall', 'pm1', 'store', 'sitestore', 'accounts', 'buyer', 'auditor', 'staff1'] as $who) {
            $user = User::where('email', "{$who}@demo.test")->sole();
            foreach ($pages as $page) {
                $status = $this->actingAs($user)->get(route($page))->status();
                $this->assertContains($status, [200, 403], "{$who} {$page} returned {$status}");
            }
            foreach ($detail as $url) {
                $status = $this->actingAs($user)->get($url())->status();
                $this->assertContains($status, [200, 403], "{$who} {$url()} returned {$status}");
            }
        }
        // Owner sees everything.
        $owner = User::where('email', 'owner@demo.test')->sole();
        foreach ($pages as $page) {
            $this->actingAs($owner)->get(route($page))->assertOk();
        }
    }
}
