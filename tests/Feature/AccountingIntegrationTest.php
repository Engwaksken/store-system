<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AccountingSync;
use App\Models\AppSetting;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\PurchaseInvoice;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Services\Accounting\AccountingSettings as S;
use App\Services\Accounting\AccountingSyncService;
use App\Services\PurchasingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\BuildsFixtures;
use Tests\TestCase;

class AccountingIntegrationTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildFixtures();
        $this->supplier = Supplier::create(['code' => 'HIMA', 'name' => "Hima Cement's Ltd", 'phone' => '0772000000']);
    }

    private function invoice(?string $date = null, string $status = 'matched'): PurchaseInvoice
    {
        $buyer = User::factory()->role(Role::Procurement)->create();
        $p = app(PurchasingService::class);
        $po = $p->createOrder($buyer, ['supplier_id' => $this->supplier->id, 'store_id' => Store::DEFAULT_ID],
            [['item_id' => $this->cement->id, 'qty' => 10, 'unit_price' => 30000]]);
        $po = $p->decideOrder($this->overall, $po, 'approved', null, $po->lock_version);

        return PurchaseInvoice::create([
            'pi_no' => 'PI-'.$po->id, 'supplier_id' => $this->supplier->id, 'supplier_invoice_no' => 'INV-77'.$po->id, 'purchase_order_id' => $po->id,
            'invoice_date' => $date ?? now()->toDateString(), 'due_date' => now()->addDays(30)->toDateString(),
            'subtotal' => 300000, 'tax' => 0, 'total' => 300000, 'match_status' => $status, 'recorded_by' => $this->accountant->id,
        ]);
    }

    private function payment(PurchaseInvoice $inv): SupplierPayment
    {
        return SupplierPayment::create(['payment_no' => 'PAY-1', 'purchase_invoice_id' => $inv->id, 'amount' => 300000, 'paid_on' => now()->toDateString(),
            'method' => 'bank_transfer', 'reference' => 'TT-55', 'recorded_by' => $this->accountant->id]);
    }

    private function expense(): Expense
    {
        return Expense::create(['project_id' => $this->project->id, 'category_id' => ExpenseCategory::create(['name' => 'Transport'])->id,
            'incurred_on' => now()->toDateString(), 'amount' => 85000, 'payment_mode' => 'cash', 'description' => 'Boda trips', 'recorded_by' => $this->accountant->id]);
    }

    private function quickbooksConnected(): void
    {
        AppSetting::put('acct_provider', 'quickbooks');
        S::put('client_id', 'ABcid');
        S::putSecret('client_secret', 'shh');
        S::put('realm_id', '9130');
        S::putSecret('access_token', 'qb-access');
        S::putSecret('refresh_token', 'qb-refresh');
        S::put('token_expires', (string) (time() + 3000));
        S::put('environment', 'sandbox');
        foreach (['purchases_account' => '80', 'bank_account' => '35', 'expenses_account' => '60'] as $k => $v) {
            S::put($k, $v);
        }
        AppSetting::put('acct_sync_from', now()->subDay()->toDateString());
    }

    public function test_quickbooks_oauth_connect_checks_state_and_stores_tokens_encrypted(): void
    {
        $this->actingAs($this->admin)->put(route('integrations.accounting.update'), [
            'provider' => 'quickbooks', 'client_id' => 'ABcid', 'client_secret' => 'shh', 'environment' => 'sandbox',
        ])->assertSessionHasNoErrors();
        $this->assertSame(now()->toDateString(), S::syncFrom()); // nothing older is ever sent

        $redirect = $this->actingAs($this->admin)->get(route('integrations.accounting.connect', 'quickbooks'));
        $location = $redirect->headers->get('Location');
        $this->assertStringStartsWith('https://appcenter.intuit.com/connect/oauth2?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $q);
        $this->assertSame('com.intuit.quickbooks.accounting', $q['scope']);

        // A forged callback (wrong state) is refused.
        $this->actingAs($this->admin)->get(route('integrations.accounting.callback', ['state' => 'nope', 'code' => 'x', 'realmId' => '1']))
            ->assertSessionHasErrors('accounting');

        $this->actingAs($this->admin)->get(route('integrations.accounting.connect', 'quickbooks'));
        $state = session('accounting_oauth.state');
        Http::fake([
            'oauth.platform.intuit.com/*' => Http::response(['access_token' => 'qb-access', 'refresh_token' => 'qb-refresh', 'expires_in' => 3600]),
            'sandbox-quickbooks.api.intuit.com/*' => Http::response(['CompanyInfo' => ['CompanyName' => 'Kemmy Construction']]),
        ]);
        $this->actingAs($this->admin)->get(route('integrations.accounting.callback', ['state' => $state, 'code' => 'auth-code', 'realmId' => '9130']))
            ->assertSessionHas('status');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'tokens/bearer') && $r['code'] === 'auth-code' && $r->hasHeader('Authorization', 'Basic '.base64_encode('ABcid:shh')));
        $this->assertTrue(S::connected());
        $this->assertSame('qb-refresh', S::secret('refresh_token'));
        $this->assertNotSame('qb-refresh', S::get('refresh_token'));
        $this->actingAs($this->admin)->get(route('integrations.index'))->assertOk()->assertDontSee('qb-refresh')->assertSee('Kemmy Construction');
    }

    public function test_quickbooks_bill_then_linked_payment_and_expense(): void
    {
        $this->quickbooksConnected();
        $inv = $this->invoice();
        $this->payment($inv);
        $this->expense();
        $this->invoice(null, 'exception'); // unapproved exception: never sent
        Http::fake([
            '*/query*' => Http::response(['QueryResponse' => []]),
            '*/vendor*' => Http::response(['Vendor' => ['Id' => '58']]),
            '*/bill?*' => Http::response(['Bill' => ['Id' => '146']]),
            '*/billpayment*' => Http::response(['BillPayment' => ['Id' => '147']]),
            '*/purchase?*' => Http::response(['Purchase' => ['Id' => '148']]),
        ]);

        $this->assertSame(['synced' => 3, 'failed' => 0], app(AccountingSyncService::class)->syncPending());

        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/v3/company/9130/query') && str_contains(urldecode($r->url()), "DisplayName = 'Hima Cement\\'s Ltd'"));
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/bill?') && str_contains($r->url(), 'requestid=cms-bill-'.$inv->id)
            && $r['VendorRef']['value'] === '58' && $r['Line'][0]['AccountBasedExpenseLineDetail']['AccountRef']['value'] === '80' && $r['Line'][0]['Amount'] == 300000);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/billpayment') && $r['Line'][0]['LinkedTxn'][0]['TxnId'] === '146'
            && $r['CheckPayment']['BankAccountRef']['value'] === '35');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/purchase?') && $r['PaymentType'] === 'Cash'
            && $r['Line'][0]['AccountBasedExpenseLineDetail']['AccountRef']['value'] === '60');
        $this->assertSame('146', AccountingSync::where('syncable_type', PurchaseInvoice::class)->value('external_id'));

        // Each document goes once.
        Http::fake();
        $this->assertSame(['synced' => 0, 'failed' => 0], app(AccountingSyncService::class)->syncPending());
        Http::assertNothingSent();
    }

    public function test_expired_token_is_refreshed_and_failures_are_logged_then_retried(): void
    {
        $this->quickbooksConnected();
        S::put('token_expires', '1');
        $this->invoice();
        Http::fake([
            'oauth.platform.intuit.com/*' => Http::response(['access_token' => 'new-access', 'refresh_token' => 'new-refresh', 'expires_in' => 3600]),
            '*/query*' => Http::response(['QueryResponse' => ['Vendor' => [['Id' => '58']]]]),
            '*/bill?*' => Http::sequence()
                ->push(['Fault' => ['Error' => [['Message' => 'Invalid Reference Id', 'Detail' => 'Account 80 is inactive']]]], 400)
                ->push(['Bill' => ['Id' => '200']]),
        ]);
        $this->assertSame(['synced' => 0, 'failed' => 1], app(AccountingSyncService::class)->syncPending());
        $this->assertSame('new-refresh', S::secret('refresh_token'));
        $row = AccountingSync::sole();
        $this->assertSame('failed', $row->status);
        $this->assertStringContainsString('Account 80 is inactive', $row->last_error);
        $this->actingAs($this->admin)->get(route('integrations.index'))->assertSee('Account 80 is inactive');

        $this->actingAs($this->admin)->post(route('integrations.accounting.retry', $row))->assertSessionHas('status');
        $this->assertSame('synced', $row->fresh()->status);
        $this->assertSame(2, $row->fresh()->attempts);
    }

    public function test_documents_before_the_start_date_are_never_sent(): void
    {
        $this->quickbooksConnected();
        $this->invoice(now()->subMonth()->toDateString());
        Http::fake();
        $this->assertSame(0, app(AccountingSyncService::class)->pendingCount());
        app(AccountingSyncService::class)->syncPending();
        Http::assertNothingSent();
    }

    public function test_sage_purchase_invoice_and_payment(): void
    {
        AppSetting::put('acct_provider', 'sage');
        S::put('client_id', 'sage-id');
        S::putSecret('client_secret', 'sage-secret');
        S::putSecret('access_token', 'sage-access');
        S::putSecret('refresh_token', 'sage-refresh');
        S::put('token_expires', (string) (time() + 3000));
        S::put('business_id', 'biz-1');
        foreach (['purchases_account' => 'led-5000', 'bank_account' => 'bank-1', 'expenses_account' => 'led-7000'] as $k => $v) {
            S::put($k, $v);
        }
        AppSetting::put('acct_sync_from', now()->subDay()->toDateString());
        $inv = $this->invoice();
        $this->payment($inv);
        Http::fake([
            'api.accounting.sage.com/v3.1/contacts?*' => Http::response(['$items' => []]),
            'api.accounting.sage.com/v3.1/contacts' => Http::response(['id' => 'contact-9']),
            'api.accounting.sage.com/v3.1/purchase_invoices' => Http::response(['id' => 'pi-sage-1']),
            'api.accounting.sage.com/v3.1/contact_payments' => Http::response(['id' => 'pay-sage-1']),
        ]);

        $this->assertSame(['synced' => 2, 'failed' => 0], app(AccountingSyncService::class)->syncPending());
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/purchase_invoices') && $r->hasHeader('X-Business', 'biz-1')
            && $r['purchase_invoice']['contact_id'] === 'contact-9' && $r['purchase_invoice']['invoice_lines'][0]['ledger_account_id'] === 'led-5000');
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/contact_payments')
            && $r['contact_payment']['allocated_artefacts'][0]['artefact_id'] === 'pi-sage-1' && $r['contact_payment']['bank_account_id'] === 'bank-1');
    }

    public function test_tally_purchase_voucher_xml(): void
    {
        AppSetting::put('acct_provider', 'tally');
        S::put('host', '192.168.1.20');
        S::put('port', '9000');
        S::put('company', 'Kemmy & Sons');
        foreach (['purchases_account' => 'Purchase Accounts', 'bank_account' => 'Stanbic Bank', 'expenses_account' => 'Site Expenses'] as $k => $v) {
            S::put($k, $v);
        }
        AppSetting::put('acct_sync_from', now()->subDay()->toDateString());
        $this->invoice();
        $ok = '<RESPONSE><CREATED>1</CREATED><ALTERED>0</ALTERED><LASTVCHID>812</LASTVCHID><ERRORS>0</ERRORS></RESPONSE>';
        Http::fake(['192.168.1.20:9000*' => Http::sequence()->push($ok)->push($ok)
            ->push('<RESPONSE><CREATED>0</CREATED><ERRORS>1</ERRORS><LINEERROR>Ledger \'Site Expenses\' does not exist!</LINEERROR></RESPONSE>')]);

        $this->assertSame(['synced' => 1, 'failed' => 0], app(AccountingSyncService::class)->syncPending());
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'http://192.168.1.20:9000' && str_contains($r->body(), '<PARENT>Sundry Creditors</PARENT>'));
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->body(), '<VOUCHER VCHTYPE="Purchase"')
            && str_contains($r->body(), '<SVCURRENTCOMPANY>Kemmy &amp; Sons</SVCURRENTCOMPANY>')
            && str_contains($r->body(), '<LEDGERNAME>Purchase Accounts</LEDGERNAME><ISDEEMEDPOSITIVE>Yes</ISDEEMEDPOSITIVE><AMOUNT>-300000.00</AMOUNT>')
            && str_contains($r->body(), '<LEDGERNAME>Hima Cement&apos;s Ltd</LEDGERNAME><ISDEEMEDPOSITIVE>No</ISDEEMEDPOSITIVE><AMOUNT>300000.00</AMOUNT>'));
        $this->assertSame('812', AccountingSync::sole()->external_id);

        // Tally's own error text reaches the admin.
        $this->expense();
        app(AccountingSyncService::class)->syncPending();
        $this->assertStringContainsString("Ledger 'Site Expenses' does not exist!", AccountingSync::where('status', 'failed')->value('last_error'));
    }

    public function test_setup_checklist_ticks_off_as_the_admin_goes(): void
    {
        $done = fn () => collect(S::setupSteps(S::provider()))->where('done', true)->pluck('key')->all();
        $this->actingAs($this->admin)->get(route('integrations.index'))->assertOk()
            ->assertSee('Setup checklist')->assertSee('0 of 7 done')->assertSee('developer.intuit.com')->assertSee('developerselfservice.sageone.com')
            ->assertSee(route('integrations.accounting.callback'));

        $this->actingAs($this->admin)->put(route('integrations.accounting.update'), ['provider' => 'tally', 'host' => '192.168.1.20', 'port' => 9000, 'company' => 'Kemmy & Sons']);
        $this->assertSame(['choose', 'details'], $done());
        // Only the chosen package's guide is shown.
        $this->actingAs($this->admin)->get(route('integrations.index'))->assertSee('Client/Server configuration')->assertDontSee('developerselfservice.sageone.com');

        Http::fake(['192.168.1.20:9000*' => Http::response('<ENVELOPE><BODY><DATA><COLLECTION><COMPANY NAME="Kemmy &amp; Sons"/></COLLECTION></DATA></BODY></ENVELOPE>')]);
        $this->actingAs($this->admin)->post(route('integrations.accounting.test'));
        $this->assertContains('connect', $done());

        // A new address must be tested again.
        $this->actingAs($this->admin)->put(route('integrations.accounting.update'), ['provider' => 'tally', 'host' => '192.168.1.21', 'port' => 9000, 'company' => 'Kemmy & Sons']);
        $this->assertNotContains('connect', $done());

        S::markVerified();
        foreach (['purchases_account' => 'Purchase Accounts', 'bank_account' => 'Stanbic Bank', 'expenses_account' => 'Site Expenses'] as $k => $v) {
            S::put($k, $v);
        }
        AppSetting::put('acct_auto_sync', '1');
        $this->assertSame(['choose', 'details', 'connect', 'accounts', 'map', 'auto'], $done());
        $this->assertCount(7, collect(S::setupSteps('tally', 1))->where('done', true));
    }

    public function test_only_admin_manages_accounting_and_command_respects_auto_sync(): void
    {
        $this->actingAs($this->accountant)->put(route('integrations.accounting.update'), ['provider' => 'tally'])->assertForbidden();
        $this->actingAs($this->accountant)->post(route('integrations.accounting.sync'))->assertForbidden();
        $this->artisan('cms:accounting-sync')->expectsOutputToContain('No accounting package')->assertExitCode(0);
        $this->quickbooksConnected();
        $this->artisan('cms:accounting-sync')->expectsOutputToContain('Automatic sync is off')->assertExitCode(0);
    }
}
