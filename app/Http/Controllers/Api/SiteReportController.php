<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\WorkflowException;
use App\Http\Controllers\Concerns\ReadsSiteReport;
use App\Models\Project;
use App\Models\SiteReport;
use App\Services\SiteMaterialRow;
use App\Services\SiteMaterials;
use App\Services\SiteReportService;
use App\Services\WorkflowNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/** Mobile: site reports, with the same rules as the web pages (SiteReportService). */
class SiteReportController extends ApiController
{
    use ReadsSiteReport;

    public function __construct(private SiteReportService $service, private SiteMaterials $materials) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('view-site-reports');
        $query = SiteReport::visibleTo($request->user())->with('project', 'author')->withCount('photos')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->query('type')))
            ->when($request->filled('project_id'), fn ($q) => $q->where('project_id', $request->integer('project_id')))
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('report_no', 'like', $this->like($request->query('q')))
                ->orWhere('work_done', 'like', $this->like($request->query('q')))->orWhere('challenges', 'like', $this->like($request->query('q')))))
            ->orderByDesc('period_start')->orderByDesc('id');

        return $this->paginated($request, $query, fn ($r) => $this->summary($r));
    }

    /** Sites to report on and, with ?project_id&type&date, everything the form needs for that report. */
    public function options(Request $request): JsonResponse
    {
        Gate::authorize('create-site-report');
        $data = $request->validate(['project_id' => 'nullable|integer', 'type' => 'nullable|in:daily,weekly,monthly', 'date' => 'nullable|date_format:Y-m-d']);
        $projects = $this->service->writableProjects($request->user())->orderBy('code')->get();
        $out = ['projects' => $projects->map(fn ($p) => Present::project($p))->values(), 'today' => SiteReportService::today()->toDateString()];
        /** @var Project|null $project */
        $project = isset($data['project_id']) ? $projects->firstWhere('id', (int) $data['project_id']) : null;
        if ($project) {
            $type = $data['type'] ?? 'daily';
            $date = $data['date'] ?? $out['today'];
            [$from, $to] = SiteReportService::period($type, $date);
            $existing = $this->service->existing($project, $type, $date);
            $out['form'] = [
                'period_label' => SiteReport::labelFor($type, $from, $to), 'existing_id' => $existing?->id,
                'materials' => $type === 'daily' ? $this->rows($this->materials->relevant($this->materials->statement($project, $from, $to))) : [],
                'texts' => (object) $this->service->compile($project, $type, $date),
                'daily_reports' => $type === 'daily' ? 0 : $this->service->dailies($project, $from, $to)->count(),
            ];
        }

        return response()->json($out);
    }

    public function show(Request $request, SiteReport $siteReport): JsonResponse
    {
        Gate::authorize('view-site-report', $siteReport);

        return $this->one($request, $siteReport);
    }

    /**
     * Saves the report with its photos; with submit=1 also submits it. If it is not complete the draft is kept and
     * `submit_error` says why (after an offline send the author is also told in a notification).
     */
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create-site-report');
        $data = $this->validatedReport($request, true);
        $user = $request->user();
        $report = $this->service->create($user, $data, $data['idempotency_key'] ?? null);
        $error = null;
        if ($report->wasRecentlyCreated) {
            try {
                $this->attachReportPhotos($user, $report, $data);
                if ($request->boolean('submit')) {
                    $report = $this->service->submit($user, $report);
                }
            } catch (WorkflowException $e) {
                $error = $e->getMessage();
                if ($request->boolean('offline')) {
                    app(WorkflowNotifier::class)->send(collect([$user]), "Site report not submitted: {$report->report_no}", "The report you recorded without signal is saved as a draft. {$error}", route('site-reports.show', $report), 'Open report', 'bad');
                }
            }
        }

        return $this->one($request, $report, 201, ['submit_error' => $error]);
    }

    public function update(Request $request, SiteReport $siteReport): JsonResponse
    {
        Gate::authorize('edit-site-report', $siteReport);
        $data = $this->validatedReport($request, false);

        return $this->one($request, $this->service->update($request->user(), $siteReport, $data, $data['seen_at'] ?? null));
    }

    public function submit(Request $request, SiteReport $siteReport): JsonResponse
    {
        Gate::authorize('view-site-report', $siteReport);

        return $this->one($request, $this->service->submit($request->user(), $siteReport));
    }

    public function review(Request $request, SiteReport $siteReport): JsonResponse
    {
        Gate::authorize('view-site-report', $siteReport);
        $data = $request->validate(['decision' => 'required|in:accepted,returned', 'comment' => 'nullable|required_if:decision,returned|string|max:1000', 'seen_at' => 'nullable|string|max:40']);

        return $this->one($request, $this->service->review($request->user(), $siteReport, $data['decision'], $data['comment'] ?? null, $data['seen_at'] ?? null));
    }

    public function send(Request $request, SiteReport $siteReport): JsonResponse
    {
        Gate::authorize('view-site-report', $siteReport);
        $data = $request->validate(['manager_summary' => 'nullable|string|max:5000', 'seen_at' => 'nullable|string|max:40']);

        return $this->one($request, $this->service->send($request->user(), $siteReport, $data['manager_summary'] ?? null, $data['seen_at'] ?? null));
    }

    public function destroy(Request $request, SiteReport $siteReport): JsonResponse
    {
        Gate::authorize('delete-site-report', $siteReport);
        $this->service->delete($request->user(), $siteReport);

        return response()->json(null, 204);
    }

    public function pdf(SiteReport $siteReport)
    {
        Gate::authorize('view-site-report', $siteReport);

        return $this->reportPdf($siteReport);
    }

    // ---------------------------------------------------------------- shapes

    private function one(Request $request, SiteReport $report, int $status = 200, array $extra = []): JsonResponse
    {
        $user = $request->user();
        $as = Gate::forUser($user);
        $report = $report->fresh(['project.manager', 'author', 'submitter', 'reviewer', 'sender', 'lines', 'photos.uploader']);
        $dailies = $this->reportDailies($report);

        return response()->json(['data' => $this->summary($report) + [
            'work_done' => $report->work_done, 'successes' => $report->successes, 'challenges' => $report->challenges, 'next_plan' => $report->next_plan,
            'weather' => $report->weather, 'workers' => $report->workers,
            'submitted_by' => Present::person($report->submitter), 'submitted_at' => Present::time($report->submitted_at),
            'reviewed_by' => Present::person($report->reviewer), 'reviewed_at' => Present::time($report->reviewed_at), 'review_comment' => $report->review_comment,
            'sent_by' => Present::person($report->sender), 'sent_at' => Present::time($report->sent_at), 'manager_summary' => $report->manager_summary,
            'materials' => $this->rows($this->reportRows($report)),
            'daily_reports' => $dailies->map(fn ($d) => $this->summary($d))->values(),
            'can' => ['edit' => $as->allows('edit-site-report', $report), 'delete' => $as->allows('delete-site-report', $report),
                'review' => $as->allows('review-site-report', $report), 'send' => $as->allows('send-site-report', $report)],
        ] + PresentOps::photos($report, $user)] + $extra, $status);
    }

    private function summary(SiteReport $r): array
    {
        return [
            'id' => $r->id, 'report_no' => $r->report_no, 'type' => $r->type, 'type_label' => $r->typeLabel(),
            'period_start' => $r->period_start->format('Y-m-d'), 'period_end' => $r->period_end->format('Y-m-d'), 'period_label' => $r->periodLabel(),
            'status' => $r->status, 'status_label' => $r->statusLabel(), 'status_tone' => $r->tone(),
            'project' => Present::project($r->project), 'author' => Present::person($r->author), 'updated_at' => Present::time($r->updated_at),
        ];
    }

    /** @param Collection<int, SiteMaterialRow> $rows */
    private function rows(Collection $rows): array
    {
        return $rows->map(fn (SiteMaterialRow $r) => [
            'item' => ['id' => $r->item->id, 'sku' => $r->item->sku, 'name' => $r->item->name, 'unit' => $r->item->unit?->abbreviation],
            'opening' => $r->opening, 'received' => $r->received, 'returned' => $r->returned, 'used' => $r->used, 'expected' => $r->expected,
            'counted' => $r->counted, 'difference' => $r->difference, 'balance' => $r->balance, 'note' => $r->note,
        ])->values()->all();
    }
}
