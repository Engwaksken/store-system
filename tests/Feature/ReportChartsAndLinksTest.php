<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Reports\RankedChart;
use App\Services\IssueService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsFixtures;
use Tests\TestCase;

/** Web reports: a chart above the table where it helps, rows that open their record, cards on a phone. */
class ReportChartsAndLinksTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildFixtures();
    }

    private function issueCement(int $qty = 10): void
    {
        $this->receive($this->cement, 100, 30000);
        $req = $this->approvedRequest($qty);
        app(IssueService::class)->issue($this->store, $req, [$req->lines()->first()->id => $qty], 'Recipient');
    }

    public function test_rows_link_to_their_record_but_exports_do_not_carry_links(): void
    {
        $this->receive($this->cement, 5);
        $page = $this->actingAs($this->admin)->get(route('reports.stock'))->assertOk();
        $page->assertSee('href="'.route('items.show', $this->cement).'"', false);
        $page->assertSee('data-cell="title"', false)->assertSee('data-report-view', false);

        $csv = $this->actingAs($this->admin)->get(route('reports.stock', ['format' => 'csv']))->streamedContent();
        $this->assertStringNotContainsString('/items/', $csv);
        $this->assertSame(count(str_getcsv(strtok($csv, "\n"))), count(str_getcsv(strtok("\n"))), 'data rows keep the header width');

        $req = $this->submittedRequest();
        $this->actingAs($this->admin)->get(route('reports.pending'))->assertSee('href="'.route('requests.show', $req).'"', false);
    }

    public function test_finance_reports_chart_what_the_table_holds(): void
    {
        $this->issueCement(10);
        $cat = ExpenseCategory::firstOrCreate(['name' => 'Transport']);
        Expense::create(['project_id' => $this->project->id, 'category_id' => $cat->id, 'incurred_on' => now()->toDateString(), 'amount' => 50000,
            'payment_mode' => 'cash', 'description' => 'Boda', 'recorded_by' => $this->accountant->id]);

        $this->actingAs($this->accountant)->get(route('reports.issued'))->assertOk()
            ->assertSee('Net material cost by project')->assertSee('viz-ranked', false);
        $this->actingAs($this->accountant)->get(route('reports.expenses'))->assertOk()
            ->assertSee('Cash expenses by category')->assertSee(ugx('50000'));
        // No movements chart: quantities of different items do not add up.
        $this->actingAs($this->admin)->get(route('reports.movements'))->assertOk()->assertDontSee('viz-ranked', false);
    }

    public function test_reports_without_data_show_no_chart(): void
    {
        $this->actingAs($this->accountant)->get(route('reports.commitments'))->assertOk()->assertDontSee('viz-ranked', false);
        $this->actingAs($this->accountant)->get(route('reports.suppliers'))->assertOk()->assertDontSee('viz-ranked', false);
    }

    public function test_ranked_chart_ranks_caps_and_flags(): void
    {
        $items = [];
        foreach (range(1, 12) as $n) {
            $items[] = ['label' => "C{$n}", 'value' => (string) ($n * 10), 'flag' => $n * 10 > 100 ? 'bad' : ''];
        }
        $items[] = ['label' => 'zero', 'value' => '0'];
        $chart = RankedChart::make('k', 'Used', 'sub', $items, 'percent', ref: 100, flagText: ['bad' => 'Over']);

        $rows = $chart['web']['data']['chart']['rows'];
        $this->assertCount(RankedChart::MAX_BARS, $rows);
        $this->assertSame(['C12', 'C11'], [$rows[0]['label'], $rows[1]['label']]);
        $this->assertSame('120%', $rows[0]['display']);
        $this->assertSame('2 more rows are in the table below.', $chart['web']['data']['chart']['more']);
        $this->assertSame('bad', $chart['app']['series'][0]['tone']);
        $this->assertSame('percent', $chart['app']['format']);

        $low = RankedChart::make('k', 'On time', 'sub', [['label' => 'A', 'value' => '0'], ['label' => 'B', 'value' => '80']], 'percent', ascending: true);
        $this->assertSame(['A', 'B'], array_column($low['web']['data']['chart']['rows'], 'label'), 'a real 0% is kept and comes first');
        $this->assertNull(RankedChart::make('k', 't', 's', [['label' => 'A', 'value' => '0']], 'money'));
    }

    public function test_reports_page_shows_one_tab_per_group(): void
    {
        $html = $this->actingAs($this->admin)->get(route('reports.index'))->assertOk()->getContent();
        $this->assertStringContainsString('data-tabs="reports"', $html);
        foreach (['stock' => 2, 'procurement' => 2, 'finance' => 5, 'insights' => 4] as $tab => $count) {
            $this->assertMatchesRegularExpression('/data-tab="'.$tab.'"[^>]*data-tab-count="'.$count.'"/', $html);
        }

        // A storekeeper has no finance access: no finance tab at all.
        $store = $this->actingAs($this->store)->get(route('reports.index'))->assertOk()->getContent();
        $this->assertStringContainsString('data-tab="stock"', $store);
        $this->assertStringNotContainsString('data-tab="finance"', $store);
    }
}
