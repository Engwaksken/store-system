<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\ErrorReport;
use App\Support\HealthChecks;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class SystemHealthController extends Controller
{
    /** Public, for an uptime monitor: 200 when healthy, 503 otherwise. Names and pass/fail only, no details. */
    public function ping(): JsonResponse
    {
        $checks = HealthChecks::run();
        $healthy = HealthChecks::healthy($checks);

        return response()->json([
            'status' => $healthy ? 'ok' : 'fail',
            'checks' => collect($checks)->map(fn ($c) => $c['ok'] ? 'ok' : ($c['critical'] ? 'fail' : 'warn')),
            'time' => now()->toIso8601String(),
        ], $healthy ? 200 : 503)->header('Cache-Control', 'no-store');
    }

    public function show()
    {
        Gate::authorize('manage-settings');

        return view('system.health', [
            'checks' => HealthChecks::run(),
            'reports' => ErrorReport::with('user')->latest('last_seen_at')->limit(50)->get(),
            'version' => trim((string) @file_get_contents(base_path('VERSION'))) ?: null,
        ]);
    }

    public function resolve(ErrorReport $report)
    {
        Gate::authorize('manage-settings');
        ActivityLog::record('system.error_resolved', "Error marked fixed: {$report->class} at {$report->file}:{$report->line} ({$report->count} times)");
        $report->delete();

        return back()->with('status', 'Error removed from the list. It comes back if it happens again.');
    }

    public function resolveAll()
    {
        Gate::authorize('manage-settings');
        $n = ErrorReport::query()->delete();
        ActivityLog::record('system.error_resolved', "{$n} error(s) cleared from System health");

        return back()->with('status', 'Error list cleared.');
    }
}
