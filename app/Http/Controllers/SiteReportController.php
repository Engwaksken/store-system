<?php

namespace App\Http\Controllers;

use App\Exceptions\WorkflowException;
use App\Http\Controllers\Concerns\ReadsSiteReport;
use App\Models\Project;
use App\Models\SiteReport;
use App\Services\SiteMaterials;
use App\Services\SiteReportService;
use App\Support\ListPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Site reports: written by the site team, reviewed and sent on by the project manager (rules in SiteReportService). */
class SiteReportController extends Controller
{
    use ReadsSiteReport;

    public function __construct(private SiteReportService $service, private SiteMaterials $materials) {}

    public function index(Request $request)
    {
        Gate::authorize('view-site-reports');
        $user = $request->user();
        $counts = SiteReport::visibleTo($user)->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $query = SiteReport::visibleTo($user)->with('project', 'author')->withCount('photos')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->query('type')))
            ->orderByDesc('period_start')->orderByDesc('id');

        return ListPage::make($request, $query, 'Site reports')
            ->period(fn ($q, $from, $to) => $q->whereDate('period_start', '<=', $to)->whereDate('period_end', '>=', $from), 'Period')
            ->project()->search(['report_no', 'work_done', 'successes', 'challenges'], 'Report number or words in the report')
            ->columns([
                'Report' => fn ($r) => $r->report_no, 'Type' => fn ($r) => $r->typeLabel(), 'From' => fn ($r) => $r->period_start->format('Y-m-d'),
                'To' => fn ($r) => $r->period_end->format('Y-m-d'), 'Project' => fn ($r) => $r->project->code, 'By' => fn ($r) => $r->author->name,
                'Workers' => [fn ($r) => $r->workers, 'number'], 'Challenges' => fn ($r) => $r->challenges, 'Status' => fn ($r) => $r->statusLabel(),
            ])
            ->respond(fn ($reports, $list) => view('site-reports.index', ['reports' => $reports, 'list' => $list, 'counts' => $counts]));
    }

    /** ?project_id, type and date choose the report; one that already exists opens instead of a second one. */
    public function create(Request $request)
    {
        Gate::authorize('create-site-report');
        $projects = $this->service->writableProjects($request->user())->orderBy('code')->get();
        $type = array_key_exists((string) $request->query('type'), SiteReport::TYPES) ? (string) $request->query('type') : 'daily';
        $today = SiteReportService::today()->toDateString();
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('date')) && strtotime((string) $request->query('date')) ? (string) $request->query('date') : $today;
        $date = min($date, $today);
        /** @var Project|null $project */
        $project = $request->filled('project_id') ? $projects->firstWhere('id', $request->integer('project_id')) : ($projects->count() === 1 ? $projects->first() : null);
        if ($project && ($existing = $this->service->existing($project, $type, $date))) {
            return Gate::allows('edit-site-report', $existing)
                ? redirect()->route('site-reports.edit', $existing)->with('status', "This report was already started ({$existing->report_no}). Continue it here.")
                : redirect()->route('site-reports.show', $existing)->with('status', "This report already exists: {$existing->report_no}.");
        }
        [$from, $to] = SiteReportService::period($type, $date);

        return view('site-reports.form', [
            'report' => new SiteReport(['type' => $type, 'period_start' => $from->toDateString(), 'period_end' => $to->toDateString()] + ($project ? $this->service->compile($project, $type, $date) : [])),
            'project' => $project, 'projects' => $projects, 'type' => $type, 'date' => $date, 'today' => $today,
            'rows' => $project && $type === 'daily' ? $this->materials->relevant($this->materials->statement($project, $from, $to)) : collect(),
            'dailies' => $project && $type !== 'daily' ? $this->service->dailies($project, $from, $to) : collect(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create-site-report');
        $data = $this->validatedReport($request, true);
        $report = $this->service->create($request->user(), $data, $data['idempotency_key'] ?? null);
        if (! $report->wasRecentlyCreated) {
            return redirect()->route('site-reports.show', $report)->with('status', "Report {$report->report_no} was already saved.");
        }

        return $this->finish($request, $report, $data);
    }

    public function show(SiteReport $siteReport)
    {
        Gate::authorize('view-site-report', $siteReport);
        $siteReport->load('project.manager', 'author', 'submitter', 'reviewer', 'sender', 'lines', 'photos.uploader');

        return view('site-reports.show', ['report' => $siteReport, 'rows' => $this->reportRows($siteReport), 'dailies' => $this->reportDailies($siteReport)]);
    }

    public function edit(SiteReport $siteReport)
    {
        Gate::authorize('edit-site-report', $siteReport);
        $siteReport->load('project', 'lines', 'photos.uploader');

        return view('site-reports.form', [
            'report' => $siteReport, 'project' => $siteReport->project, 'type' => $siteReport->type,
            'rows' => $siteReport->isDaily() ? $this->reportRows($siteReport) : collect(), 'dailies' => $this->reportDailies($siteReport),
        ]);
    }

    public function update(Request $request, SiteReport $siteReport): RedirectResponse
    {
        Gate::authorize('edit-site-report', $siteReport);
        $data = $this->validatedReport($request, false);

        return $this->finish($request, $this->service->update($request->user(), $siteReport, $data, $data['seen_at'] ?? null), $data);
    }

    public function review(Request $request, SiteReport $siteReport): RedirectResponse
    {
        Gate::authorize('review-site-report', $siteReport);
        $data = $request->validate(['decision' => 'required|in:accepted,returned', 'comment' => 'nullable|required_if:decision,returned|string|max:1000', 'seen_at' => 'nullable|string|max:40'],
            ['comment.required_if' => 'Say what the site team should correct.']);
        $this->service->review($request->user(), $siteReport, $data['decision'], $data['comment'] ?? null, $data['seen_at'] ?? null);

        return redirect()->route('site-reports.show', $siteReport)->with('status', $data['decision'] === 'accepted' ? 'Report accepted.' : 'Report returned to the site team.');
    }

    public function send(Request $request, SiteReport $siteReport): RedirectResponse
    {
        Gate::authorize('send-site-report', $siteReport);
        $data = $request->validate(['manager_summary' => 'nullable|string|max:5000', 'seen_at' => 'nullable|string|max:40']);
        $this->service->send($request->user(), $siteReport, $data['manager_summary'] ?? null, $data['seen_at'] ?? null);

        return redirect()->route('site-reports.show', $siteReport)->with('status', 'Report sent to the Overall Manager.');
    }

    public function destroy(Request $request, SiteReport $siteReport): RedirectResponse
    {
        Gate::authorize('delete-site-report', $siteReport);
        $this->service->delete($request->user(), $siteReport);

        return redirect()->route('site-reports.index')->with('status', "Draft {$siteReport->report_no} deleted.");
    }

    public function pdf(SiteReport $siteReport)
    {
        Gate::authorize('view-site-report', $siteReport);

        return $this->reportPdf($siteReport);
    }

    /** The text and photos are saved first, so a report that is not complete yet is kept as a draft, never lost. */
    private function finish(Request $request, SiteReport $report, array $data): RedirectResponse
    {
        try {
            $this->attachReportPhotos($request->user(), $report, $data);
            if ($request->input('action') !== 'submit') {
                return redirect()->route('site-reports.show', $report)->with('status', "Report {$report->report_no} saved. Submit it when it is complete.");
            }
            $report = $this->service->submit($request->user(), $report);
        } catch (WorkflowException $e) {
            return redirect()->route('site-reports.edit', $report)->withErrors(['workflow' => $e->getMessage().' Everything you entered is saved.']);
        }

        return redirect()->route('site-reports.show', $report)->with('status', "Report {$report->report_no} submitted.");
    }
}
