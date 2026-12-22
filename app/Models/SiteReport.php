<?php

namespace App\Models;

use App\Enums\Role;
use App\Models\Concerns\HasPhotos;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * The site team's report for one site and one day, week or month. Rules: App\Services\SiteReportService.
 *
 * @property int $id
 * @property string $report_no
 * @property int $project_id
 * @property string $type
 * @property Carbon $period_start
 * @property Carbon $period_end
 * @property string $status
 * @property int $author_id
 * @property int|null $workers
 * @property string|null $weather
 * @property string|null $work_done
 * @property string|null $successes
 * @property string|null $challenges
 * @property string|null $next_plan
 * @property int|null $submitted_by
 * @property Carbon|null $submitted_at
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property string|null $review_comment
 * @property int|null $sent_by
 * @property Carbon|null $sent_at
 * @property string|null $manager_summary
 * @property Carbon|null $updated_at
 * @property-read Project $project
 * @property-read User $author
 */
class SiteReport extends Model
{
    use HasPhotos;

    public const TYPES = ['daily' => 'Daily', 'weekly' => 'Weekly', 'monthly' => 'Monthly'];

    public const STATUSES = [
        'draft' => 'Draft', 'submitted' => 'With the project manager', 'returned' => 'Returned to the site team',
        'accepted' => 'Accepted by the project manager', 'sent' => 'Sent to the Overall Manager',
    ];

    /** The written parts, in the order they are filled in and printed. */
    public const SECTIONS = [
        'work_done' => 'Work done', 'successes' => 'Successes', 'challenges' => 'Challenges', 'next_plan' => 'Plan for the next period',
    ];

    protected $fillable = ['report_no', 'project_id', 'type', 'period_start', 'period_end', 'author_id', 'workers', 'weather',
        'work_done', 'successes', 'challenges', 'next_plan', 'idempotency_key'];

    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return ['period_start' => 'date:Y-m-d', 'period_end' => 'date:Y-m-d', 'submitted_at' => 'datetime', 'reviewed_at' => 'datetime', 'sent_at' => 'datetime',
            'project_id' => 'integer', 'author_id' => 'integer', 'workers' => 'integer'];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /** @return BelongsTo<User, $this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** @return BelongsTo<User, $this> */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    /** @return HasMany<SiteReportLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(SiteReportLine::class);
    }

    /**
     * Admin: all. Overall Manager and Auditor: every submitted report. Site team and project manager: every report of
     * their own sites. Accountants and buyers have no part in site reports.
     *
     * @param  Builder<SiteReport>  $q
     * @return Builder<SiteReport>
     */
    public function scopeVisibleTo(Builder $q, User $user): Builder
    {
        return match ($user->role) {
            Role::Admin => $q,
            Role::OverallManager, Role::Auditor => $q->where('site_reports.status', '!=', 'draft'),
            Role::ProjectManager, Role::Staff, Role::Storekeeper => $q->whereIn('project_id', Project::visibleTo($user)->select('id')),
            default => $q->whereRaw('1 = 0'),
        };
    }

    public function isDaily(): bool
    {
        return $this->type === 'daily';
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function tone(): string
    {
        return match ($this->status) {
            'submitted' => 'pending', 'accepted' => 'partial', 'sent' => 'approved', 'returned' => 'rejected', default => 'muted',
        };
    }

    /**
     * The way of the report from draft to the Overall Manager, for the progress line on the page and the PDF.
     *
     * @return list<array{label: string, state: string, by: string|null, at: Carbon|null}>
     */
    public function progress(): array
    {
        $returned = $this->status === 'returned';
        $reached = ['draft' => 0, 'submitted' => 1, 'returned' => 1, 'accepted' => 2, 'sent' => 3][$this->status] ?? 0;
        $steps = [
            ['Draft', $this->author->name, null],
            $returned ? ['Returned', $this->reviewer?->name, $this->reviewed_at] : ['Submitted', $this->submitter?->name, $this->submitted_at],
            // The project manager's own report is accepted as it is submitted, without a review.
            ['Accepted', $this->reviewer?->name, $this->reviewed_at],
            ['Sent to the Overall Manager', $this->sender?->name, $this->sent_at],
        ];
        $out = [];
        foreach ($steps as $i => [$label, $by, $at]) {
            $state = $i < $reached ? 'done' : ($i > $reached ? 'next' : ($returned ? 'back' : 'current'));
            $out[] = ['label' => $label, 'state' => $state, 'by' => $state === 'next' ? null : $by, 'at' => $state === 'next' ? null : $at];
        }

        return $out;
    }

    /** "Tue 22 Dec 2026", "21 - 27 Dec 2026", "December 2026". */
    public function periodLabel(): string
    {
        return self::labelFor($this->type, $this->period_start, $this->period_end);
    }

    public static function labelFor(string $type, \DateTimeInterface $from, \DateTimeInterface $to): string
    {
        return match ($type) {
            'daily' => $from->format('D j M Y'),
            'monthly' => $from->format('F Y'),
            default => $from->format($from->format('Ym') === $to->format('Ym') ? 'j' : ($from->format('Y') === $to->format('Y') ? 'j M' : 'j M Y')).' - '.$to->format('j M Y'),
        };
    }
}
