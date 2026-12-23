<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\AppSetting;
use App\Models\ErrorReport;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Light error monitoring without an outside service: every unexpected error is grouped by class + place in a table
 * (System health page) and the Owner/Admin is e-mailed at most once an hour per error. Never throws.
 */
class ErrorMonitor
{
    public const ALERT_EVERY_MINUTES = 60;

    private static bool $busy = false;

    public static function capture(Throwable $e): void
    {
        if (self::$busy || ! config('cms.error_monitor', true)) {
            return;
        }
        self::$busy = true; // an error while recording an error must not loop
        try {
            $file = str_replace(base_path().DIRECTORY_SEPARATOR, '', $e->getFile());
            $signature = hash('sha256', $e::class.'|'.$file.'|'.$e->getLine());
            $now = now();
            $request = app()->bound('request') && request()->route() !== null ? request() : null;
            $report = ErrorReport::where('signature', $signature)->first();
            if ($report) {
                $report->forceFill(['count' => $report->count + 1, 'last_seen_at' => $now, 'message' => mb_substr($e->getMessage(), 0, 2000),
                    'url' => $request ? mb_substr($request->method().' '.$request->fullUrl(), 0, 500) : $report->url])->save();
            } else {
                $report = ErrorReport::create([
                    'signature' => $signature, 'class' => mb_substr($e::class, 0, 255), 'message' => mb_substr($e->getMessage(), 0, 2000),
                    'file' => mb_substr($file, 0, 500), 'line' => $e->getLine(),
                    'url' => $request ? mb_substr($request->method().' '.$request->fullUrl(), 0, 500) : 'console: '.implode(' ', array_slice($_SERVER['argv'] ?? [], 1, 4)),
                    'user_id' => Auth::id(), 'first_seen_at' => $now, 'last_seen_at' => $now,
                ]);
            }
            if (! $report->alerted_at || $report->alerted_at->lt($now->copy()->subMinutes(self::ALERT_EVERY_MINUTES))) {
                $report->forceFill(['alerted_at' => $now])->save();
                self::alert($report);
            }
        } catch (Throwable) {
            // The database or mail may be the thing that is down; the normal log still has the error.
        } finally {
            self::$busy = false;
        }
    }

    private static function alert(ErrorReport $r): void
    {
        $to = array_filter(array_map('trim', explode(',', (string) config('cms.error_alert_email'))));
        if ($to === []) {
            $to = User::where('role', Role::Admin->value)->where('is_active', true)->pluck('email')->all();
        }
        if ($to === []) {
            return;
        }
        $app = AppSetting::get('company_name', config('app.name'));
        $body = "An unexpected error happened in the {$app} store system".($r->count > 1 ? " (seen {$r->count} times so far)" : '').".\n\n"
            ."{$r->class}: {$r->message}\nWhere: {$r->file}:{$r->line}\nRequest: {$r->url}\nFirst seen: {$r->first_seen_at}\n\n"
            .'Details: '.route('system.health')."\nYou get at most one e-mail an hour about the same error.";
        Mail::raw($body, fn ($m) => $m->to($to)->subject("[{$app}] Error: ".mb_strimwidth(Str::squish(class_basename($r->class).': '.$r->message), 0, 120, '...')));
    }
}
