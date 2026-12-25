<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\Assessment;
use App\Models\AttendanceRecord;
use App\Models\GradeLevel;
use App\Models\LessonPlan;
use App\Models\PromotionBatch;
use App\Models\ReportAcknowledgement;
use App\Models\Section;
use App\Models\StatementOfMarks;
use App\Models\StudentResult;
use App\Models\Subject;
use App\Models\SubjectOffering;
use App\Models\SubjectStatus;
use App\Models\TeachingAssignment;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Registrar-owned classes (§7.5, phase 11a): a class is a grade level plus a letter in a school
 * year, and its name is built from them ("Grade 10-A"). Create, edit, archive and a guarded
 * delete, and copying last year's classes. Every change is written together with its audit row
 * in one transaction.
 */
class SectionService
{
    public function __construct(protected AuditService $audit) {}

    /**
     * @param  array{academic_year_id:int, grade_level_id:int, letter:string, department_id:int, homeroom_teacher_id?:?int, capacity:int}  $data
     */
    public function create(array $data, User $actor): Section
    {
        $level = GradeLevel::findOrFail($data['grade_level_id']);
        $letter = strtoupper(trim($data['letter']));
        $this->refuseDuplicate((int) $data['academic_year_id'], $level, $letter);

        return $this->catchDuplicate(fn () => DB::transaction(function () use ($data, $level, $letter, $actor) {
            $section = Section::create([
                'academic_year_id' => $data['academic_year_id'],
                'grade_level_id' => $level->id,
                'letter' => $letter,
                'name' => Section::buildName($level->name, $letter),
                'department_id' => $data['department_id'],
                'homeroom_teacher_id' => $data['homeroom_teacher_id'] ?? null,
                'capacity' => $data['capacity'],
                'home_room' => isset($data['home_room']) ? trim($data['home_room']) : null,
            ]);
            $this->audit->log($actor, 'Created section', 'Section', $section->id, [
                'name' => $section->name, 'grade_level' => $level->code, 'school_year' => $section->academicYear?->year_label,
            ]);

            return $section;
        }), $level, $letter);
    }

    /**
     * Edit a class: letter, homeroom teacher, capacity and department, and its grade level while
     * no student has been enrolled in it (curriculum, grading and fees all follow the level).
     */
    public function update(Section $section, array $data, User $actor): Section
    {
        $levelId = array_key_exists('grade_level_id', $data) ? ((int) $data['grade_level_id'] ?: null) : $section->grade_level_id;
        if ($levelId === null && $section->grade_level_id !== null) {
            throw ValidationException::withMessages(['grade_level_id' => 'Choose the grade level for this class.']);
        }
        $letter = array_key_exists('letter', $data) ? strtoupper(trim((string) $data['letter'])) : $section->letter;

        if ($levelId !== $section->grade_level_id && $section->grade_level_id !== null && $section->enrollments()->exists()) {
            throw ValidationException::withMessages([
                'grade_level_id' => "{$section->name} has students enrolled, so its grade level can't be changed: curriculum, grading and fees all follow it. Create a class at the other level instead.",
            ]);
        }
        $level = $levelId ? GradeLevel::findOrFail($levelId) : null;
        // A class whose old name gave no letter (decision G) keeps its name until a letter is given.
        if ($level && ! $letter && (array_key_exists('letter', $data) || $levelId !== $section->grade_level_id)) {
            throw ValidationException::withMessages(['letter' => 'Give the class a letter (A, B, …).']);
        }
        if (! $letter) {
            $level = null;
        }
        if ($level && ($levelId !== $section->grade_level_id || $letter !== $section->letter)) {
            $this->refuseDuplicate($section->academic_year_id, $level, $letter, $section->id);
        }

        return $this->catchDuplicate(fn () => DB::transaction(function () use ($section, $data, $level, $letter, $actor) {
            $section->fill(array_intersect_key($data, array_flip(['homeroom_teacher_id', 'capacity', 'department_id', 'home_room'])));
            if ($level) {
                $section->fill(['grade_level_id' => $level->id, 'letter' => $letter, 'name' => Section::buildName($level->name, $letter)]);
            }
            $changes = collect($section->getDirty())
                ->map(fn ($to, $field) => ['from' => $section->getOriginal($field), 'to' => $to])
                ->all();
            // Record the level by its code (e.g. "9" → "10"), which is what the rules are keyed by.
            if (isset($changes['grade_level_id'])) {
                $codes = GradeLevel::whereIn('id', array_filter($changes['grade_level_id']))->pluck('code', 'id');
                $changes['grade_level'] = [
                    'from' => $codes[$changes['grade_level_id']['from']] ?? null,
                    'to' => $codes[$changes['grade_level_id']['to']] ?? null,
                ];
                unset($changes['grade_level_id']);
            }
            $section->save();

            $this->audit->log($actor, 'Updated section', 'Section', $section->id, $changes ? ['changes' => $changes] : null);

            return $section;
        }), $level, (string) $letter);
    }

    /** One grade level and letter per school year, archived classes included (restore that one instead). */
    private function refuseDuplicate(int $yearId, GradeLevel $level, string $letter, ?int $exceptId = null): void
    {
        $existing = Section::where('academic_year_id', $yearId)->where('grade_level_id', $level->id)->where('letter', $letter)
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))->first();
        if ($existing) {
            $year = AcademicYear::whereKey($yearId)->value('year_label');
            throw ValidationException::withMessages([
                'letter' => $existing->isArchived()
                    ? "{$existing->name} already exists in {$year}, archived. Restore it instead of creating it again."
                    : "{$existing->name} already exists in {$year}.",
            ]);
        }
    }

    /** A concurrent save that won the unique (year, level, letter) race: say so, don't 500. */
    private function catchDuplicate(callable $write, ?GradeLevel $level, string $letter): Section
    {
        try {
            return $write();
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) === 1062 && $level) {
                throw ValidationException::withMessages(['letter' => Section::buildName($level->name, $letter).' was just created. Refresh and try again.']);
            }
            throw $e;
        }
    }

    /**
     * Warn (never block) when the chosen teacher is already homeroom elsewhere this year.
     */
    public function homeroomWarning(?int $teacherId, int $academicYearId, ?int $exceptSectionId = null): ?string
    {
        if (! $teacherId) {
            return null;
        }

        $others = Section::active()
            ->where('academic_year_id', $academicYearId)
            ->where('homeroom_teacher_id', $teacherId)
            ->when($exceptSectionId, fn ($q) => $q->where('id', '!=', $exceptSectionId))
            ->orderBy('name')->pluck('name');

        if ($others->isEmpty()) {
            return null;
        }

        return 'Note: this teacher is also homeroom teacher for '.$others->implode(', ').'.';
    }

    /**
     * Records that depend on this class. Any of them means it is archived, not deleted.
     *
     * @return list<string> human-readable reasons; empty means the class can be deleted
     */
    public function deleteBlockers(Section $section): array
    {
        $id = $section->id;
        $counts = [
            'student enrolment' => $section->enrollments()->count(),
            'teaching assignment' => TeachingAssignment::where('section_id', $id)->count(),
            'gradebook item' => Assessment::whereHas('category', fn ($q) => $q->where('section_id', $id))->count(),
            'attendance record' => AttendanceRecord::where('section_id', $id)->count(),
            'SUPW word' => SubjectStatus::where('section_id', $id)->count(),
            'lesson plan' => LessonPlan::where('section_id', $id)->count(),
            'timetable' => \App\Models\TimetableVersion::where('section_id', $id)->count(),
            'frozen result' => StudentResult::where('section_id', $id)->count(),
            'Statement of Marks' => StatementOfMarks::where('section_id', $id)->count(),
            'report confirmation' => ReportAcknowledgement::where('section_id', $id)->count(),
            'promotion batch' => PromotionBatch::where('from_section_id', $id)->count()
                + DB::table('promotion_batch_items')->where(fn ($q) => $q->where('to_section_id', $id)->orWhere('kept_section_id', $id))->distinct()->count('promotion_batch_id'),
        ];
        $plural = ['Statement of Marks' => 'Statements of Marks', 'promotion batch' => 'promotion batches'];

        return collect($counts)->filter()->map(fn ($n, $what) => "{$n} ".($n === 1 ? $what : ($plural[$what] ?? $what.'s')))->values()->all();
    }

    public function delete(Section $section, User $actor): void
    {
        if ($reasons = $this->deleteBlockers($section)) {
            throw ValidationException::withMessages([
                'section' => "{$section->name} can't be deleted because it has ".implode(', ', $reasons)
                    .'. Archive it instead to keep its history.',
            ]);
        }

        DB::transaction(function () use ($section, $actor) {
            $id = $section->id;
            $name = $section->name;
            // Empty gradebook categories go with it (FK cascade); anything with content blocks the delete above.
            $section->delete();
            $this->audit->log($actor, 'Deleted section', 'Section', $id, ['name' => $name]);
        });
    }

    /** Archive: hidden from current lists, kept for records, restorable. Not while students are actively enrolled. */
    public function archive(Section $section, User $actor): void
    {
        DB::transaction(function () use ($section, $actor) {
            // Counted with the class locked: a student may be coming back to it at this moment.
            $section = Section::lockForUpdate()->findOrFail($section->id);
            if ($n = $section->enrollments()->where('status', 'Active')->count()) {
                throw ValidationException::withMessages([
                    'section' => "{$section->name} has {$n} student".($n === 1 ? '' : 's').' actively enrolled. Move or withdraw them before archiving it.',
                ]);
            }
            $section->update(['archived_at' => now()]);
            $this->audit->log($actor, 'Archived section', 'Section', $section->id);
        });
    }

    public function restore(Section $section, User $actor): void
    {
        DB::transaction(function () use ($section, $actor) {
            $section->update(['archived_at' => null]);
            $this->audit->log($actor, 'Restored archived section', 'Section', $section->id);
        });
    }

    /** The school year before this one (by its label, "2025-2026" before "2026-2027"). */
    public function previousYear(AcademicYear $year): ?AcademicYear
    {
        return AcademicYear::where('year_label', '<', $year->year_label)->orderByDesc('year_label')->first();
    }

    /**
     * Create this year's classes from the previous year's: same grade level, letter, department and
     * capacity, with no homeroom teacher, students or assignments. Classes that already exist,
     * archived ones and any without a grade level are skipped. All or nothing.
     *
     * @return array{from: string, created: list<string>, skipped: array<string, string>}
     */
    public function copyFromPreviousYear(AcademicYear $year, User $actor): array
    {
        $previous = $this->previousYear($year);
        $source = $previous ? Section::where('academic_year_id', $previous->id)->with('gradeLevel')->orderByGradeLevel()->get() : collect();
        if ($source->isEmpty()) {
            throw ValidationException::withMessages(['copy' => $previous
                ? "{$previous->year_label} has no classes to copy."
                : "There is no school year before {$year->year_label} to copy classes from."]);
        }

        $created = [];
        $skipped = [];
        DB::transaction(function () use ($source, $year, $actor, &$created, &$skipped) {
            foreach ($source as $section) {
                if ($section->isArchived()) {
                    $skipped[$section->name] = 'archived';
                } elseif (! $section->gradeLevel || ! $section->letter) {
                    $skipped[$section->name] = 'no grade level and letter';
                } elseif ($section->gradeLevel->archived_at) {
                    $skipped[$section->name] = 'its grade level is archived';
                } elseif (Section::where('academic_year_id', $year->id)->where('grade_level_id', $section->grade_level_id)->where('letter', $section->letter)->exists()) {
                    $skipped[$section->name] = 'already exists';
                } else {
                    $created[] = $this->create([
                        'academic_year_id' => $year->id, 'grade_level_id' => $section->grade_level_id, 'letter' => $section->letter,
                        'department_id' => $section->department_id, 'capacity' => $section->capacity,
                    ], $actor)->name;
                }
            }
        });

        return ['from' => $previous->year_label, 'created' => $created, 'skipped' => $skipped];
    }

    /**
     * The department a new class at this level would most likely belong to: the one this level's
     * most recent class uses. Grade level and department stay independent; this only pre-fills.
     *
     * @return array<int, int> grade_level_id => department_id
     */
    public function departmentsByLevel(): array
    {
        return Section::whereNotNull('grade_level_id')->orderBy('id')->pluck('department_id', 'grade_level_id')->all();
    }

    /**
     * Subjects a section is expected to have a teacher for: its grade level's active curriculum,
     * in report-card order (every elective-slot subject included, since different students take
     * different ones). A section without a grade level expects nothing until one is set.
     *
     * @param  Collection<int, Collection<int, SubjectOffering>>|null  $offeringsByLevel  preloaded active offerings keyed by grade_level_id
     * @return Collection<int, Subject>
     */
    public function expectedSubjects(Section $section, ?Collection $offeringsByLevel = null): Collection
    {
        if (! $section->grade_level_id) {
            return collect();
        }

        $offerings = $offeringsByLevel
            ? $offeringsByLevel->get($section->grade_level_id, collect())
            : SubjectOffering::active()->with('subject')->where('grade_level_id', $section->grade_level_id)->ordered()->get();

        return $offerings->pluck('subject')->filter()->values();
    }
}
