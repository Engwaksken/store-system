<?php

namespace App\Http\Controllers;

use App\Models\AccountingSync;
use App\Models\ActivityLog;
use App\Models\AppSetting;
use App\Services\Accounting\AccountingException;
use App\Services\Accounting\AccountingSettings as S;
use App\Services\Accounting\AccountingSyncService;
use App\Services\Accounting\Drivers\QuickBooksDriver;
use App\Services\Accounting\Drivers\SageDriver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Owner/Admin: connect QuickBooks Online, Sage Business Cloud Accounting or Tally, map accounts and sync. */
class AccountingIntegrationController extends Controller
{
    public function __construct(private AccountingSyncService $sync) {}

    public static function redirectUri(): string
    {
        return route('integrations.accounting.callback');
    }

    private function back(string $msg, bool $ok = true)
    {
        $r = redirect()->to(route('integrations.index').'#accounting');

        return $ok ? $r->with('status', $msg) : $r->withErrors(['accounting' => $msg]);
    }

    public function update(Request $request)
    {
        Gate::authorize('manage-settings');
        $data = $request->validate([
            'provider' => ['nullable', Rule::in(array_keys(S::PROVIDERS))],
            'client_id' => 'nullable|string|max:255',
            'client_secret' => 'nullable|string|max:500',
            'environment' => 'nullable|in:sandbox,production',
            'host' => ['nullable', 'string', 'max:255', 'regex:#^(https?://)?[A-Za-z0-9.\-]+$#'],
            'port' => 'nullable|integer|between:1,65535',
            'company' => 'nullable|string|max:255',
            'tax_rate_id' => 'nullable|string|max:100',
            'mappings' => 'nullable|array',
            'mappings.*' => 'nullable|string|max:255',
            'auto_sync' => 'nullable|boolean',
            'sync_from' => 'nullable|date',
        ], ['host.regex' => 'Enter the Tally computer\'s name or IP address, e.g. 192.168.1.20.']);
        $before = S::provider();
        $provider = $data['provider'] ?? null;
        AppSetting::put('acct_provider', $provider);
        if ($provider) {
            $address = fn () => [S::get('host', $provider), S::get('port', $provider), S::get('company', $provider)];
            $wasAddress = $address();
            foreach (['client_id', 'environment', 'host', 'port', 'company', 'tax_rate_id'] as $k) {
                if ($request->has($k)) {
                    S::put($k, isset($data[$k]) ? trim((string) $data[$k]) : null, $provider);
                }
            }
            if ($address() !== $wasAddress) {
                S::put('verified_at', null, $provider); // a new Tally address has not been tested yet
            }
            if (filled($data['client_secret'] ?? null)) {
                S::putSecret('client_secret', trim($data['client_secret']), $provider);
            }
            foreach (array_keys(S::MAPPINGS) as $k) {
                if ($request->has("mappings.$k")) {
                    S::put($k, filled($data['mappings'][$k] ?? null) ? trim($data['mappings'][$k]) : null, $provider);
                }
            }
        }
        AppSetting::put('acct_auto_sync', $request->boolean('auto_sync') ? '1' : null);
        // Default start date: today, so connecting never pushes old history by surprise.
        AppSetting::put('acct_sync_from', $data['sync_from'] ?? (S::syncFrom() ?? now()->toDateString()));
        ActivityLog::record('integrations.accounting', 'Accounting integration settings saved'.($before !== $provider ? ' (package: '.($provider ? S::PROVIDERS[$provider] : 'none').')' : ''));

        return $this->back('Accounting settings saved.');
    }

    /** Sends the admin to Intuit / Sage to approve access. */
    public function connect(Request $request, string $provider)
    {
        Gate::authorize('manage-settings');
        abort_unless(in_array($provider, ['quickbooks', 'sage'], true), 404);
        if (! S::get('client_id', $provider) || ! S::secret('client_secret', $provider)) {
            return $this->back('Enter and save the client ID and client secret first.', false);
        }
        $state = Str::random(40);
        $request->session()->put('accounting_oauth', ['state' => $state, 'provider' => $provider]);

        return redirect()->away($provider === 'quickbooks'
            ? QuickBooksDriver::authorizeUrl($state, self::redirectUri())
            : SageDriver::authorizeUrl($state, self::redirectUri()));
    }

    public function callback(Request $request)
    {
        Gate::authorize('manage-settings');
        $pending = $request->session()->pull('accounting_oauth');
        if (! is_array($pending) || ! hash_equals((string) $pending['state'], (string) $request->query('state'))) {
            return $this->back('The connection request expired or did not come from this page. Try Connect again.', false);
        }
        if ($request->filled('error')) {
            return $this->back('Access was not granted: '.$request->query('error_description', $request->query('error')), false);
        }
        try {
            if ($pending['provider'] === 'quickbooks') {
                QuickBooksDriver::exchange((string) $request->query('code'), (string) $request->query('realmId'), self::redirectUri());
            } else {
                SageDriver::exchange((string) $request->query('code'), self::redirectUri());
            }
            $name = $this->sync->driver($pending['provider'])->test();
            S::markVerified($pending['provider']);
        } catch (AccountingException $e) {
            return $this->back($e->getMessage(), false);
        }
        AppSetting::put('acct_provider', $pending['provider']);
        ActivityLog::record('integrations.accounting', 'Connected to '.S::PROVIDERS[$pending['provider']].' ('.$name.')');

        return $this->back('Connected to '.S::PROVIDERS[$pending['provider']].': '.$name.'. Now load and map the accounts.');
    }

    public function disconnect(string $provider)
    {
        Gate::authorize('manage-settings');
        match ($provider) {
            'quickbooks' => QuickBooksDriver::disconnect(),
            'sage' => SageDriver::disconnect(),
            default => abort(404),
        };
        ActivityLog::record('integrations.accounting', 'Disconnected from '.S::PROVIDERS[$provider]);

        return $this->back(S::PROVIDERS[$provider].' disconnected.');
    }

    public function test()
    {
        Gate::authorize('manage-settings');
        try {
            $name = $this->sync->driver()->test();
        } catch (AccountingException $e) {
            return $this->back($e->getMessage(), false);
        }
        S::markVerified();

        return $this->back('Connection works: '.$name.'.');
    }

    /** Fetches the chart of accounts / ledgers so the admin can pick from a list. */
    public function accounts()
    {
        Gate::authorize('manage-settings');
        try {
            $accounts = $this->sync->driver()->accounts();
        } catch (AccountingException $e) {
            return $this->back($e->getMessage(), false);
        }
        S::put('accounts_cache', json_encode($accounts) ?: null);
        S::markVerified();

        return $this->back(count($accounts).' accounts loaded. Choose them below and save.');
    }

    public function syncNow()
    {
        Gate::authorize('manage-settings');
        if (! S::ready()) {
            return $this->back('Connect the accounting package and map all three accounts first.', false);
        }
        $stats = $this->sync->syncPending(50);
        ActivityLog::record('accounting.sync', "Accounting sync run by hand: {$stats['synced']} sent, {$stats['failed']} failed");

        return $this->back("Sent {$stats['synced']} document(s)".($stats['failed'] ? ", {$stats['failed']} failed (see the log below)" : '').'.', $stats['failed'] === 0);
    }

    public function retry(AccountingSync $sync)
    {
        Gate::authorize('manage-settings');
        $doc = $sync->syncable;
        abort_unless($doc !== null && $sync->status === 'failed', 404);
        $row = $this->sync->sync($doc);

        return $this->back($row->status === 'synced' ? $sync->documentLabel().' sent.' : $sync->documentLabel().' failed again: '.$row->last_error, $row->status === 'synced');
    }

    public function retryAll()
    {
        Gate::authorize('manage-settings');
        $n = $this->sync->resetFailures();

        return $this->back("{$n} failed document(s) will be tried again on the next sync.");
    }
}
