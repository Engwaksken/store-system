<?php

namespace App\Http\Controllers;

use App\Enums\RequestStatus;
use App\Exceptions\WorkflowException;
use App\Models\InventoryItem;
use App\Models\MaterialRequest;
use App\Models\Project;
use App\Services\RequestWorkflow;
use App\Support\ListPage;
use App\Support\Uom;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class MaterialRequestController extends Controller
{
    public function __construct(private RequestWorkflow $wf) {}

    public function index(Request $request)
    {
        $query = MaterialRequest::visibleTo($request->user())->with('project', 'requester')
            ->when($request->filled('status'), fn ($q) => $q->whereIn('status', MaterialRequest::STATUS_GROUPS[$request->status][1] ?? [$request->status]))
            ->latest('id');

        $counts = MaterialRequest::visibleTo($request->user())->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $n = fn (RequestStatus ...$s) => collect($s)->sum(fn ($x) => (int) ($counts[$x->value] ?? 0));
        $stats = [
            'total' => (int) $counts->sum(),
            'pending' => $n(RequestStatus::Submitted, RequestStatus::PmApproved),
            'ready' => $n(RequestStatus::OverallApproved, RequestStatus::PartiallyIssued),
            'done' => $n(RequestStatus::FullyIssued),
        ];

        return ListPage::make($request, $query, 'Material requests')
            ->period('created_at', 'Raised')->project()
            ->store(fn ($q, $id) => $q->whereHas('issues', fn ($i) => $i->where('store_id', $id)), 'Issued from')
            ->search(['request_no', 'purpose'], 'Request number or purpose')
            ->columns([
                'Request' => fn ($r) => $r->request_no, 'Version' => fn ($r) => $r->version, 'Project' => fn ($r) => $r->project->code,
                'Requester' => fn ($r) => $r->requester->name, 'Purpose' => fn ($r) => $r->purpose,
                'Raised' => fn ($r) => $r->created_at->format('Y-m-d'), 'Needed on' => fn ($r) => $r->needed_on?->format('Y-m-d'),
                'Status' => fn ($r) => $r->status->label(),
            ])
            ->respond(fn ($requests, $list) => view('requests.index', ['requests' => $requests, 'list' => $list, 'stats' => $stats]));
    }

    /** Requests waiting for the current user's decision. */
    public function approvals(Request $request)
    {
        Gate::authorize('approve-any');
        $mine = fn ($rows) => $rows->filter(fn ($r) => Gate::allows('pm-decide', $r) || Gate::allows('overall-decide', $r))->values();
        $base = fn () => MaterialRequest::with('project', 'requester', 'lines', 'approvals')
            ->whereIn('status', [RequestStatus::Submitted->value, RequestStatus::PmApproved->value])->oldest('submitted_at');

        $all = $mine($base()->get());
        $stats = [
            'pending' => $all->count(),
            'pm' => $all->where('status', RequestStatus::Submitted)->count(),
            'overall' => $all->where('status', RequestStatus::PmApproved)->count(),
            'oldest' => $all->first()?->submitted_at?->diffForHumans(null, true) ?? '-',
            'oldest_id' => $all->first()?->id,
        ];
        // ?stage=pm / final: the statistics cards' filters.
        $stage = ['pm' => RequestStatus::Submitted->value, 'final' => RequestStatus::PmApproved->value][$request->query('stage')] ?? null;

        return ListPage::make($request, $base()->when($stage, fn ($q) => $q->where('status', $stage)), 'Requests waiting for my decision')
            ->period('submitted_at', 'Submitted')->project()->search(['request_no', 'purpose'], 'Request number or purpose')
            ->afterQuery($mine)
            ->columns([
                'Request' => fn ($r) => $r->request_no, 'Version' => fn ($r) => $r->version, 'Project' => fn ($r) => $r->project->code,
                'Requester' => fn ($r) => $r->requester->name, 'Purpose' => fn ($r) => $r->purpose, 'Stage' => fn ($r) => $r->status->label(),
                'Lines' => [fn ($r) => $r->lines->count(), 'number'], 'Submitted' => fn ($r) => local_time($r->submitted_at, 'Y-m-d H:i'),
            ])
            ->respond(fn ($pending, $list) => view('requests.approvals', ['pending' => $pending, 'list' => $list, 'stats' => $stats]));
    }

    public function create(Request $request)
    {
        Gate::authorize('create-request');

        return view('requests.form', ['req' => new MaterialRequest, ...$this->formOptions($request)]);
    }

    public function store(Request $request)
    {
        Gate::authorize('create-request');
        $data = $this->validated($request);
        $project = Project::findOrFail($data['project_id']);
        $req = $this->wf->createDraft($request->user(), $project, $data['purpose'], $data['needed_on'] ?? null, $data['lines']);
        if ($request->input('action') === 'submit') {
            $this->wf->submit($request->user(), $req);

            return redirect()->route('requests.show', $req)->with('status', "Request {$req->request_no} submitted to the Project Manager.");
        }

        return redirect()->route('requests.show', $req)->with('status', "Draft {$req->request_no} saved.");
    }

    public function show(MaterialRequest $materialRequest)
    {
        Gate::authorize('view-request', $materialRequest);
        $materialRequest->load('project', 'requester', 'projectManager', 'lines.item.unit', 'lines.enteredUnit', 'lines.item.balances', 'approvals.approver', 'issues.acknowledgment');

        return view('requests.show', ['req' => $materialRequest, 'wf' => $this->wf]);
    }

    public function edit(Request $request, MaterialRequest $materialRequest)
    {
        Gate::authorize('edit-request', $materialRequest);

        return view('requests.form', ['req' => $materialRequest->load('lines'), ...$this->formOptions($request)]);
    }

    public function update(Request $request, MaterialRequest $materialRequest)
    {
        Gate::authorize('edit-request', $materialRequest);
        $data = $this->validated($request);
        if ((int) $data['project_id'] !== $materialRequest->project_id) {
            return back()->withInput()->withErrors(['project_id' => 'Project cannot be changed on an existing request; cancel it and create a new one.']);
        }
        if ($materialRequest->status !== RequestStatus::Draft) {
            $wasRejected = $materialRequest->status->isRejected();
            $req = $this->wf->editPending($request->user(), $materialRequest, $data['purpose'], $data['needed_on'] ?? null, $data['lines']);

            return redirect()->route('requests.show', $req)->with('status', ($wasRejected ? 'Request corrected and resubmitted' : 'Changes saved')
                .". It is with the Project Manager as version {$req->version}.");
        }
        $this->wf->updateDraft($request->user(), $materialRequest, $data['purpose'], $data['needed_on'] ?? null, $data['lines']);
        if ($request->input('action') === 'submit') {
            $this->wf->submit($request->user(), $materialRequest);

            return redirect()->route('requests.show', $materialRequest)->with('status', 'Request submitted to the Project Manager.');
        }

        return redirect()->route('requests.show', $materialRequest)->with('status', 'Draft saved.');
    }

    public function submit(Request $request, MaterialRequest $materialRequest)
    {
        $this->wf->submit($request->user(), $materialRequest);

        return back()->with('status', 'Request submitted to the Project Manager.');
    }

    public function cancel(Request $request, MaterialRequest $materialRequest)
    {
        $this->wf->cancel($request->user(), $materialRequest);

        return back()->with('status', 'Request cancelled.');
    }

    public function revise(Request $request, MaterialRequest $materialRequest)
    {
        $req = $this->wf->revise($request->user(), $materialRequest);

        return redirect()->route('requests.edit', $req)->with('status', "Request reopened as version {$req->version}. Edit and resubmit.");
    }

    public function pmDecision(Request $request, MaterialRequest $materialRequest)
    {
        // Refuse before validating; the workflow re-checks state and separation of duties under a lock.
        Gate::authorize('approve-any');
        $d = $this->decisionInput($request);
        $this->wf->pmDecide($request->user(), $materialRequest, $d['decision'], $d['reason'] ?? null, $d['qty'] ?? [], isset($d['version']) ? (int) $d['version'] : null);

        return redirect()->route('requests.show', $materialRequest)->with('status', 'PM decision recorded.');
    }

    public function overallDecision(Request $request, MaterialRequest $materialRequest)
    {
        // Refuse before validating; the workflow re-checks state and separation of duties under a lock.
        Gate::authorize('approve-any');
        $d = $this->decisionInput($request);
        $this->wf->overallDecide($request->user(), $materialRequest, $d['decision'], $d['reason'] ?? null, $d['qty'] ?? [], isset($d['version']) ? (int) $d['version'] : null);

        return redirect()->route('requests.show', $materialRequest)->with('status', 'Overall decision recorded.');
    }

    /**
     * Approve / reject / cancel / delete the selected requests. Approve and reject act at whichever step the user may
     * decide (PM or overall), with the full quantities of the version shown on the page (versions[id]); a request
     * edited since is refused. Cancel: draft or with the PM, by requester or admin. Delete: undecided drafts only.
     */
    public function bulk(Request $request)
    {
        // Refuse read-only roles up front; each request is still checked on its own.
        abort_unless(Gate::any(['approve-any', 'create-request']), 403);
        $data = $request->validate([
            'action' => 'required|in:approve,reject,cancel,delete',
            'ids' => 'required|array|min:1|max:200',
            'ids.*' => 'integer',
            'versions' => 'array',
            'versions.*' => 'integer',
            'reason' => 'nullable|required_if:action,reject|string|max:1000',
        ], ['ids.required' => 'Select at least one request first.']);
        $user = $request->user();
        $requests = MaterialRequest::visibleTo($user)->with('approvals')->whereIn('id', $data['ids'])->orderBy('id')->get();
        $decision = $data['action'] === 'approve' ? 'approved' : 'rejected';

        return $this->bulkApply($requests, fn ($r) => $r->request_no, function (MaterialRequest $r) use ($data, $user, $decision) {
            $version = isset($data['versions'][$r->id]) ? (int) $data['versions'][$r->id] : null;
            match ($data['action']) {
                'approve', 'reject' => match (true) {
                    Gate::allows('pm-decide', $r) => $this->wf->pmDecide($user, $r, $decision, $data['reason'] ?? null, [], $version),
                    Gate::allows('overall-decide', $r) => $this->wf->overallDecide($user, $r, $decision, $data['reason'] ?? null, [], $version),
                    default => throw new WorkflowException('it is not waiting for your decision'),
                },
                'cancel' => $this->wf->cancel($user, $r),
                'delete' => $this->wf->deleteDraft($user, $r),
            };
        }, 'request', ['approve' => 'approved', 'reject' => 'rejected', 'cancel' => 'cancelled', 'delete' => 'deleted'][$data['action']]);
    }

    private function decisionInput(Request $request): array
    {
        return $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'reason' => 'nullable|required_if:decision,rejected|string|max:1000',
            'qty' => 'array',
            'qty.*' => 'nullable|numeric|min:0',
            'version' => 'nullable|integer',
        ]);
    }

    private function formOptions(Request $request): array
    {
        return [
            'projects' => $projects = Project::requestableBy($request->user())->with('boqItems')->orderBy('code')->get(),
            'items' => InventoryItem::with('unit', 'balances', 'conversions.unit')->where('is_active', true)->orderBy('name')->get(),
        ];
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'project_id' => 'required|exists:projects,id',
            'purpose' => 'required|string|max:1000',
            'needed_on' => 'nullable|date',
            'lines' => 'required|array|min:1',
            'lines.*.item_id' => 'nullable|exists:inventory_items,id',
            'lines.*.requested_qty' => 'nullable|required_with:lines.*.item_id|numeric|gt:0',
            'lines.*.notes' => 'nullable|string|max:500',
            'lines.*.boq_item_id' => 'nullable|integer|exists:boq_items,id',
            'lines.*.unit_id' => 'nullable|integer|exists:inventory_units,id',
        ]);
        $data['lines'] = Uom::toBase($data['lines'], 'requested_qty');

        return $data;
    }
}
