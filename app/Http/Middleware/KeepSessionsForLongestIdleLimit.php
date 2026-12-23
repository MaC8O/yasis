<?php

namespace App\Http\Middleware;

use App\Support\SecurityPolicy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs before the session is opened: stored sessions are kept for the longest idle limit System
 * Settings allows. The session store reads its lifetime when it opens, so with SESSION_LIFETIME=30
 * on the server a limit of 60 would otherwise still end at 30, without the message. It is for every
 * visitor, because any request may also clear old sessions.
 *
 * It uses the fixed maximum, not the setting: error pages must not need the database. The limit
 * itself is applied by EnforceSessionTimeout, which also gives a visitor's cookie the server's own
 * lifetime back (SERVER_LIFETIME).
 */
class KeepSessionsForLongestIdleLimit
{
    public const SERVER_LIFETIME = 'server_session_lifetime';

    public function handle(Request $request, Closure $next): Response
    {
        $server = (int) config('session.lifetime');
        $request->attributes->set(self::SERVER_LIFETIME, $server);
        config(['session.lifetime' => max($server, SecurityPolicy::IDLE_MAX)]);

        return $next($request);
    }
}
