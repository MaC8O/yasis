<?php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Middleware\EnforceSessionTimeout;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsurePasswordIsSet;
use App\Http\Middleware\KeepSessionsForLongestIdleLimit;
use App\Http\Middleware\RequireOnlineRegistration;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetPublicLocale;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // No proxy is trusted, on purpose (checked on staging, 10 December). Hostinger's edge (hcdn)
        // and its web server already hand PHP the visitor's real address as REMOTE_ADDR, and a
        // made-up X-Forwarded-For from a visitor doesn't change it. Trusting a proxy here would let
        // that header choose the IP recorded in the audit log and used by the sign-in limits.
        // Never trust all proxies ('*').
        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'online-registration' => RequireOnlineRegistration::class,
        ]);
        // PR C2: the switch answers 404 before the sign-in check, so a signed-out visitor isn't sent to sign in first.
        $middleware->prependToPriorityList(AuthenticatesRequests::class, RequireOnlineRegistration::class);

        // Signed-in users who open a guest-only page (/login, or / which redirects there) go to
        // their own dashboard. Laravel's default target is "/", which redirects back to /login —
        // an endless loop. Users without a role land on the calendar, open to every signed-in user.
        $middleware->redirectUsersTo(function (Request $request) {
            $role = $request->user()?->getRoleNames()->first();

            return $role ? "/{$role}/dashboard" : '/calendar';
        });

        // End sessions of accounts deactivated after sign-in, then idle-session timeout (§3.2),
        // then funnel users with a pending admin-forced reset to the set-password screen (§3.1).
        $middleware->web(prepend: [
            KeepSessionsForLongestIdleLimit::class, // before the session opens
        ], append: [
            EnsureAccountIsActive::class,
            EnforceSessionTimeout::class,
            EnsurePasswordIsSet::class,
        ]);

        // The security headers go on every response, so SecurityHeaders runs before every other
        // middleware (first in the global stack). Placed in the web group it ran after the group's
        // sorted middleware, and one that answers early skipped it: /apply while online registration
        // is off had no headers (ZAP baseline on staging, 10 December). Error pages (404, 419, 500)
        // and the maintenance page pass through it too.
        $middleware->prepend(SecurityHeaders::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // An applicant's NRC number is never kept in the session (old input after a validation error).
        $exceptions->dontFlash(['nrc_number']);

        // Logging out always works. A logout form left open past the session's lifetime (or after
        // another tab signed out) sends a stale CSRF token, which would show "Page expired" (419).
        // For the logout route only, sign out anyway and go to the sign-in page.
        $exceptions->render(function (HttpException $e, Request $request) {
            if ($e->getStatusCode() !== 419 || ! $e->getPrevious() instanceof TokenMismatchException) {
                return null;
            }
            if ($request->routeIs('logout')) {
                return app()->call([app(AuthController::class), 'logout']);
            }
            // QA finding 11: a sign-in page left open too long. Back to it with what was typed in
            // "Email or phone number" (never the password) and a plain message.
            if ($request->is('login') && $request->isMethod('POST')) {
                return redirect()->route('login')
                    ->withInput($request->only('email'))
                    ->with('status', 'The page had expired. Please sign in again.');
            }
            // QA finding 12: an application sent after the session ended. Back to the form in the
            // language it was filled in (from the form, since the old session is gone): the draft
            // brings back the answers, and the page says the files must be attached again.
            if ($request->routeIs('apply.store')) {
                $lang = in_array($request->input('lang'), SetPublicLocale::LOCALES, true)
                    ? $request->input('lang') : SetPublicLocale::current($request);
                $request->session()->put(SetPublicLocale::KEY, $lang);

                return redirect()->route('apply.create')->with('apply_expired', true);
            }
        });
    })->create();
