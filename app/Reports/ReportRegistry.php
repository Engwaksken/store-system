<?php

namespace App\Reports;

use App\Models\User;

/** Every report (App\Reports\Report), for the web landing page, the web pages and the app. */
class ReportRegistry
{
    /** @var list<class-string<Report>> in landing-page order */
    public const REPORTS = [
        StockSummaryReport::class,
        MovementsReport::class,
        PendingApprovalsReport::class,
        CommitmentsReport::class,
        ProjectCostReport::class,
        CostCodeReport::class,
        BoqConsumptionReport::class,
        IssuedByProjectReport::class,
        ExpensesByProjectReport::class,
        WastageReport::class,
        StockLossesReport::class,
        SupplierScorecardReport::class,
        ReorderReport::class,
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

    /** @return class-string<Report>|null the report behind a web route name */
    public static function forRoute(?string $route): ?string
    {
        foreach (self::REPORTS as $class) {
            if ($class::ROUTE === $route) {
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
