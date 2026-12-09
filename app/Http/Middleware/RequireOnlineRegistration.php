<?php

namespace App\Http\Middleware;

use App\Support\OnlineRegistration;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Online registration switch (PR C2). While it is off:
 * - `staff`: the admission addresses (periods, wording, applications) answer 404, for every role;
 * - `public`: /apply and /apply/status show "Online registration is not available" (200); the
 *   other public addresses (sending the form, the receipt, the keep-alive ping, a status lookup)
 *   show the same page with a 404, so nothing is saved or looked up.
 * Runs before the route's own throttles and size limit, so nothing else is touched.
 */
class RequireOnlineRegistration
{
    public function handle(Request $request, Closure $next, string $area = 'staff'): Response
    {
        if (OnlineRegistration::enabled()) {
            return $next($request);
        }

        if ($area !== 'public') {
            abort(404);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => __('apply.unavailable.title')], 404);
        }

        $page = $request->isMethod('GET') && $request->routeIs('apply.create', 'apply.status');

        // This runs ahead of SetPublicLocale (it is placed before the sign-in check), so the page
        // goes through the language choice itself: ?lang= is kept, and the page is in that language.
        return app(SetPublicLocale::class)->handle($request,
            fn () => response()->view('apply.unavailable', [], $page ? 200 : 404));
    }
}
