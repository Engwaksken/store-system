<?php

namespace App\Console\Commands;

use App\Services\Accounting\AccountingSettings;
use App\Services\Accounting\AccountingSyncService;
use Illuminate\Console\Command;

/** Pushes approved supplier invoices, supplier payments and expenses to QuickBooks / Sage / Tally. */
class AccountingSyncCommand extends Command
{
    protected $signature = 'cms:accounting-sync {--limit=50 : Most documents to push in this run} {--force : Run even when automatic sync is off}';

    protected $description = 'Send approved supplier invoices, payments and expenses to the connected accounting package';

    public function handle(AccountingSyncService $sync): int
    {
        if (! AccountingSettings::ready()) {
            $this->warn('No accounting package is connected and mapped (Integrations > Accounting).');

            return self::SUCCESS;
        }
        if (! AccountingSettings::autoSync() && ! $this->option('force')) {
            $this->info('Automatic sync is off; use --force or "Sync now".');

            return self::SUCCESS;
        }
        $stats = $sync->syncPending((int) $this->option('limit'));
        $this->info("Sent {$stats['synced']}, failed {$stats['failed']}.");

        return $stats['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
