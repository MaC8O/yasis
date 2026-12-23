<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnforceSessionTimeout;
use Illuminate\Http\Request;

/**
 * The idle countdown's two questions (resources/js/session-timer.js). EnforceSessionTimeout has run
 * before either: an expired session is already signed out and answered with 401.
 */
class SessionController extends Controller
{
    /** How long is left. Asking doesn't count as activity. */
    public function status(Request $request)
    {
        return $this->left($request);
    }

    /** "Stay signed in", or typing in a form: an ordinary request, so the middleware counts it as activity. */
    public function keepAlive(Request $request)
    {
        return $this->left($request);
    }

    private function left(Request $request)
    {
        return response()->json(['seconds_left' => EnforceSessionTimeout::secondsLeft($request)])->header('Cache-Control', 'no-store');
    }
}
