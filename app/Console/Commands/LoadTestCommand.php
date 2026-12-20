<?php

namespace App\Console\Commands;

use GuzzleHttp\Client;
use GuzzleHttp\Pool;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\TransferStats;
use Illuminate\Console\Command;
use Throwable;

/**
 * B-64 load test. Signs in through the mobile API and replays the busiest read-only screens with N simultaneous users,
 * each pausing a few seconds between screens like a person, then reports throughput and response times. It never
 * creates, changes or deletes data, so it may be run against production during UAT, outside working hours.
 *
 * The API allows 120 requests a minute per account, so spread the simulated users over several accounts
 * (--accounts=file with "email,password" per line); the command warns when one account would go over the limit.
 */
class LoadTestCommand extends Command
{
    protected $signature = 'cms:load-test
        {url : Site address, e.g. https://store.example.com}
        {--email= : One account to use (see --accounts for more)}
        {--password= : Its password (asked for if left out)}
        {--accounts= : CSV file of email,password lines; users are spread over them}
        {--users=20 : Simultaneous people}
        {--seconds=120 : How long to run}
        {--think=3 : Average seconds a person spends on a screen before the next (0 = stress test)}
        {--p95=1500 : Pass mark: 95% of answers faster than this many milliseconds}
        {--insecure : Do not check the TLS certificate (staging with a self-signed certificate only)}';

    protected $description = 'Read-only load test against a running site through the mobile API (UAT B-64)';

    /** Screens people open most, weighted roughly by how often, with the `user.can` flag needed (null: everyone). */
    private const SCREENS = [
        ['me', 2, null], ['dashboard', 6, null], ['approvals', 3, 'approve_requests'], ['requests', 4, null], ['items', 4, null],
        ['items?low=1', 1, null], ['issues/queue', 2, 'issue_stock'], ['issues', 2, 'view_issues'], ['notifications', 3, null],
        ['claims', 1, 'view_claims'], ['receipts', 1, 'view_receipts'], ['equipment', 1, 'view_equipment'], ['reports?days=30', 1, null],
    ];

    private const PER_ACCOUNT_LIMIT = 120;

    /** @var list<float> milliseconds per answer */
    private array $times = [];

    /** @var array<string, list<float>> */
    private array $perScreen = [];

    /** @var array<string, int> */
    private array $failures = [];

    /** @var array<string, int> failures per screen */
    private array $screenFailures = [];

    private int $throttled = 0;

    public function handle(): int
    {
        $base = rtrim((string) $this->argument('url'), '/').'/api/v1/';
        $users = max(1, (int) $this->option('users'));
        $seconds = max(5, (int) $this->option('seconds'));
        $think = max(0.0, (float) $this->option('think'));
        $client = new Client(['base_uri' => $base, 'timeout' => 30, 'http_errors' => false, 'verify' => ! $this->option('insecure'),
            'headers' => ['Accept' => 'application/json', 'User-Agent' => 'cms-load-test']]);

        $accounts = $this->accounts();
        if ($accounts === []) {
            return self::FAILURE;
        }
        $tokens = [];
        $weighted = [];
        foreach ($accounts as [$email, $password]) {
            try {
                $res = $client->post('auth/login', ['json' => ['email' => $email, 'password' => $password, 'device_name' => 'cms:load-test']]);
            } catch (Throwable $e) {
                $this->error('Cannot reach '.$base.': '.$e->getMessage());

                return self::FAILURE;
            }
            $body = json_decode((string) $res->getBody(), true);
            $token = $body['token'] ?? null;
            if ($res->getStatusCode() !== 200 || ! $token) {
                $this->error("Sign-in failed for {$email} (HTTP {$res->getStatusCode()}). Use accounts without two-step sign-in.");
                $this->logout($client, $tokens);

                return self::FAILURE;
            }
            $tokens[] = $token;
            // Only the screens this account may open, so a missing permission is not counted as a server failure.
            $can = (array) ($body['user']['can'] ?? []);
            $screens = [];
            foreach (self::SCREENS as [$path, $weight, $flag]) {
                if ($flag === null || ! empty($can[$flag])) {
                    array_push($screens, ...array_fill(0, $weight, $path));
                }
            }
            $weighted[] = $screens;
        }

        $perAccount = $think > 0 ? (int) ceil($users / count($tokens)) * 60 / $think : INF;
        if ($perAccount > self::PER_ACCOUNT_LIMIT * 0.9) {
            $this->warn(sprintf('About %s requests a minute per account, over the API limit of %d: expect 429 answers. Add accounts (--accounts) or raise --think.',
                is_finite($perAccount) ? (string) round($perAccount) : 'unlimited', self::PER_ACCOUNT_LIMIT));
        }

        $this->info(sprintf('%d people over %d account(s), %d s, about %s s per screen, against %s', $users, count($tokens), $seconds, $think, $base));

        $started = microtime(true);
        $deadline = $started + $seconds;
        $jobs = function () use ($client, $weighted, $tokens, $deadline, $think) {
            for ($n = 0; microtime(true) < $deadline; $n++) {
                $i = $n % count($tokens);
                $token = $tokens[$i];
                $path = $weighted[$i][array_rand($weighted[$i])];
                // Pause 50-150% of the think time before sending: Guzzle waits without blocking the other people.
                $delay = $think > 0 ? (int) round($think * 1000 * (0.5 + mt_rand() / mt_getrandmax())) : 0;
                yield fn () => $client->sendAsync(new Request('GET', $path, ['Authorization' => 'Bearer '.$token]), [
                    'delay' => $delay,
                    // Time of the request itself, from sending to the last byte, without the think pause.
                    'on_stats' => function (TransferStats $s) use ($path) {
                        $ms = ($s->getTransferTime() ?? 0) * 1000;
                        $this->times[] = $ms;
                        $this->perScreen[(string) strtok($path, '?')][] = $ms;
                    },
                ])->then(fn ($r) => [$path, $r->getStatusCode()], fn () => [$path, 0]);
            }
        };
        (new Pool($client, $jobs(), [
            'concurrency' => $users,
            'fulfilled' => function (array $result) {
                [$path, $status] = $result;
                if ($status === 429) {
                    $this->throttled++;
                } elseif ($status < 200 || $status >= 300) {
                    $key = $status === 0 ? 'no answer' : (string) $status;
                    $this->failures[$key] = ($this->failures[$key] ?? 0) + 1;
                    $screen = (string) strtok($path, '?');
                    $this->screenFailures[$screen] = ($this->screenFailures[$screen] ?? 0) + 1;
                }
            },
        ]))->promise()->wait();
        $elapsed = microtime(true) - $started;
        $this->logout($client, $tokens);

        if ($this->times === []) {
            $this->error('No request completed.');

            return self::FAILURE;
        }
        $total = count($this->times);
        $failed = array_sum($this->failures);
        $p95 = self::percentile($this->times, 95);
        $this->table(['Requests', 'Per second', 'Failed', 'Rate-limited (429)', 'Median ms', 'p95 ms', 'p99 ms', 'Slowest ms'], [[
            $total, round($total / $elapsed, 1), $failed.($failed ? ' ('.round($failed * 100 / $total, 1).'%)' : ''), $this->throttled,
            round(self::percentile($this->times, 50)), round($p95), round(self::percentile($this->times, 99)), round(max($this->times)),
        ]]);
        ksort($this->perScreen);
        $this->table(['Screen', 'Requests', 'Failed', 'Median ms', 'p95 ms'],
            collect($this->perScreen)->map(fn ($xs, $k) => [$k, count($xs), $this->screenFailures[$k] ?? 0, round(self::percentile($xs, 50)), round(self::percentile($xs, 95))])->values()->all());
        if ($this->failures) {
            $this->warn('Failures by status: '.collect($this->failures)->map(fn ($n, $s) => "{$s}: {$n}")->implode(', ')
            );
        }

        $ok = $p95 <= (int) $this->option('p95') && $failed <= $total * 0.01;
        $ok ? $this->info('PASS: p95 '.round($p95).' ms within '.$this->option('p95').' ms, '.$failed.' failures.')
            : $this->error('FAIL: p95 '.round($p95).' ms (limit '.$this->option('p95').' ms), '.$failed.' failures of '.$total.'.');

        return $ok ? self::SUCCESS : self::FAILURE;
    }

    /** @return list<array{0: string, 1: string}> */
    private function accounts(): array
    {
        if ($file = $this->option('accounts')) {
            if (! is_readable($file)) {
                $this->error("Cannot read {$file}");

                return [];
            }
            $rows = [];
            foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                $parts = str_getcsv($line);
                if (count($parts) >= 2 && str_contains($parts[0], '@')) {
                    $rows[] = [trim($parts[0]), $parts[1]];
                }
            }
            if ($rows === []) {
                $this->error("No email,password lines in {$file}");
            }

            return $rows;
        }
        $email = (string) ($this->option('email') ?: $this->ask('Account e-mail'));
        $password = (string) ($this->option('password') ?: $this->secret('Password'));

        return [[$email, $password]];
    }

    /** @param list<string> $tokens */
    private function logout(Client $client, array $tokens): void
    {
        foreach ($tokens as $t) {
            try {
                $client->post('auth/logout', ['headers' => ['Authorization' => 'Bearer '.$t]]);
            } catch (Throwable) {
            }
        }
    }

    /** @param list<float> $xs */
    private static function percentile(array $xs, float $q): float
    {
        sort($xs);

        return $xs[max(0, min(count($xs) - 1, (int) ceil($q / 100 * count($xs)) - 1))];
    }
}
