<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\MaterialIssue;
use App\Models\MaterialRequest;
use App\Models\Store;
use App\Services\IssueService;
use App\Services\PhotoProof;
use App\Services\RestockService;
use App\Support\ListPage;
use App\Support\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class IssueController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $query = MaterialIssue::with('project', 'request', 'issuer', 'acknowledgment', 'store')->visibleTo($user)->latest('issued_at')
            ->when($request->query('ack') === 'pending', fn ($q) => $q->whereDoesntHave('acknowledgment'));

        $queue = Gate::allows('issue-stock')
            ? MaterialRequest::with('project', 'requester')->readyToIssueBy($user)->oldest('submitted_at')->get()
            : collect();

        $visible = MaterialIssue::query()->visibleTo($user);
        $stats = [
            'total' => (clone $visible)->count(),
            'month' => (clone $visible)->where('issued_at', '>=', now()->startOfMonth())->count(),
            'month_value' => (clone $visible)->where('issued_at', '>=', now()->startOfMonth())->sum('total_value'),
            'unacknowledged' => (clone $visible)->whereDoesntHave('acknowledgment')->count(),
        ];

        $value = Gate::allows('view-stock-value');
        $columns = [
            'Voucher' => fn ($i) => $i->issue_no, 'Request' => fn ($i) => $i->request->request_no, 'Project' => fn ($i) => $i->project->code,
            'Store' => fn ($i) => $i->store?->code, 'Issued' => fn ($i) => local_time($i->issued_at, 'Y-m-d H:i'), 'By' => fn ($i) => $i->issuer->name,
            'Recipient' => fn ($i) => $i->recipient_name, 'Acknowledged' => fn ($i) => $i->acknowledgment ? 'Yes' : 'Pending',
        ];
        if ($value) {
            $columns['Value'] = [fn ($i) => $i->total_value, 'money'];
        }

        return ListPage::make($request, $query, 'Issue vouchers')
            ->period('issued_at', 'Issued')->project()->store()
            ->search(function ($q, $term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $q->where(fn ($w) => $w->where('issue_no', 'like', $like)->orWhere('recipient_name', 'like', $like)
                    ->orWhereHas('request', fn ($r) => $r->where('request_no', 'like', $like)));
            }, 'Voucher, request or recipient')
            ->columns($columns)->totals($value ? ['Value'] : [])
            ->respond(fn ($issues, $list) => view('issues.index', ['issues' => $issues, 'list' => $list, 'queue' => $queue, 'stats' => $stats]));
    }

    public function create(Request $request, MaterialRequest $materialRequest)
    {
        Gate::authorize('issue-request', $materialRequest);
        // Stores this storekeeper operates that may issue to this project (site stores serve only their own project).
        $stores = Store::operableBy($request->user())
            ->where(fn ($q) => $q->whereNull('project_id')->orWhere('project_id', $materialRequest->project_id))->orderBy('id')->get();
        $preferred = $stores->firstWhere('project_id', $materialRequest->project_id) ?? $stores->first();
        $storeId = $request->integer('store_id', $preferred?->id ?? Store::DEFAULT_ID);

        return view('issues.create', [
            'req' => $materialRequest->load(['project', 'requester', 'lines.item.unit', 'lines.item.balances' => fn ($q) => $q->where('store_id', $storeId)]),
            'stores' => $stores, 'storeId' => $storeId,
            'shortfall' => app(RestockService::class)->shortfall($materialRequest, $storeId),
            'openRestock' => RestockService::available() ? $materialRequest->restockRequisitions()->whereIn('status', RestockService::OPEN)->get() : collect(),
        ]);
    }

    public function store(Request $request, MaterialRequest $materialRequest, IssueService $service)
    {
        Gate::authorize('issue-stock');
        $data = $request->validate([
            'qty' => 'required|array',
            'qty.*' => 'nullable|numeric|min:0',
            'recipient_name' => 'required|string|max:255',
            'notes' => 'nullable|string|max:1000',
            'store_id' => 'nullable|integer|exists:stores,id',
            'idempotency_key' => 'nullable|string|max:64',
        ]);
        $photos = PhotoProof::validateNew($request, false);
        $issue = $service->issue($request->user(), $materialRequest, $data['qty'], $data['recipient_name'], $data['notes'] ?? null,
            (int) ($data['store_id'] ?? Store::DEFAULT_ID), $data['idempotency_key'] ?? null);
        app(PhotoProof::class)->attachNew($request->user(), $issue, $photos, 'handover');

        $restock = $issue->relationLoaded('restock') ? $issue->getRelation('restock') : null;
        $remaining = $materialRequest->fresh()->remainingSummary();

        return redirect()->route('issues.show', $issue)->with('status', $issue->wasRecentlyCreated
            ? "Voucher {$issue->issue_no} created. Print it for the recipient's signature."
                .($remaining ? " Remaining balance on {$materialRequest->request_no}: {$remaining}." : " {$materialRequest->request_no} is now fully issued.")
                .($restock ? " The balance not in stock was sent to the Overall Manager for restocking ({$restock->pr_no})." : '')
            : "Voucher {$issue->issue_no} was already created; nothing was issued twice.");
    }

    /** Nothing (or not enough) in stock: send the shortfall to the Overall Manager for restocking without issuing. */
    public function restock(Request $request, MaterialRequest $materialRequest, RestockService $restock)
    {
        Gate::authorize('issue-request', $materialRequest);
        $data = $request->validate(['store_id' => 'nullable|integer|exists:stores,id']);
        $store = Store::assertOperable($request->user(), (int) ($data['store_id'] ?? Store::DEFAULT_ID));
        $pr = $restock->requestFor($request->user(), $materialRequest, $store->id);

        return redirect()->route('requests.show', $materialRequest)->with('status', $pr
            ? "Restock requisition {$pr->pr_no} sent to the Overall Manager for approval."
            : 'Nothing to restock: the store has enough, or the shortfall is already on an open restock requisition.');
    }

    public function show(MaterialIssue $issue)
    {
        Gate::authorize('view-issue', $issue);

        return view('issues.show', [
            'issue' => $issue->load('project', 'store', 'request.requester', 'request.approvals.approver', 'issuer', 'lines.item.unit', 'lines.returnLines', 'acknowledgment.user', 'returns', 'photos.uploader'),
            'company' => AppSetting::get('company_name', config('app.name')),
        ]);
    }

    public function pdf(MaterialIssue $issue)
    {
        Gate::authorize('view-issue', $issue);

        return Pdf::download('pdf.issue', [
            'issue' => $issue->load('project', 'store', 'request.requester', 'request.approvals.approver', 'issuer', 'lines.item.unit', 'acknowledgment'),
            'showValue' => Gate::allows('view-stock-value'),
        ], $issue->issue_no.'.pdf');
    }

    public function acknowledge(Request $request, MaterialIssue $issue, IssueService $service)
    {
        Gate::authorize('acknowledge-issue', $issue);
        $data = $request->validate(['recipient_name' => 'nullable|string|max:255', 'remarks' => 'nullable|string|max:1000']);
        $service->acknowledge($request->user(), $issue, $data['recipient_name'] ?? '', $data['remarks'] ?? null);

        return back()->with('status', 'Receipt acknowledged.');
    }
}
