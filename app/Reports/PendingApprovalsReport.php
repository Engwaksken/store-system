<?php

namespace App\Reports;

use App\Enums\RequestStatus;
use App\Models\MaterialRequest;
use Illuminate\Http\Request;

class PendingApprovalsReport extends Report
{
    public const KEY = 'pending';

    public const TITLE = 'Pending approvals & issues';

    public const DESCRIPTION = 'Who each open request is waiting on, and for how long.';

    public const ICON = 'fa-hourglass-half';

    public const GROUP = 'procurement';

    public const GATE = 'view-reports';

    public const ROUTE = 'reports.pending';

    public function run(Request $request): ReportResult
    {
        $rows = MaterialRequest::visibleTo($request->user())->with('project', 'requester', 'projectManager')
            ->whereIn('status', [RequestStatus::Submitted->value, RequestStatus::PmApproved->value, RequestStatus::OverallApproved->value, RequestStatus::PartiallyIssued->value])
            ->oldest('submitted_at')->get()
            ->map(fn ($r) => [
                $r->request_no, 'v'.$r->version, $r->project->code, $r->requester->name, $r->status->label(),
                $r->status === RequestStatus::Submitted ? ($r->project_manager_id ? $r->projectManager->name : '-') : ($r->status === RequestStatus::PmApproved ? 'Overall Manager' : 'Storekeeper'),
                $r->submitted_at?->format('Y-m-d H:i') ?? '', $r->submitted_at ? (string) $r->submitted_at->diffInDays(now(), true) : '',
                '_link' => route('requests.show', $r), '_app' => '/request/'.$r->id,
            ]);
        $days = $rows->pluck(7)->filter(fn ($v) => $v !== '')->map(fn ($v) => (float) $v);
        $late = $days->filter(fn ($d) => $d > 7)->count();

        return new ReportResult(self::TITLE, ['Request', 'Ver.', 'Project', 'Requester', 'Status', 'Waiting on', 'Submitted', 'Days waiting'], $rows, numeric: [7],
            kpis: [
                self::kpi('open', 'Open requests', $rows->count(), 'count', 'fa-inbox', 'navy'),
                self::kpi('avg_wait', 'Average wait (days)', $days->count() ? number_format($days->avg(), 1) : '-', 'text', 'fa-hourglass-half', 'gold'),
                self::kpi('max_wait', 'Longest wait (days)', $days->count() ? number_format($days->max()) : '-', 'text', 'fa-clock'),
                self::kpi('late', 'Waiting over 7 days', $late, 'count', 'fa-triangle-exclamation', $late ? 'bad' : ''),
            ],
            card: ['title' => 0, 'subtitle' => 2, 'badge' => 4, 'figures' => [5, 7, 3]]);
    }
}
