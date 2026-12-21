<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\AppSetting;
use App\Models\ErrorReport;
use App\Services\AuditPrune;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\BuildsFixtures;
use Tests\TestCase;

/** Owner/Admin clearing of old activity-log entries keeps the hash chain verifiable; removal by hand is still caught. */
class AuditPruneTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildFixtures();
    }

    private function logAt(string $when, int $n): void
    {
        Carbon::setTestNow($when);
        for ($i = 0; $i < $n; $i++) {
            ActivityLog::record('test.entry', "Entry {$i} at {$when}");
        }
        Carbon::setTestNow();
    }

    /** A fresh chain: 3 entries from 2024, 2 from mid-2025 and 2 from this week, oldest with the lowest ids. */
    private function seedHistory(): void
    {
        DB::table('activity_logs')->delete();
        DB::table('audit_chain_heads')->where('id', 1)->update(['last_hash' => null, 'last_id' => null]);
        $this->logAt('2024-01-10 09:00', 3);
        $this->logAt('2025-06-10 09:00', 2);
        $this->logAt(now()->subDays(3)->toDateTimeString(), 2);
    }

    public function test_admin_clears_entries_older_than_the_period_and_the_chain_still_verifies(): void
    {
        $this->seedHistory();
        $this->actingAs($this->admin)->post(route('activity.prune'), ['months' => 12])->assertSessionHasNoErrors()->assertSessionHas('status');

        $this->assertSame(0, ActivityLog::where('created_at', '<', now()->subMonths(12))->count());
        $this->assertSame(2, ActivityLog::where('action', 'test.entry')->count());
        $entry = ActivityLog::where('action', 'audit.pruned')->sole();
        $this->assertSame(5, $entry->properties['count']);
        $this->assertSame($this->admin->id, $entry->user_id);
        $this->artisan('cms:verify-audit')->assertExitCode(0);
    }

    public function test_clearing_twice_still_verifies(): void
    {
        $this->seedHistory();
        $this->actingAs($this->admin)->post(route('activity.prune'), ['months' => 24]);
        $this->artisan('cms:verify-audit')->assertExitCode(0);
        $this->actingAs($this->admin)->post(route('activity.prune'), ['months' => 1])->assertSessionHasNoErrors();
        $this->assertSame(2, ActivityLog::where('action', 'test.entry')->count());
        $this->artisan('cms:verify-audit')->assertExitCode(0);
    }

    public function test_rows_removed_by_hand_are_still_detected_even_with_a_forged_anchor(): void
    {
        $this->seedHistory();
        $through = ActivityLog::where('created_at', '<', '2025-01-01')->max('id');
        $anchor = ActivityLog::whereKey($through)->value('hash');
        DB::table('activity_logs')->where('id', '<=', $through)->delete();
        AppSetting::put(AuditPrune::ANCHOR_HASH, $anchor);

        $this->artisan('cms:verify-audit')->assertExitCode(1);
    }

    public function test_only_the_admin_may_clear_and_there_must_be_something_to_clear(): void
    {
        $this->actingAs($this->overall)->post(route('activity.prune'), ['months' => 12])->assertForbidden();
        $this->actingAs($this->overall)->get(route('activity.index'))->assertDontSee('Clear old entries');
        $this->actingAs($this->admin)->get(route('activity.index'))->assertSee('Clear old entries');

        $this->actingAs($this->admin)->post(route('activity.prune'), ['months' => 12])->assertSessionHasErrors('months');
        $this->actingAs($this->admin)->post(route('activity.prune'), ['months' => 0])->assertSessionHasErrors('months');
        $this->assertSame(0, ActivityLog::where('action', 'audit.pruned')->count());
    }

    public function test_admin_marks_several_errors_fixed_at_once(): void
    {
        $make = fn (string $sig) => ErrorReport::create(['signature' => $sig, 'class' => 'RuntimeException', 'message' => 'Boom', 'file' => 'app/x.php',
            'line' => 1, 'count' => 1, 'first_seen_at' => now(), 'last_seen_at' => now()]);
        [$a, $b, $keep] = [$make('a'), $make('b'), $make('c')];

        $this->actingAs($this->accountant)->post(route('system.errors.bulk'), ['action' => 'resolve', 'ids' => [$a->id]])->assertForbidden();
        $this->actingAs($this->admin)->post(route('system.errors.bulk'), ['action' => 'resolve', 'ids' => [$a->id, $b->id]])->assertSessionHas('status');
        $this->assertModelMissing($a);
        $this->assertModelMissing($b);
        $this->assertModelExists($keep);
    }
}
