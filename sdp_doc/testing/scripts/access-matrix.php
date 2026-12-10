<?php

/*
 * Access matrix: every route against the 9 roles and a signed-out visitor, with real HTTP requests
 * to the local production-mode copy.
 *
 *   php access-matrix.php <app folder> <base url> <output folder>
 *
 * - Expected access comes from each route's middleware: `role:a|b`, `permission:x` (the roles that
 *   hold x), or signed-in only (`auth`). Routes without `auth` are public.
 * - Denied (role not expected): the request is sent anyway, with a CSRF token for non-GET methods,
 *   and must be refused: 403 for a signed-in role, a redirect to /login for a visitor. The role
 *   middleware runs before the controller, so a refused request changes nothing.
 * - Allowed GET routes are requested and their status recorded (a route parameter is filled with an
 *   existing record's key; a teacher or family can still be refused a record that isn't theirs).
 * - Allowed non-GET routes are not sent, so the test changes no data (the feature tests cover them).
 * Local test databases only (yasis_load). Invented accounts only; the password is the fixture's.
 */

$base = rtrim($argv[1] ?? '', '/\\');
$url = rtrim($argv[2] ?? 'http://127.0.0.1:8081', '/');
$out = rtrim($argv[3] ?? '.', '/\\');
require "$base/vendor/autoload.php";
$app = require "$base/bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Contracts\Routing\UrlRoutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

if (DB::connection()->getDatabaseName() !== 'yasis_load') {
    fwrite(STDERR, "Refusing: local load database only.\n");
    exit(1);
}

$roles = ['admin', 'principal', 'vp_academic', 'registrar', 'teacher', 'treasurer', 'hr_office', 'guardian', 'student'];
$password = 'password';

// One active account per role, signed in with a password (no forced reset), invented data only.
$accounts = [];
foreach ($roles as $role) {
    $user = App\Models\User::role($role)->where('status', 'Active')->where('must_reset_password', false)
        ->get()->first(fn ($u) => Illuminate\Support\Facades\Hash::check($password, $u->password) && $u->roles->count() === 1);
    if (! $user) {
        fwrite(STDERR, "No usable {$role} account.\n");
        exit(1);
    }
    $accounts[$role] = $user->email ?: ($user->login_phone ?: $user->student?->student_id_number);
}

// Which roles hold each permission (Spatie).
$permissionRoles = [];
foreach (Spatie\Permission\Models\Role::with('permissions')->get() as $role) {
    foreach ($role->permissions as $p) {
        $permissionRoles[$p->name][] = $role->name;
    }
}

// --------------------------------------------------------------------------- routes
$routes = [];
foreach (Illuminate\Support\Facades\Route::getRoutes() as $route) {
    $uri = $route->uri();
    if (str_starts_with($uri, '_') || str_starts_with($uri, 'sanctum') || str_contains($uri, '{fallbackPlaceholder}') || $uri === 'storage/{path}') {
        continue;
    }
    $mw = $route->gatherMiddleware();
    $expected = null; // null = public
    foreach ($mw as $m) {
        if (! is_string($m)) {
            continue;
        }
        if ($m === 'auth' || str_starts_with($m, 'auth:')) {
            $expected ??= $roles;
        }
        if (str_starts_with($m, 'role:')) {
            $expected = array_values(array_intersect($expected ?? $roles, explode('|', substr($m, 5))));
        }
        if (str_starts_with($m, 'permission:')) {
            $holders = [];
            foreach (explode('|', substr($m, 11)) as $perm) {
                $holders = array_merge($holders, $permissionRoles[$perm] ?? []);
            }
            $expected = array_values(array_intersect($expected ?? $roles, $holders));
        }
    }
    if ($expected === null && in_array('guest', $mw, true)) {
        $expected = 'guest';
    }

    // Fill each parameter with an existing record's key.
    $path = $uri;
    $filled = true;
    foreach ($route->parameterNames() as $name) {
        $value = null;
        foreach ($route->signatureParameters(['subClass' => UrlRoutable::class]) as $p) {
            if ($p->getName() === $name || Str::camel($p->getName()) === Str::camel($name)) {
                $class = $p->getType()?->getName();
                if ($class && class_exists($class)) {
                    $model = new $class;
                    $value = $class::query()->orderBy($model->getKeyName())->value($model->getRouteKeyName());
                }
            }
        }
        if ($value === null) {
            $value = 1;
            $filled = false;
        }
        $path = preg_replace('/\{'.preg_quote($name, '/').'\??\}/', rawurlencode((string) $value), $path);
    }
    foreach ($route->methods() as $method) {
        if ($method === 'HEAD') {
            continue;
        }
        $routes[] = ['method' => $method, 'uri' => $uri, 'path' => '/'.ltrim($path, '/'), 'name' => $route->getName(),
            'group' => explode('/', $uri)[0] ?: '/', 'expected' => $expected, 'filled' => $filled];
    }
}

// --------------------------------------------------------------------------- HTTP
function http(string $method, string $url, string $jar, array $form = [], bool $follow = false): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar,
        CURLOPT_CUSTOMREQUEST => $method, CURLOPT_FOLLOWLOCATION => $follow, CURLOPT_TIMEOUT => 60, CURLOPT_HEADER => true,
        CURLOPT_USERAGENT => 'ISMS access matrix', CURLOPT_HTTPHEADER => ['Accept: text/html']]);
    if ($form) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($form));
    }
    $raw = (string) curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $hsize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    preg_match('/^Location:\s*(\S+)/mi', substr($raw, 0, $hsize), $loc);

    return ['status' => $status, 'location' => $loc[1] ?? null, 'body' => substr($raw, $hsize)];
}
function token(string $body): ?string
{
    return preg_match('/name="csrf-token" content="([^"]+)"/', $body, $m) || preg_match('/name="_token" value="([^"]+)"/', $body, $m) ? $m[1] : null;
}

$tmp = sys_get_temp_dir();
$sessions = ['guest' => ['jar' => tempnam($tmp, 'am'), 'token' => null]];
$sessions['guest']['token'] = token(http('GET', "$url/login", $sessions['guest']['jar'])['body']);
foreach ($accounts as $role => $login) {
    $jar = tempnam($tmp, 'am');
    $t = token(http('GET', "$url/login", $jar)['body']);
    $r = http('POST', "$url/login", $jar, ['_token' => $t, 'email' => $login, 'password' => $password]);
    if ($r['status'] !== 302 || str_contains((string) $r['location'], '/login')) {
        fwrite(STDERR, "Sign-in failed for {$role}.\n");
        exit(1);
    }
    $home = http('GET', $r['location'], $jar, [], true);
    $sessions[$role] = ['jar' => $jar, 'token' => token($home['body'])];
}

// --------------------------------------------------------------------------- requests
$results = [];
$problems = [];
foreach ($routes as $i => $r) {
    foreach (array_merge(['guest'], $roles) as $who) {
        $allowed = $r['expected'] === null ? true : ($r['expected'] === 'guest' ? $who === 'guest' : ($who !== 'guest' && in_array($who, $r['expected'], true)));
        $isGet = $r['method'] === 'GET';
        if ($allowed && ! $isGet) {
            $results[$i][$who] = ['outcome' => 'allowed (not sent)', 'status' => null];
            continue;
        }
        if ($r['uri'] === 'logout' || ($r['expected'] === 'guest' && $who !== 'guest' && ! $isGet)) {
            $results[$i][$who] = ['outcome' => 'skipped', 'status' => null];
            continue;
        }
        $s = $sessions[$who];
        $res = http($r['method'], $url.$r['path'], $s['jar'], $isGet ? [] : ['_token' => $s['token']]);
        $st = $res['status'];
        $toLogin = in_array($st, [301, 302, 303], true) && str_contains((string) $res['location'], '/login');
        if ($allowed) {
            $outcome = match (true) {
                $st === 200 => 'ok',
                in_array($st, [301, 302, 303], true) => 'redirect',
                $st === 403 => 'refused (record scope)',
                $st === 404 => 'not found',
                default => "status {$st}",
            };
            if ($st >= 500) {
                $problems[] = "{$r['method']} /{$r['uri']} as {$who}: {$st}";
            }
        } else {
            $refused = $who === 'guest' ? $toLogin || $st === 403 : $st === 403;
            // A signed-in user on a guest-only page (sign-in, forgot password) is sent home.
            if ($r['expected'] === 'guest' && $who !== 'guest') {
                $refused = in_array($st, [301, 302, 303], true);
            }
            $outcome = $refused ? 'refused' : "NOT REFUSED ({$st})";
            if (! $refused) {
                $problems[] = "{$r['method']} /{$r['uri']} as {$who}: {$st}".($res['location'] ? " → {$res['location']}" : '');
            }
        }
        $results[$i][$who] = ['outcome' => $outcome, 'status' => $st];
    }
}

// --------------------------------------------------------------------------- report
$who = array_merge(['guest'], $roles);
$json = [];
foreach ($routes as $i => $r) {
    $json[] = $r + ['results' => $results[$i]];
}
file_put_contents("$out/access-matrix.json", json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

// By route group: per role, how many routes are allowed and how the requests went.
$groups = [];
foreach ($routes as $i => $r) {
    foreach ($who as $w) {
        $g = &$groups[$r['group']][$w];
        $g ??= ['allowed' => 0, 'denied' => 0, 'refused' => 0, 'leak' => 0];
        $o = $results[$i][$w]['outcome'];
        if (str_starts_with($o, 'NOT REFUSED')) {
            $g['denied']++;
            $g['leak']++;
        } elseif ($o === 'refused') {
            $g['denied']++;
            $g['refused']++;
        } elseif ($o !== 'skipped') {
            $g['allowed']++;
        }
        unset($g);
    }
}
ksort($groups);
$labels = ['guest' => 'Signed out', 'admin' => 'Admin', 'principal' => 'Principal', 'vp_academic' => 'VP', 'registrar' => 'Registrar', 'teacher' => 'Teacher',
    'treasurer' => 'Treasurer', 'hr_office' => 'HR', 'guardian' => 'Guardian', 'student' => 'Student'];
$md = "| Route group | Routes | ".implode(' | ', array_map(fn ($w) => $labels[$w], $who))." |\n|---|---:|".str_repeat('---|', count($who))."\n";
foreach ($groups as $name => $cols) {
    $count = count(array_filter($routes, fn ($r) => $r['group'] === $name));
    $cells = array_map(function ($w) use ($cols) {
        $c = $cols[$w];
        if ($c['allowed'] && ! $c['denied']) {
            return '✓';
        }
        if (! $c['allowed']) {
            return $c['leak'] ? "✗ **{$c['leak']} not refused**" : '✗';
        }

        return "{$c['allowed']} ✓ / {$c['denied']} ✗".($c['leak'] ? " **{$c['leak']} not refused**" : '');
    }, $who);
    $md .= "| `/{$name}` | {$count} | ".implode(' | ', $cells)." |\n";
}
$sent = 0;
$refusedOk = 0;
$denied = 0;
foreach ($results as $row) {
    foreach ($row as $c) {
        if ($c['status'] !== null) {
            $sent++;
        }
        if ($c['outcome'] === 'refused') {
            $refusedOk++;
        }
        if ($c['outcome'] === 'refused' || str_starts_with($c['outcome'], 'NOT REFUSED')) {
            $denied++;
        }
    }
}
$summary = sprintf("%d routes (method and path) × %d (9 roles and signed out). %d requests sent. Denied by the route's rules: %d; refused: %d. Problems: %d.\n",
    count($routes), count($who), $sent, $denied, $refusedOk, count($problems));
file_put_contents("$out/access-matrix.md", $summary."\n".$md.($problems ? "\nProblems:\n- ".implode("\n- ", $problems)."\n" : ''));
echo $summary;
foreach (array_slice($problems, 0, 40) as $p) {
    echo "  $p\n";
}
foreach ($sessions as $s) {
    @unlink($s['jar']);
}
