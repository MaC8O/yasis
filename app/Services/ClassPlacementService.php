<?php

namespace App\Services;

use App\Exceptions\AccountChangeRefused;
use App\Models\Enrollment;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Class placement (C6, school answers 3): the Registrar moves students between classes of the same
 * grade and school year. A move only changes the class of the student's Active enrolment for that
 * year (enrollments.section_id); nothing else is created, so every roster query stays as it is, and
 * there is never a grade without a class.
 *
 * A move is allowed only while the student has nothing recorded in their current class that year:
 * no attendance, no marks (gradebook marks, term results or DHSC results) and no SUPW status. With
 * any of those, the move is refused with the reason; a move in the middle of the year with dated
 * records is Future Works. A batch is all or nothing: if one student can't move, nobody moves.
 */
class ClassPlacementService
{
    /** Record kinds that stop a move, in the order they are named. */
    public const BLOCKERS = [
        'attendance' => 'attendance',
        'marks' => 'marks',
        'results' => 'term results',
        'dhsc' => 'DHSC results',
        'supw' => 'SUPW status',
    ];

    public function __construct(private AuditService $audit) {}

    /**
     * What each student has recorded in their class: student id => list of BLOCKERS keys (empty
     * when the student can move). One query per kind for the whole class.
     *
     * @param  Collection<int, int>|array<int>  $studentIds
     * @return array<int, list<string>>
     */
    public function blockersIn(Section $section, Collection|array $studentIds): array
    {
        $ids = collect($studentIds)->map(fn ($id) => (int) $id)->unique()->values();
        $found = array_fill_keys($ids->all(), []);
        if ($ids->isEmpty()) {
            return $found;
        }

        $queries = [
            'attendance' => DB::table('attendance_records')->where('section_id', $section->id),
            'marks' => DB::table('grades')
                ->join('assessments', 'assessments.id', '=', 'grades.assessment_id')
                ->join('assessment_categories', 'assessment_categories.id', '=', 'assessments.category_id')
                ->where('assessment_categories.section_id', $section->id),
            'results' => DB::table('student_results')->where('section_id', $section->id),
            'dhsc' => DB::table('dhsc_results')->where('section_id', $section->id),
            'supw' => DB::table('subject_statuses')->where('section_id', $section->id),
        ];
        foreach ($queries as $kind => $query) {
            $column = $kind === 'marks' ? 'grades.student_id' : 'student_id';
            foreach ($query->whereIn($column, $ids)->distinct()->pluck($column) as $studentId) {
                $found[(int) $studentId][] = $kind;
            }
        }

        return $found;
    }

    /** "attendance and marks" for the page and the refusal. */
    public static function describe(array $kinds): string
    {
        $words = array_map(fn ($k) => self::BLOCKERS[$k], $kinds);

        return count($words) > 1 ? implode(', ', array_slice($words, 0, -1)).' and '.end($words) : ($words[0] ?? '');
    }

    /**
     * Place students who have no class yet in that school year into $section (usability review
     * REG-1/REG-2: Class Placement, the old Sections form, and Register Student all come here or
     * to refusalFor()). Each must be an active student without an Active enrolment in the
     * section's year, of the section's department when both are set; the section must have the
     * seats. All or nothing. Enrollment::create keeps the year-start reactivation hook working.
     *
     * @param  array<int>  $studentIds
     * @return int how many placed
     */
    public function place(User $actor, array $studentIds, Section $section): int
    {
        $studentIds = array_values(array_unique(array_map('intval', $studentIds)));
        if ($studentIds === []) {
            throw ValidationException::withMessages(['student_ids' => 'Select at least one student to place.']);
        }

        return DB::transaction(function () use ($actor, $studentIds, $section) {
            // Students first, then the class: the same order on every path that places students.
            $students = Student::lockForPlacement($studentIds);
            $section = Section::with('department')->whereKey($section->id)->lockForUpdate()->firstOrFail();
            if ($section->isArchived()) {
                throw ValidationException::withMessages(['student_ids' => "{$section->name} is archived. Restore it before placing students."]);
            }

            $problems = []; // one per student: the first that applies
            foreach ($studentIds as $id) {
                $student = $students->get($id);
                if (! $student) {
                    $problems[$id] = 'A selected student no longer exists. Refresh the page and try again.';
                } elseif ($problem = $this->refusalFor($student, $section)) {
                    $problems[$id] = $problem;
                }
            }

            $placed = Enrollment::with('student')->whereIn('student_id', $studentIds)->where('status', 'Active')
                ->whereHas('section', fn ($q) => $q->where('academic_year_id', $section->academic_year_id))->lockForUpdate()->get();
            foreach ($placed as $row) {
                $problems[$row->student_id] ??= "{$row->student->name} is already placed in a class this school year. Use Move on Class Placement instead.";
            }

            // One class at a time: not again in a year they finished, nor while they have a class in a
            // later one. A promoted student has no class left this year, so the page can list them once
            // the next year has begun and isn't activated yet.
            $leavings = app(StudentLeavingService::class);
            $places = Enrollment::with('section.academicYear')->whereIn('student_id', $studentIds)->get()->groupBy('student_id');
            foreach ($students->except(array_keys($problems)) as $student) {
                if ($problem = $leavings->returnProblem($student, $section->academic_year_id)) {
                    $problems[$student->id] = "{$student->name} can't be placed: {$problem}.";
                } elseif ($elsewhere = $leavings->placeElsewhere($places->get($student->id, collect()), $section->academic_year_id)) {
                    $problems[$student->id] = "{$student->name} has a place in {$elsewhere->section->name} ({$elsewhere->section->academicYear->year_label}), so can't be given a second one.";
                }
            }

            $earlier = Enrollment::with('student')->where('section_id', $section->id)->whereIn('student_id', $studentIds)->where('status', '!=', 'Active')->get();
            foreach ($earlier as $row) {
                $problems[$row->student_id] ??= "{$row->student->name} has an earlier {$row->status} enrolment in {$section->name}, so can't be placed there again.";
            }

            $openSeats = $section->capacity - Enrollment::where('section_id', $section->id)->where('status', 'Active')->count();
            if ($problems === [] && count($studentIds) > $openSeats) {
                $problems[] = "Section {$section->name} has only {$openSeats} open seat(s) left.";
            }
            if ($problems !== []) {
                throw ValidationException::withMessages(['student_ids' => array_values(array_unique($problems))]);
            }

            $created = array_map(fn ($id) => Enrollment::create(['student_id' => $id, 'section_id' => $section->id, 'status' => 'Active']), $studentIds);
            // Last, so the audit chain's turn is held as briefly as possible.
            foreach ($created as $enrollment) {
                $this->audit->log($actor, 'Enrolled student into section', 'Enrollment', $enrollment->id);
            }

            return count($studentIds);
        }, AuditService::ATTEMPTS); // a deadlock tries the whole placement again
    }

    /**
     * Why this student can't go into this class, or null. An inactive student never; a student of
     * one department never into another department's class (only when both are set).
     */
    public function refusalFor(Student $student, Section $section): ?string
    {
        if ($student->enrollment_status !== 'Enrolled') {
            return "{$student->name} is not an active student and cannot be placed.";
        }
        if ($student->department_id && $section->department_id && (int) $student->department_id !== (int) $section->department_id) {
            $theirs = $student->department?->name ?? 'another department';
            $class = $section->department?->name ?? 'another department';

            return "{$student->name} is in {$theirs}; {$section->name} is a {$class} class. Choose a {$theirs} class, or change the student's department first.";
        }

        return null;
    }

    /**
     * Move these students into $target. Each must hold an Active enrolment this year in another
     * class of the same grade, with nothing recorded there; the target must have the seats.
     *
     * @param  array<int>  $studentIds
     * @return int how many moved
     */
    public function move(User $actor, array $studentIds, Section $target): int
    {
        $studentIds = array_values(array_unique(array_map('intval', $studentIds)));
        if ($studentIds === []) {
            throw ValidationException::withMessages(['student_ids' => 'Select at least one student to move.']);
        }

        return DB::transaction(function () use ($actor, $studentIds, $target) {
            // A transfer, a promotion or another placement of these students waits its turn.
            $students = Student::lockForPlacement($studentIds);
            // The target row is locked so two moves can't both take its last seats.
            $target = Section::whereKey($target->id)->lockForUpdate()->firstOrFail();
            if ($target->isArchived()) {
                throw new AccountChangeRefused("{$target->name} is archived. Restore it before moving students into it.");
            }
            if (! $target->grade_level_id) {
                throw new AccountChangeRefused("{$target->name} has no grade level, so students can't be moved into it here.");
            }

            $enrollments = Enrollment::with(['student', 'section'])
                ->whereIn('student_id', $studentIds)
                ->where('status', 'Active')
                ->whereHas('section', fn ($q) => $q->where('academic_year_id', $target->academic_year_id))
                ->lockForUpdate()
                ->get()
                ->keyBy('student_id');

            $problems = [];
            foreach ($studentIds as $id) {
                $enrollment = $enrollments->get($id);
                if (! $enrollment) {
                    $problems[] = 'A selected student has no class this school year. Place them from Sections first.';

                    continue;
                }
                $name = $enrollment->student->name;
                if ($students[$id]->enrollment_status !== 'Enrolled') {
                    $problems[] = "{$name} is not an active student and cannot be moved.";
                } elseif ((int) $enrollment->section_id === (int) $target->id) {
                    $problems[] = "{$name} is already in {$target->name}.";
                } elseif ((int) $enrollment->section->grade_level_id !== (int) $target->grade_level_id) {
                    $problems[] = "{$name} is in {$enrollment->section->name}, another grade. A move stays within the same grade.";
                }
            }

            // Records in the current class, checked here inside the lock so a register taken a
            // moment ago still counts.
            foreach ($enrollments->groupBy('section_id') as $sectionEnrollments) {
                $section = $sectionEnrollments->first()->section;
                foreach ($this->blockersIn($section, $sectionEnrollments->pluck('student_id')) as $studentId => $kinds) {
                    if ($kinds !== []) {
                        $name = $sectionEnrollments->firstWhere('student_id', $studentId)->student->name;
                        $problems[] = "{$name} has ".self::describe($kinds)." in {$section->name} this year, so can't be moved.";
                    }
                }
            }

            // An older (withdrawn or completed) enrolment row in the target would clash with the
            // one-row-per-student-and-class rule.
            $earlier = Enrollment::with('student')->where('section_id', $target->id)->whereIn('student_id', $studentIds)->where('status', '!=', 'Active')->get();
            foreach ($earlier as $row) {
                $problems[] = "{$row->student->name} has an earlier {$row->status} enrolment in {$target->name}, so can't be moved there.";
            }

            $openSeats = $target->capacity - Enrollment::where('section_id', $target->id)->where('status', 'Active')->count();
            if ($problems === [] && count($studentIds) > $openSeats) {
                $problems[] = "{$target->name} has only {$openSeats} open seat(s) left; ".count($studentIds).' selected.';
            }

            if ($problems !== []) {
                throw ValidationException::withMessages(['student_ids' => array_values(array_unique($problems))]);
            }

            foreach ($enrollments as $enrollment) {
                $enrollment->update(['section_id' => $target->id]);
            }
            foreach ($enrollments as $enrollment) {
                $from = $enrollment->section; // loaded before the move
                $this->audit->log($actor, 'Moved student to another class', 'Enrollment', $enrollment->id, [
                    'student_id' => $enrollment->student_id,
                    'from' => $from->name,
                    'to' => $target->name,
                ]);
            }

            return $enrollments->count();
        }, AuditService::ATTEMPTS);
    }
}
