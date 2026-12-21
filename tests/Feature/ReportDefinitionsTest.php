<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsFixtures;
use Tests\TestCase;

/** Reports defined once (App\Reports) give the same figures on the web page, in the exports and in the app API. */
class ReportDefinitionsTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildFixtures();
    }

    private function tokenFor(User $u): array
    {
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer '.$u->createToken('test')->plainTextToken];
    }

    public function test_catalog_lists_only_reports_the_user_may_open(): void
    {
        $keys = fn (User $u) => collect($this->getJson('/api/v1/reports/catalog', $this->tokenFor($u))->assertOk()->json('reports'))->pluck('key')->all();

        $this->assertContains('project-cost', $keys($this->accountant));
        $this->assertNotContains('project-cost', $keys($this->staff));
        $this->getJson('/api/v1/reports/project-cost', $this->tokenFor($this->staff))->assertForbidden();
        $this->getJson('/api/v1/reports/no-such-report', $this->tokenFor($this->admin))->assertNotFound();
    }

    public function test_project_cost_json_matches_the_web_table(): void
    {
        $json = $this->getJson('/api/v1/reports/project-cost', $this->tokenFor($this->admin))->assertOk()->json();

        $this->assertSame('Project budget vs cost', $json['title']);
        $this->assertSame(['text', 'text', 'badge', 'money', 'money', 'money', 'money', 'money', 'money', 'percent', 'badge'], array_column($json['columns'], 'kind'));
        $this->assertSame(['P-1', 'P-2'], array_column($json['rows'], 0));
        $this->assertSame('1500000.00', $json['totals']['3']);
        $this->assertSame('1500000.00', collect($json['kpis'])->firstWhere('key', 'budget')['value']);
        $this->assertSame(['title' => 1, 'subtitle' => 0, 'badge' => 10, 'status' => 2, 'figures' => [3, 6, 7, 9]], $json['card']);
        $this->assertSame('percent', $json['chart']['format']);
        $this->assertSame(['P-1', 'P-2'], collect($json['chart']['series'])->pluck('label')->sort()->values()->all());
        $this->assertStringEndsWith('/reports/project-cost', $json['web_url']);
        $this->assertCount(2, $json['options']['projects']);

        // The web page shows the same totals and the budget chart.
        $this->actingAs($this->admin)->get(route('reports.project-cost'))->assertOk()
            ->assertSee('Budget used per project')->assertSee(ugx('1500000.00'));
    }

    public function test_project_managers_see_only_projects_they_manage(): void
    {
        $json = $this->getJson('/api/v1/reports/project-cost', $this->tokenFor($this->pm))->assertOk()->json();
        $this->assertSame(['P-1'], array_column($json['rows'], 0));
        $this->assertSame(['P-1'], array_column($json['options']['projects'], 'code'));

        $other = $this->getJson('/api/v1/reports/project-cost?project_id='.$this->project->id, $this->tokenFor($this->otherPm))->assertOk()->json();
        $this->assertSame([], $other['rows']);
    }

    public function test_app_downloads_the_same_exports_as_the_web(): void
    {
        $this->get('/api/v1/reports/project-cost/export?format=pdf', $this->tokenFor($this->accountant))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
        $csv = $this->get('/api/v1/reports/project-cost/export?format=csv', $this->tokenFor($this->accountant))->assertOk()->streamedContent();
        $this->assertStringContainsString('TOTAL', $csv);
        $this->assertStringContainsString('P-2', $csv);
        $this->getJson('/api/v1/reports/project-cost/export?format=exe', $this->tokenFor($this->accountant))->assertUnprocessable();
    }
}
