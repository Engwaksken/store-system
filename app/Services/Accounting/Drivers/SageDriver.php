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
 * Sage Business Cloud Accounting (Sage Accounting) over API v3.1 with OAuth 2.0. Invoices become purchase invoices,
 * payments vendor contact payments allocated to them, and cash expenses other payments.
 */
class SageDriver implements AccountingDriver
{
    public const AUTHORIZE = 'https://www.sageone.com/oauth2/auth/central?filter=apiv3.1';

    public const TOKEN = 'https://oauth.accounting.sage.com/token';

    public const API = 'https://api.accounting.sage.com/v3.1';

    private const P = 'sage';

    // ---------------------------------------------------------------- OAuth

    public static function authorizeUrl(string $state, string $redirect): string
    {
        return self::AUTHORIZE.'&'.http_build_query([
            'response_type' => 'code', 'client_id' => S::get('client_id', self::P), 'redirect_uri' => $redirect,
            'scope' => 'full_access', 'state' => $state,
        ]);
    }

    public static function exchange(string $code, string $redirect): void
    {
        self::storeTokens(self::tokenRequest(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $redirect]));
        // The business to post into: the lead business of the account that signed in.
        $driver = new self;
        $businesses = $driver->call('GET', '/businesses', [], [], false);
        $lead = collect($businesses)->first(fn ($b) => ! empty($b['is_lead_business'])) ?? ($businesses[0] ?? null);
        if (! $lead) {
            throw new AccountingException('That Sage account has no business to post into.');
        }
        S::put('business_id', (string) $lead['id'], self::P);
        S::put('company_name', (string) ($lead['name'] ?? $lead['displayed_as'] ?? ''), self::P);
    }

    public static function disconnect(): void
    {
        foreach (['access_token', 'refresh_token'] as $k) {
            S::putSecret($k, null, self::P);
        }
        foreach (['business_id', 'token_expires', 'company_name', 'accounts_cache'] as $k) {
            S::put($k, null, self::P);
        }
    }

    private static function tokenRequest(array $form): array
    {
        $id = S::get('client_id', self::P);
        $secret = S::secret('client_secret', self::P);
        if (! $id || ! $secret) {
            throw new AccountingException('Enter the Sage client ID and client secret first.');
        }
        try {
            $res = Http::asForm()->acceptJson()->timeout(20)->post(self::TOKEN, $form + ['client_id' => $id, 'client_secret' => $secret]);
        } catch (ConnectionException $e) {
            throw new AccountingException('Could not reach Sage: '.$e->getMessage());
        }
        if (! $res->successful() || ! $res->json('access_token')) {
            throw new AccountingException('Sage refused the sign-in ('.$res->status().'): '.($res->json('error_description') ?? $res->json('error') ?? 'no details').'. Connect Sage again.');
        }

        return $res->json();
    }

    private static function storeTokens(array $t): void
    {
        S::putSecret('access_token', $t['access_token'], self::P);
        if (! empty($t['refresh_token'])) {
            S::putSecret('refresh_token', $t['refresh_token'], self::P); // Sage rotates the refresh token on every use
        }
        S::put('token_expires', (string) (time() + (int) ($t['expires_in'] ?? 300) - 30), self::P);
    }

    private function accessToken(bool $forceRefresh = false): string
    {
        $token = S::secret('access_token', self::P);
        if ($forceRefresh || ! $token || (int) S::get('token_expires', self::P) < time()) {
            $refresh = S::secret('refresh_token', self::P) ?? throw new AccountingException('Sage is not connected.');
            self::storeTokens(self::tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $refresh]));
            $token = (string) S::secret('access_token', self::P);
        }

        return $token;
    }

    // ---------------------------------------------------------------- API

    /** @param array<string, mixed> $query */
    private function call(string $method, string $path, array $body = [], array $query = [], bool $withBusiness = true): array
    {
        $send = function (bool $refresh) use ($method, $path, $body, $query, $withBusiness): Response {
            $req = Http::withToken($this->accessToken($refresh))->acceptJson()->timeout(30);
            if ($withBusiness) {
                $req = $req->withHeaders(['X-Business' => (string) S::get('business_id', self::P)]);
            }

            return $method === 'GET' ? $req->get(self::API.$path, $query) : $req->post(self::API.$path, $body);
        };
        try {
            $res = $send(false);
            if ($res->status() === 401) {
                $res = $send(true);
            }
        } catch (ConnectionException $e) {
            throw new AccountingException('Could not reach Sage: '.$e->getMessage());
        }
        if (! $res->successful()) {
            $err = $res->json('0') ?? $res->json();
            $msg = is_array($err) ? trim(($err['$message'] ?? $err['message'] ?? '').' '.($err['$source'] ?? '')) : '';
            throw new AccountingException('Sage refused it ('.$res->status().'): '.($msg ?: mb_strimwidth($res->body(), 0, 300, '...')));
        }

        return $res->json() ?? [];
    }

    public function test(): string
    {
        $b = $this->call('GET', '/businesses/'.rawurlencode((string) S::get('business_id', self::P)), [], [], false);
        $name = (string) ($b['name'] ?? $b['displayed_as'] ?? '');
        S::put('company_name', $name ?: null, self::P);

        return $name ?: 'Sage business';
    }

    public function accounts(): array
    {
        $ledgers = collect($this->call('GET', '/ledger_accounts', [], ['items_per_page' => 200, 'visible_in' => 'journals'])['$items'] ?? [])
            ->mapWithKeys(fn ($a) => [(string) $a['id'] => 'Ledger: '.($a['displayed_as'] ?? $a['id'])]);
        $banks = collect($this->call('GET', '/bank_accounts', [], ['items_per_page' => 100])['$items'] ?? [])
            ->mapWithKeys(fn ($a) => [(string) $a['id'] => 'Bank: '.($a['displayed_as'] ?? $a['id'])]);

        return $banks->union($ledgers)->all();
    }

    private function contactId(Supplier $s): string
    {
        $found = collect($this->call('GET', '/contacts', [], ['search' => mb_substr($s->name, 0, 100), 'contact_type_id' => 'VENDOR'])['$items'] ?? [])
            ->first(fn ($c) => mb_strtolower((string) ($c['displayed_as'] ?? $c['name'] ?? '')) === mb_strtolower($s->name) || str_starts_with(mb_strtolower((string) ($c['displayed_as'] ?? '')), mb_strtolower($s->name).' ('));
        if ($found) {
            return (string) $found['id'];
        }
        $contact = array_filter([
            'name' => mb_substr($s->name, 0, 100), 'contact_type_ids' => ['VENDOR'], 'reference' => mb_substr((string) $s->code, 0, 50),
            'email' => $s->email ?: null, 'telephone' => $s->phone ?: null, 'tax_number' => $s->tin ?: null,
        ]);

        return (string) $this->call('POST', '/contacts', ['contact' => $contact])['id'];
    }

    public function pushBill(PurchaseInvoice $invoice): string
    {
        $invoice->loadMissing('supplier', 'order');
        $line = [
            'description' => 'Supplier invoice '.($invoice->supplier_invoice_no ?: $invoice->pi_no).($invoice->order ? ' for '.$invoice->order->po_no : ''),
            'ledger_account_id' => S::get('purchases_account', self::P), 'quantity' => 1,
            'unit_price' => (float) $invoice->subtotal, 'net_amount' => (float) $invoice->subtotal, 'tax_amount' => (float) $invoice->tax,
            'total_amount' => (float) $invoice->total,
        ];
        if ($rate = S::get('tax_rate_id', self::P)) {
            $line['tax_rate_id'] = $rate;
        }
        $body = ['purchase_invoice' => array_filter([
            'contact_id' => $this->contactId($invoice->supplier), 'date' => $invoice->invoice_date->toDateString(),
            'due_date' => $invoice->due_date?->toDateString(), 'vendor_reference' => mb_substr((string) $invoice->supplier_invoice_no, 0, 25) ?: null,
            'reference' => $invoice->pi_no, 'notes' => $invoice->order ? 'Store system PO '.$invoice->order->po_no : null,
            'invoice_lines' => [$line],
        ], fn ($v) => $v !== null)];

        return (string) $this->call('POST', '/purchase_invoices', $body)['id'];
    }

    public function pushPayment(SupplierPayment $payment, string $billExternalId): string
    {
        $payment->loadMissing('invoice.supplier');
        $body = ['contact_payment' => [
            'transaction_type_id' => 'VENDOR_PAYMENT', 'contact_id' => $this->contactId($payment->invoice->supplier),
            'bank_account_id' => S::get('bank_account', self::P), 'date' => $payment->paid_on->toDateString(),
            'total_amount' => (float) $payment->amount, 'reference' => mb_substr($payment->payment_no.' '.$payment->reference, 0, 25),
            'allocated_artefacts' => [['artefact_id' => $billExternalId, 'amount' => (float) $payment->amount]],
        ]];

        return (string) $this->call('POST', '/contact_payments', $body)['id'];
    }

    public function pushExpense(Expense $expense): string
    {
        $expense->loadMissing('project', 'category');
        $body = ['other_payment' => [
            'transaction_type_id' => 'OTHER_PAYMENT', 'bank_account_id' => S::get('bank_account', self::P),
            'date' => $expense->incurred_on->toDateString(), 'total_amount' => (float) $expense->amount,
            'reference' => mb_substr((string) ($expense->reference ?: 'EXP-'.$expense->id), 0, 25),
            'payment_lines' => [[
                'ledger_account_id' => S::get('expenses_account', self::P), 'total_amount' => (float) $expense->amount, 'net_amount' => (float) $expense->amount,
                'details' => mb_substr(trim(($expense->project?->code ? $expense->project->code.' ' : '').($expense->category?->name ? $expense->category->name.': ' : '').$expense->description), 0, 200),
            ]],
        ]];

        return (string) $this->call('POST', '/other_payments', $body)['id'];
    }
}
