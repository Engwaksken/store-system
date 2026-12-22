<?php

namespace App\Services;

use App\Enums\Role;
use App\Exceptions\WorkflowException;
use App\Models\ActivityLog;
use App\Models\DocumentPhoto;
use App\Models\DocumentSequence;
use App\Models\Project;
use App\Models\SiteReport;
use App\Models\SiteReportLine;
use App\Models\User;
use App\Support\Decimal;
use App\Support\Idempotency;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Site reports: draft → submitted → accepted → sent, or submitted → returned → submitted.
 *
 *  write   – anyone on the site's team (staff, storekeeper, project manager) or the Owner/Admin. One report per site and
 *            period, shared by the team. Daily reports record the materials used; weekly and monthly reports start
 *            from the daily ones and take their materials table from them, so nothing is counted twice.
 *  submit  – needs the work done; a daily report that records materials needs a photo of the materials used or the
 *            balance, and a note wherever more was used than was on site or the count differs. A report submitted by the
 *            project manager is accepted at once.
 *  review  – the project manager accepts it or returns it with a comment (the Overall Manager when the project has no
 *            active manager; the Owner/Admin always).
 *  send    – the project manager adds a summary and sends it to the Overall Manager.
 *
 * Quantities only: site reports never show prices and never post to the stock ledger (see SiteMaterials).
 */
class SiteReportService
{
    public const TEXT_MAX = 20000;

    private const OPEN_PROJECTS = ['planned', 'active', 'on_hold'];

    public function __construct(private SiteMaterials $materials) {}

    // ---------------------------------------------------------------- who may do what

    /** @return Builder<Project> */
    public function writableProjects(User $user): Builder
    {
        $q = Project::query()->whereIn('status', self::OPEN_PROJECTS);
        if (! $user->is_active || ! $user->hasRole(Role::Admin, Role::ProjectManager, Role::Staff, Role::Storekeeper)) {
            return $q->whereRaw('1 = 0');
        }

        return $q->visibleTo($user);
    }

    public function canEdit(User $user, SiteReport $report): bool
    {
        return in_array($report->status, ['draft', 'returned'], true) && $this->writableProjects($user)->whereKey($report->project_id)->exists();
    }

    /** Only a draft that was never submitted, by the person who started it or the Owner/Admin. */
    public function canDelete(User $user, SiteReport $report): bool
    {
        return $user->is_active && $report->status === 'draft' && ($user->id === $report->author_id || $user->isAdmin());
    }

    public function canReview(User $user, SiteReport $report): bool
    {
        return $report->status === 'submitted' && $this->reviews($user, $report->project);
    }

    public function canSend(User $user, SiteReport $report): bool
    {
        return $user->is_active && in_array($report->status, ['submitted', 'accepted'], true)
            && ($user->isAdmin() || $report->project->manager_id === $user->id);
    }

    private function reviews(User $user, Project $project): bool
    {
        return $user->is_active && ($user->isAdmin() || $project->manager_id === $user->id
            || ($user->role === Role::OverallManager && ! $project->manager?->is_active));
    }

    /** Who is told about a submitted report. @return Collection<int, User> */
    public function reviewers(Project $project): Collection
    {
        return $project->manager?->is_active ? collect([$project->manager]) : User::where('role', Role::OverallManager)->where('is_active', true)->get();
    }

    /** Submitted reports waiting for this person in particular (the Owner/Admin may review all, but is not nagged). @return Builder<SiteReport> */
    public function awaitingReviewBy(User $user): Builder
    {
        $q = SiteReport::query()->where('status', 'submitted');

        return match ($user->role) {
            Role::ProjectManager => $q->whereHas('project', fn ($p) => $p->where('manager_id', $user->id)),
            Role::OverallManager => $q->whereDoesntHave('project.manager', fn ($m) => $m->where('is_active', true)),
            default => $q->whereRaw('1 = 0'),
        };
    }

    // ---------------------------------------------------------------- periods

    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::parse(CarbonImmutable::now(config('app.display_timezone'))->toDateString());
    }

    /** The day, the Monday-to-Sunday week or the calendar month containing $date. @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public static function period(string $type, string $date): array
    {
        $day = CarbonImmutable::parse($date)->startOfDay();

        return match ($type) {
            'daily' => [$day, $day],
            'weekly' => [$day->startOfWeek(CarbonImmutable::MONDAY), $day->endOfWeek(CarbonImmutable::SUNDAY)->startOfDay()],
            'monthly' => [$day->startOfMonth(), $day->endOfMonth()->startOfDay()],
            default => throw new WorkflowException('Choose a daily, weekly or monthly report.'),
        };
    }

    public function existing(Project $project, string $type, string $date): ?SiteReport
    {
        return SiteReport::where('project_id', $project->id)->where('type', $type)->whereDate('period_start', self::period($type, $date)[0]->toDateString())->first();
    }

    /** Submitted daily reports inside a period. @return Collection<int, SiteReport> */
    public function dailies(Project $project, \DateTimeInterface $from, \DateTimeInterface $to): Collection
    {
        return SiteReport::with('author', 'photos.uploader')->where('project_id', $project->id)->where('type', 'daily')->where('status', '!=', 'draft')
            ->whereDate('period_start', '>=', $from->format('Y-m-d'))->whereDate('period_start', '<=', $to->format('Y-m-d'))->orderBy('period_start')->get();
    }

    /** Text a new weekly / monthly report starts with: each part of the daily reports, day by day. @return array<string, string> */
    public function compile(Project $project, string $type, string $date): array
    {
        if ($type === 'daily') {
            return [];
        }
        $dailies = $this->dailies($project, ...self::period($type, $date));
        $join = fn (Collection $reports, string $field) => mb_substr($reports->filter(fn ($r) => trim((string) $r->{$field}) !== '')
            ->map(fn ($r) => $r->period_start->format('D j M').': '.trim((string) $r->{$field}))->implode("\n"), 0, self::TEXT_MAX);

        return ['work_done' => $join($dailies, 'work_done'), 'successes' => $join($dailies, 'successes'), 'challenges' => $join($dailies, 'challenges'),
            'next_plan' => trim((string) $dailies->last()?->next_plan)];
    }

    // ---------------------------------------------------------------- writing

    /** @param array<string, mixed> $data project_id, type, date, the written parts, workers, weather, lines */
    public function create(User $user, array $data, ?string $idempotencyKey = null): SiteReport
    {
        $project = Project::findOrFail($data['project_id']);
        $this->assertWritable($user, $project);
        [$from, $to] = self::period($data['type'], $data['date']);
        if ($from->greaterThan(self::today())) {
            throw new WorkflowException('A report cannot be for a day that has not come yet.');
        }

        return Idempotency::run(SiteReport::class, $idempotencyKey, function () use ($user, $project, $data, $from, $to, $idempotencyKey) {
            if ($existing = $this->existing($project, $data['type'], $data['date'])) {
                throw new WorkflowException($this->alreadyThere($existing));
            }
            try {
                return DB::transaction(function () use ($user, $project, $data, $from, $to, $idempotencyKey) {
                    $report = SiteReport::create(['report_no' => DocumentSequence::next('SR'), 'project_id' => $project->id, 'type' => $data['type'],
                        'period_start' => $from->toDateString(), 'period_end' => $to->toDateString(), 'author_id' => $user->id,
                        'idempotency_key' => $idempotencyKey ?: null] + $this->texts($data));
                    $this->saveLines($report, $data['lines'] ?? []);
                    ActivityLog::record('site_report.created', "{$report->typeLabel()} site report {$report->report_no} for {$project->code}, {$report->periodLabel()}", $report);

                    return $report;
                });
            } catch (UniqueConstraintViolationException $e) {
                // A colleague started the same report a moment ago (a repeated key is handled by Idempotency).
                $existing = $this->existing($project, $data['type'], $data['date']);
                if ($existing && ($idempotencyKey === null || $existing->getAttribute('idempotency_key') !== $idempotencyKey)) {
                    throw new WorkflowException($this->alreadyThere($existing));
                }
                throw $e;
            }
        });
    }

    /** $seenAt: updated_at of the copy that was opened, so two people on one team do not overwrite each other. */
    public function update(User $user, SiteReport $report, array $data, ?string $seenAt = null): SiteReport
    {
        return DB::transaction(function () use ($user, $report, $data, $seenAt) {
            $report = SiteReport::whereKey($report->id)->lockForUpdate()->firstOrFail();
            if (! $this->canEdit($user, $report)) {
                throw new WorkflowException("Report {$report->report_no} can no longer be changed: {$report->statusLabel()}.");
            }
            $this->assertUnchanged($report, $seenAt);
            $report->fill($this->texts($data));
            $this->saveLines($report, $data['lines'] ?? []);
            $report->updated_at = now();
            $report->save();
            ActivityLog::record('site_report.updated', "Site report {$report->report_no} edited", $report);

            return $report;
        });
    }

    public function submit(User $user, SiteReport $report): SiteReport
    {
        return DB::transaction(function () use ($user, $report) {
            $report = SiteReport::whereKey($report->id)->lockForUpdate()->firstOrFail();
            if (! $this->canEdit($user, $report)) {
                throw new WorkflowException("Report {$report->report_no} cannot be submitted: {$report->statusLabel()}.");
            }
            $this->assertComplete($report);
            $own = $report->project->manager_id === $user->id; // the project manager's own report needs no second look
            $report->forceFill([
                'status' => $own ? 'accepted' : 'submitted', 'submitted_by' => $user->id, 'submitted_at' => now(),
                'reviewed_by' => $own ? $user->id : null, 'reviewed_at' => $own ? now() : null, 'review_comment' => null,
            ])->save();
            ActivityLog::record('site_report.submitted', "Site report {$report->report_no} submitted", $report);
            if (! $own) {
                app(WorkflowNotifier::class)->siteReportSubmitted($report);
            }

            return $report;
        });
    }

    public function review(User $user, SiteReport $report, string $decision, ?string $comment, ?string $seenAt = null): SiteReport
    {
        if (! in_array($decision, ['accepted', 'returned'], true)) {
            throw new WorkflowException('Unknown decision.');
        }
        if ($decision === 'returned' && trim((string) $comment) === '') {
            throw new WorkflowException('Say what the site team should correct.');
        }

        return DB::transaction(function () use ($user, $report, $decision, $comment, $seenAt) {
            $report = SiteReport::whereKey($report->id)->lockForUpdate()->firstOrFail();
            if (! $this->reviews($user, $report->project)) {
                throw new AuthorizationException('Only the project manager reviews this report.');
            }
            if ($report->status !== 'submitted') {
                throw new WorkflowException("Report {$report->report_no} is not waiting for review: {$report->statusLabel()}.");
            }
            $this->assertUnchanged($report, $seenAt);
            $report->forceFill(['status' => $decision, 'reviewed_by' => $user->id, 'reviewed_at' => now(), 'review_comment' => trim((string) $comment) ?: null])->save();
            ActivityLog::record('site_report.'.$decision, "Site report {$report->report_no} {$decision}", $report, ['comment' => $comment]);
            app(WorkflowNotifier::class)->siteReportReviewed($report);

            return $report;
        });
    }

    /** The project manager passes the report on with their own summary; a report still under review is accepted by this. */
    public function send(User $user, SiteReport $report, ?string $summary, ?string $seenAt = null): SiteReport
    {
        return DB::transaction(function () use ($user, $report, $summary, $seenAt) {
            $report = SiteReport::whereKey($report->id)->lockForUpdate()->firstOrFail();
            if (! $this->canSend($user, $report)) {
                throw new WorkflowException("Report {$report->report_no} cannot be sent: {$report->statusLabel()}.");
            }
            $this->assertUnchanged($report, $seenAt);
            $report->forceFill([
                'status' => 'sent', 'sent_by' => $user->id, 'sent_at' => now(), 'manager_summary' => trim((string) $summary) ?: null,
                'reviewed_by' => $report->reviewed_by ?? $user->id, 'reviewed_at' => $report->reviewed_at ?? now(),
            ])->save();
            ActivityLog::record('site_report.sent', "Site report {$report->report_no} sent to the Overall Manager", $report);
            app(WorkflowNotifier::class)->siteReportSent($report);

            return $report;
        });
    }

    public function delete(User $user, SiteReport $report): void
    {
        DB::transaction(function () use ($user, $report) {
            $report = SiteReport::whereKey($report->id)->lockForUpdate()->firstOrFail();
            if (! $this->canDelete($user, $report)) {
                throw new WorkflowException("Report {$report->report_no} cannot be deleted: {$report->statusLabel()}.");
            }
            // Photos of a draft were never evidence for anyone; the query builder skips the append-only guard on purpose.
            $photos = DocumentPhoto::query()->where('attachable_type', SiteReport::class)->where('attachable_id', $report->id);
            $paths = (clone $photos)->pluck('path')->all();
            $photos->toBase()->delete();
            ActivityLog::record('site_report.deleted', "Draft site report {$report->report_no} deleted by {$user->name}", null, $report->only('report_no', 'project_id', 'type', 'author_id') + ['period_start' => $report->period_start->toDateString()]);
            $report->delete();
            DB::afterCommit(fn () => Storage::disk('local')->delete($paths));
        });
    }

    // ---------------------------------------------------------------- helpers

    private function assertWritable(User $user, Project $project): void
    {
        if (! $this->writableProjects($user)->whereKey($project->id)->exists()) {
            throw new AuthorizationException('You can only report on open projects you are assigned to.');
        }
    }

    private function assertUnchanged(SiteReport $report, ?string $seenAt): void
    {
        if ($seenAt !== null && $seenAt !== '' && $report->updated_at?->toIso8601String() !== $seenAt) {
            throw new WorkflowException("Report {$report->report_no} was changed by someone else after you opened it. Reload it and try again.");
        }
    }

    private function alreadyThere(SiteReport $r): string
    {
        return "The {$r->type} report of {$r->project->code} for {$r->periodLabel()} already exists ({$r->report_no}, started by {$r->author->name}). Open that one instead.";
    }

    /** @return array<string, mixed> */
    private function texts(array $data): array
    {
        $out = [];
        foreach ([...array_keys(SiteReport::SECTIONS), 'weather'] as $field) {
            $out[$field] = trim((string) ($data[$field] ?? '')) ?: null;
        }
        $out['workers'] = ($data['workers'] ?? '') === '' ? null : $data['workers'];

        return $out;
    }

    /** @param array<int, array<string, mixed>> $lines item_id, used_qty, counted_qty, note; rows left blank are dropped */
    private function saveLines(SiteReport $report, array $lines): void
    {
        $report->lines()->delete();
        if (! $report->isDaily() || $lines === []) {
            return;
        }
        $known = $this->materials->statement($report->project, $report->period_start, $report->period_end);
        $seen = [];
        foreach ($lines as $l) {
            $blank = fn ($v) => $v === null || trim((string) $v) === '';
            $note = trim((string) ($l['note'] ?? '')) ?: null;
            $used = $blank($l['used_qty'] ?? null) ? '0.000' : Decimal::of($l['used_qty']);
            $counted = $blank($l['counted_qty'] ?? null) ? null : Decimal::of($l['counted_qty']);
            if (bccomp($used, '0', 3) === 0 && $counted === null && $note === null) {
                continue;
            }
            $itemId = (int) $l['item_id'];
            if (! $known->has($itemId)) {
                throw new WorkflowException('Only materials issued to this site can be reported. Ask the storekeeper for the issue voucher first.');
            }
            if (isset($seen[$itemId])) {
                throw new WorkflowException("{$known[$itemId]->item->name} is on the report twice.");
            }
            if (bccomp($used, '0', 3) < 0 || ($counted !== null && bccomp($counted, '0', 3) < 0)) {
                throw new WorkflowException('Quantities cannot be negative.');
            }
            $seen[$itemId] = true;
            SiteReportLine::create(['site_report_id' => $report->id, 'item_id' => $itemId, 'used_qty' => $used, 'counted_qty' => $counted, 'note' => $note]);
        }
    }

    private function assertComplete(SiteReport $report): void
    {
        if (trim((string) $report->work_done) === '') {
            throw new WorkflowException('Describe the work done before submitting.');
        }
        $lines = $report->lines()->with('item.unit')->get();
        if (! $report->isDaily() || $lines->isEmpty()) {
            return;
        }
        if (! $report->photos()->whereIn('kind', ['balance', 'used'])->exists()) {
            throw new WorkflowException('Add at least one photo of the materials used or the balance left on site.');
        }
        $rows = $this->materials->statement($report->project, $report->period_start, $report->period_end, $report->id);
        foreach ($lines as $line) {
            $row = $rows->get($line->item_id);
            if (! $row || $line->note) {
                continue;
            }
            $unit = $line->item->unit->abbreviation;
            if (bccomp($row->expected, '0', 3) < 0) {
                $had = bcadd($row->expected, $row->used, 3);
                throw new WorkflowException("{$line->item->name}: ".qty($row->used)." {$unit} used but only ".qty($had)." {$unit} was on site. Correct it, or explain it in the note.");
            }
            if (bccomp($row->difference, '0', 3) !== 0) {
                throw new WorkflowException("{$line->item->name}: ".qty($row->counted)." {$unit} counted but ".qty($row->expected)." {$unit} expected. Explain the difference in the note.");
            }
        }
    }
}
