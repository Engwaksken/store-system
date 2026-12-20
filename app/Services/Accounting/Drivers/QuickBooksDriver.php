<?php

namespace App\Services\Accounting\Drivers;

use App\Models\Expense;
use App\Models\PurchaseInvoice;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Services\Accounting\AccountingException;
use App\Services\Accounting\AccountingSettings as S;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * QuickBooks Online (Intuit) over its v3 REST API with OAuth 2.0. Invoices become Bills, payments BillPayments and
 * cash expenses Purchases (cash). Creates use Intuit's requestid, so a retry after a timeout never duplicates.
 */
class QuickBooksDriver implements AccountingDriver
{
    public const AUTHORIZE = 'https://appcenter.intuit.com/connect/oauth2';

    public const TOKEN = 'https://oauth.platform.intuit.com/oauth2/v1/tokens/bearer';

    public const REVOKE = 'https://developer.api.intuit.com/v2/oauth2/tokens/revoke';

    public const SCOPE = 'com.intuit.quickbooks.accounting';

    private const P = 'quickbooks';

    // ---------------------------------------------------------------- OAuth

    public static function authorizeUrl(string $state, string $redirect): string
    {
        return self::AUTHORIZE.'?'.http_build_query([
            'client_id' => S::get('client_id', self::P), 'response_type' => 'code', 'scope' => self::SCOPE,
            'redirect_uri' => $redirect, 'state' => $state,
        ]);
    }

    public static function exchange(string $code, string $realmId, string $redirect): void
    {
        $res = self::tokenRequest(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $redirect]);
        S::put('realm_id', $realmId, self::P);
        self::storeTokens($res);
    }

    public static function disconnect(): void
    {
        $token = S::secret('refresh_token', self::P);
        if ($token) {
            try {
                Http::withBasicAuth((string) S::get('client_id', self::P), (string) S::secret('client_secret', self::P))->acceptJson()->timeout(10)
                    ->post(self::REVOKE, ['token' => $token]);
            } catch (ConnectionException) {
                // the tokens are dropped here either way
            }
        }
        foreach (['access_token', 'refresh_token'] as $k) {
            S::putSecret($k, null, self::P);
        }
        foreach (['realm_id', 'token_expires', 'company_name', 'accounts_cache'] as $k) {
            S::put($k, null, self::P);
        }
    }

    private static function tokenRequest(array $form): array
    {
        $id = S::get('client_id', self::P);
        $secret = S::secret('client_secret', self::P);
        if (! $id || ! $secret) {
            throw new AccountingException('Enter the QuickBooks client ID and client secret first.');
        }
        try {
            $res = Http::asForm()->acceptJson()->withBasicAuth($id, $secret)->timeout(20)->post(self::TOKEN, $form);
        } catch (ConnectionException $e) {
            throw new AccountingException('Could not reach Intuit: '.$e->getMessage());
        }
        if (! $res->successful() || ! $res->json('access_token')) {
            throw new AccountingException('Intuit refused the sign-in ('.$res->status().'): '.($res->json('error_description') ?? $res->json('error') ?? 'no details').'. Connect QuickBooks again.');
        }

        return $res->json();
    }

    private static function storeTokens(array $t): void
    {
        S::putSecret('access_token', $t['access_token'], self::P);
        if (! empty($t['refresh_token'])) {
            S::putSecret('refresh_token', $t['refresh_token'], self::P);
        }
        S::put('token_expires', (string) (time() + (int) ($t['expires_in'] ?? 3600) - 60), self::P);
    }

    private function accessToken(bool $forceRefresh = false): string
    {
        $token = S::secret('access_token', self::P);
        if ($forceRefresh || ! $token || (int) S::get('token_expires', self::P) < time()) {
            $refresh = S::secret('refresh_token', self::P) ?? throw new AccountingException('QuickBooks is not connected.');
            self::storeTokens(self::tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $refresh]));
            $token = (string) S::secret('access_token', self::P);
        }

        return $token;
    }

    // ---------------------------------------------------------------- API

    private function base(): string
    {
        $host = S::get('environment', self::P) === 'sandbox' ? 'https://sandbox-quickbooks.api.intuit.com' : 'https://quickbooks.api.intuit.com';

        return $host.'/v3/company/'.rawurlencode((string) S::get('realm_id', self::P));
    }

    /** @param array<string, mixed> $query */
    private function call(string $method, string $path, array $body = [], array $query = []): array
    {
        $query += ['minorversion' => 73];
        $send = function (bool $refresh) use ($method, $path, $body, $query): Response {
            $req = Http::withToken($this->accessToken($refresh))->acceptJson()->timeout(30);

            return $method === 'GET'
                ? $req->get($this->base().$path, $query)
                : $req->withQueryParameters($query)->post($this->base().$path, $body);
        };
        try {
            $res = $send(false);
            if ($res->status() === 401) {
                $res = $send(true);
            }
        } catch (ConnectionException $e) {
            throw new AccountingException('Could not reach QuickBooks: '.$e->getMessage());
        }
        if (! $res->successful()) {
            $err = $res->json('Fault.Error.0');
            throw new AccountingException('QuickBooks refused it ('.$res->status().'): '.(is_array($err) ? trim(($err['Message'] ?? '').' '.($err['Detail'] ?? '')) : mb_strimwidth($res->body(), 0, 300, '...')));
        }

        return $res->json() ?? [];
    }

    private function query(string $sql): array
    {
        return $this->call('GET', '/query', [], ['query' => $sql])['QueryResponse'] ?? [];
    }

    public function test(): string
    {
        $name = (string) ($this->call('GET', '/companyinfo/'.rawurlencode((string) S::get('realm_id', self::P)))['CompanyInfo']['CompanyName'] ?? '');
        S::put('company_name', $name ?: null, self::P);

        return $name ?: 'QuickBooks company';
    }

    public function accounts(): array
    {
        $rows = $this->query('SELECT Id, Name, AccountType FROM Account WHERE Active = true MAXRESULTS 1000')['Account'] ?? [];

        return collect($rows)->sortBy('Name')->mapWithKeys(fn ($a) => [(string) $a['Id'] => $a['Name'].' ('.$a['AccountType'].')'])->all();
    }

    private function vendorId(Supplier $s): string
    {
        $name = mb_substr($s->name, 0, 100);
        $found = $this->query("SELECT Id FROM Vendor WHERE DisplayName = '".str_replace(['\\', "'"], ['\\\\', "\\'"], $name)."'")['Vendor'][0]['Id'] ?? null;
        if ($found) {
            return (string) $found;
        }
        $vendor = array_filter([
            'DisplayName' => $name, 'CompanyName' => $name, 'AcctNum' => mb_substr((string) $s->code, 0, 100),
            'PrimaryPhone' => $s->phone ? ['FreeFormNumber' => mb_substr($s->phone, 0, 30)] : null,
            'PrimaryEmailAddr' => $s->email ? ['Address' => $s->email] : null,
        ]);

        return (string) $this->call('POST', '/vendor', $vendor, ['requestid' => 'cms-vendor-'.$s->id])['Vendor']['Id'];
    }

    private function ref(string $mapping): array
    {
        return ['value' => (string) S::get($mapping, self::P)];
    }

    public function pushBill(PurchaseInvoice $invoice): string
    {
        $invoice->loadMissing('supplier', 'order');
        $bill = [
            'VendorRef' => ['value' => $this->vendorId($invoice->supplier)],
            'TxnDate' => $invoice->invoice_date->toDateString(),
            'DocNumber' => mb_substr((string) ($invoice->supplier_invoice_no ?: $invoice->pi_no), 0, 21),
            'PrivateNote' => 'Store system '.$invoice->pi_no.($invoice->order ? ' / '.$invoice->order->po_no : ''),
            'Line' => [[
                'DetailType' => 'AccountBasedExpenseLineDetail', 'Amount' => (float) $invoice->total,
                'Description' => 'Supplier invoice '.($invoice->supplier_invoice_no ?: $invoice->pi_no).($invoice->order ? ' for '.$invoice->order->po_no : ''),
                'AccountBasedExpenseLineDetail' => ['AccountRef' => $this->ref('purchases_account')],
            ]],
        ];
        if ($invoice->due_date) {
            $bill['DueDate'] = $invoice->due_date->toDateString();
        }

        return (string) $this->call('POST', '/bill', $bill, ['requestid' => 'cms-bill-'.$invoice->id])['Bill']['Id'];
    }

    public function pushPayment(SupplierPayment $payment, string $billExternalId): string
    {
        $payment->loadMissing('invoice.supplier');
        $body = [
            'VendorRef' => ['value' => $this->vendorId($payment->invoice->supplier)],
            'PayType' => 'Check', 'CheckPayment' => ['BankAccountRef' => $this->ref('bank_account')],
            'TotalAmt' => (float) $payment->amount, 'TxnDate' => $payment->paid_on->toDateString(),
            'DocNumber' => mb_substr($payment->payment_no, 0, 21), 'PrivateNote' => trim($payment->method.' '.$payment->reference),
            'Line' => [['Amount' => (float) $payment->amount, 'LinkedTxn' => [['TxnId' => $billExternalId, 'TxnType' => 'Bill']]]],
        ];

        return (string) $this->call('POST', '/billpayment', $body, ['requestid' => 'cms-billpayment-'.$payment->id])['BillPayment']['Id'];
    }

    public function pushExpense(Expense $expense): string
    {
        $expense->loadMissing('project', 'category');
        $body = [
            'PaymentType' => 'Cash', 'AccountRef' => $this->ref('bank_account'), 'TxnDate' => $expense->incurred_on->toDateString(),
            'PrivateNote' => mb_substr(trim(($expense->project_id ? $expense->project->code : '').' '.$expense->description), 0, 4000),
            'Line' => [[
                'DetailType' => 'AccountBasedExpenseLineDetail', 'Amount' => (float) $expense->amount,
                'Description' => mb_substr(trim(($expense->category?->name ? $expense->category->name.': ' : '').$expense->description), 0, 4000),
                'AccountBasedExpenseLineDetail' => ['AccountRef' => $this->ref('expenses_account')],
            ]],
        ];
        if ($expense->reference) {
            $body['DocNumber'] = mb_substr($expense->reference, 0, 21);
        }

        return (string) $this->call('POST', '/purchase', $body, ['requestid' => 'cms-expense-'.$expense->id])['Purchase']['Id'];
    }
}
