<?php

namespace App\Services\Accounting;

use App\Models\AccountingSync;
use App\Models\AppSetting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Accounting connection settings, kept per provider so switching back and forth keeps each one's setup.
 * Secrets (client secret, tokens) are encrypted with the app key.
 */
class AccountingSettings
{
    public const PROVIDERS = [
        'quickbooks' => 'QuickBooks Online',
        'sage' => 'Sage Business Cloud Accounting',
        'tally' => 'TallyPrime / Tally.ERP 9',
    ];

    /** Account mappings each provider needs: key => [label, hint]. */
    public const MAPPINGS = [
        'purchases_account' => ['Purchases / stock account', 'Where supplier invoices are posted (the debit side).'],
        'bank_account' => ['Bank or cash account', 'The account supplier payments and cash expenses are paid from.'],
        'expenses_account' => ['Site expenses account', 'Where cash expenses and paid claims are posted.'],
    ];

    public static function provider(): ?string
    {
        $p = AppSetting::get('acct_provider');

        return $p && isset(self::PROVIDERS[$p]) ? $p : null;
    }

    public static function get(string $key, ?string $provider = null): ?string
    {
        return AppSetting::get('acct_'.($provider ?? self::provider()).'_'.$key);
    }

    public static function put(string $key, ?string $value, ?string $provider = null): void
    {
        AppSetting::put('acct_'.($provider ?? self::provider()).'_'.$key, $value === '' ? null : $value);
    }

    public static function secret(string $key, ?string $provider = null): ?string
    {
        $v = self::get($key, $provider);
        if (! $v) {
            return null;
        }
        try {
            return Crypt::decryptString($v);
        } catch (DecryptException) {
            return null;
        }
    }

    public static function putSecret(string $key, ?string $value, ?string $provider = null): void
    {
        self::put($key, $value ? Crypt::encryptString($value) : null, $provider);
    }

    public static function autoSync(): bool
    {
        return AppSetting::get('acct_auto_sync') === '1';
    }

    /** Documents dated before this are never pushed, so connecting does not flood the books with history. */
    public static function syncFrom(): ?string
    {
        return AppSetting::get('acct_sync_from');
    }

    public static function connected(?string $provider = null): bool
    {
        $p = $provider ?? self::provider();

        return match ($p) {
            'quickbooks' => (bool) (self::get('realm_id', $p) && self::secret('refresh_token', $p)),
            'sage' => (bool) (self::secret('refresh_token', $p) && self::get('business_id', $p)),
            'tally' => (bool) (self::get('host', $p) && self::get('company', $p)),
            default => false,
        };
    }

    public static function mapped(?string $provider = null): bool
    {
        foreach (array_keys(self::MAPPINGS) as $k) {
            if (! self::get($k, $provider)) {
                return false;
            }
        }

        return true;
    }

    /** Ready to push documents. */
    public static function ready(): bool
    {
        return self::provider() !== null && self::connected() && self::mapped();
    }

    /** Records that the package answered (test, sign-in or account list), so the setup checklist can tick it off. */
    public static function markVerified(?string $provider = null): void
    {
        self::put('verified_at', now()->toIso8601String(), $provider);
    }

    /**
     * The setup checklist on the Accounting tab, in order: [key, title, hint, done].
     * Each step is worked out from what is saved, so it ticks itself off as the admin goes.
     */
    public static function setupSteps(?string $provider, int $synced = 0): array
    {
        $oauth = in_array($provider, ['quickbooks', 'sage'], true);
        $name = $provider ? self::PROVIDERS[$provider] : 'the package';
        $credentials = match (true) {
            $oauth => (bool) (self::get('client_id', $provider) && self::secret('client_secret', $provider)),
            $provider === 'tally' => (bool) (self::get('host', $provider) && self::get('company', $provider)),
            default => false,
        };
        $reached = $provider && ($oauth ? self::connected($provider) : (self::get('verified_at', $provider) || self::get('accounts_cache', $provider)));
        $mapped = $provider && self::mapped($provider);
        $loaded = $provider && (json_decode((string) self::get('accounts_cache', $provider), true) || $mapped);

        $steps = [
            ['choose', 'Choose the accounting package', 'Tick QuickBooks, Sage or Tally under "Accounting package" and press Save.', $provider !== null],
            ['details', match (true) {
                $oauth => 'Create the '.$name.' app and save its keys',
                $provider === 'tally' => 'Turn on Tally\'s XML server and save its address',
                default => 'Save the connection details',
            }, match (true) {
                $oauth => 'Paste the client ID and client secret from the developer site and press Save. See "How to set it up" below.',
                $provider === 'tally' => 'Enter the Tally computer\'s name or IP, the port and the company name exactly as in Tally, then Save.',
                default => 'Shown once the package is chosen.',
            }, $credentials],
            ['connect', $oauth ? 'Connect and approve access' : 'Test the connection',
                $oauth ? 'Press "Connect '.$name.'", sign in and approve. You come back here when it is done.'
                    : 'Press "Test connection". Tally must be open with the company loaded.', (bool) $reached],
            ['accounts', 'Load the accounts', 'Press "Load accounts" to fetch the chart of accounts'.($provider === 'tally' ? ' (ledgers)' : '').' so you can pick from a list.', (bool) $loaded],
            ['map', 'Map the three accounts', 'Choose the purchases, bank or cash, and site expenses accounts, then Save.', (bool) $mapped],
            ['auto', 'Set the start date and turn on automatic sync', 'Documents dated before the start date are never sent. Tick "Send automatically every 15 minutes" and Save.', self::autoSync()],
            ['first', 'Send the first document', 'Press "Sync now" or wait for the next automatic run, then check the sync log below.', $synced > 0],
        ];

        return array_map(fn ($s) => array_combine(['key', 'title', 'hint', 'done'], $s), $steps);
    }

    /** Data for the Accounting tab of the Integrations page. */
    public static function viewData(): array
    {
        $provider = self::provider();
        $per = [];
        foreach (array_keys(self::PROVIDERS) as $p) {
            $per[$p] = [
                'client_id' => self::get('client_id', $p), 'has_secret' => (bool) self::secret('client_secret', $p),
                'environment' => self::get('environment', $p) ?? 'production', 'connected' => self::connected($p),
                'company' => self::get('company', $p), 'company_name' => self::get('company_name', $p),
                'host' => self::get('host', $p), 'port' => self::get('port', $p) ?? '9000',
                'mappings' => collect(array_keys(self::MAPPINGS))->mapWithKeys(fn ($k) => [$k => self::get($k, $p)])->all(),
                'accounts' => json_decode((string) self::get('accounts_cache', $p), true) ?: [],
            ];
        }
        $syncs = $provider ? AccountingSync::where('provider', $provider) : null;
        $counts = $syncs ? ['synced' => (clone $syncs)->where('status', 'synced')->count(), 'failed' => (clone $syncs)->where('status', 'failed')->count()] : ['synced' => 0, 'failed' => 0];

        return ['acct' => [
            'steps' => self::setupSteps($provider, $counts['synced']),
            'redirect_uri' => route('integrations.accounting.callback'),
            'provider' => $provider, 'per' => $per, 'ready' => self::ready(), 'auto' => self::autoSync(), 'sync_from' => self::syncFrom(),
            'counts' => $counts,
            'log' => $provider ? AccountingSync::with('syncable')->where('provider', $provider)->latest('updated_at')->limit(30)->get() : collect(),
            'pending' => $provider && self::ready() ? app(AccountingSyncService::class)->pendingCount() : null,
        ]];
    }
}
