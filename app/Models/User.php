<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    protected $guard_name = 'web';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'login_phone',
        'password',
        'status',
        'must_reset_password',
        'photo_path',
        'date_of_birth',
        'gender',
        'phone',
        'address',
        'failed_login_attempts',
        'locked_until',
        'last_login_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'must_reset_password' => 'boolean',
            'date_of_birth' => 'date',
            'locked_until' => 'datetime',
            'last_login_at' => 'datetime',
            'password_set_at' => 'datetime',
        ];
    }

    /**
     * Keep password_set_at honest without every caller remembering it: saving a password on an
     * account that is (or becomes) Active means a person now knows it — they chose it, or were
     * handed it. Pending and Inactive saves are skipped because those are the random placeholders
     * written at creation and at erasure. Callers that set a known password on an Inactive account
     * (a completed reset link, the Admin's Set password) stamp the column themselves.
     */
    protected static function booted(): void
    {
        static::saving(function (User $user) {
            if ($user->isDirty('password') && ! $user->isDirty('password_set_at')
                && ! in_array($user->status, ['Pending', 'Inactive'], true)) {
                $user->password_set_at = now();
            }
        });
    }

    /** Erased under a data-erasure request (Admin Delete fallback or a retention action). */
    public function isErased(): bool
    {
        return str_ends_with((string) $this->email, '@deleted.yasis.edu')
            || str_ends_with((string) $this->email, '@retention.invalid');
    }

    /** A login account at all: HR staff records created without portal access hold no role. */
    public function hasPortalAccess(): bool
    {
        return $this->roles->isNotEmpty();
    }

    /** Has anyone ever been given a working password for this account? */
    public function hasKnownPassword(): bool
    {
        return $this->password_set_at !== null;
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }

    /** Roles whose accounts may sign in by phone or student ID (never staff); the Registrar issues their reset codes. */
    public const FAMILY_ROLES = ['guardian', 'student'];

    /** A guardian or student account only: no staff role at all. */
    public function isFamilyAccount(): bool
    {
        $roles = $this->getRoleNames();

        return $roles->isNotEmpty() && $roles->diff(self::FAMILY_ROLES)->isEmpty();
    }

    /** How this account signs in, for the pages: student ID, e-mail, phone, or none. */
    public function loginLabel(): string
    {
        $studentId = $this->hasRole('student') ? $this->basicStudent()?->student_id_number : null;

        return collect([$studentId ? 'student ID '.$studentId : null, $this->email, $this->login_phone ? 'phone '.$this->login_phone : null])
            ->filter()->implode(' · ') ?: 'No sign-in yet';
    }

    public function resetCodes()
    {
        return $this->hasMany(PasswordResetCode::class);
    }

    public function staffProfile()
    {
        return $this->hasOne(StaffProfile::class, 'id', 'id');
    }

    public function guardian()
    {
        return $this->hasOne(Guardian::class);
    }

    public function student()
    {
        return $this->hasOne(Student::class);
    }

    private ?Student $basicStudent = null;

    /** This account's student for its sign-in label, code and photo: the one already loaded, or only Student::BASIC. */
    public function basicStudent(): ?Student
    {
        return $this->relationLoaded('student') ? $this->student
            : $this->basicStudent ??= $this->student()->select(Student::BASIC)->first();
    }

    /** C9: a student account has no picture of its own: it shows the student's private photo. */
    public function isStudentAccount(): bool
    {
        return $this->hasRole('student');
    }

    /**
     * The picture for this account, or null for initials. A student account uses the student's
     * private photo (served with an access check); other accounts keep their account photo.
     */
    public function avatarUrl(): ?string
    {
        if ($this->isStudentAccount()) {
            $student = $this->basicStudent();

            return $student?->photo_path
                ? route('students.photo', ['student' => $student, 'v' => substr(sha1($student->photo_path), 0, 12)])
                : null;
        }

        return $this->photo_path ? \Illuminate\Support\Facades\Storage::url($this->photo_path) : null;
    }

    public function auditLogs()
    {
        return $this->hasMany(AuditLog::class);
    }
}
