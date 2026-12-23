<?php

namespace App\Support;

use App\Models\IssuedStudentId;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Finds the account for what someone typed in the sign-in field: an e-mail address first; then a
 * student ID (C5), which finds only that student's own account; otherwise a phone number
 * (normalised). The student ID comes before the phone because "A050" would otherwise be read as
 * the phone digits 050. An ID or a phone number finds only guardian and student accounts, so
 * staff sign in by e-mail only.
 */
class LoginLookup
{
    public static function find(string $identifier): ?User
    {
        $identifier = trim($identifier);
        if ($identifier === '') {
            return null;
        }

        if (str_contains($identifier, '@')) {
            return User::whereRaw('LOWER(email) = ?', [mb_strtolower($identifier)])->first();
        }

        if ($student = self::findByStudentId($identifier)) {
            return $student;
        }

        $phone = PhoneNumber::normalize($identifier);
        if (! $phone) {
            return null;
        }
        $user = User::where('login_phone', $phone)->first();

        return $user && $user->isFamilyAccount() ? $user : null;
    }

    /**
     * The student account of the student who holds this ID today. An ID kept reserved after erasure
     * or a change of ID finds nobody.
     */
    public static function findByStudentId(string $identifier): ?User
    {
        $key = StudentId::normalize($identifier);
        if ($key === '' || StudentId::isErased($key)) {
            return null;
        }
        $student = IssuedStudentId::with(['student' => Student::basic(), 'student.user'])->where('key', $key)->first()?->student;
        if (! $student || StudentId::normalize($student->student_id_number) !== $key) {
            return null;
        }
        $user = $student->user;

        return $user && $user->hasRole('student') && $user->isFamilyAccount() ? $user : null;
    }

    /**
     * Lift the per-login sign-in limit for this account's e-mail, phone login and student ID (QA
     * finding 1, C5): an Admin unlock or a new password lets the person sign in at once. The per-IP
     * limit is left alone.
     */
    public static function clearThrottle(User $user): void
    {
        foreach (array_filter([$user->email, $user->login_phone, $user->basicStudent()?->student_id_number]) as $identifier) {
            RateLimiter::clear(self::throttleKey('login-id', $identifier));
        }
    }

    /**
     * A stable key for rate limits on this identifier, whether or not an account has it. Anything with
     * a letter (but no @) is keyed as a student ID, so "A050" and "B050" don't share the phone key 050.
     */
    public static function throttleKey(string $prefix, string $identifier): string
    {
        $identifier = trim($identifier);
        $normal = match (true) {
            str_contains($identifier, '@') => mb_strtolower($identifier),
            preg_match('/\p{L}/u', $identifier) === 1 => 'id:'.StudentId::normalize($identifier),
            default => PhoneNumber::normalize($identifier) ?? mb_strtolower($identifier),
        };

        return $prefix.':'.sha1($normal);
    }
}
