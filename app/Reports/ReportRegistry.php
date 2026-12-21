<?php

namespace App\Reports;

use App\Models\User;

/** Reports built on App\Reports\Report. The rest still live in ReportController until they are moved over. */
class ReportRegistry
{
    /** @var list<class-string<Report>> */
    public const REPORTS = [
        ProjectCostReport::class,
    ];

    /** @return class-string<Report>|null */
    public static function find(string $key): ?string
    {
        foreach (self::REPORTS as $class) {
            if ($class::KEY === $key) {
                return $class;
            }
        }

        return null;
    }

    /** @return list<array<string, string>> */
    public static function catalogFor(User $user): array
    {
        $list = [];
        foreach (self::REPORTS as $class) {
            if ($class::allows($user)) {
                $list[] = $class::describe();
            }
        }

        return $list;
    }
}
