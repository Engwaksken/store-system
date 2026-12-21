<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Project;
use App\Services\DashboardCharts;
use App\Services\IssueService;
use App\Services\ProjectCostService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsFixtures;
use Tests\TestCase;

class DashboardChartsTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    private int $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildFixtures();
        $this->category = ExpenseCategory::create(['name' => 'Transport'])->id;
    }

    private function expense(Project $p, $amount, $on): void
    {
        Expense::create(['project_id' => $p->id, 'category_id' => $this->category, 'incurred_on' => $on, 'amount' => $amount,
            'payment_mode' => 'cash', 'description' => 'Trips', 'recorded_by' => $this->accountant->id]);
    }

    public function test_monthly_spending_adds_materials_and_expenses_per_month(): void
    {
        $this->receive($this->cement, 100, 1000);
        $req = $this->approvedRequest(10);
        app(IssueService::class)->issue($this->store, $req, [$req->lines()->first()->id => 10], 'Recipient'); // 10 × 1,000
        $this->expense($this->project, 5000, now()->toDateString());
        $this->expense($this->project, 3000, now()->subMonthsNoOverflow(2)->startOfMonth()->toDateString());
        $this->expense($this->project, 99999, now()->subMonthsNoOverflow(13)->toDateString()); // before the window

        $chart = app(DashboardCharts::class)->monthly(collect([$this->project->id]));

        $this->assertCount(12, $chart['months']);
        $this->assertTrue($chart['months'][11]['current']);
        $this->assertSame('10000.00', $chart['months'][11]['materials']);
        $this->assertSame('5000', bcadd($chart['months'][11]['expenses'], '0', 0));
        $this->assertSame('3000', bcadd($chart['months'][9]['expenses'], '0', 0));
        $this->assertSame('18000.00', $chart['total']);
        // Axis: a round top above the biggest month, in at most four steps.
        $this->assertSame(15000.0, (float) $chart['max']);
        $this->assertSame([0, 5000, 10000, 15000], array_map('intval', $chart['ticks']));
        $this->assertSame(100.0, $chart['months'][11]['materials_h'] + $chart['months'][11]['expenses_h']);
    }

    public function test_budget_chart_sorts_by_share_used_and_caps_the_axis(): void
    {
        $over = Project::create(['code' => 'CH-2', 'name' => 'Overrun', 'status' => 'active', 'budget' => 10000, 'manager_id' => $this->pm->id]);
        $none = Project::create(['code' => 'CH-3', 'name' => 'No budget', 'status' => 'active', 'budget' => 0, 'manager_id' => $this->pm->id]);
        $this->expense($over, 12000, now()->toDateString());
        $this->expense($this->project, 250000, now()->toDateString());

        $charts = app(DashboardCharts::class);
        $chart = $charts->budget(app(ProjectCostService::class)->summary(collect([$this->project, $over, $none])));

        $this->assertSame(['CH-2', 'P-1'], array_map(fn ($r) => $r['project']->code, $chart['rows']));
        $this->assertSame(1, $chart['no_budget']);
        $this->assertSame(125, $chart['axis']);
        $this->assertSame('over', $chart['rows'][0]['flag']);
        $this->assertEqualsWithDelta(120, $chart['rows'][0]['exposure_pct'], 0.001);
        $this->assertEqualsWithDelta(96, $chart['rows'][0]['actual_w'], 0.01);
        $this->assertFalse($chart['rows'][0]['clipped']);

        // One huge overrun does not squash the rest: the axis stops at 150% and the bar is cut.
        $this->expense($over, 30000, now()->toDateString());
        $chart = $charts->budget(app(ProjectCostService::class)->summary(collect([$this->project, $over])));
        $this->assertSame(150, $chart['axis']);
        $this->assertTrue($chart['rows'][0]['clipped']);
        $this->assertEqualsWithDelta(100, $chart['rows'][0]['actual_w'] + $chart['rows'][0]['committed_w'], 0.01);
    }

    public function test_dashboard_shows_charts_to_finance_roles_only(): void
    {
        $this->expense($this->project, 400000, now()->toDateString());

        $this->actingAs($this->admin)->get(route('dashboard'))->assertOk()
            ->assertSee('Budget used per project')->assertSee('Project spending per month')
            ->assertSee('40%')->assertSee('data-tip=', false);
        $this->actingAs($this->store)->get(route('dashboard'))->assertOk()
            ->assertDontSee('Budget used per project')->assertDontSee('Project spending per month');
    }

    public function test_compact_numbers(): void
    {
        $this->assertSame('0', DashboardCharts::compact(0));
        $this->assertSame('9,500', DashboardCharts::compact(9500));
        $this->assertSame('12.5K', DashboardCharts::compact(12500));
        $this->assertSame('120M', DashboardCharts::compact(120000000));
        $this->assertSame('4.2M', DashboardCharts::compact(4200000));
        $this->assertSame('2M', DashboardCharts::compact(2000000));
        $this->assertSame('1.1B', DashboardCharts::compact(1100000000));
    }
}
