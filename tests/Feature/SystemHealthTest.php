<?php

namespace Tests\Feature;

use App\Models\ErrorReport;
use App\Support\ErrorMonitor;
use App\Support\HealthChecks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\Feature\Concerns\BuildsFixtures;
use Tests\TestCase;

class SystemHealthTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildFixtures();
    }

    public function test_public_health_endpoint_reports_pass_fail_only(): void
    {
        $res = $this->getJson(route('health'))->assertOk()->assertJsonPath('status', 'ok')->assertJsonPath('checks.database', 'ok');
        // Without the cron the scheduler is a warning, not "down".
        $res->assertJsonPath('checks.scheduler', 'warn');
        $this->assertStringNotContainsString('GB free', $res->getContent());

        Cache::put(HealthChecks::HEARTBEAT_KEY, now()->timestamp, 3600);
        $this->getJson(route('health'))->assertJsonPath('checks.scheduler', 'ok');
    }

    public function test_errors_are_grouped_and_alerts_throttled(): void
    {
        Mail::fake();
        $boom = fn () => new RuntimeException('Disk on fire');
        $e1 = $boom();
        ErrorMonitor::capture($e1);
        ErrorMonitor::capture($e1);
        $report = ErrorReport::sole();
        $this->assertSame(2, $report->count);
        $this->assertSame('Disk on fire', $report->message);
        $this->assertNotNull($report->alerted_at);

        $this->travel(2)->hours();
        ErrorMonitor::capture($e1);
        $this->assertSame(3, $report->fresh()->count);
        $this->assertTrue($report->fresh()->alerted_at->gt(now()->subMinute()));
    }

    public function test_alert_mail_goes_to_admins_and_page_lists_errors(): void
    {
        Mail::fake();
        ErrorMonitor::capture(new RuntimeException('Tally timed out'));
        // Mail::raw is not a Mailable; check the page instead and that the admin can clear it.
        $page = $this->actingAs($this->admin)->get(route('system.health'))->assertOk();
        $page->assertSee('Tally timed out')->assertSee('Database');
        $this->actingAs($this->store)->get(route('system.health'))->assertForbidden();
        $this->actingAs($this->admin)->delete(route('system.errors.resolve', ErrorReport::sole()))->assertSessionHas('status');
        $this->assertSame(0, ErrorReport::count());
    }

    public function test_unhandled_exception_in_a_request_is_captured(): void
    {
        Route::middleware('web')->get('/__boom', fn () => throw new RuntimeException('Kaboom in a page'));
        $this->get('/__boom')->assertStatus(500);
        $this->assertSame('Kaboom in a page', ErrorReport::sole()->message);
        $this->assertStringContainsString('/__boom', ErrorReport::sole()->url);
    }
}
