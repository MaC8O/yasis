<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\User;
use App\Services\AuditService;
use App\Services\OwnPasswordCheck;
use App\Services\StudentOverview;
use App\Services\UserAccountService;
use App\Services\UserProvisioningService;
use App\Support\LoginLookup;
use App\Support\SecurityPolicy;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class UserManagementController extends Controller
{
    public function __construct(private UserProvisioningService $provisioning) {}

    public function index(Request $request)
    {
        $query = User::query()->with(['roles', 'staffProfile', 'student' => StudentOverview::columns()]);

        if ($search = $request->string('search')->trim()->value()) {
            $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%"));
        }

        if ($role = $request->string('role')->value()) {
            $query->whereHas('roles', fn ($q) => $q->where('name', $role));
        }

        if ($status = $request->string('status')->value()) {
            $query->where('status', $status);
        }

        $users = $query->orderBy('name')->paginate(\App\Support\PerPage::resolve($request))->withQueryString();

        // Master-detail: the panel shows ?selected=<id> (kept in the URL so actions that
        // redirect back() land on the same user), falling back to the first row listed.
        $selected = $request->integer('selected') ? User::find($request->integer('selected')) : null;
        $selected ??= $users->first();

        return view('admin.users.index', [
            'users' => $users,
            'roles' => Role::pluck('name'),
            'filters' => $request->only(['search', 'role', 'status']),
            'panel' => $selected ? $this->panelData($selected) : null,
        ]);
    }

    /** The profile detail panel alone — fetched by the index page when a row is selected. */
    public function panel(User $user)
    {
        return view('admin.users.panel', $this->panelData($user));
    }

    /** "Open full profile": the panel's details on a page of their own, read-only. Edit is separate. */
    public function show(User $user)
    {
        return view('admin.users.show', $this->panelData($user));
    }

    /** Edit User goes back to the user it was opened for: their profile page, or the list with them selected. */
    private function returnUrl(Request $request, User $user): string
    {
        return $request->input('from') === 'profile'
            ? route('admin.users.show', $user)
            : route('admin.users.index', ['selected' => $user->id]);
    }

    /** This school year's homeroom classes only, as on HR's staff page. */
    private static function thisYear(): \Closure
    {
        return fn ($q) => $q->whereHas('academicYear', fn ($y) => $y->where('is_active', true));
    }

    private function panelData(User $user): array
    {
        $user->load([
            'roles',
            'staffProfile.department',
            'staffProfile.homeroomSections' => self::thisYear(),
            // Only the columns the Admin may read (StudentOverview): never religion, NRC and the like.
            'guardian.students' => StudentOverview::columns(),
            'student' => StudentOverview::columns(),
            'student.department',
        ]);
        $user->staffProfile?->loadCount(['teachingAssignments' => fn ($q) => $q->current()]);

        return [
            'profileUser' => $user,
            'actionsBy' => AuditLog::where('user_id', $user->id)->latest('id')->limit(6)->get(),
            'actionsByCount' => AuditLog::where('user_id', $user->id)->count(),
            'accountHistory' => AuditLog::with('user')
                ->where('entity_type', 'User')->where('entity_id', $user->id)
                ->where('user_id', '!=', $user->id)
                ->latest('id')->limit(6)->get(),
            'lockoutThreshold' => SecurityPolicy::lockoutThreshold(),
        ];
    }

    public function create()
    {
        return view('admin.users.create', [
            'roles' => $this->provisioning->staffRoles(),
            'departments' => Department::orderBy('name')->get(),
        ]);
    }

    public function store(StoreUserRequest $request)
    {
        $staffRoles = $this->provisioning->staffRoles();
        $data = $request->validated();

        // With an initial password the account is usable immediately (Active);
        // without one it stays Pending until the emailed setup link is completed.
        $hasInitialPassword = ! empty($data['password']);

        $attributes = [
            'name' => $data['name'],
            'email' => $data['email'],
            'date_of_birth' => $data['date_of_birth'] ?? null,
            'gender' => $data['gender'] ?? null,
            'phone' => $data['phone'] ?? null,
            'address' => $data['address'] ?? null,
        ];

        // Staff only (the request allows nothing else): student and guardian sign-ins come from
        // their record, on the "Student and parent sign-ins" page.
        abort_unless(in_array($data['role'], $staffRoles, true), 422);
        $user = $this->provisioning->provisionStaff($attributes, $data['role'], [
            'staff_id_number' => $data['staff_id_number'],
            'department_id' => $data['department_id'] ?? null,
            'joined_date' => $data['joined_date'],
            'phone' => $data['phone'] ?? null,
        ], $request->user(), $data['password'] ?? null);

        if ($hasInitialPassword) {
            return redirect()->route('admin.users.index')
                ->with('status', "User created and active — {$user->email} can sign in with the password you set.");
        }

        // The setup e-mail was sent by the provisioning service once the account was saved.
        return redirect()->route('admin.users.index')
            ->with('status', \App\Support\MailSetup::configured()
                ? "User created (pending) and a login-setup email was sent to {$user->email}. The account activates when they set their password."
                : "User created (pending). Email isn't set up yet, so no setup link was sent: use “Activate” for a temporary password, or a reset code for a guardian or student.");
    }

    public function edit(Request $request, User $user)
    {
        $current = $user->getRoleNames()->first();

        return view('admin.users.edit', [
            'editUser' => $user->load(['roles', 'staffProfile.department', 'staffProfile.homeroomSections' => self::thisYear(),
                'guardian.students' => StudentOverview::columns(), 'student' => StudentOverview::columns()]),
            'returnUrl' => $this->returnUrl($request, $user),
            'fromProfile' => $request->input('from') === 'profile',
            // A student or guardian account keeps its role; a staff account moves between staff roles.
            'roles' => in_array($current, \App\Services\UserAccountService::FAMILY_ROLES, true) ? [$current] : $this->provisioning->staffRoles(),
        ]);
    }

    public function update(UpdateUserRequest $request, User $user, UserAccountService $accounts)
    {
        $accounts->update($request->user(), $user, $request->validated());

        return redirect()->to($this->returnUrl($request, $user))->with('status', 'User updated.');
    }

    public function deactivate(Request $request, User $user, UserAccountService $accounts)
    {
        $accounts->deactivate($request->user(), $user);

        return back()->with('status', "{$user->name} deactivated. They can no longer sign in.");
    }

    public function reactivate(Request $request, User $user, UserAccountService $accounts)
    {
        $user = $accounts->reactivate($request->user(), $user);

        return back()->with('status', match (true) {
            $user->status !== 'Pending' => "{$user->name} reactivated.",
            $accounts->canEmailLink($user) => "{$user->name} reactivated. They had never set a password, so the account is Pending again and the setup link was e-mailed to {$user->email}.",
            default => "{$user->name} reactivated. They had never set a password, so the account is Pending again. Email isn't set up yet, so no link was sent.",
        });
    }

    /**
     * Activate a Pending account and show its temporary password on this response, once. It is
     * not redirected or flashed, so it is never written into the session, and no-store keeps it
     * out of the browser cache. Refreshing re-sends the POST, which is refused: the account is no
     * longer Pending.
     */
    public function activate(Request $request, User $user, UserAccountService $accounts)
    {
        $temporary = $accounts->activate($request->user(), $user);

        return response()
            ->view('accounts.activated', [
                'account' => $user->fresh(),
                'temporaryPassword' => $temporary,
                'layoutRole' => 'admin',
                'backUrl' => route('admin.users.index', ['selected' => $user->id]),
            ])
            ->header('Cache-Control', 'no-store, private, max-age=0')
            ->header('Pragma', 'no-cache');
    }

    public function resetPassword(Request $request, User $user, AuditService $audit, UserAccountService $accounts)
    {
        // A Pending account has no password yet: this is "Resend invite".
        if ($user->status === 'Pending') {
            $accounts->resendInvite($request->user(), $user);

            return back()->with('status', "Account-setup link re-sent to {$user->email}.");
        }

        // R3: no link without real mail (or without an e-mail): it would land in laravel.log.
        if (! $accounts->canEmailLink($user)) {
            return back()->with('warning', "Email isn't set up yet (or {$user->name} has no e-mail), so no reset link was sent. Use “Reset code” instead.");
        }

        // §3.1/§6.2: force the user through the set-password screen on next login and
        // e-mail a fresh reset link. The password itself is never exposed here.
        $user->forceFill(['must_reset_password' => true])->save();

        Password::sendResetLink(['email' => $user->email]);
        $audit->log($request->user(), 'Reset password / re-sent login', 'User', $user->id);

        return back()->with('status', "Password reset link re-sent to {$user->email}.");
    }

    public function unlock(Request $request, User $user, AuditService $audit)
    {
        $user->forceFill(['failed_login_attempts' => 0, 'locked_until' => null])->save();
        LoginLookup::clearThrottle($user);
        $audit->log($request->user(), 'Unlocked user account', 'User', $user->id);

        return back()->with('status', "{$user->name}'s account unlocked.");
    }

    public function uploadPhoto(Request $request, User $user, AuditService $audit, \App\Services\AvatarService $avatars)
    {
        // C9: a student account shows the student's photo, kept private; it is never uploaded here
        // to the public disk. The Registrar changes it on the student's page.
        if ($user->isStudentAccount()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'photo' => "{$user->name} is a student account: it shows the student's photo. The Registrar changes it on the student's page.",
            ]);
        }

        $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ], [
            'photo.max' => 'The photo may not be larger than 10 MB.',
        ]);

        if ($user->photo_path) {
            Storage::disk('public')->delete($user->photo_path);
        }

        // Center-cropped square, EXIF-rotated, resized to 512px — renders cleanly everywhere.
        $path = $avatars->storeSquare($request->file('photo'));
        $user->update(['photo_path' => $path]);

        $audit->log($request->user(), 'Uploaded user photo', 'User', $user->id);

        return back()->with('status', "Photo updated for {$user->name}.");
    }

    public function deletePhoto(Request $request, User $user, AuditService $audit)
    {
        if ($user->photo_path) {
            Storage::disk('public')->delete($user->photo_path);
            $user->update(['photo_path' => null]);
            $audit->log($request->user(), 'Removed user photo', 'User', $user->id);
        }

        return back()->with('status', "Photo removed for {$user->name}.");
    }

    public function setPassword(Request $request, User $user, AuditService $audit)
    {
        // A Pending account is brought in with Activate (temporary password, forced change), so a
        // password set here would leave it Pending and still unable to sign in.
        if ($user->status === 'Pending') {
            return back()->with('warning', "{$user->name} hasn't finished setting up their account. Use “Activate” to give them a temporary password instead.");
        }

        $data = $request->validate([
            'password' => ['required', 'confirmed', SecurityPolicy::passwordRule()],
        ]);

        // The refusal confirms what the person's password is, so each one is on record (never the
        // password): this form can't be used to guess it unnoticed.
        if (SecurityPolicy::isCurrentPassword($user, $data['password'])) {
            $audit->log($request->user(), 'Refused a new password for user: the same as their current one', 'User', $user->id);
            SecurityPolicy::refuseCurrentPassword($user, $data['password']);
        }

        $user->forceFill([
            'password' => Hash::make($data['password']),
            'password_set_at' => now(),
            'failed_login_attempts' => 0,
            'locked_until' => null,
            'remember_token' => Str::random(60),
        ])->save();

        LoginLookup::clearThrottle($user);
        $audit->log($request->user(), 'Set a new password for user (admin-initiated)', 'User', $user->id);

        return back()->with('status', "New password set for {$user->name}. Share it with them securely — it will not be shown again here.");
    }

    /**
     * "Delete (never used)" or "Erase personal details" (advisor review, 4 December 2026, point 4).
     * An account is truly deleted only when UserAccountService::historyReasons() finds nothing: it
     * never signed in, made no change and has nothing linked to it. That is checked before deleting,
     * not left to the database, because some links cascade and would take history with them.
     * The Admin's own password is asked for first (OwnPasswordCheck).
     * Otherwise its personal details are erased: name, e-mail, phone login, phone, address, date of
     * birth and photo replaced or cleared, password scrambled, status Inactive. Every record that
     * mentions it stays, so the audit trail keeps resolving (§3.8).
     */
    public function destroy(Request $request, User $user, AuditService $audit, UserAccountService $accounts, OwnPasswordCheck $password)
    {
        if ($user->id === $request->user()->id) {
            return back()->with('status', 'You cannot delete or erase your own account. Ask another Admin, or deactivate your account instead.');
        }

        $password->confirm($request, 'erase or delete an account', 'User', $user->id);

        $userId = $user->id;
        $name = $user->name;

        $deleted = DB::transaction(function () use ($user, $request, $audit, $userId, $name, $accounts) {
            $reasons = $accounts->historyReasons($user->fresh());
            if ($reasons === []) {
                try {
                    DB::transaction(function () use ($user, $request, $audit, $userId, $name) {
                        if ($user->photo_path) {
                            Storage::disk('public')->delete($user->photo_path);
                        }
                        $user->delete();
                        $audit->log($request->user(), 'Deleted user', 'User', $userId, ['name' => $name, 'outcome' => 'deleted', 'reason' => 'never used']);
                    });

                    return true;
                } catch (QueryException $e) {
                    // A link the check doesn't know about: keep the account and erase it instead.
                    throw_unless($e->getCode() === '23000', $e);
                    $reasons = ['other records refer to it'];
                }
            }

            $photo = $user->photo_path;
            $user->forceFill([
                'name' => "Erased User #{$userId}",
                'email' => "erased-{$userId}@deleted.yasis.edu",
                'login_phone' => null,
                'phone' => null,
                'address' => null,
                'date_of_birth' => null,
                'photo_path' => null,
                'password' => Hash::make(Str::random(32)),
                'status' => 'Inactive',
                'failed_login_attempts' => 0,
                'locked_until' => null,
                'remember_token' => Str::random(60),
            ])->save();
            if ($photo) {
                Storage::disk('public')->delete($photo);
            }
            $audit->log($request->user(), 'Erased user PII — linked records retained for audit trail', 'User', $userId, ['outcome' => 'anonymized', 'kept_because' => $reasons]);

            return false;
        });

        if ($deleted) {
            return redirect()->route('admin.users.index')->with('status', "{$name}'s account was never used, so it was deleted.");
        }

        return redirect()->route('admin.users.index')
            ->with('status', "{$name}'s personal details were erased and the account deactivated. Its records are kept, because it was used.");
    }
}
