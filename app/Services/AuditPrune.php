<?php

namespace App\Services;

use App\Exceptions\WorkflowException;
use App\Models\ActivityLog;
use App\Models\AppSetting;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Owner/Admin: clear activity-log entries older than a cut-off, oldest first, without breaking the hash chain.
 *
 * Only a run of the oldest rows is ever removed. The hash of the last removed row becomes the chain's anchor
 * (setting audit_anchor_hash) and is written, with the row id and count, into an `audit.pruned` entry that is itself
 * chained. cms:verify-audit starts from the anchor and requires it to match the newest `audit.pruned` entry, so
 * removing rows by hand (or setting the anchor by hand) is still reported: forging that entry needs APP_KEY.
 */
class AuditPrune
{
    public const ANCHOR_HASH = 'audit_anchor_hash';

    public const ANCHOR_ID = 'audit_anchor_id';

    /** Cut-off choices offered, in months. Entries from the last month are always kept. */
    public const MONTHS = [1, 3, 6, 12, 24];

    /** @return array{count: int, through: int} */
    public function olderThan(User $user, int $months): array
    {
        if (! Gate::forUser($user)->allows('delete-records')) {
            throw new AuthorizationException('Only the Owner/Admin can clear the activity log.');
        }
        if (! in_array($months, self::MONTHS, true)) {
            throw new WorkflowException('Choose one of the offered periods.');
        }
        $cutoff = now()->subMonthsNoOverflow($months)->startOfDay();

        $result = DB::transaction(function () use ($cutoff) {
            // Writers serialize on the chain head; holding it keeps new entries out while the oldest rows go.
            DB::table('audit_chain_heads')->where('id', 1)->lockForUpdate()->first();
            $through = ActivityLog::where('created_at', '<', $cutoff)->max('id');
            if (! $through) {
                throw new WorkflowException('There are no entries older than '.$cutoff->format('d M Y').'.');
            }
            $anchor = ActivityLog::whereKey($through)->value('hash');
            $count = DB::table('activity_logs')->where('id', '<=', $through)->count();
            // Query-level delete: the model refuses deletes (append-only) on purpose; this is the one sanctioned path.
            DB::table('activity_logs')->where('id', '<=', $through)->delete();
            AppSetting::put(self::ANCHOR_HASH, $anchor);
            AppSetting::put(self::ANCHOR_ID, (string) $through);

            return ['count' => $count, 'through' => (int) $through, 'anchor' => $anchor];
        });

        ActivityLog::record('audit.pruned', number_format($result['count']).' activity log entries older than '.Carbon::parse($cutoff)->format('d M Y').' cleared',
            null, ['through_id' => $result['through'], 'anchor' => $result['anchor'], 'count' => $result['count'], 'cutoff' => $cutoff->toDateString()]);

        return ['count' => $result['count'], 'through' => $result['through']];
    }

    /** The stored anchor, read past the settings cache. */
    public static function anchor(): ?string
    {
        return AppSetting::where('key', self::ANCHOR_HASH)->value('value');
    }
}
