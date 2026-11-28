<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\TeachingAssignment;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Phase 11b: the one place that decides which classes a teacher works in. Every teacher page and
 * every teacher save goes through it.
 *
 * - Teaches: an open assignment in a non-archived class of the current school year that has
 *   started (starts_on ≤ today). A class taught last year, or an assignment that has ended, is out.
 * - Homeroom: the current year's non-archived classes whose homeroom teacher they are.
 * - Attendance: their homeroom classes and the classes they teach.
 * - Reads: what they teach, plus this year's assignments of theirs that have ended (the old
 *   teacher keeps read access to the class and subject's gradebook; nothing is saveable).
 *
 * Admin, Principal, VP and Registrar access is not decided here.
 */
class TeacherScope
{
    private ?AcademicYear $year = null;

    private bool $yearLoaded = false;

    /** @var array<string, Collection> */
    private array $cache = [];

    public function currentYear(): ?AcademicYear
    {
        if (! $this->yearLoaded) {
            $this->year = AcademicYear::where('is_active', true)->first();
            $this->yearLoaded = true;
        }

        return $this->year;
    }

    private function id(StaffProfile|User|int|null $teacher): int
    {
        return match (true) {
            $teacher instanceof StaffProfile, $teacher instanceof User => (int) $teacher->id, // a staff profile's id is its user's id
            default => (int) $teacher,
        };
    }

    /** The current year's non-archived classes. */
    private function inCurrentYear(): \Closure
    {
        $yearId = $this->currentYear()?->id ?? 0;

        return fn ($q) => $q->where('academic_year_id', $yearId)->whereNull('archived_at');
    }

    /** @return Collection<int, TeachingAssignment> open, started assignments in the current year, with section and subject */
    public function assignments(StaffProfile|User|int|null $teacher): Collection
    {
        $id = $this->id($teacher);

        return $this->cache["assignments:{$id}"] ??= TeachingAssignment::current()->where('teacher_id', $id)
            ->where('starts_on', '<=', today()->toDateString())
            ->whereHas('section', $this->inCurrentYear())
            ->with(['section.department', 'section.gradeLevel', 'subject'])->get()
            ->sortBy(fn ($a) => [$a->section->name, $a->subject->name])->values();
    }

    /**
     * This year's assignments of theirs that have ended and that they no longer teach: read-only.
     *
     * @return Collection<int, TeachingAssignment>
     */
    public function earlierAssignments(StaffProfile|User|int|null $teacher): Collection
    {
        $id = $this->id($teacher);
        $current = $this->assignments($id);

        return $this->cache["earlier:{$id}"] ??= TeachingAssignment::ended()->where('teacher_id', $id)
            ->whereHas('section', $this->inCurrentYear())
            ->with(['section', 'subject'])->orderByDesc('ended_on')->get()
            ->reject(fn ($a) => $current->contains(fn ($c) => $c->section_id === $a->section_id && $c->subject_id === $a->subject_id))
            ->unique(fn ($a) => $a->section_id.':'.$a->subject_id)
            ->sortBy(fn ($a) => [$a->section->name, $a->subject->name])->values();
    }

    /** @return Collection<int, Section> the current year's classes they are homeroom teacher of */
    public function homerooms(StaffProfile|User|int|null $teacher): Collection
    {
        $id = $this->id($teacher);

        return $this->cache["homerooms:{$id}"] ??= Section::where('homeroom_teacher_id', $id)->where($this->inCurrentYear())
            ->with(['department', 'gradeLevel'])->orderByGradeLevel()->get();
    }

    /** @return Collection<int, Section> every class they work in this year (taught or homeroom), by name */
    public function sections(StaffProfile|User|int|null $teacher): Collection
    {
        return $this->assignments($teacher)->pluck('section')->concat($this->homerooms($teacher))
            ->unique('id')->sortBy('name')->values();
    }

    public function canTeach(StaffProfile|User|int|null $teacher, int $sectionId, int $subjectId): bool
    {
        return $this->assignments($teacher)->contains(fn ($a) => $a->section_id === $sectionId && $a->subject_id === $subjectId);
    }

    /** Read access to a class and subject's gradebook: they teach it, or taught it earlier this year. */
    public function canRead(StaffProfile|User|int|null $teacher, int $sectionId, int $subjectId): bool
    {
        return $this->canTeach($teacher, $sectionId, $subjectId)
            || $this->earlierAssignments($teacher)->contains(fn ($a) => $a->section_id === $sectionId && $a->subject_id === $subjectId);
    }

    public function isHomeroom(StaffProfile|User|int|null $teacher, int $sectionId): bool
    {
        return $this->homerooms($teacher)->contains('id', $sectionId);
    }

    /** Daily attendance: their homeroom classes and the classes they teach this year. */
    public function canTakeAttendance(StaffProfile|User|int|null $teacher, int $sectionId): bool
    {
        return $this->sections($teacher)->contains('id', $sectionId);
    }

    public function assertTeaches(StaffProfile|User|int|null $teacher, int $sectionId, int $subjectId): void
    {
        abort_unless($this->canTeach($teacher, $sectionId, $subjectId), 403, 'You are not assigned to this class and subject this school year.');
    }

    public function assertHomeroom(StaffProfile|User|int|null $teacher, int $sectionId): void
    {
        abort_unless($this->isHomeroom($teacher, $sectionId), 403, 'Only the class teacher of this class, this school year, can do this.');
    }

    public function assertCanTakeAttendance(StaffProfile|User|int|null $teacher, int $sectionId): void
    {
        abort_unless($this->canTakeAttendance($teacher, $sectionId), 403, 'You can only take attendance for your classes this school year.');
    }
}
