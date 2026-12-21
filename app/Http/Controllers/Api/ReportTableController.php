<?php

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Controllers\ReportController as WebReports;
use App\Models\Project;
use App\Models\Store;
use App\Reports\Report;
use App\Reports\ReportExport;
use App\Reports\ReportRegistry;
use App\Support\ListPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Full reports for the app, from the same definitions as the web pages (App\Reports): the catalogue of reports
 * the user may open, one report as JSON, and its PDF / Excel / CSV.
 */
class ReportTableController extends Controller
{
    public function catalog(Request $request): JsonResponse
    {
        return response()->json([
            'groups' => collect(WebReports::GROUPS)->map(fn ($g, $key) => ['key' => $key, 'name' => $g[0], 'description' => $g[2]])->values(),
            'reports' => ReportRegistry::catalogFor($request->user()),
        ]);
    }

    public function show(Request $request, string $key): JsonResponse
    {
        $report = $this->report($request, $key);
        $result = $report->run($request);
        $user = $request->user();
        $query = array_filter($request->only(['project_id', 'store_id', 'period', 'from', 'to']));
        $filters = $result->filters;

        return response()->json($report::describe() + $result->toApi() + [
            'generated_at' => now()->toIso8601String(),
            'web_url' => route($report::ROUTE, $query),
            'export_path' => '/reports/'.$report::KEY.'/export',
            // Choices for the filters the app offers: project, store and period (the web adds item and movement type).
            'options' => [
                'stores' => in_array('store', $filters, true)
                    ? Store::orderBy('id')->get(['id', 'code', 'name'])->map(fn ($s) => ['id' => $s->id, 'code' => $s->code, 'name' => $s->name])->values()
                    : [],
                'periods' => in_array('dates', $filters, true)
                    ? collect(ListPage::PERIODS)->except('custom')->map(fn ($label, $k) => ['key' => $k, 'label' => $label])->values()
                    : [],
                'projects' => in_array('project', $filters, true)
                    ? Project::visibleTo($user)->when($user->role === Role::ProjectManager, fn ($q) => $q->where('manager_id', $user->id))
                        ->orderBy('code')->get(['id', 'code', 'name'])->map(fn ($p) => ['id' => $p->id, 'code' => $p->code, 'name' => $p->name])->values()
                    : [],
            ],
        ]);
    }

    public function export(Request $request, string $key): Response
    {
        $format = $request->validate(['format' => 'required|in:'.implode(',', ReportExport::FORMATS)])['format'];
        $report = $this->report($request, $key);

        return ReportExport::make($request, $report->run($request), $format);
    }

    private function report(Request $request, string $key): Report
    {
        $class = ReportRegistry::find($key) ?? abort(404, 'No such report.');
        abort_unless($class::allows($request->user()), 403, 'You cannot open this report.');

        return app($class);
    }
}
