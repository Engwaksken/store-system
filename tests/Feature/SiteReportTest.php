<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\DocumentPhoto;
use App\Models\Project;
use App\Models\SiteReport;
use App\Models\Store;
use App\Models\User;
use App\Notifications\WorkflowAlert;
use App\Services\IssueService;
use App\Services\SiteMaterials;
use App\Services\StockReturnService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\BuildsFixtures;
use Tests\TestCase;

/** The site team's daily, weekly and monthly reports: materials used, balance with photo proof, review and sending on. */
class SiteReportTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->buildFixtures();
        $this->at('2026-12-14'); // a Monday
        $this->receive($this->cement, 100);
    }

    /** Noon in Kampala on that day. */
    private function at(string $day): void
    {
        Carbon::setTestNow(Carbon::parse("$day 09:00:00", 'UTC'));
    }

    private function issue($qty)
    {
        $req = $this->approvedRequest($qty);

        return app(IssueService::class)->issue($this->store, $req, [$req->lines()->first()->id => $qty], 'Foreman');
    }

    private function payload(string $day, array $line = [], array $extra = []): array
    {
        return $extra + ['project_id' => $this->project->id, 'type' => 'daily', 'date' => $day, 'work_done' => "Work on $day", 'action' => 'submit',
            'lines' => $line ? [['item_id' => $this->cement->id] + $line] : [], 'photos_balance' => $line ? [UploadedFile::fake()->image('b.jpg', 300, 200)] : []];
    }

    private function daily(string $day, array $line = [], array $extra = []): SiteReport
    {
        $this->actingAs($this->staff)->post(route('site-reports.store'), $this->payload($day, $line, $extra))->assertSessionHasNoErrors();

        return SiteReport::latest('id')->first();
    }

    private function row(string $from, ?string $to = null): object
    {
        return app(SiteMaterials::class)->statement($this->project, Carbon::parse($from), Carbon::parse($to ?? $from))[$this->cement->id];
    }

    public function test_daily_report_shows_used_and_balance_with_photo_proof(): void
    {
        $issue = $this->issue(40);
        Notification::fake();
        $this->actingAs($this->staff)->get(route('site-reports.create'))->assertOk()->assertSee('Cement'); // only one site: already chosen
        $report = $this->daily('2026-12-14', ['used_qty' => '12.5'], ['workers' => 9, 'challenges' => 'Heavy rain', 'successes' => 'Slab cast']);

        $this->assertSame('submitted', $report->status);
        $this->assertSame('SR-2026-00001', $report->report_no);
        $this->assertSame(['40.000', '12.500', '27.500'], [$this->row('2026-12-14')->received, $this->row('2026-12-14')->used, $this->row('2026-12-14')->balance]);
        $this->assertSame('60.000', $this->onHand($this->cement), 'the store ledger is not touched');
        $this->assertSame('balance', $report->photos->sole()->kind);
        Notification::assertSentTo($this->pm, WorkflowAlert::class, fn ($n) => str_contains($n->subject, $report->report_no));
        Notification::assertNotSentTo($this->overall, WorkflowAlert::class);

        // Next day opens with what was left; returns to store come off.
        $this->at('2026-12-15');
        app(StockReturnService::class)->record($this->store, $issue, [$issue->lines()->first()->id => 5], 'Foreman', 'Unused', Store::DEFAULT_ID);
        $row = $this->row('2026-12-15');
        $this->assertSame(['27.500', '5.000', '22.500'], [$row->opening, $row->returned, $row->balance]);

        $this->actingAs($this->pm)->get(route('site-reports.show', $report))->assertOk()->assertSee('27.5')->assertSee('Heavy rain')->assertSee('Slab cast')->assertSee(route('photos.show', $report->photos->first()), false);
        $this->actingAs($this->pm)->get(route('photos.show', $report->photos->first()))->assertOk();
        $this->actingAs($this->outsider)->get(route('photos.show', $report->photos->first()))->assertForbidden();
    }

    public function test_incomplete_report_is_kept_as_a_draft_with_the_reason(): void
    {
        $this->issue(10);
        // No photo of the materials.
        $this->actingAs($this->staff)->post(route('site-reports.store'), $this->payload('2026-12-14', ['used_qty' => 4], ['photos_balance' => []]))
            ->assertRedirect(route('site-reports.edit', $report = SiteReport::sole()))->assertSessionHasErrors('workflow');
        $this->assertSame('draft', $report->status);
        $this->assertSame('4.000', $report->lines->sole()->used_qty);
        $this->assertSame('0.000', $this->row('2026-12-14')->used, 'drafts do not count');

        $put = fn (array $line, array $extra = []) => $this->actingAs($this->staff)->put(route('site-reports.update', $report), $extra + ['work_done' => 'Walls', 'action' => 'submit', 'lines' => [['item_id' => $this->cement->id] + $line]]);
        // More than was on site, and a count that does not match, need a note.
        $put(['used_qty' => 12], ['photos_used' => [UploadedFile::fake()->image('u.png')]])->assertSessionHasErrors('workflow');
        $this->assertStringContainsString('only 10 bag was on site', session('errors')->first('workflow'));
        $put(['used_qty' => 4, 'counted_qty' => 5])->assertSessionHasErrors('workflow');
        $this->assertSame('draft', $report->fresh()->status);
        $put(['used_qty' => 4, 'counted_qty' => 5, 'note' => 'One bag got wet'])->assertSessionHasNoErrors();
        $this->assertSame('submitted', $report->fresh()->status);
        $row = $this->row('2026-12-14');
        $this->assertSame(['6.000', '5.000', '-1.000', '5.000'], [$row->expected, $row->counted, $row->difference, $row->balance]);
        // Submitted: locked for the team.
        $put(['used_qty' => 1])->assertForbidden();
        // An item never issued to the site is refused.
        $this->at('2026-12-15');
        $this->actingAs($this->staff)->post(route('site-reports.store'), $this->payload('2026-12-15', [], ['lines' => [['item_id' => $this->steel->id, 'used_qty' => 1]]]))->assertSessionHasErrors('workflow');
        $this->assertSame(1, SiteReport::count());
    }

    public function test_a_late_daily_report_corrects_later_balances_but_not_past_a_count(): void
    {
        $this->issue(50);
        $this->at('2026-12-17');
        $this->daily('2026-12-16', ['used_qty' => 10]);
        $this->assertSame('40.000', $this->row('2026-12-16')->balance);
        $this->daily('2026-12-14', ['used_qty' => 5]);
        $this->assertSame(['45.000', '35.000'], [$this->row('2026-12-16')->opening, $this->row('2026-12-16')->balance]);
        $this->daily('2026-12-17', ['used_qty' => 1, 'counted_qty' => 30, 'note' => 'Broken bags']);
        $this->daily('2026-12-15', ['used_qty' => 2]);
        $this->assertSame('30.000', $this->row('2026-12-17')->balance);
        // The whole week: everything adds up.
        $week = $this->row('2026-12-14', '2026-12-20');
        $this->assertSame(['0.000', '50.000', '18.000', '32.000', '-2.000', '30.000'], [$week->opening, $week->received, $week->used, $week->expected, $week->difference, $week->balance]);
    }

    public function test_days_follow_kampala_time(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-14 21:30:00', 'UTC')); // 00:30 on the 15th in Kampala
        $this->issue(10);
        $this->assertFalse(app(SiteMaterials::class)->statement($this->project, Carbon::parse('2026-12-14'), Carbon::parse('2026-12-14'))->has($this->cement->id));
        $this->assertSame('10.000', $this->row('2026-12-15')->received);
        $this->daily('2026-12-15', ['used_qty' => 1]); // already "today"
        $this->actingAs($this->staff)->post(route('site-reports.store'), $this->payload('2026-12-16'))->assertSessionHasErrors('workflow');
    }

    public function test_weekly_and_monthly_reports_are_compiled_from_the_daily_ones(): void
    {
        $this->issue(40);
        $this->daily('2026-12-14', ['used_qty' => 10], ['challenges' => 'Rain']);
        $this->at('2026-12-16');
        $this->daily('2026-12-16', ['used_qty' => 5], ['successes' => 'Column cast']);

        $this->actingAs($this->staff)->get(route('site-reports.create', ['type' => 'weekly', 'date' => '2026-12-16']))->assertOk()
            ->assertSee('Mon 14 Dec: Rain')->assertSee('Wed 16 Dec: Column cast')->assertSee('14 - 20 Dec 2026');
        $weekly = $this->daily('2026-12-16', [], ['type' => 'weekly']);
        $this->assertSame(['2026-12-14', '2026-12-20', 'submitted'], [$weekly->period_start->toDateString(), $weekly->period_end->toDateString(), $weekly->status]);
        $this->actingAs($this->pm)->get(route('site-reports.show', $weekly))->assertOk()->assertSee('2 of 7')->assertViewHas('rows', fn ($rows) => $rows[$this->cement->id]->used === '15.000' && $rows[$this->cement->id]->balance === '25.000');

        $monthly = $this->daily('2026-12-16', [], ['type' => 'monthly']);
        $this->assertSame(['2026-12-01', '2026-12-31'], [$monthly->period_start->toDateString(), $monthly->period_end->toDateString()]);
        $pdf = $this->actingAs($this->pm)->get(route('site-reports.pdf', $monthly))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('/Image', $pdf->getContent(), 'the photo proof is in the PDF');
    }

    public function test_one_report_per_site_and_period_shared_by_the_team(): void
    {
        $first = $this->daily('2026-12-14', [], ['action' => 'draft']);
        // The storekeeper on the same site continues it rather than starting a second one.
        $this->actingAs($this->store)->get(route('site-reports.create', ['project_id' => $this->project->id]))->assertRedirect(route('site-reports.edit', $first));
        $this->actingAs($this->store)->post(route('site-reports.store'), $this->payload('2026-12-14'))->assertSessionHasErrors('workflow');
        $seen = $first->updated_at->toIso8601String();
        Carbon::setTestNow(now()->addMinute());
        $this->actingAs($this->store)->put(route('site-reports.update', $first), ['work_done' => 'By the storekeeper', 'seen_at' => $seen])->assertSessionHasNoErrors();
        $this->actingAs($this->staff)->put(route('site-reports.update', $first), ['work_done' => 'Overwrite', 'seen_at' => $seen])->assertSessionHasErrors('workflow');
        $this->assertSame('By the storekeeper', $first->fresh()->work_done);
        // The same form sent twice is one report.
        $this->at('2026-12-15');
        $twice = $this->payload('2026-12-15', [], ['idempotency_key' => 'k1']);
        $this->actingAs($this->staff)->post(route('site-reports.store'), $twice);
        $this->actingAs($this->staff)->post(route('site-reports.store'), $twice)->assertSessionHasNoErrors();
        $this->assertSame(2, SiteReport::count());
    }

    public function test_the_progress_line_follows_the_report_and_photos_open_in_the_viewer(): void
    {
        $states = fn (SiteReport $r) => array_column($r->fresh()->progress(), 'state');
        $this->issue(40);
        $report = $this->daily('2026-12-14', ['used_qty' => 10], ['action' => 'draft']);
        $this->assertSame(['current', 'next', 'next', 'next'], $states($report));
        $this->actingAs($this->staff)->put(route('site-reports.update', $report), ['work_done' => 'Walls', 'action' => 'submit', 'lines' => [['item_id' => $this->cement->id, 'used_qty' => 10]]])->assertSessionHasNoErrors();
        $this->assertSame(['done', 'current', 'next', 'next'], $states($report));

        $this->actingAs($this->pm)->get(route('site-reports.show', $report))->assertOk()
            ->assertSee('aria-label="Progress of this report"', false)->assertSee('data-lightbox', false)
            ->assertSee('<span class="mat-used" style="width:25%"', false)->assertSee('<span class="mat-left" style="width:75%"', false);

        $this->actingAs($this->pm)->post(route('site-reports.review', $report), ['decision' => 'returned', 'comment' => 'Count again'])->assertSessionHasNoErrors();
        $this->assertSame(['done', 'back', 'next', 'next'], $states($report));
        $this->assertSame('Returned', $report->fresh()->progress()[1]['label']);
        $this->actingAs($this->staff)->get(route('site-reports.edit', $report))->assertOk()->assertSee('name="photos_balance[]"', false)->assertSee('1 already on the report');
    }

    public function test_project_manager_returns_accepts_and_sends_to_the_overall_manager(): void
    {
        $report = $this->daily('2026-12-14');
        $this->actingAs($this->pm)->get(route('dashboard'))->assertOk()->assertSee('Site reports to review');
        foreach ([$this->staff, $this->store, $this->otherPm, $this->overall, $this->accountant] as $user) {
            $this->actingAs($user)->post(route('site-reports.review', $report), ['decision' => 'accepted'])->assertForbidden();
            $this->actingAs($user)->post(route('site-reports.send', $report))->assertForbidden();
        }
        $this->actingAs($this->pm)->post(route('site-reports.review', $report), ['decision' => 'returned'])->assertSessionHasErrors('comment');
        $this->actingAs($this->pm)->post(route('site-reports.review', $report), ['decision' => 'returned', 'comment' => 'How many workers?'])->assertSessionHasNoErrors();
        $this->actingAs($this->staff)->get(route('site-reports.edit', $report))->assertOk()->assertSee('How many workers?');
        $this->actingAs($this->staff)->put(route('site-reports.update', $report), ['work_done' => 'Walls', 'workers' => 8, 'action' => 'submit'])->assertSessionHasNoErrors();
        $this->actingAs($this->pm)->post(route('site-reports.review', $report), ['decision' => 'accepted'])->assertSessionHasNoErrors();

        Notification::fake();
        $this->actingAs($this->pm)->post(route('site-reports.send', $report), ['manager_summary' => 'On plan.'])->assertSessionHasNoErrors();
        $this->assertSame('sent', $report->fresh()->status);
        Notification::assertSentTo($this->overall, WorkflowAlert::class, fn ($n) => str_contains($n->body, 'On plan.'));
        $this->actingAs($this->overall)->get(route('site-reports.show', $report))->assertOk()->assertSee('On plan.');
        $this->actingAs($this->pm)->post(route('site-reports.send', $report))->assertForbidden();
        $this->actingAs($this->staff)->delete(route('site-reports.destroy', $report))->assertForbidden();
    }

    public function test_the_managers_own_report_needs_no_review_and_a_site_without_manager_goes_to_the_overall_manager(): void
    {
        $this->actingAs($this->pm)->post(route('site-reports.store'), $this->payload('2026-12-14'))->assertSessionHasNoErrors();
        $this->assertSame('accepted', SiteReport::sole()->status);

        $this->project->update(['manager_id' => null]);
        $this->at('2026-12-15');
        Notification::fake();
        $report = $this->daily('2026-12-15');
        Notification::assertSentTo($this->overall, WorkflowAlert::class);
        $this->actingAs($this->overall)->post(route('site-reports.review', $report), ['decision' => 'accepted'])->assertSessionHasNoErrors();
        $this->assertSame('accepted', $report->fresh()->status);
    }

    public function test_only_the_sites_own_people_see_and_write_reports(): void
    {
        $draft = $this->daily('2026-12-14', [], ['action' => 'draft', 'photos_progress' => [UploadedFile::fake()->image('p.jpg')]]);
        $auditor = User::factory()->role(Role::Auditor)->create();
        foreach ([$this->outsider, $this->otherPm, $this->accountant, $this->overall, $auditor] as $user) {
            $this->actingAs($user)->get(route('site-reports.show', $draft))->assertForbidden();
            $this->actingAs($user)->get(route('site-reports.edit', $draft))->assertForbidden();
        }
        $this->actingAs($this->accountant)->get(route('site-reports.index'))->assertForbidden();
        $other = Project::where('code', 'P-2')->value('id');
        $this->actingAs($this->staff)->post(route('site-reports.store'), $this->payload('2026-12-14', [], ['project_id' => $other]))->assertForbidden();
        $this->actingAs($this->overall)->post(route('site-reports.store'), $this->payload('2026-12-14'))->assertForbidden();

        // A draft can be thrown away with its photos, by the person who started it.
        $path = DocumentPhoto::sole()->path;
        $this->actingAs($this->store)->delete(route('site-reports.destroy', $draft))->assertForbidden();
        $this->actingAs($this->staff)->delete(route('site-reports.destroy', $draft))->assertRedirect(route('site-reports.index'));
        $this->assertSame([0, 0], [SiteReport::count(), DocumentPhoto::count()]);
        Storage::disk('local')->assertMissing($path);
    }

    public function test_mobile_api_covers_the_whole_flow(): void
    {
        $this->issue(20);
        $as = function (User $u) {
            $this->app['auth']->forgetGuards();

            return $this->withToken($u->createToken('t')->plainTextToken);
        };
        $as($this->staff)->getJson('/api/v1/me')->assertJsonPath('user.can.create_site_report', true);
        $as($this->staff)->getJson('/api/v1/site-reports/options?project_id='.$this->project->id.'&type=daily&date=2026-12-14')->assertOk()
            ->assertJsonPath('form.materials.0.received', '20.000')->assertJsonPath('form.existing_id', null);

        $body = ['project_id' => $this->project->id, 'type' => 'daily', 'date' => '2026-12-14', 'work_done' => 'Walls', 'submit' => '1', 'offline' => '1', 'idempotency_key' => 'phone-1',
            'lines' => [['item_id' => $this->cement->id, 'used_qty' => '3']]];
        $id = $as($this->staff)->postJson('/api/v1/site-reports', $body)->assertCreated()->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('submit_error', 'Add at least one photo of the materials used or the balance left on site.')->json('data.id');
        $this->assertSame(1, $this->staff->notifications->filter(fn ($n) => str_starts_with($n->data['subject'], 'Site report not submitted'))->count(), 'told, because the phone was offline');
        $as($this->staff)->postJson('/api/v1/site-reports', $body)->assertCreated()->assertJsonPath('data.id', $id); // resent: the same report

        $as($this->staff)->post("/api/v1/site-reports/$id/photos", ['kind' => 'balance', 'photo' => UploadedFile::fake()->image('b.jpg')], ['Accept' => 'application/json'])->assertCreated();
        $as($this->staff)->putJson("/api/v1/site-reports/$id", ['work_done' => 'Walls done', 'lines' => $body['lines']])->assertOk();
        $as($this->staff)->postJson("/api/v1/site-reports/$id/submit")->assertOk()->assertJsonPath('data.status', 'submitted')->assertJsonPath('data.materials.0.balance', '17.000');
        $as($this->staff)->postJson("/api/v1/site-reports/$id/review", ['decision' => 'accepted'])->assertForbidden();
        $as($this->pm)->getJson("/api/v1/site-reports/$id")->assertOk()->assertJsonPath('data.can.review', true)->assertJsonPath('data.photos.0.kind', 'balance');
        $as($this->pm)->postJson("/api/v1/site-reports/$id/send", ['manager_summary' => 'Good day'])->assertOk()->assertJsonPath('data.status', 'sent');
        $as($this->overall)->getJson('/api/v1/site-reports?status=sent')->assertOk()->assertJsonPath('data.0.id', $id);
        $this->assertContains(['type' => 'site_report', 'id' => $id], $as($this->overall)->getJson('/api/v1/notifications')->json('data.*.target'));
        $as($this->overall)->get("/api/v1/site-reports/$id/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $as($this->outsider)->getJson("/api/v1/site-reports/$id")->assertForbidden();
    }
}
