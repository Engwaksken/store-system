<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Throwable;

/** What an uptime monitor and the System health page check. Each check: [ok, detail]. */
class HealthChecks
{
    public const HEARTBEAT_KEY = 'scheduler_heartbeat';

    /** @return array<string, array{ok: bool, detail: string, critical: bool}> */
    public static function run(): array
    {
        $checks = [];
        $checks['database'] = self::try(fn () => DB::select('select 1') ? 'Answering' : 'No answer', true);
        $checks['storage'] = self::try(function () {
            $f = storage_path('app/private/.health-'.getmypid());
            File::put($f, 'ok');
            File::delete($f);

            return 'Files can be written';
        }, true);
        $checks['cache'] = self::try(function () {
            Cache::put('health-check', 'ok', 60);

            return Cache::get('health-check') === 'ok' ? 'Working' : throw new \RuntimeException('Cache did not keep a value');
        }, true);
        $beat = Cache::get(self::HEARTBEAT_KEY);
        $checks['scheduler'] = [
            'ok' => $beat && now()->timestamp - (int) $beat < 600,
            'detail' => $beat ? 'Last ran '.now()->createFromTimestamp((int) $beat)->diffForHumans() : 'Has not run: add the cron entry (see docs/DEPLOYMENT.md)',
            'critical' => false,
        ];
        $latest = collect(File::glob(storage_path('app/backups/backup-*.zip')) ?: [])->sort()->last();
        $age = $latest ? (int) floor((time() - filemtime($latest)) / 3600) : null;
        $checks['backup'] = [
            'ok' => $age !== null && $age < 36,
            'detail' => $latest ? 'Newest backup '.$age.' hour(s) old ('.round(filesize($latest) / 1048576, 1).' MB)' : 'No backup yet',
            'critical' => false,
        ];
        $free = @disk_free_space(storage_path());
        $checks['disk'] = [
            'ok' => $free === false || $free > 1024 * 1024 * 1024,
            'detail' => $free === false ? 'Unknown' : round($free / 1073741824, 1).' GB free',
            'critical' => false,
        ];

        return $checks;
    }

    /** Healthy when every critical check passes (warnings do not take the site "down" for an uptime monitor). */
    public static function healthy(array $checks): bool
    {
        return collect($checks)->every(fn ($c) => $c['ok'] || ! $c['critical']);
    }

    private static function try(callable $f, bool $critical): array
    {
        try {
            return ['ok' => true, 'detail' => (string) $f(), 'critical' => $critical];
        } catch (Throwable $e) {
            return ['ok' => false, 'detail' => mb_strimwidth($e->getMessage(), 0, 200, '...'), 'critical' => $critical];
        }
    }
}
