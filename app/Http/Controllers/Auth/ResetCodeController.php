<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ResetCodeService;
use App\Support\SecurityPolicy;
use Illuminate\Http\Request;

/**
 * Reset codes (online registration R3). Staff side: the Registrar (guardian and student accounts)
 * or the Admin issues a code, shown once on this response only (not flashed, not in the session,
 * no-store). Public side: "I have a reset code" sets a new password with it.
 */
class ResetCodeController extends Controller
{
    public function __construct(private ResetCodeService $codes) {}

    public function issue(Request $request, User $user)
    {
        $code = $this->codes->issue($request->user(), $user);
        $role = $request->user()->hasRole('admin') ? 'admin' : 'registrar';

        return response()
            ->view('accounts.reset-code', [
                'account' => $user->fresh(),
                'code' => $code,
                'layoutRole' => $role,
                'backUrl' => url()->previous(route("{$role}.dashboard")),
            ])
            ->header('Cache-Control', 'no-store, private, max-age=0')
            ->header('Pragma', 'no-cache');
    }

    public function show()
    {
        return view('auth.reset-code');
    }

    public function redeem(Request $request)
    {
        $data = $request->validate([
            'login' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:20'],
            'password' => ['required', 'confirmed', SecurityPolicy::passwordRule()],
        ], [], ['login' => 'e-mail or phone number', 'code' => 'reset code']);

        $this->codes->redeem($data['login'], $data['code'], $data['password'], $request->ip());

        return redirect()->route('login')->with('status', 'Your new password is set. Sign in with it now.');
    }
}
