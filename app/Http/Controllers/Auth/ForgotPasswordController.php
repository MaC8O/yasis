<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\MailSetup;
use App\Support\SecurityPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;

class ForgotPasswordController extends Controller
{
    public function show()
    {
        return view('auth.forgot-password');
    }

    public function send(Request $request)
    {
        // R3: without real mail no link is created (it would be a working key in laravel.log). Back to
        // the page, which says to contact the office and shows the code form; the same for any address.
        if (! MailSetup::configured()) {
            return redirect()->route('password.request');
        }
        $request->validate(['email' => ['required', 'email']], [], __('forgot_password.attributes'));

        $status = Password::sendResetLink($request->only('email'));

        return back()->with('status', __($status));
    }

    public function showReset(string $token, Request $request)
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => $request->query('email'),
        ]);
    }

    public function reset(Request $request)
    {
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', SecurityPolicy::passwordRule()],
        ]);

        // Only someone holding a working link is told; the link stays usable for another try.
        $account = Password::getUser($request->only('email'));
        if ($account && Password::tokenExists($account, $request->input('token')) && SecurityPolicy::isCurrentPassword($account, $request->input('password'))) {
            return back()->withInput($request->only('email'))->withErrors(['password' => __('new_password.same')]);
        }

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user, $password) {
                // Completing the emailed setup link confirms the account: a Pending
                // (admin-created) user becomes Active, lockout state is cleared, and
                // any forced-reset flag is satisfied by the password they just chose.
                $user->forceFill([
                    'password' => $password,
                    'password_set_at' => now(),
                    'status' => $user->status === 'Pending' ? 'Active' : $user->status,
                    'must_reset_password' => false,
                    'failed_login_attempts' => 0,
                    'locked_until' => null,
                    'email_verified_at' => $user->email_verified_at ?? now(),
                ])->save();
                \App\Support\LoginLookup::clearThrottle($user);
            }
        );

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('login')->with('status', __($status))
            : back()->withErrors(['email' => __($status)]);
    }
}
