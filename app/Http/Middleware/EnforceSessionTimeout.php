<?php

namespace App\Http\Middleware;

use App\Support\SecurityPolicy;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * §3.2 Session security: sign a user out after a configurable period of
 * inactivity (Settings → Security policy → Session timeout). Activity is the
 * time since the user's last request; the configured value also drives the
 * session cookie's own lifetime so the framework and this check agree (a limit above the
 * server's SESSION_LIFETIME needs KeepSessionsForLongestIdleLimit, before the session opens).
 *
 * The page's countdown (resources/js/session-timer.js) only warns: the limit is enforced here.
 * Requests a page makes by itself (PASSIVE) are checked against the limit but never extend it.
 */
class EnforceSessionTimeout
{
    /** Asking how long is left, and the open application form's ping: nobody did anything. */
    private const PASSIVE = ['session.status', 'apply.keep-alive'];

    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::check()) {
            // A visitor's cookie keeps the server's own lifetime.
            config(['session.lifetime' => $request->attributes->get(KeepSessionsForLongestIdleLimit::SERVER_LIFETIME, config('session.lifetime'))]);
            $response = $next($request);
            if (Auth::check()) { // just signed in: the idle time starts now, not at the next page
                $request->session()->put('last_activity_at', now()->timestamp);
            }

            return $response;
        }

        $timeout = SecurityPolicy::sessionTimeoutMinutes();

        // Keep the framework session lifetime aligned with the policy.
        config(['session.lifetime' => $timeout]);

        if (self::secondsLeft($request) <= 0) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson() && ! $request->routeIs('apply.keep-alive')) {
                return response()->json(['message' => 'Signed out after inactivity.'], 401);
            }

            return redirect()->route('login')
                ->withErrors(['email' => "You were signed out after {$timeout} minutes of inactivity. Please sign in again."]);
        }

        if (! $request->routeIs(self::PASSIVE)) {
            $request->session()->put('last_activity_at', now()->timestamp);
        }

        return $next($request);
    }

    /** Seconds until this session is signed out. A session with no activity yet has the whole limit. */
    public static function secondsLeft(Request $request): int
    {
        $last = (int) $request->session()->get('last_activity_at', 0) ?: now()->timestamp;

        return $last + SecurityPolicy::sessionTimeoutMinutes() * 60 - now()->timestamp;
    }
}
