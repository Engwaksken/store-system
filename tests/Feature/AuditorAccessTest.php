<?php

namespace Tests\Feature;

use App\Models\AccountingSync;
use App\Models\BoqItem;
use App\Models\CostCode;
use App\Models\CustomRole;
use App\Models\Equipment;
use App\Models\ErrorReport;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpenseClaim;
use App\Models\Feedback;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryUnit;
use App\Models\ItemUnitConversion;
use App\Models\MaterialIssue;
use App\Models\MaterialRequest;
use App\Models\Project;
use App\Models\ProjectMilestone;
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
use App\Models\SupplierQuote;
use App\Models\User;
use Database\Seeders\BaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** The Auditor role can read everything that is reportable and change nothing. */
class AuditorAccessTest extends TestCase
{
    use RefreshDatabase;

    /** Route parameter name => model class used to fill it from the demo data. */
    private const BINDINGS = [
        'project' => Project::class, 'store' => Store::class, 'transfer' => StockTransfer::class,
        'issue' => MaterialIssue::class, 'return' => StockReturn::class, 'count' => StockCount::class,
        'materialRequest' => MaterialRequest::class, 'item' => InventoryItem::class, 'conversion' => ItemUnitConversion::class, 'equipment' => Equipment::class, 'sync' => AccountingSync::class, 'report' => ErrorReport::class, 'receipt' => StockReceipt::class,
        'user' => User::class, 'expense' => Expense::class, 'pr' => PurchaseRequisition::class, 'quote' => SupplierQuote::class,
        'po' => PurchaseOrder::class, 'invoice' => PurchaseInvoice::class, 'supplier' => Supplier::class,
        'claim' => ExpenseClaim::class, 'boq' => BoqItem::class, 'milestone' => ProjectMilestone::class,
        'costCode' => CostCode::class, 'category' => InventoryCategory::class, 'unit' => InventoryUnit::class,
        'expenseCategory' => ExpenseCategory::class, 'id' => InventoryCategory::class,
        'customRole' => CustomRole::class, 'feedback' => Feedback::class, 'siteReport' => SiteReport::class,
    ];

    /** Route parameters that are fixed words rather than records. */
    private const LITERALS = ['type' => 'categories', 'action' => 'check-in', 'provider' => 'quickbooks'];

    /** Mutating routes every signed-in user may use on their own account. */
    /** Routes that change only the signed-in user's own account (password, own notifications, own push devices). */
    private const PERSONAL = ['logout', 'password.change.update', 'notifications.read-all',
        'notifications.settings.update', 'notifications.test', 'push.subscribe', 'push.unsubscribe',
        'feedback.store', // sending feedback is a personal action, open to read-only users too
        'passkeys.options', 'passkeys.store', 'passkeys.destroy', 'devices.destroy', // own sign-in methods
        'two-factor.start', 'two-factor.confirm', 'two-factor.recovery-codes', 'two-factor.disable', // own two-step sign-in
        'notifications.bulk-delete']; // own notifications

    public function test_auditor_reads_everything_and_writes_nothing(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->seed([BaseSeeder::class, DemoSeeder::class]);
        $auditor = User::where('email', 'auditor@demo.test')->sole();
        CustomRole::create(['name' => 'Test Role', 'permission_profile' => 'staff']);
        Feedback::create(['user_id' => $auditor->id, 'category' => 'other', 'subject' => 'Test', 'message' => 'Test']);
        $item = InventoryItem::first();
        ItemUnitConversion::create(['item_id' => $item->id, 'unit_id' => InventoryUnit::where('id', '!=', $item->unit_id)->value('id'), 'factor' => 10]);
        AccountingSync::create(['provider' => 'tally', 'syncable_type' => Expense::class, 'syncable_id' => 1, 'status' => 'failed']);
        ErrorReport::create(['signature' => 'x', 'class' => 'E', 'message' => 'm', 'file' => 'f', 'line' => 1, 'first_seen_at' => now(), 'last_seen_at' => now()]);

        foreach (['dashboard', 'projects.index', 'requests.index', 'issues.index', 'items.index', 'receipts.index', 'stores.index', 'transfers.index',
            'returns.index', 'counts.index', 'prs.index', 'pos.index', 'suppliers.index', 'invoices.index', 'claims.index', 'expenses.index', 'site-reports.index',
            'cost-codes.index', 'activity.index', 'reports.index', 'reports.stock', 'reports.movements', 'reports.issued', 'reports.expenses',
            'reports.project-cost', 'reports.cost-codes', 'reports.boq', 'reports.commitments'] as $page) {
            $this->actingAs($auditor)->get(route($page))->assertOk();
        }
        $this->actingAs($auditor)->get(route('projects.controls', Project::first()))->assertOk()->assertDontSee('Save budgets');
        $this->actingAs($auditor)->get(route('activity.index', ['format' => 'xlsx']))->assertOk();
        $this->actingAs($auditor)->get(route('pos.show', PurchaseOrder::first()))->assertOk()->assertDontSee('Approve PO');

        $checked = 0;
        foreach (Route::getRoutes() as $route) {
            $methods = array_diff($route->methods(), ['GET', 'HEAD']);
            if (! $methods || ! in_array('auth', $route->gatherMiddleware(), true) || in_array($route->getName(), self::PERSONAL, true)) {
                continue;
            }
            $params = [];
            foreach ($route->parameterNames() as $name) {
                if (isset(self::LITERALS[$name])) {
                    $params[$name] = self::LITERALS[$name];

                    continue;
                }
                $class = self::BINDINGS[$name] ?? null;
                $this->assertNotNull($class, "No test binding for route parameter {{$name}} in {$route->uri()}");
                $params[$name] = $class::query()->value('id');
            }
            $method = strtolower(reset($methods));
            $status = $this->actingAs($auditor)->{$method}(route($route->getName(), $params), [])->status();
            $this->assertSame(403, $status, "Auditor got {$status} on {$method} {$route->uri()}");
            $checked++;
        }
        $this->assertGreaterThan(60, $checked, 'every mutating route was exercised');
    }
}
