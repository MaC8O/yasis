<?php

/*
 * Query count per page, inside the app (no HTTP server, no app change): signs in as the right
 * user, runs the request through the HTTP kernel, records every query with the line of app code
 * that ran it, and flags query shapes repeated on one page (likely N+1).
 *
 *   php query-count.php <app folder> <pages.json> [--repeat=5] [--json=out.json]
 *
 * pages.json: [{"name": "...", "login": "email or student ID", "path": "/guardian/dashboard?child=12"}, ...]
 * Local test databases only (refuses anything but yasis_load / yasis_check).
 */

$base = rtrim($argv[1] ?? '', '/\\');
$pagesFile = $argv[2] ?? '';
$opts = [];
foreach (array_slice($argv, 3) as $arg) { // getopt stops at the first positional argument, so read --name=value here
    if (preg_match('/^--(repeat|json)=(.*)$/', $arg, $m)) {
        $opts[$m[1]] = $m[2];
    }
}
$repeatAt = (int) ($opts['repeat'] ?? 5);
require "$base/vendor/autoload.php";
$app = require "$base/bootstrap/app.php";
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$db = DB::connection()->getDatabaseName();
if (! in_array($db, ['yasis_load', 'yasis_check'], true)) {
    fwrite(STDERR, "Refusing: local test databases only ($db).\n");
    exit(1);
}

$pages = json_decode(file_get_contents($pagesFile), true);
$report = [];
foreach ($pages as $p) {
    $user = \App\Support\LoginLookup::find($p['login']);
    if (! $user) {
        fwrite(STDERR, "No account for {$p['name']}\n");
        continue;
    }
    $runs = [];
    for ($run = 0; $run < 2; $run++) { // the first run warms caches; the second is reported
        $queries = [];
        DB::flushQueryLog();
        $listener = function ($q) use (&$queries, $base) {
            $site = '';
            foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 60) as $f) {
                $file = str_replace('\\', '/', $f['file'] ?? '');
                if ($file && str_contains($file, '/app/') && ! str_contains($file, '/vendor/')) {
                    $site = substr($file, strpos($file, '/app/') + 1).':'.($f['line'] ?? '');
                    break;
                }
                if ($file && str_contains($file, '/storage/framework/views/')) {
                    $site = 'view';
                    break;
                }
            }
            $queries[] = ['sql' => $q->sql, 'ms' => $q->time, 'site' => $site];
        };
        DB::listen($listener);
        $request = Illuminate\Http\Request::create($p['path'], 'GET');
        $request->setLaravelSession($app['session']->driver());
        $app['auth']->guard('web')->setUser($user);
        $t = microtime(true);
        $response = $kernel->handle($request);
        $ms = (microtime(true) - $t) * 1000;
        $kernel->terminate($request, $response);
        $app['events']->forget(Illuminate\Database\Events\QueryExecuted::class);
        $app['auth']->guard('web')->logout();
        $runs[] = ['status' => $response->getStatusCode(), 'ms' => $ms, 'queries' => $queries];
    }
    $r = $runs[1];
    $shapes = [];
    foreach ($r['queries'] as $q) {
        $shape = preg_replace(['/\s+/', '/\bin \((\?, )*\?\)/i', "/'[^']*'/", '/\b\d+\b/'], [' ', 'in (…)', '?', '?'], $q['sql']);
        $key = $shape;
        $shapes[$key] ??= ['shape' => $shape, 'count' => 0, 'ms' => 0, 'sites' => []];
        $shapes[$key]['count']++;
        $shapes[$key]['ms'] += $q['ms'];
        $shapes[$key]['sites'][$q['site']] = ($shapes[$key]['sites'][$q['site']] ?? 0) + 1;
    }
    usort($shapes, fn ($a, $b) => $b['count'] <=> $a['count'] ?: $b['ms'] <=> $a['ms']);
    $slowest = $r['queries'];
    usort($slowest, fn ($a, $b) => $b['ms'] <=> $a['ms']);
    $report[] = [
        'name' => $p['name'], 'path' => $p['path'], 'status' => $r['status'], 'page_ms' => round($r['ms']),
        'queries' => count($r['queries']), 'query_ms' => round(array_sum(array_column($r['queries'], 'ms'))),
        'repeated' => array_values(array_filter($shapes, fn ($s) => $s['count'] >= $repeatAt)),
        'by_site' => (function () use ($r) { $by = []; foreach ($r['queries'] as $q) { $by[$q['site']] ??= ['n' => 0, 'ms' => 0]; $by[$q['site']]['n']++; $by[$q['site']]['ms'] += $q['ms']; } uasort($by, fn ($a, $b) => $b['ms'] <=> $a['ms']); return array_slice($by, 0, 6, true); })(),
        'slowest' => array_slice(array_map(fn ($q) => ['ms' => $q['ms'], 'site' => $q['site'], 'sql' => mb_substr(preg_replace('/\s+/', ' ', $q['sql']), 0, 220)], $slowest), 0, 5),
    ];
}

if (! empty($opts['json'])) {
    file_put_contents($opts['json'], json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
}
echo "| Page | Status | Time (ms) | Queries | Query time (ms) | Repeated shapes (≥{$repeatAt}) |\n|---|---:|---:|---:|---:|---|\n";
foreach ($report as $r) {
    $rep = implode('<br>', array_map(fn ($s) => "{$s['count']}× ".round($s['ms']).'ms @ '.implode(', ', array_map(fn ($k, $v) => "$k ($v)", array_keys($s['sites']), $s['sites'])), array_slice($r['repeated'], 0, 4)));
    echo "| {$r['name']} | {$r['status']} | {$r['page_ms']} | {$r['queries']} | {$r['query_ms']} | ".($rep ?: '—')." |\n";
}
