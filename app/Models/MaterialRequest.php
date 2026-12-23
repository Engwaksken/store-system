<?php

namespace App\Models;

use App\Enums\RequestStatus;
use App\Enums\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property RequestStatus $status cast to the enum (see casts())
 * @property Carbon|null $submitted_at
 */
class MaterialRequest extends Model
{
    /** Status filters that cover several statuses: key => [label, statuses]. Used by the list's cards and Status list. */
    public const STATUS_GROUPS = [
        'pending' => ['Awaiting approval (any stage)', ['submitted', 'pm_approved']],
        'ready' => ['Ready to issue (approved or partly issued)', ['overall_approved', 'partially_issued']],
    ];

    /** status, version, project_manager_id and submitted_at are set only by RequestWorkflow. */
    protected $fillable = ['request_no', 'project_id', 'requester_id', 'purpose', 'needed_on'];

    protected $attributes = ['status' => 'draft', 'version' => 1];

    protected function casts(): array
    {
        return [
            'status' => RequestStatus::class, 'needed_on' => 'date', 'submitted_at' => 'datetime', 'version' => 'integer',
            'project_id' => 'integer', 'requester_id' => 'integer', 'project_manager_id' => 'integer',
        ];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    /** @return BelongsTo<User, $this> */
    public function projectManager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'project_manager_id');
    }

    /** @return HasMany<MaterialRequestLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(MaterialRequestLine::class);
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(MaterialApproval::class)->orderBy('version')->orderBy('id');
    }

    public function issues(): HasMany
    {
        return $this->hasMany(MaterialIssue::class);
    }

    /** Restock purchase requisitions raised because the store could not issue this request in full. */
    public function restockRequisitions(): HasMany
    {
        return $this->hasMany(PurchaseRequisition::class)->orderBy('id');
    }

    /** Lines with an approved balance still to issue, e.g. "Cement 4 bag, Steel 2 pcs"; empty when fully issued. */
    public function remainingSummary(): string
    {
        return $this->lines()->with('item.unit')->get()
            ->filter(fn ($l) => bccomp($l->outstanding(), '0', 3) > 0)
            ->map(fn ($l) => $l->item->name.' '.qty($l->outstanding()).' '.$l->item->unit->abbreviation)
            ->implode(', ');
    }

    /** Fully approved requests still to issue that this storekeeper may issue (their projects). Empty for other roles. */
    public function scopeReadyToIssueBy(Builder $q, User $user): Builder
    {
        if ($user->role !== Role::Storekeeper || ! $user->is_active) {
            return $q->whereRaw('1 = 0');
        }

        return $q->whereIn('status', [RequestStatus::OverallApproved->value, RequestStatus::PartiallyIssued->value])
            ->whereIn('project_id', Project::visibleTo($user)->select('id'));
    }

    /**
     * The way of this version from draft to issued, for the progress line. Empty for a cancelled request.
     *
     * @return list<array{label: string, state: string, by: string|null, at: Carbon|null}>
     */
    public function progress(): array
    {
        $status = $this->status;
        if ($status === RequestStatus::Cancelled) {
            return [];
        }
        $reached = match ($status) {
            RequestStatus::Draft, RequestStatus::Submitted => 0,
            RequestStatus::PmApproved, RequestStatus::PmRejected => 1,
            RequestStatus::OverallApproved, RequestStatus::OverallRejected => 2,
            default => 3,
        };
        $pm = $this->currentApproval(MaterialApproval::STEP_PM);
        $overall = $this->currentApproval(MaterialApproval::STEP_OVERALL);
        /** @var MaterialIssue|null $lastIssue */
        $lastIssue = $this->issues->sortByDesc('id')->first();
        $steps = [
            $status === RequestStatus::Draft ? ['Draft', null, null] : ['Submitted', $this->requester->name, $this->submitted_at],
            [$status === RequestStatus::PmRejected ? 'Rejected by PM' : 'PM approved', $pm?->approver->name, $pm?->decided_at],
            [$status === RequestStatus::OverallRejected ? 'Rejected' : 'Approved', $overall?->approver->name, $overall?->decided_at],
            [$status === RequestStatus::PartiallyIssued ? 'Partly issued' : 'Issued', null, $lastIssue?->issued_at],
        ];
        $out = [];
        foreach ($steps as $i => [$label, $by, $at]) {
            $state = $i < $reached ? 'done' : ($i > $reached ? 'next' : ($status->isRejected() ? 'back' : 'current'));
            $out[] = ['label' => $label, 'state' => $state, 'by' => $state === 'next' ? null : $by, 'at' => $state === 'next' ? null : $at];
        }

        return $out;
    }

    public function currentApproval(string $step): ?MaterialApproval
    {
        return $this->approvals->first(fn ($a) => $a->version === $this->version && $a->step === $step);
    }

    public function scopeVisibleTo(Builder $q, User $user): Builder
    {
        return match ($user->role) {
            Role::Admin, Role::OverallManager, Role::Accountant, Role::Auditor => $q,
            // Storekeepers: approved / issued requests for the projects they serve (Project::visibleTo).
            Role::Storekeeper => $q->whereIn('status', [
                RequestStatus::OverallApproved->value, RequestStatus::PartiallyIssued->value, RequestStatus::FullyIssued->value,
            ])->whereIn('project_id', Project::visibleTo($user)->select('id')),
            Role::ProjectManager => $q->where(fn ($w) => $w->where('requester_id', $user->id)
                ->orWhere('project_manager_id', $user->id)
                ->orWhereHas('project', fn ($p) => $p->where('manager_id', $user->id))),
            default => $q->where('requester_id', $user->id),
        };
    }
}
