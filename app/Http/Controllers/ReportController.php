<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\InventoryItem;
use App\Models\Project;
use App\Models\Store;
use App\Reports\BoqConsumptionReport;
use App\Reports\CommitmentsReport;
use App\Reports\CostCodeReport;
use App\Reports\ExpensesByProjectReport;
use App\Reports\IssuedByProjectReport;
use App\Reports\MovementsReport;
use App\Reports\PendingApprovalsReport;
use App\Reports\ProjectCostReport;
use App\Reports\ReorderReport;
use App\Reports\Report;
use App\Reports\ReportExport;
use App\Reports\ReportRegistry;
use App\Reports\ReportResult;
use App\Reports\StockLossesReport;
use App\Reports\StockSummaryReport;
use App\Reports\SupplierScorecardReport;
use App\Reports\WastageReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Web pages of the reports defined in App\Reports: a printable table with filters, figures and a chart, or the
 * same rows as Excel / PDF / CSV with ?format=. Rows are scoped to what the user may see (PMs: their managed projects).
 */
class ReportController extends Controller
{
    /** Report groups, in display order, for the landing page (and the app's catalogue). */
    public const GROUPS = [
        'stock' => ['Stock', 'fa-boxes-stacked', 'What is in the stores and how it moved.'],
        'procurement' => ['Procurement & approvals', 'fa-clipboard-check', 'Requests in the pipeline and money already promised.'],
        'finance' => ['Project finance', 'fa-chart-pie', 'Spend against budget, by project, cost code and BOQ line.'],
        'insights' => ['Insights', 'fa-lightbulb', 'Where material is lost, which suppliers deliver, and what to order next.'],
    ];

    public function index(Request $request)
    {
        Gate::authorize('view-reports');

        $byGroup = [];
        foreach (ReportRegistry::REPORTS as $class) {
            if ($class::allows($request->user())) {
                $byGroup[$class::GROUP][] = ['route' => $class::ROUTE, 'name' => $class::TITLE, 'description' => $class::DESCRIPTION, 'icon' => $class::ICON];
            }
        }
        $groups = [];
        foreach (self::GROUPS as $key => [$name, $icon, $description]) {
            if (isset($byGroup[$key])) {
                $groups[$key] = ['name' => $name, 'icon' => $icon, 'description' => $description, 'reports' => $byGroup[$key]];
            }
        }

        return view('reports.index', ['groups' => $groups]);
    }

    public function stock(Request $request)
    {
        return $this->run($request, StockSummaryReport::class);
    }

    public function movements(Request $request)
    {
        return $this->run($request, MovementsReport::class);
    }

    public function pending(Request $request)
    {
        return $this->run($request, PendingApprovalsReport::class);
    }

    public function issued(Request $request)
    {
        return $this->run($request, IssuedByProjectReport::class);
    }

    public function expenses(Request $request)
    {
        return $this->run($request, ExpensesByProjectReport::class);
    }

    public function projectCost(Request $request)
    {
        return $this->run($request, ProjectCostReport::class);
    }

    public function costCodes(Request $request)
    {
        return $this->run($request, CostCodeReport::class);
    }

    public function boqConsumption(Request $request)
    {
        return $this->run($request, BoqConsumptionReport::class);
    }

    public function commitments(Request $request)
    {
        return $this->run($request, CommitmentsReport::class);
    }

    public function wastage(Request $request)
    {
        return $this->run($request, WastageReport::class);
    }

    public function shrinkage(Request $request)
    {
        return $this->run($request, StockLossesReport::class);
    }

    public function suppliers(Request $request)
    {
        return $this->run($request, SupplierScorecardReport::class);
    }

    public function reorder(Request $request)
    {
        return $this->run($request, ReorderReport::class);
    }

    /** @param  class-string<Report>  $class */
    private function run(Request $request, string $class)
    {
        Gate::authorize($class::GATE);

        return $this->render($request, app($class)->run($request));
    }

    /** The page or an export (?format=csv|xlsx|pdf) of a report run. */
    private function render(Request $request, ReportResult $r)
    {
        $format = $request->query('format');
        if (in_array($format, ReportExport::FORMATS, true)) {
            return ReportExport::make($request, $r, $format);
        }

        $user = $request->user();
        $class = ReportRegistry::forRoute($request->route()?->getName());

        return view('reports.table', [
            'title' => $r->title, 'headers' => $r->headers, 'rows' => $r->rows, 'numeric' => $r->numeric, 'money' => $r->money, 'sum' => $r->sum,
            'filters' => $r->filters, 'note' => $r->note,
            // Presentation only, derived from the rows above.
            'description' => $class ? $class::DESCRIPTION : null, 'icon' => $class ? $class::ICON : 'fa-table',
            'badgeCols' => $r->badge, 'percentCols' => $r->percent,
            'kpis' => $r->webKpis(),
            'webChart' => $r->webChart, 'links' => $r->links, 'titleCol' => $r->titleCol,
            'projects' => in_array('project', $r->filters) ? Project::visibleTo($user)
                ->when($user->role === Role::ProjectManager, fn ($q) => $q->where('manager_id', $user->id))->orderBy('code')->get() : collect(),
            'items' => in_array('item', $r->filters) ? InventoryItem::orderBy('name')->get(['id', 'name']) : collect(),
            'stores' => in_array('store', $r->filters) ? Store::orderBy('id')->get() : collect(),
        ]);
    }
}
