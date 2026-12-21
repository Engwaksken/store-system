<?php

namespace Tests\Feature;

use App\Services\IssueService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Concerns\BuildsFixtures;
use Tests\TestCase;

/** Times are stored in UTC and shown in the display timezone (Kampala, UTC+3) on pages, PDFs and exports. */
class DisplayTimezoneTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildFixtures();
    }

    public function test_local_time_shows_stored_utc_in_the_display_timezone(): void
    {
        $at = Carbon::parse('2026-12-21 11:22:00', 'UTC');

        $this->assertSame('21 Dec 2026 14:22', local_time($at));
        $this->assertSame('2026-12-22 01:30', local_time(Carbon::parse('2026-12-21 22:30:00', 'UTC'), 'Y-m-d H:i'));
        $this->assertSame('', local_time(null));
        $this->assertSame('11:22', $at->format('H:i'), 'the stored value itself is not changed');

        config(['app.display_timezone' => 'UTC']);
        $this->assertSame('21 Dec 2026 11:22', local_time($at));
    }

    public function test_pages_and_exports_show_local_time_while_storage_stays_utc(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-21 11:22:00', 'UTC'));
        $this->receive($this->cement, 50, 30000);
        $req = $this->approvedRequest(5);
        $issue = app(IssueService::class)->issue($this->store, $req, [$req->lines()->first()->id => 5], 'Site foreman');

        $this->assertSame('2026-12-21 11:22:00', $issue->getRawOriginal('issued_at'), 'stored in UTC');
        $this->actingAs($this->admin)->get(route('issues.show', $issue))->assertOk()
            ->assertSee('21 Dec 2026 14:22')->assertDontSee('21 Dec 2026 11:22');
        $csv = $this->get(route('reports.movements', ['format' => 'csv']))->streamedContent();
        $this->assertStringContainsString('2026-12-21 14:22', $csv);
        Carbon::setTestNow();
    }
}
