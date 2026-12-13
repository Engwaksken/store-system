<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Project;
use App\Models\User;
use App\Support\Theme;
use Database\Seeders\BaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Layout rules the stylesheet and app.js rely on, and readable text whatever colours the admin picks. */
class WebDesignTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([BaseSeeder::class, DemoSeeder::class]);
    }

    private function as(string $who): static
    {
        return $this->actingAs(User::where('email', $who.'@demo.test')->sole());
    }

    /** The HTML of the first match of a tag-delimited section. */
    private function part(string $html, string $pattern): string
    {
        $this->assertSame(1, preg_match($pattern, $html, $m), 'Not found: '.$pattern);

        return $m[0];
    }

    public function test_phone_bar_links_only_to_pages_the_person_may_open(): void
    {
        foreach (['owner', 'overall', 'pm1', 'store', 'staff1', 'accounts', 'buyer', 'auditor'] as $who) {
            $html = $this->as($who)->get(route('dashboard'))->assertOk()->getContent();
            $bar = $this->part($html, '/<nav class="bottom-nav".*?<\/nav>/s');
            preg_match_all('/href="([^"]+)"/', $bar, $links);
            $this->assertCount(4, $links[1], $who);
            foreach ($links[1] as $url) {
                $this->as($who)->get($url)->assertOk();
            }
            $approver = in_array($who, ['owner', 'overall', 'pm1'], true);
            $this->assertSame($approver, str_contains($bar, route('approvals.index')), $who);
            $this->assertSame(! $approver, str_contains($bar, route('issues.index')), $who);
        }
    }

    public function test_dashboard_starts_with_the_work_waiting_for_each_role(): void
    {
        $owner = $this->as('owner')->get(route('dashboard'))->assertSeeInOrder(['Hello, Grace', 'Waiting for you', 'Material requests to decide', 'At a glance', 'Waiting for your decision']);
        $owner->assertSee(route('approvals.index'));

        $store = $this->as('store')->get(route('dashboard'))->assertSee('Requests ready to issue');
        $store->assertDontSee('Waiting for your decision')->assertDontSee('Material requests to decide');

        $this->as('staff1')->get(route('dashboard'))->assertSee('You are all caught up')->assertDontSee('Waiting for you');
    }

    public function test_filters_have_one_swipe_row_and_no_buttons_to_apply_or_unfold(): void
    {
        $html = $this->as('owner')->get(route('requests.index'))->assertOk()->getContent();
        $form = $this->part($html, '/<form[^>]*data-list-filters.*?<\/form>/s');
        $this->assertStringNotContainsString('<button', $form);
        // Search stays outside the row that swipes; the dates and the exports are inside it.
        [$search, $row] = explode('class="filter-more"', $form);
        $this->assertStringContainsString('name="q"', $search);
        foreach (['name="period"', 'name="from"', 'name="to"', 'name="status"', 'format=csv', 'format=pdf'] as $needle) {
            $this->assertStringContainsString($needle, $row);
        }

        $report = $this->get(route('reports.movements'))->assertOk()->getContent();
        $this->assertStringContainsString('filter-more', $this->part($report, '/<form[^>]*data-list-filters.*?<\/form>/s'));
    }

    public function test_detail_pages_link_back_to_lists_the_person_may_open(): void
    {
        $project = Project::firstOrFail();
        $this->as('owner')->get(route('projects.show', $project))->assertOk()
            ->assertSee('class="back-link" href="'.route('projects.index').'"', false)
            ->assertSee('<span class="badge approved">Active</span>', false);

        // A dialog takes its title from the h1 and its introduction from the first paragraph: the link is in neither.
        $head = $this->part($this->get(route('projects.show', $project))->getContent(), '/<div class="page-head">.*?<\/h1>/s');
        $this->assertMatchesRegularExpression('/<a class="back-link".*<\/a>\s*<h1>/s', $head);
        $this->assertStringNotContainsString('<p', $head);
    }

    public function test_sign_in_pages_share_the_layout_with_their_own_heading(): void
    {
        $this->get(route('login'))->assertOk()->assertSee('<h1>Welcome back</h1>', false)->assertSee('Forgot password?')->assertSee('Sign in with fingerprint or face');
        $this->get(route('password.request'))->assertOk()->assertSee('<h1>Forgot password</h1>', false);
        $this->get(route('password.reset', ['token' => 'x', 'email' => 'a@b.c']))->assertOk()->assertSee('<h1>Choose a new password</h1>', false);
    }

    public function test_text_stays_readable_with_any_colours(): void
    {
        $this->assertSame('', Theme::css());

        $sets = [
            'very pale' => ['#F3E9D2', '#FFF3B0', '#CDEFE9'],
            'white' => ['#FFFFFF', '#FFFFFF', '#FFFFFF'],
            'middle grey' => ['#808080', '#808080', '#808080'],
            'dark' => ['#4A1D3F', '#E07A3F', '#1D4ED8'],
            'black' => ['#000000', '#000000', '#000000'],
        ];
        foreach ($sets as $name => [$primary, $accent, $action]) {
            foreach (['dark', 'light'] as $sidebar) {
                foreach (['theme_primary' => $primary, 'theme_accent' => $accent, 'theme_action' => $action, 'theme_sidebar' => $sidebar] as $k => $v) {
                    AppSetting::put($k, $v);
                }
                preg_match_all('/(--[\w-]+): (#[0-9A-F]{6});/i', Theme::css(), $m);
                $v = array_combine($m[1], $m[2]);
                $side = $v['--side-bg'] ?? $primary;
                $hover = $v['--side-2'] ?? $v['--navy-2'];
                foreach ([
                    ['--heading', '#FFFFFF'], ['--heading', '#F4F7FB'], ['--link', '#FFFFFF'], ['--link', '#F4F7FB'],
                    ['--on-navy', $primary], ['--on-gold', $accent], ['--on-teal', $action],
                    ['--side-text', $side], ['--side-muted', $side], ['--side-strong', $hover], ['--side-accent', $side], ['--side-accent', $hover],
                ] as [$var, $bg]) {
                    $this->assertGreaterThanOrEqual(4.5, Theme::contrast($v[$var], $bg), "{$name} / {$sidebar}: {$var} {$v[$var]} on {$bg}");
                }
            }
        }
    }

    public function test_readable_colours_are_left_as_chosen(): void
    {
        $this->assertSame('#1D4ED8', Theme::legible('#1D4ED8', '#FFFFFF'));
        $this->assertNotSame('#CDEFE9', Theme::legible('#CDEFE9', '#FFFFFF'));
    }
}
