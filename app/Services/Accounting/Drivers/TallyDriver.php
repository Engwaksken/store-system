<?php

namespace App\Services\Accounting\Drivers;

use App\Models\Expense;
use App\Models\PurchaseInvoice;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Services\Accounting\AccountingException;
use App\Services\Accounting\AccountingSettings as S;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use SimpleXMLElement;

/**
 * TallyPrime / Tally.ERP 9 through its XML server (Help > Settings > Connectivity: "Client/Server" with a port,
 * 9000 by default). The store server must reach the Tally PC on the office network. Invoices become Purchase
 * vouchers, payments and expenses Payment vouchers. Supplier ledgers are created under Sundry Creditors.
 *
 * Tally signs amounts: debits are negative with ISDEEMEDPOSITIVE=Yes, credits positive with No.
 */
class TallyDriver implements AccountingDriver
{
    private const P = 'tally';

    private function url(): string
    {
        $host = rtrim((string) S::get('host', self::P), '/');
        if (! preg_match('#^https?://#i', $host)) {
            $host = 'http://'.$host;
        }

        return $host.':'.((int) (S::get('port', self::P) ?: 9000));
    }

    private function company(): string
    {
        return (string) S::get('company', self::P);
    }

    private function post(string $xml): SimpleXMLElement
    {
        try {
            $res = Http::withBody($xml, 'text/xml; charset=utf-8')->timeout(30)->post($this->url());
        } catch (ConnectionException $e) {
            throw new AccountingException('Could not reach Tally at '.$this->url().'. Is Tally open with the XML server on? ('.$e->getMessage().')');
        }
        if (! $res->successful()) {
            throw new AccountingException('Tally answered '.$res->status().'.');
        }
        $body = trim(preg_replace('/&#(?:[0-8]|1[0-9]|2[0-9]|3[01]);/', '', $res->body()) ?? ''); // Tally may send control characters
        $prev = libxml_use_internal_errors(true);
        $doc = simplexml_load_string($body, SimpleXMLElement::class, LIBXML_NONET);
        libxml_use_internal_errors($prev);
        if ($doc === false) {
            throw new AccountingException('Tally sent an answer that is not XML.');
        }

        return $doc;
    }

    private static function e(string $s): string
    {
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function import(string $report, string $message): SimpleXMLElement
    {
        $xml = '<ENVELOPE><HEADER><TALLYREQUEST>Import Data</TALLYREQUEST></HEADER><BODY><IMPORTDATA><REQUESTDESC>'
            .'<REPORTNAME>'.$report.'</REPORTNAME><STATICVARIABLES><SVCURRENTCOMPANY>'.self::e($this->company()).'</SVCURRENTCOMPANY></STATICVARIABLES>'
            .'</REQUESTDESC><REQUESTDATA><TALLYMESSAGE xmlns:UDF="TallyUDF">'.$message.'</TALLYMESSAGE></REQUESTDATA></IMPORTDATA></BODY></ENVELOPE>';

        return $this->post($xml);
    }

    /** Created voucher id; throws with Tally's own error text otherwise. */
    private function importVoucher(string $voucher): string
    {
        $r = $this->import('Vouchers', $voucher);
        $errors = (int) ($r->xpath('//ERRORS')[0] ?? 0);
        $created = (int) ($r->xpath('//CREATED')[0] ?? 0);
        if ($errors > 0 || $created < 1) {
            $lineErrors = array_map('strval', $r->xpath('//LINEERROR') ?: []);
            throw new AccountingException('Tally did not accept the voucher: '.($lineErrors ? implode(' ', $lineErrors) : 'no voucher was created').'.');
        }

        return (string) ($r->xpath('//LASTVCHID')[0] ?? '') ?: 'created';
    }

    public function test(): string
    {
        $r = $this->post('<ENVELOPE><HEADER><VERSION>1</VERSION><TALLYREQUEST>Export</TALLYREQUEST><TYPE>Collection</TYPE><ID>List of Companies</ID></HEADER>'
            .'<BODY><DESC><STATICVARIABLES><SVEXPORTFORMAT>$$SysName:XML</SVEXPORTFORMAT></STATICVARIABLES></DESC></BODY></ENVELOPE>');
        $names = array_map(fn ($n) => trim((string) ($n['NAME'] ?? $n->NAME ?? '')), $r->xpath('//COMPANY') ?: []);
        if (! in_array($this->company(), $names, true)) {
            throw new AccountingException('Tally is reachable, but the company "'.$this->company().'" is not open in it'.($names ? ' (open: '.implode(', ', array_filter($names)).')' : '').'.');
        }

        return $this->company();
    }

    public function accounts(): array
    {
        $r = $this->post('<ENVELOPE><HEADER><VERSION>1</VERSION><TALLYREQUEST>Export</TALLYREQUEST><TYPE>Collection</TYPE><ID>List of Ledgers</ID></HEADER>'
            .'<BODY><DESC><STATICVARIABLES><SVCURRENTCOMPANY>'.self::e($this->company()).'</SVCURRENTCOMPANY><SVEXPORTFORMAT>$$SysName:XML</SVEXPORTFORMAT></STATICVARIABLES>'
            .'<TDL><TDLMESSAGE><COLLECTION NAME="List of Ledgers" ISMODIFY="No"><TYPE>Ledger</TYPE><FETCH>Name, Parent</FETCH></COLLECTION></TDLMESSAGE></TDL></DESC></BODY></ENVELOPE>');

        return collect($r->xpath('//LEDGER') ?: [])->mapWithKeys(function ($l) {
            $name = trim((string) ($l['NAME'] ?? $l->NAME ?? ''));

            return $name === '' ? [] : [$name => $name.(trim((string) $l->PARENT) !== '' ? ' ('.trim((string) $l->PARENT).')' : '')];
        })->sort()->all();
    }

    /** The supplier's ledger; created under Sundry Creditors (Tally ignores the create when it already exists). */
    private function supplierLedger(Supplier $s): string
    {
        $name = mb_substr(trim($s->name), 0, 100);
        $this->import('All Masters', '<LEDGER NAME="'.self::e($name).'" ACTION="Create"><NAME.LIST><NAME>'.self::e($name).'</NAME></NAME.LIST>'
            .'<PARENT>Sundry Creditors</PARENT><ISBILLWISEON>Yes</ISBILLWISEON></LEDGER>');

        return $name;
    }

    private static function amount(string $value, bool $debit): string
    {
        return ($debit ? '-' : '').number_format((float) $value, 2, '.', '');
    }

    private static function entry(string $ledger, string $value, bool $debit, string $billRef = '', string $billType = ''): string
    {
        $bill = $billRef !== '' ? '<BILLALLOCATIONS.LIST><NAME>'.self::e($billRef).'</NAME><BILLTYPE>'.$billType.'</BILLTYPE><AMOUNT>'.self::amount($value, $debit).'</AMOUNT></BILLALLOCATIONS.LIST>' : '';

        return '<ALLLEDGERENTRIES.LIST><LEDGERNAME>'.self::e($ledger).'</LEDGERNAME><ISDEEMEDPOSITIVE>'.($debit ? 'Yes' : 'No').'</ISDEEMEDPOSITIVE>'
            .'<AMOUNT>'.self::amount($value, $debit).'</AMOUNT>'.$bill.'</ALLLEDGERENTRIES.LIST>';
    }

    private static function voucher(string $type, \DateTimeInterface $date, string $number, string $narration, string $party, string $entries, string $reference = ''): string
    {
        return '<VOUCHER VCHTYPE="'.$type.'" ACTION="Create"><DATE>'.$date->format('Ymd').'</DATE><VOUCHERTYPENAME>'.$type.'</VOUCHERTYPENAME>'
            .'<VOUCHERNUMBER>'.self::e($number).'</VOUCHERNUMBER>'.($reference !== '' ? '<REFERENCE>'.self::e($reference).'</REFERENCE>' : '')
            .($party !== '' ? '<PARTYLEDGERNAME>'.self::e($party).'</PARTYLEDGERNAME>' : '')
            .'<NARRATION>'.self::e(mb_substr($narration, 0, 500)).'</NARRATION>'.$entries.'</VOUCHER>';
    }

    public function pushBill(PurchaseInvoice $invoice): string
    {
        $invoice->loadMissing('supplier', 'order');
        $party = $this->supplierLedger($invoice->supplier);
        $ref = (string) ($invoice->supplier_invoice_no ?: $invoice->pi_no);
        $entries = self::entry($party, (string) $invoice->total, false, $ref, 'New Ref')
            .self::entry((string) S::get('purchases_account', self::P), (string) $invoice->total, true);

        return $this->importVoucher(self::voucher('Purchase', $invoice->invoice_date, $invoice->pi_no,
            'Supplier invoice '.$ref.($invoice->order ? ' for '.$invoice->order->po_no : '').' (store system '.$invoice->pi_no.')', $party, $entries, $ref));
    }

    public function pushPayment(SupplierPayment $payment, string $billExternalId): string
    {
        $payment->loadMissing('invoice.supplier');
        $party = $this->supplierLedger($payment->invoice->supplier);
        $ref = (string) ($payment->invoice->supplier_invoice_no ?: $payment->invoice->pi_no);
        $entries = self::entry($party, (string) $payment->amount, true, $ref, 'Agst Ref')
            .self::entry((string) S::get('bank_account', self::P), (string) $payment->amount, false);

        return $this->importVoucher(self::voucher('Payment', $payment->paid_on, $payment->payment_no,
            'Payment of '.$ref.' by '.$payment->method.($payment->reference ? ' ('.$payment->reference.')' : ''), $party, $entries));
    }

    public function pushExpense(Expense $expense): string
    {
        $expense->loadMissing('project', 'category');
        $entries = self::entry((string) S::get('expenses_account', self::P), (string) $expense->amount, true)
            .self::entry((string) S::get('bank_account', self::P), (string) $expense->amount, false);

        return $this->importVoucher(self::voucher('Payment', $expense->incurred_on, 'EXP-'.$expense->id,
            trim(($expense->project?->code ? $expense->project->code.' ' : '').($expense->category?->name ? $expense->category->name.': ' : '').$expense->description), '', $entries,
            (string) $expense->reference));
    }
}
