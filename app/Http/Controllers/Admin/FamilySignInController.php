<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\AccountChangeRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\Registrar\StoreStudentLoginRequest;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\User;
use App\Services\AuditService;
use App\Services\GuardianLoginService;
use App\Services\ResetCodeService;
use App\Services\StudentOverview;
use App\Services\UserAccountService;
use App\Services\UserProvisioningService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Admin → Users → Student and parent sign-ins. A student or guardian account always belongs to a
 * record: the Admin finds the record and uses the Registrar's own actions (a student gets an
 * activated account and a temporary password; a guardian a phone or e-mail login and a reset
 * code). There is no free-typed student or guardian account. Records themselves are the
 * Registrar's: with no record yet, the page says to ask the Registrar.
 *
 * Also lists student and guardian accounts with no record behind them (made before this rule), to
 * link to a record or deactivate. Nothing is changed automatically.
 */
class FamilySignInController extends Controller
{
    public function __construct(private UserProvisioningService $provisioning) {}

    public static function unlinkedAccounts()
    {
        return User::with('roles')
            ->where(fn ($q) => $q->where(fn ($s) => $s->role('student')->whereDoesntHave('student'))
                ->orWhere(fn ($g) => $g->role('guardian')->whereDoesntHave('guardian')))
            ->orderBy('name')->get();
    }

    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $students = $guardians = collect();
        if (mb_strlen($q) >= 2) {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';
            $students = Student::select(StudentOverview::COLUMNS)->with('user')->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('student_id_number', 'like', $like))
                ->orderBy('name')->limit(20)->get();
            $guardians = Guardian::with(['user', 'students' => StudentOverview::columns()])->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('phone', 'like', $like)
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like)))
                ->orderBy('name')->limit(20)->get();
        }

        return view('admin.users.family', [
            'q' => $q,
            'students' => $students,
            'guardians' => $guardians,
            'unlinked' => self::unlinkedAccounts(),
        ]);
    }

    /** The Registrar's "Create sign-in" for a student record. */
    public function storeStudent(StoreStudentLoginRequest $request, string $student, UserAccountService $accounts)
    {
        $student = Student::findBasic($student);
        [$user, $temporary] = DB::transaction(function () use ($request, $student, $accounts) {
            $user = $this->provisioning->provisionStudentLogin($student, $request->validated('email'), $request->user());

            return [$user, $accounts->activate($request->user(), $user)];
        });

        return response()
            ->view('accounts.activated', [
                'account' => $user->fresh(),
                'temporaryPassword' => $temporary,
                'layoutRole' => 'admin',
                'backUrl' => route('admin.users.family', ['q' => $student->student_id_number]),
            ])
            ->header('Cache-Control', 'no-store, private, max-age=0')
            ->header('Pragma', 'no-cache');
    }

    /** The Registrar's "Give a login" for a guardian record: phone or e-mail, then a reset code. */
    public function storeGuardian(Request $request, Guardian $guardian, GuardianLoginService $logins)
    {
        $data = $request->validate([
            'login_phone' => ['nullable', 'string', 'max:30'],
            'login_email' => ['nullable', 'email', 'max:255'],
        ]);
        $code = $logins->enable($request->user(), $guardian, $data['login_phone'] ?? null, $data['login_email'] ?? null);
        $account = $guardian->fresh('user')->user;

        return response()
            ->view('accounts.reset-code', [
                'account' => $account,
                'code' => $code,
                'signIn' => app(ResetCodeService::class)->signInFor($account),
                'layoutRole' => 'admin',
                'backUrl' => route('admin.users.family', ['q' => $guardian->displayName()]),
                'checkUrl' => route('admin.users.reset-code.check', $account),
            ])
            ->header('Cache-Control', 'no-store, private, max-age=0')
            ->header('Pragma', 'no-cache');
    }

    /** Link an unlinked student or guardian account to a record that has no sign-in yet. */
    public function link(Request $request, User $user, AuditService $audit)
    {
        $data = $request->validate(['record' => ['required', 'string', 'max:50']]);
        $record = trim($data['record']);

        DB::transaction(function () use ($user, $record, $request, $audit) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($user->hasRole('student')) {
                if ($user->student()->exists()) {
                    throw new AccountChangeRefused("{$user->name}'s account is already linked to a student record.");
                }
                $student = Student::whereRaw('UPPER(student_id_number) = ?', [mb_strtoupper($record)])->lockForUpdate()->first();
                if (! $student) {
                    throw ValidationException::withMessages(['record' => "No student has the ID {$record}."]);
                }
                if ($student->user_id) {
                    throw ValidationException::withMessages(['record' => "{$student->name} ({$student->student_id_number}) already has a sign-in."]);
                }
                $student->update(['user_id' => $user->id]);
                $audit->log($request->user(), 'Linked account to student record', 'Student', $student->id, ['user_id' => $user->id]);
            } elseif ($user->hasRole('guardian')) {
                if ($user->guardian()->exists()) {
                    throw new AccountChangeRefused("{$user->name}'s account is already linked to a guardian record.");
                }
                $id = (int) preg_replace('/^G-?/i', '', $record);
                $guardian = $id > 0 ? Guardian::whereKey($id)->lockForUpdate()->first() : null;
                if (! $guardian) {
                    throw ValidationException::withMessages(['record' => "No guardian record G-{$id}. Use the number shown on the guardian's page (G-…)."]);
                }
                if ($guardian->user_id) {
                    throw ValidationException::withMessages(['record' => "{$guardian->displayName()} (G-{$guardian->id}) already has a sign-in."]);
                }
                $guardian->update(['user_id' => $user->id]);
                $audit->log($request->user(), 'Linked account to guardian record', 'Guardian', $guardian->id, ['user_id' => $user->id]);
            } else {
                throw new AccountChangeRefused("{$user->name} is not a student or guardian account.");
            }
        });

        return redirect()->route('admin.users.family')->with('status', "{$user->name}'s account is now linked to the record.");
    }
}
