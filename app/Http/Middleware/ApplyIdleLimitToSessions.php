<?php

namespace App\Http\Middleware;

use App\Support\SecurityPolicy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs before the session is opened: a stored session must live at least as long as the idle limit
 * in System Settings. The session store reads its lifetime when it opens, so with SESSION_LIFETIME=30
 * on the server a limit of 60 would otherwise still end at 30, without the message. It is for every
 * visitor, because any request may also clear old sessions. A lower limit is left to
 * EnforceSessionTimeout, which signs the person out.
 */
class ApplyIdleLimitToSessions
{
    public function handle(Request $request, Closure $next): Response
    {
        config(['session.lifetime' => max((int) config('session.lifetime'), SecurityPolicy::sessionTimeoutMinutes())]);

        return $next($request);
    }
}
