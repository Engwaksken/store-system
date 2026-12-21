<?php

namespace App\Reports;

use App\Enums\Role;
use App\Models\Project;
use App\Models\User;
use App\Support\ListPage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * A report defined once: what it shows, who may open it, and how it is built. The web page
 * (ReportController), the exports (ReportExport) and the app API (Api\ReportsController) all run it.
 */
abstract class Report
{
    /** URL key, also used by the app: /api/v1/reports/{key}. */
    public const KEY = '';

    public const TITLE = '';

    public const DESCRIPTION = '';

    /** Font Awesome icon on the web; the app maps the group to its own icon. */
    public const ICON = 'fa-table';

    /** ReportController::GROUPS key. */
    public const GROUP = '';

    public const GATE = 'view-reports';

    /** Web route name of the full page. */
    public const ROUTE = '';

    abstract public function run(Request $request): ReportResult;

    public static function allows(User $user): bool
    {
        return Gate::forUser($user)->allows(static::GATE);
    }

    /** @return array<string, string> catalogue entry for the app */
    public static function describe(): array
    {
        return ['key' => static::KEY, 'title' => static::TITLE, 'description' => static::DESCRIPTION, 'group' => static::GROUP, 'icon' => static::ICON];
    }

    /** Gate check for the person running the report (web session or app token alike). */
    protected function can(Request $request, string $ability, mixed ...$args): bool
    {
        return Gate::forUser($request->user())->allows($ability, $args);
    }

    /** Project Managers see the projects they manage; ?project_id narrows to one. $column holds the project id. */
    protected function scopeProjects(Builder $q, Request $request, string $column): void
    {
        $user = $request->user();
        if ($user->role === Role::ProjectManager) {
            $q->whereIn($column, Project::where('manager_id', $user->id)->select('id'));
        }
        if ($request->filled('project_id')) {
            $q->where($column, $request->integer('project_id'));
        }
    }

    /** Period preset (this month, last quarter ...) or custom from/to, shared with the list pages. */
    protected function dateRange(Builder $q, Request $request, string $column): void
    {
        [$from, $to] = ListPage::rangeFor($request);
        if ($from) {
            $q->whereDate($column, '>=', $from->toDateString());
        }
        if ($to) {
            $q->whereDate($column, '<=', $to->toDateString());
        }
    }

    /**
     * Ranked-chart items: column $value summed per distinct column $key (e.g. net cost per project).
     *
     * @return list<array{label: string, sub: string, value: string}>
     */
    protected static function sumBy(iterable $rows, int $key, int $value, ?int $sub = null): array
    {
        return collect($rows)->groupBy(fn ($r) => $r[$key])->map(fn ($g, $label) => [
            'label' => (string) $label, 'sub' => $sub === null ? '' : (string) $g->first()[$sub],
            'value' => $g->reduce(fn ($s, $r) => bcadd($s, (string) ($r[$value] ?: '0'), 2), '0'),
        ])->values()->all();
    }

    /** Sum of one column over the rows, as a decimal string. */
    protected static function total(iterable $rows, int $col): string
    {
        return collect($rows)->reduce(fn ($s, $r) => bcadd($s, is_numeric($r[$col] ?? null) ? (string) $r[$col] : '0', 2), '0');
    }

    /** Rows whose column $col holds exactly $value. */
    protected static function countWhere(iterable $rows, int $col, string $value): int
    {
        return collect($rows)->filter(fn ($r) => ($r[$col] ?? null) === $value)->count();
    }

    /** @return array{key: string, label: string, value: mixed, format: string, tone: string, icon: string} */
    protected static function kpi(string $key, string $label, mixed $value, string $format, string $icon, string $tone = ''): array
    {
        return ['key' => $key, 'label' => $label, 'value' => $value, 'format' => $format, 'tone' => $tone, 'icon' => $icon];
    }

    /**
     * Projects in scope: Project Managers see the projects they manage; ?project_id narrows to one.
     *
     * @return Builder<Project>
     */
    protected function projects(Request $request): Builder
    {
        $user = $request->user();

        return Project::query()
            ->when($user->role === Role::ProjectManager, fn ($q) => $q->where('manager_id', $user->id))
            ->when($request->filled('project_id'), fn ($q) => $q->whereKey($request->integer('project_id')));
    }
}
