<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ResetCodeService;
use App\Support\SecurityPolicy;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

/**
 * Reset codes (online registration R3). Staff side: the Registrar (guardian and student accounts)
 * or the Admin issues a code. Post-redirect-get (QA finding 7): the POST issues the code, flashes it
 * encrypted for the next request only, and redirects; that page takes it out of the session and
 * shows it once (no-store). Reloading shows that it was already shown and issues nothing. Public
 * side: "I have a reset code" sets a new password with it.
 */
class ResetCodeController extends Controller
{
    public function __construct(private ResetCodeService $codes) {}

    public function issue(Request $request, User $user)
    {
        $code = $this->codes->issue($request->user(), $user);
        $role = $this->role($request);
        $showUrl = route($role === 'admin' ? 'admin.users.reset-code.show' : 'registrar.accounts.reset-code.show', $user);
        $previous = url()->previous(route("{$role}.dashboard"));
        // "Done" goes back to where the first code was asked for, also after "Issue a new code".
        if ($previous !== $showUrl) {
            $request->session()->put(self::backKey($user), $previous);
        }
        // A one-time flash value, encrypted: the session store (the sessions table) never holds the
        // code in plain text, and Laravel drops it after the next request even if that request isn't
        // the code page. The code page takes it out at once.
        $request->session()->flash(self::sessionKey($user), Crypt::encryptString($code));

        return redirect()->to($showUrl);
    }

    /** Shows a just-issued code once; afterwards, that it was shown, with a way to issue a new one. */
    public function showIssued(Request $request, User $user)
    {
        abort_unless($user->isFamilyAccount(), 403, 'Reset codes are for guardian and student accounts only.');
        $role = $this->role($request);
        $sealed = $request->session()->pull(self::sessionKey($user));
        try {
            $code = is_string($sealed) ? Crypt::decryptString($sealed) : null;
        } catch (DecryptException) {
            $code = null;
        }

        return response()
            ->view('accounts.reset-code', [
                'account' => $user,
                'code' => $code,
                'layoutRole' => $role,
                'backUrl' => $request->session()->get(self::backKey($user), route("{$role}.dashboard")),
                'issueUrl' => route($role === 'admin' ? 'admin.users.reset-code' : 'registrar.accounts.reset-code', $user),
            ])
            ->header('Cache-Control', 'no-store, private, max-age=0')
            ->header('Pragma', 'no-cache');
    }

    private function role(Request $request): string
    {
        return $request->user()->hasRole('admin') ? 'admin' : 'registrar';
    }

    private static function sessionKey(User $user): string
    {
        return 'reset_code_issued.'.$user->id;
    }

    private static function backKey(User $user): string
    {
        return 'reset_code_back.'.$user->id;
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
        ], [], __('reset_code.attributes'));

        $this->codes->redeem($data['login'], $data['code'], $data['password'], $request->ip());

        return redirect()->route('login')->with('status', 'Your new password is set. Sign in with it now.');
    }
}
