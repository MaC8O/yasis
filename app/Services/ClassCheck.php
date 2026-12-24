<?php

namespace App\Services;

use App\Exceptions\NotOnList;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\Enrollment;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use App\Support\TimeAway;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Every teacher action on a student goes through here: is it the teacher's class, and is the student
 * in it? TeacherScope answers the first question; this adds the second and records each refused
 * attempt in the audit log, with ids and class names only.
 *
 * Call it before opening a transaction: a refusal inside one would undo its own audit entry.
 */
class ClassCheck
{
    public const NOT_IN_CLASS = 'Refused: student not in the class';

    public const NOT_THEIR_CLASS = "Refused: not the teacher's class";

    public const NOT_THEIR_OWN = "Refused: not the teacher's own entry";

    /** At most this many student ids are listed in one audit entry (the count is always kept). */
    private const LISTED = 100;

    public function __construct(private AuditService $audit) {}

    /**
     * Run a class or owner check that answers 403, and record the attempt when it does.
     *
     * @param  iterable<int|string>  $studentIds
     */
    public function guard(User $user, string $what, Closure $check, ?int $sectionId = null, iterable $studentIds = [], string $action = self::NOT_THEIR_CLASS, array $details = []): mixed
    {
        try {
            return $check();
        } catch (HttpExceptionInterface|AuthorizationException $e) {
            if ($e instanceof AuthorizationException || $e->getStatusCode() === 403) {
                $this->record($user, $action, $what, $sectionId ? Section::whereKey($sectionId)->get() : collect(), $studentIds, $details);
            }
            throw $e;
        }
    }

    /**
     * Refuse the whole save when a student in it isn't on the list the page shows now. Nothing is
     * saved; the page keeps what was typed and the warning names the student.
     *
     * @param  Section|Collection<int, Section>  $sections  the class or classes the list is for
     * @param  array<int|string, string>  $typed  student id => what was typed for them
     * @param  iterable<int>  $onList  the students on the list now
     */
    public function assertOnList(User $user, string $what, Section|Collection $sections, array $typed, iterable $onList, ?CarbonInterface $date = null, bool $single = false, ?string $lesson = null, ?string $to = null): void
    {
        $sections = $sections instanceof Section ? collect([$sections]) : $sections;
        $outside = collect(array_keys($typed))->map(fn ($id) => (int) $id)->diff(collect($onList)->map(fn ($id) => (int) $id))->unique()->values();
        if ($outside->isEmpty()) {
            return;
        }
        $this->record($user, self::NOT_IN_CLASS, $what, $sections, $outside);

        $names = $this->names($sections, $outside);
        // The last school day only for those who left from this class, not for one who moved and left later.
        $away = TimeAway::forStudents(Enrollment::whereIn('section_id', $sections->pluck('id'))->whereIn('student_id', $names->keys())->where('status', 'Left')->pluck('student_id'));
        $current = $lesson ? Enrollment::whereIn('section_id', $sections->pluck('id'))->whereIn('student_id', $names->keys())->where('status', 'Active')->pluck('student_id') : collect();
        $class = $sections->count() === 1 ? $sections->first()->name : 'your classes';
        $lines = $names->map(fn ($name, $id) => match (true) {
            ($last = $away->leftBefore($id, $date ?? today())) !== null => "{$name} left the school. Their last school day was ".Carbon::parse($last)->format('j M Y').'.',
            $current->contains($id) => "{$name} isn't in this {$lesson} lesson.",
            default => "{$name} is no longer in {$class}.",
        })->values();
        if ($others = $outside->count() - $names->count()) {
            // Never named: a student who was never in the class is none of this teacher's business.
            $lines->push($others === 1 ? "1 student in this save isn't in {$class}." : "{$others} students in this save aren't in {$class}.");
        }

        throw new NotOnList($lines->implode(' ').' Nothing was saved.'.($single
            ? ($names->isEmpty() ? '' : ' What you typed is shown below.')
            : ' Everything else you entered is still on the page: check it and save again.'),
            $names->map(fn ($name, $id) => ['name' => $name, 'typed' => (string) ($typed[$id] ?? '')])->filter(fn ($row) => trim($row['typed']) !== '')->values()->all(), $to);
    }

    /**
     * The names of those of these students who are or were in the classes: a place of any status, a
     * move to another class, or a day in its register.
     *
     * @param  Collection<int, Section>  $sections
     * @param  Collection<int, int>  $studentIds
     * @return Collection<int, string> by student id
     */
    public function names(Collection $sections, Collection $studentIds): Collection
    {
        $ids = $sections->pluck('id');
        $known = Enrollment::whereIn('section_id', $ids)->whereIn('student_id', $studentIds)->pluck('student_id');
        $known = $known->concat(AttendanceRecord::whereIn('section_id', $ids)->whereIn('student_id', $studentIds->diff($known))->distinct()->pluck('student_id'));
        if (($rest = $studentIds->diff($known))->isNotEmpty()) {
            // Class Placement moves the place itself, so the old class is only in the audit log.
            $places = Enrollment::whereIn('student_id', $rest)
                ->whereHas('section', fn ($q) => $q->whereIn('academic_year_id', $sections->pluck('academic_year_id')->unique()))->pluck('student_id', 'id');
            $moved = AuditLog::where('entity_type', 'Enrollment')->whereIn('entity_id', $places->keys())->where('action', 'Moved student to another class')->get(['entity_id', 'details'])
                ->filter(fn ($log) => $sections->contains('name', $log->details['from'] ?? null));
            $known = $known->concat($moved->map(fn ($log) => $places[$log->entity_id]));
        }

        return Student::whereIn('id', $known->unique())->orderBy('name')->pluck('name', 'id');
    }

    /**
     * @param  Collection<int, Section>  $sections
     * @param  iterable<int|string>  $studentIds
     */
    public function record(User $user, string $action, string $what, Collection $sections, iterable $studentIds = [], array $details = []): void
    {
        $ids = collect($studentIds)->map(fn ($id) => (int) $id)->filter()->unique()->values();
        $this->audit->log($user, $action, 'Section', $sections->count() === 1 ? $sections->first()->id : null, array_filter([
            'tried' => $what,
            'class' => $sections->pluck('name')->implode(', '),
            'student_ids' => $ids->take(self::LISTED)->all(),
            'students' => $ids->count(),
        ]) + $details);
    }
}
