<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Models\User;
use App\Services\ResetCodeService;
use App\Support\SecurityPolicy;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;

/**
 * Reset codes (online registration R3). Staff side: the Registrar (guardian and student accounts)
 * or the Admin (every account but their own) opens the identity checklist, ticks every item and
 * issues a code. Post-redirect-get (QA finding 7): the POST issues the code, flashes it encrypted
 * for the next request only, and redirects; that page takes it out of the session and shows it
 * once (no-store). Reloading shows that it was already shown and issues nothing. Public side:
 * "I have a reset code" (and "Forgot password" while mail isn't set up) sets a new password with it.
 */
class ResetCodeController extends Controller
{
    public function __construct(private ResetCodeService $codes) {}

    /** The identity checklist: what's on file to compare with, and the boxes to tick. */
    public function check(Request $request, User $user)
    {
        $this->codes->assertMayIssueFor($request->user(), $user);
        if ($refusal = $this->codes->refusal($user)) {
            return back()->with('warning', $refusal);
        }
        $role = $this->role($request);
        $previous = url()->previous(route("{$role}.dashboard"));
        // "Done" goes back to where the first code was asked for, also after "Issue a new code".
        if (! str_contains(parse_url($previous, PHP_URL_PATH) ?? '', '/reset-code')) {
            $request->session()->put(self::backKey($user), $previous);
        }
        // The date of birth is one of the identity checks; nothing else private is read.
        $user->load(['student' => Student::basic('date_of_birth'), 'guardian.students' => Student::basic('date_of_birth'), 'staffProfile']);

        return view('accounts.reset-code-check', [
            'account' => $user,
            'kind' => ResetCodeService::kind($user),
            'checks' => ResetCodeService::checksFor($user),
            'signIn' => $this->codes->signInFor($user),
            'layoutRole' => $role,
            'issueUrl' => route($role === 'admin' ? 'admin.users.reset-code' : 'registrar.accounts.reset-code', $user),
            'backUrl' => $request->session()->get(self::backKey($user), route("{$role}.dashboard")),
        ]);
    }

    public function issue(Request $request, User $user)
    {
        $checked = $request->validate(['checks' => ['array'], 'checks.*' => ['string', 'max:40']])['checks'] ?? [];
        $code = $this->codes->issue($request->user(), $user, array_values($checked));
        $role = $this->role($request);
        // A one-time flash value, encrypted: the session store (the sessions table) never holds the
        // code in plain text, and Laravel drops it after the next request even if that request isn't
        // the code page. The code page takes it out at once.
        $request->session()->flash(self::sessionKey($user), Crypt::encryptString($code));

        return redirect()->route($role === 'admin' ? 'admin.users.reset-code.show' : 'registrar.accounts.reset-code.show', $user);
    }

    /** Shows a just-issued code once; afterwards, that it was shown, with a way to issue a new one. */
    public function showIssued(Request $request, User $user)
    {
        $this->codes->assertMayIssueFor($request->user(), $user);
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
                'signIn' => $this->codes->signInFor($user),
                'layoutRole' => $role,
                'backUrl' => $request->session()->get(self::backKey($user), route("{$role}.dashboard")),
                'checkUrl' => route($role === 'admin' ? 'admin.users.reset-code.check' : 'registrar.accounts.reset-code.check', $user),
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
        try {
            $data = $request->validate([
                'login' => ['required', 'string', 'max:255'],
                'code' => ['required', 'string', 'max:20'],
                'password' => ['required', 'confirmed', SecurityPolicy::passwordRule()],
            ], [], __('reset_code.attributes'));

            $this->codes->redeem($data['login'], $data['code'], $data['password'], $request->ip());
        } catch (ValidationException $e) {
            // The code may still work (a refused password doesn't use it up), so it isn't kept in
            // the session as old input.
            $request->request->remove('code');

            throw $e;
        }

        // PAR-7: the sign-in field is filled in with the login just used.
        return redirect()->route('login')->with('status', __('reset_code.done'))->withInput(['email' => $data['login']]);
    }
}
