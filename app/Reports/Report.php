<?php

namespace App\Reports;

use App\Enums\Role;
use App\Models\Project;
use App\Models\User;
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
