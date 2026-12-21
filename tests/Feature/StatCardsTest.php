<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\MaterialRequest;
use App\Models\User;
use App\Services\IssueService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsFixtures;
use Tests\TestCase;

/** Statistics cards filter the list they sit on, show which filter is on, and clear it when selected again. */
class StatCardsTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildFixtures();
    }

    public function test_request_cards_filter_by_status_group_and_toggle_off(): void
    {
        $submitted = $this->submittedRequest();
        $ready = $this->approvedRequest();
        $draft = MaterialRequest::create(['request_no' => 'MR-DRAFT', 'project_id' => $this->project->id, 'requester_id' => $this->staff->id, 'purpose' => 'x', 'status' => 'draft']);

        $page = $this->actingAs($this->admin)->get(route('requests.index', ['status' => 'pending']))->assertOk()
            ->assertSee($submitted->request_no)->assertDontSee($ready->request_no)->assertDontSee('MR-DRAFT');
        // The selected card is marked and links back to the unfiltered list; the Status list shows the group.
        $page->assertSee('aria-current="true"', false)->assertSee('href="'.route('requests.index').'"', false)
            ->assertSee('<option value="pending" selected', false);

        $this->actingAs($this->admin)->get(route('requests.index', ['status' => 'ready']))
            ->assertSee($ready->request_no)->assertDontSee($submitted->request_no);

        // Other filters stay when a card's filter is cleared.
        $this->actingAs($this->admin)->get(route('requests.index', ['status' => 'pending', 'period' => 'this_month']))
            ->assertSee('href="'.route('requests.index', ['period' => 'this_month']).'"', false);
    }

    public function test_the_all_card_is_selected_only_without_filters(): void
    {
        $this->actingAs($this->admin)->get(route('requests.index'))
            ->assertSee('aria-current="true"', false);
        $this->actingAs($this->admin)->get(route('requests.index', ['period' => 'today']))
            ->assertSee('title="Clear the filters and show everything"', false)->assertDontSee('aria-current="true"', false);
    }

    public function test_expenses_without_proof_and_unacknowledged_vouchers(): void
    {
        $cat = ExpenseCategory::create(['name' => 'Transport'])->id;
        foreach ([null, 'receipts/x.jpg'] as $n => $path) {
            Expense::create(['project_id' => $this->project->id, 'category_id' => $cat, 'incurred_on' => now()->toDateString(), 'amount' => 1000,
                'payment_mode' => 'cash', 'description' => 'Trip '.$n, 'receipt_path' => $path, 'recorded_by' => $this->accountant->id]);
        }
        $this->actingAs($this->accountant)->get(route('expenses.index', ['proof' => 'none']))->assertOk()
            ->assertSee('Trip 0')->assertDontSee('Trip 1');

        $this->receive($this->cement, 50);
        $req = $this->approvedRequest(5);
        $voucher = app(IssueService::class)->issue($this->store, $req, [$req->lines()->first()->id => 5], 'Recipient');
        $this->actingAs($this->admin)->get(route('issues.index', ['ack' => 'pending']))->assertSee($voucher->issue_no);
        $voucher->acknowledgment()->create(['acknowledged_by' => $this->admin->id, 'acknowledged_at' => now(), 'recipient_name' => 'Recipient']);
        $this->actingAs($this->admin)->get(route('issues.index', ['ack' => 'pending']))->assertDontSee($voucher->issue_no);
    }

    public function test_approvals_stage_and_users_alert_filters(): void
    {
        $pm = $this->submittedRequest();
        $this->actingAs($this->admin)->get(route('approvals.index', ['stage' => 'final']))->assertOk()->assertDontSee($pm->request_no);
        $this->actingAs($this->admin)->get(route('approvals.index', ['stage' => 'pm']))->assertSee($pm->request_no);

        $sms = User::factory()->create(['name' => 'Sms Person', 'notify_sms' => true, 'phone' => '0772000001']);
        $this->actingAs($this->admin)->get(route('users.index', ['alerts' => 'sms']))->assertOk()
            ->assertSee('Sms Person')->assertDontSee($this->staff->name);
    }

    public function test_detail_page_cards_open_tabs(): void
    {
        $req = $this->submittedRequest();
        $this->actingAs($this->admin)->get(route('requests.show', $req))->assertOk()
            ->assertSee('href="#items"', false)->assertSee('data-open-tab', false);
    }
}
