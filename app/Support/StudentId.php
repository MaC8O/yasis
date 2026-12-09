<?php

namespace App\Support;

use App\Exceptions\ActionRefused;
use App\Models\IssuedStudentId;
use App\Models\Student;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Student IDs (C5, 9 December 2026): issued once, never reused. An ID is stored as written (only
 * surrounding spaces dropped) and compared on a normalised key, trimmed and in capitals, so "a050"
 * and "A050" are the same ID. The school's IDs are a letter and 3 digits (A050); another form is
 * saved with a warning, not refused.
 *
 * Every student record goes through {@see claim()} when it is created or its ID changes (the
 * Student model's events), so all the ways a student is added share one rule: the Registrar's
 * form, the Principal's assisted registration, the student list import, an online application
 * and the seeders.
 */
class StudentId
{
    /** What erasure writes in place of the ID (RetentionService). Never issued. */
    public const ERASED_PREFIX = 'ERASED-';

    public static function normalize(?string $id): string
    {
        return mb_strtoupper(trim((string) $id));
    }

    public static function isStandard(string $id): bool
    {
        return preg_match('/^[A-Z]\d{3}$/', self::normalize($id)) === 1;
    }

    public static function isErased(string $id): bool
    {
        return str_starts_with(self::normalize($id), self::ERASED_PREFIX);
    }

    /** Shown after saving an ID in another form. */
    public static function formatWarning(string $id): ?string
    {
        $id = trim($id);

        return $id === '' || self::isStandard($id) || self::isErased($id) ? null
            : "Student ID {$id} isn't in the school's usual form, a letter and 3 digits (like A050). It was saved as typed; check it is right.";
    }

    public static function isIssued(string $id): bool
    {
        return IssuedStudentId::where('key', self::normalize($id))->exists();
    }

    /** Why this ID can't be given to a new student, or null when it can. */
    public static function refusal(string $id): ?string
    {
        $id = trim($id);

        return match (true) {
            $id === '' => 'Enter the student ID.',
            mb_strlen($id) > 30 => 'A student ID has at most 30 characters.',
            self::isErased($id) => 'IDs starting with '.self::ERASED_PREFIX.' are kept for erased records. Choose another ID.',
            self::isIssued($id) => self::issuedMessage($id),
            default => null,
        };
    }

    private static function issuedMessage(string $id): string
    {
        return "Student ID {$id} was already issued. An ID is never given again, even after the student leaves or the record is erased.";
    }

    /** The validation rule for a form's student ID field. */
    public static function rule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if ($reason = self::refusal((string) $value)) {
                $fail($reason);
            }
        };
    }

    /**
     * Reserve the ID before the student row is written (the unique key decides between two people
     * saving the same ID at once). Inside the caller's transaction a failed save gives it back;
     * outside one the ID simply stays reserved, unused.
     */
    public static function claim(string $id, ?Student $holder = null): IssuedStudentId
    {
        $id = trim($id);
        if ($reason = self::refusal($id)) {
            throw new ActionRefused($reason);
        }

        try {
            return IssuedStudentId::create(['key' => self::normalize($id), 'student_id_number' => $id, 'student_id' => $holder?->id]);
        } catch (UniqueConstraintViolationException) {
            throw new ActionRefused(self::issuedMessage($id));
        }
    }
}
