<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Expense;
use App\Models\MaterialIssue;
use App\Models\MaterialRequest;
use App\Models\Project;
use App\Models\PurchaseRequisition;
use App\Models\SiteReport;
use App\Models\Store;
use App\Models\User;
use App\Services\ProjectCostService;
use App\Support\ListPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ProjectController extends Controller
{
    public function index(Request $request)
    {
        $query = Project::visibleTo($request->user())->with('manager')->withCount('members')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->orderBy('code');

        $counts = Project::visibleTo($request->user())->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $stats = ['total' => (int) $counts->sum(), 'active' => (int) ($counts['active'] ?? 0), 'on_hold' => (int) ($counts['on_hold'] ?? 0), 'completed' => (int) ($counts['completed'] ?? 0)];

        $finance = Gate::allows('view-finance-reports');
        $columns = [
            'Code' => fn ($p) => $p->code, 'Name' => fn ($p) => $p->name, 'Client' => fn ($p) => $p->client, 'Location' => fn ($p) => $p->location,
            'Manager' => fn ($p) => $p->manager?->name, 'Team' => [fn ($p) => $p->members_count, 'number'], 'Status' => fn ($p) => $p->status,
            'Start' => fn ($p) => $p->start_date?->format('Y-m-d'), 'End' => fn ($p) => $p->end_date?->format('Y-m-d'),
        ];
        if ($finance) {
            $columns['Budget'] = [fn ($p) => Gate::allows('view-project-finance', $p) ? $p->budget : null, 'money'];
        }

        return ListPage::make($request, $query, 'Projects')
            ->period('start_date', 'Started')->search(['code', 'name', 'client', 'location'], 'Code, name, client or location')
            ->columns($columns)->totals($finance ? ['Budget'] : [])
            ->respond(fn ($projects, $list) => view('projects.index', ['projects' => $projects, 'list' => $list, 'stats' => $stats]));
    }

    public function create()
    {
        Gate::authorize('manage-projects');

        return view('projects.form', ['project' => new Project(['status' => 'active']), ...$this->formOptions()]);
    }

    public function store(Request $request)
    {
        Gate::authorize('manage-projects');
        $data = $this->validated($request);
        $project = Project::create($data + ['created_by' => $request->user()->id]);
        $project->members()->sync($this->memberIds($request, $project));
        ActivityLog::record('project.created', "Project {$project->code} created", $project);

        return redirect()->route('projects.show', $project)->with('status', 'Project created.');
    }

    public function show(Request $request, Project $project, ProjectCostService $costs)
    {
        Gate::authorize('view-project', $project);
        $project->load('manager', 'members');
        $user = $request->user();
        $finance = Gate::allows('view-project-finance', $project);

        return view('projects.show', [
            'project' => $project,
            'cost' => $finance ? $costs->summary(collect([$project]))->first() : null,
            'requests' => MaterialRequest::visibleTo($user)->where('project_id', $project->id)->with('requester')->latest()->limit(20)->get(),
            'issues' => $finance || Gate::allows('view-stock-ledger') ? MaterialIssue::where('project_id', $project->id)->latest('issued_at')->limit(20)->get() : collect(),
            'expenses' => $finance ? Expense::where('project_id', $project->id)->with('category')->latest('incurred_on')->limit(20)->get() : collect(),
        ]);
    }

    public function edit(Project $project)
    {
        Gate::authorize('manage-projects');

        return view('projects.form', ['project' => $project->load('members'), ...$this->formOptions()]);
    }

    public function update(Request $request, Project $project)
    {
        Gate::authorize('manage-projects');
        $data = $this->validated($request, $project);
        $before = $project->only('manager_id', 'budget', 'status');
        $project->update($data);
        $sync = $project->members()->sync($this->memberIds($request, $project));
        ActivityLog::record('project.updated', "Project {$project->code} updated", $project, [
            'before' => $before, 'after' => $project->only('manager_id', 'budget', 'status'),
            'members_added' => $sync['attached'], 'members_removed' => $sync['detached'],
        ]);

        return redirect()->route('projects.show', $project)->with('status', 'Project updated.');
    }

    /** Roles picked on the project form's team list; other members (e.g. ticked on a user record) are kept as they are. */
    private const TEAM_ROLES = [Role::Staff, Role::ProjectManager, Role::Storekeeper];

    private function formOptions(): array
    {
        return [
            'managers' => User::where('role', Role::ProjectManager)->where('is_active', true)->orderBy('name')->get(),
            'staff' => User::whereIn('role', self::TEAM_ROLES)->where('is_active', true)->orderBy('role')->orderBy('name')->get(),
        ];
    }

    /** Ticked team members plus existing members the form does not list (other roles, deactivated users). */
    private function memberIds(Request $request, Project $project): array
    {
        $listed = User::whereIn('role', self::TEAM_ROLES)->where('is_active', true)->pluck('id');
        $kept = $project->members()->pluck('users.id')->diff($listed);
        $ticked = collect($request->input('member_ids', []))->map(fn ($id) => (int) $id)->intersect($listed);

        return $ticked->merge($kept)->unique()->values()->all();
    }

    private function validated(Request $request, ?Project $project = null): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:30', 'alpha_dash', Rule::unique('projects')->ignore($project?->id)],
            'name' => 'required|string|max:255',
            'client' => 'nullable|string|max:255',
            'location' => 'nullable|string|max:255',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'status' => ['required', Rule::in(Project::STATUSES)],
            'budget' => 'required|numeric|min:0|max:9999999999999',
            'manager_id' => ['nullable', Rule::exists('users', 'id')->where('role', Role::ProjectManager->value)->where('is_active', true)],
            'description' => 'nullable|string|max:2000',
            'member_ids' => 'array',
            'member_ids.*' => ['integer', Rule::exists('users', 'id')->where('is_active', true)],
        ]);
    }

    /** Delete the ticked projects that were never used (no requests, stock, money, purchasing, plans or site store). */
    public function bulk(Request $request)
    {
        Gate::authorize('manage-projects');
        $projects = Project::whereIn('id', $this->bulkIds($request))->orderBy('code')->get();

        return $this->bulkApply($projects, fn ($p) => $p->code, fn (Project $p) => $this->deleteUnused($p, $p->code, fn () => match (true) {
            $p->requests()->exists() => 'has material requests; set it to Cancelled or Completed instead',
            $p->issues()->exists() => 'has issue vouchers',
            $p->expenses()->exists() || $p->claims()->exists() => 'has expenses or claims',
            $p->purchaseOrders()->exists() || PurchaseRequisition::where('project_id', $p->id)->exists() => 'has purchasing documents',
            $p->budgets()->exists() || $p->boqItems()->exists() || $p->milestones()->exists() => 'has budgets, BOQ lines or milestones',
            SiteReport::where('project_id', $p->id)->exists() => 'has site reports',
            Store::where('project_id', $p->id)->exists() => 'has a site store',
            default => null,
        }), 'project', 'deleted');
    }
}
