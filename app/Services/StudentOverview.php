<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\ResultFreeze;
use App\Models\Student;
use App\Models\Term;
use App\Services\Behavior\BehaviorStanding;
use App\Support\TimeAway;
use Illuminate\Support\Collection;

/**
 * The Admin's read-only student overview (Admin review, December 2026). The figures come from the
 * services behind the other pages, so they agree with them.
 *
 * Religion, ethnicity, NRC, blood type, baptism date, fees and unreleased results are never read:
 * the student is loaded with COLUMNS only (so never through route model binding, which reads every
 * column). A report card opens only when its term and every earlier term of that school year are
 * released and locked, because a card prints the earlier terms' marks too and unlocked marks can
 * still change. "Days absent" counts as attendance: for a locked term it is the stored figure, as on
 * the family pages, and nothing else of an unreleased result is read.
 */
class StudentOverview
{
    /** Everything the Admin's pages read from a student record. */
    public const COLUMNS = ['id', 'user_id', 'student_id_number', 'name', 'photo_path', 'department_id', 'admission_date', 'enrollment_status'];

    public function __construct(private FamilyAttendanceService $attendance, private BehaviorStanding $behavior) {}

    /** For eager loading students inside another query: ->with(['student' => StudentOverview::columns()]). */
    public static function columns(): \Closure
    {
        return fn ($query) => $query->select(array_map(fn ($c) => 'students.'.$c, self::COLUMNS));
    }

    public function find(int $id): Student
    {
        return Student::query()->select(self::COLUMNS)->findOrFail($id);
    }

    public function for(Student $student): array
    {
        $student->load([
            'department:id,name',
            'user:id,name,email,login_phone,status,last_login_at',
            'user.roles',
            'guardians' => fn ($q) => $q->select('guardians.id', 'guardians.user_id', 'guardians.name', 'guardians.relationship')
                ->orderByDesc('student_guardian.is_primary')->orderBy('guardians.id'),
            'guardians.user:id,name,status',
        ]);
        // The sign-in label reads the student ID: from this record, not loaded again in full.
        $student->user?->setRelation('student', $student);

        return [
            'student' => $student,
            'attendance' => $this->attendance->forStudent($student),
            'behavior' => $this->behavior->summary($student),
            'reportCards' => $this->reportCards($student),
        ] + $this->classes($student);
    }

    /** @return array{current: Collection, upcoming: Collection, past: Collection} enrolments, newest school year first */
    private function classes(Student $student): array
    {
        $active = AcademicYear::where('is_active', true)->first();
        $away = TimeAway::forStudents([$student->id]);
        $rows = Enrollment::where('student_id', $student->id)
            ->with(['section.academicYear', 'section.homeroomTeacher:id', 'section.homeroomTeacher.user:id,name'])->orderByDesc('id')->get()
            ->filter(fn ($e) => $e->section)
            ->each(fn ($e) => $e->setAttribute('left_on', $e->status === 'Left' ? $away->lastDay($student->id) : null))
            ->sortByDesc(fn ($e) => $e->section->academicYear?->year_label, SORT_STRING)->values();
        $isCurrent = fn ($e) => $active && $e->section->academic_year_id === $active->id && $e->status !== 'Withdrawn';
        $isLater = fn ($e) => $active && $e->section->academicYear?->year_label > $active->year_label && $e->status !== 'Withdrawn';

        return [
            'current' => $rows->filter($isCurrent)->values(),
            'upcoming' => $rows->filter($isLater)->values(),
            'past' => $rows->reject(fn ($e) => $isCurrent($e) || $isLater($e))->values(),
        ];
    }

    /**
     * The released terms of every school year the student had a class in, newest year first, each with a
     * state for its card:
     * - open: this term and every earlier one of the year are released and locked;
     * - provisional: all are released, but one isn't locked, so its marks can still change;
     * - held: an earlier term isn't released.
     *
     * Locked means frozen, as everywhere else: a locked term without a freeze is worked out live. A
     * reopened term stays locked and keeps its freeze.
     *
     * @return Collection<int, array{term: Term, state: string}>
     */
    public function reportCards(Student $student): Collection
    {
        $yearIds = Enrollment::where('student_id', $student->id)->where('enrollments.status', '!=', 'Withdrawn')
            ->join('sections', 'sections.id', '=', 'enrollments.section_id')->distinct()->pluck('sections.academic_year_id');
        $cards = collect();
        $away = TimeAway::forStudents([$student->id]); // no card for a term they were never in
        $frozen = ResultFreeze::active()->whereNotNull('term_id')->pluck('term_id')->flip();
        $years = Term::with('academicYear')->whereIn('academic_year_id', $yearIds)->orderBy('sequence')->get()
            ->groupBy('academic_year_id')->sortByDesc(fn ($terms) => $terms->first()->academicYear->year_label, SORT_STRING);
        foreach ($years as $terms) {
            $released = $final = true;
            foreach ($terms as $term) {
                $released = $released && $term->results_released;
                $final = $final && $term->is_locked && $frozen->has($term->id);
                if ($term->results_released && ! $away->throughout($student->id, $term->start_date, $term->end_date)) {
                    $cards->push(['term' => $term, 'state' => $released ? ($final ? 'open' : 'provisional') : 'held']);
                }
            }
        }

        return $cards;
    }

    public function canOpenReportCard(Student $student, Term $term): bool
    {
        return $this->reportCards($student)->contains(fn ($row) => $row['state'] === 'open' && $row['term']->id === $term->id);
    }
}
