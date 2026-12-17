<?php

namespace App\Services;

use App\Models\Assessment;
use App\Models\Grade;
use App\Models\LessonPlan;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\Subject;
use App\Models\SubjectOffering;
use App\Models\SubjectStatus;
use App\Models\TeachingAssignment;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Who teaches each subject in a class (§6.3 / §12.3, phase 11a). The Registrar manages them.
 * - Only the class's grade level curriculum can be assigned.
 * - One open assignment per class and subject (no co-teaching until the school asks for it).
 * - A change of teacher ends the current assignment today and opens one for the new teacher
 *   from today; the gradebook stays with the class and subject.
 * - Removing deletes an assignment only while nothing was entered during it; otherwise it is
 *   ended today and kept for the record.
 */
class TeachingAssignmentService
{
    public function __construct(protected AuditService $audit) {}

    /** Subject ids the class's grade level teaches (its active curriculum). */
    public function curriculumSubjectIds(Section $section): array
    {
        return $section->grade_level_id
            ? SubjectOffering::active()->where('grade_level_id', $section->grade_level_id)->pluck('subject_id')->map(fn ($id) => (int) $id)->all()
            : [];
    }

    public function assign(int $sectionId, int $subjectId, int $teacherId, User $actor): TeachingAssignment
    {
        $section = Section::with('gradeLevel')->findOrFail($sectionId);
        $subject = Subject::findOrFail($subjectId);
        if ($section->isArchived()) {
            throw ValidationException::withMessages(['section_id' => "{$section->name} is archived. Restore it before assigning teachers."]);
        }
        if (! in_array($subjectId, $this->curriculumSubjectIds($section), true)) {
            $level = $section->gradeLevel?->name ?? 'its grade level';
            throw ValidationException::withMessages([
                'subject_id' => "{$subject->name} isn't in {$level}'s curriculum, so it can't be assigned in {$section->name}.",
            ]);
        }

        $existing = TeachingAssignment::current()->where('section_id', $sectionId)->where('subject_id', $subjectId)->with('teacher.user')->first();
        if ($existing && $existing->teacher_id !== $teacherId) {
            throw ValidationException::withMessages([
                'subject_id' => "{$subject->name} in {$section->name} is already taught by {$existing->teacher?->user?->name}. Change the teacher on that assignment instead.",
            ]);
        }
        if ($existing) {
            return $existing; // identical assignment — idempotent no-op
        }

        // The class and subject's first teacher starts with the school year; a later one (after an
        // ended assignment) from today.
        $hadOne = TeachingAssignment::where('section_id', $sectionId)->where('subject_id', $subjectId)->exists();
        $yearStart = TeachingAssignment::yearStart($sectionId);
        $startsOn = $hadOne ? max(now()->toDateString(), $yearStart) : $yearStart;

        try {
            return DB::transaction(function () use ($section, $subject, $teacherId, $startsOn, $actor) {
                $assignment = TeachingAssignment::create([
                    'section_id' => $section->id, 'subject_id' => $subject->id, 'teacher_id' => $teacherId, 'starts_on' => $startsOn,
                ]);
                $this->checkTimetable($section, $subject->id, $teacherId, $startsOn);
                $this->audit->log($actor, 'Assigned teacher to section/subject', 'TeachingAssignment', $assignment->id, [
                    'section' => $section->name, 'subject' => $subject->name, 'teacher' => $this->teacherName($teacherId), 'starts_on' => $startsOn,
                ]);

                return $assignment;
            });
        } catch (QueryException $e) {
            // A concurrent save won the open-assignment unique index — report it, don't 500.
            if (($e->errorInfo[1] ?? null) === 1062) {
                throw ValidationException::withMessages([
                    'subject_id' => 'This subject was just assigned to a teacher for that class. Refresh and try again.',
                ]);
            }
            throw $e;
        }
    }

    /**
     * A new teacher from today. The current assignment ends today and a new one starts today; an
     * assignment that hasn't started yet (next year's classes) is simply given the new teacher.
     */
    public function changeTeacher(TeachingAssignment $assignment, int $teacherId, User $actor): TeachingAssignment
    {
        $assignment->loadMissing(['section', 'subject']);
        if ($assignment->isEnded()) {
            throw ValidationException::withMessages(['teacher_id' => 'This assignment has ended. Assign the subject again instead.']);
        }
        if ($assignment->section->isArchived()) {
            throw ValidationException::withMessages(['teacher_id' => "{$assignment->section->name} is archived. Restore it before changing its teachers."]);
        }
        if ($assignment->teacher_id === $teacherId) {
            return $assignment;
        }

        $today = now()->toDateString();
        $details = [
            'section' => $assignment->section->name, 'subject' => $assignment->subject->name,
            'teacher' => ['from' => $this->teacherName($assignment->teacher_id), 'to' => $this->teacherName($teacherId)],
        ];

        return DB::transaction(function () use ($assignment, $teacherId, $today, $details, $actor) {
            if ($assignment->starts_on->toDateString() > $today) {
                $assignment->update(['teacher_id' => $teacherId]);
                $this->checkTimetable($assignment->section, $assignment->subject_id, $teacherId, $assignment->starts_on->toDateString());
                $this->audit->log($actor, 'Changed teacher for section/subject', 'TeachingAssignment', $assignment->id, $details + ['from_date' => $assignment->starts_on->toDateString()]);

                return $assignment;
            }

            $assignment->update(['ended_on' => $today]);
            $new = TeachingAssignment::create([
                'section_id' => $assignment->section_id, 'subject_id' => $assignment->subject_id, 'teacher_id' => $teacherId, 'starts_on' => $today,
            ]);
            $this->checkTimetable($assignment->section, $assignment->subject_id, $teacherId, $today);
            $this->audit->log($actor, 'Changed teacher for section/subject', 'TeachingAssignment', $new->id, $details + ['from_date' => $today, 'ended_assignment' => $assignment->id]);

            return $new;
        });
    }

    /**
     * What the teacher entered while this assignment ran: grades they entered, SUPW words they
     * recorded, their lesson plans for the class and subject, and gradebook items added while it
     * was open (items carry no author, so their date counts).
     *
     * @return list<string> human-readable reasons; empty means nothing was entered
     */
    public function enteredDuring(TeachingAssignment $assignment): array
    {
        $from = $assignment->starts_on->copy()->startOfDay();
        $until = $assignment->ended_on?->copy()->endOfDay();
        $inClass = fn ($q) => $q->where('section_id', $assignment->section_id)->where('subject_id', $assignment->subject_id);

        $counts = [
            'grade' => Grade::where('entered_by', $assignment->teacher_id)->whereHas('assessment.category', $inClass)->count(),
            'SUPW word' => SubjectStatus::where('recorded_by', $assignment->teacher_id)->where('section_id', $assignment->section_id)
                ->where('subject_id', $assignment->subject_id)->count(),
            'lesson plan' => LessonPlan::where('teacher_id', $assignment->teacher_id)->where('section_id', $assignment->section_id)
                ->where('subject_id', $assignment->subject_id)->count(),
            'gradebook item' => Assessment::whereHas('category', $inClass)->where('created_at', '>=', $from)
                ->when($until, fn ($q) => $q->where('created_at', '<=', $until))->count(),
        ];

        return collect($counts)->filter()->map(fn ($n, $what) => "{$n} {$what}".($n === 1 ? '' : 's'))->values()->all();
    }

    /**
     * "Remove (never used)" (advisor review, 4 December 2026, point 4): nothing was entered for it, and
     * it was created today or hasn't started yet, so a same-day mistake can be undone. Anything else
     * is history (who taught the class), so it is ended instead, never deleted.
     */
    public function neverUsed(TeachingAssignment $assignment): bool
    {
        if ($assignment->isEnded() || $this->enteredDuring($assignment)) {
            return false;
        }

        return $assignment->created_at?->isToday() || $assignment->starts_on->isAfter(today());
    }

    /**
     * Delete the assignment if it was never used; otherwise end it today and keep it.
     *
     * @return 'deleted'|'ended'
     */
    public function remove(TeachingAssignment $assignment, User $actor): string
    {
        $assignment->loadMissing(['section', 'subject']);
        if ($assignment->isEnded()) {
            throw ValidationException::withMessages(['assignment' => 'This assignment has already ended; it is kept for the record.']);
        }
        $details = ['section' => $assignment->section->name, 'subject' => $assignment->subject->name, 'teacher' => $this->teacherName($assignment->teacher_id)];

        if (! $this->neverUsed($assignment)) {
            $entered = $this->enteredDuring($assignment) ?: ['in effect since '.$assignment->starts_on->format('j M Y')];
            DB::transaction(function () use ($assignment, $details, $entered, $actor) {
                $assignment->update(['ended_on' => now()->toDateString()]);
                $this->audit->log($actor, 'Ended teaching assignment', 'TeachingAssignment', $assignment->id, $details + ['kept_because' => $entered]);
            });

            return 'ended';
        }

        DB::transaction(function () use ($assignment, $details, $actor) {
            $id = $assignment->id;
            $assignment->delete();
            $this->audit->log($actor, 'Removed teaching assignment', 'TeachingAssignment', $id, $details);
        });

        return 'deleted';
    }

    /**
     * Save several subject → teacher choices for one class in one go. A blank teacher removes the
     * subject's assignment (deleted, or ended if anything was entered). All-or-nothing: if any
     * change is refused, nothing is saved.
     *
     * @param  array<int|string, int|string|null>  $teachersBySubject
     * @return array{assigned: int, reassigned: int, removed: int}
     */
    public function bulkSave(Section $section, array $teachersBySubject, User $actor): array
    {
        $counts = ['assigned' => 0, 'reassigned' => 0, 'removed' => 0];

        DB::transaction(function () use ($section, $teachersBySubject, $actor, &$counts) {
            $existing = TeachingAssignment::current()->where('section_id', $section->id)->get()->keyBy('subject_id');

            foreach ($teachersBySubject as $subjectId => $teacherId) {
                $subjectId = (int) $subjectId;
                $teacherId = $teacherId === null || $teacherId === '' ? null : (int) $teacherId;
                $current = $existing->get($subjectId);

                if ($teacherId === null) {
                    if ($current) {
                        $this->remove($current, $actor);
                        $counts['removed']++;
                    }
                } elseif ($current === null) {
                    $this->assign($section->id, $subjectId, $teacherId, $actor);
                    $counts['assigned']++;
                } elseif ($current->teacher_id !== $teacherId) {
                    $this->changeTeacher($current, $teacherId, $actor);
                    $counts['reassigned']++;
                }
            }
        });

        return $counts;
    }

    /**
     * Timetable PR 2: the teacher from the date must not be due in two classes at once in the published
     * timetables. Runs after the change is written, inside its transaction, so a refusal undoes it.
     */
    private function checkTimetable(Section $section, int $subjectId, int $teacherId, string $from): void
    {
        $clashes = app(TimetableClock::class)->assignmentClashes($section, $subjectId, $teacherId, \Illuminate\Support\Carbon::parse($from)->startOfDay());
        if ($clashes) {
            throw ValidationException::withMessages(['teacher_id' => array_merge(
                ["{$this->teacherName($teacherId)} can't take this from ".\Illuminate\Support\Carbon::parse($from)->format('j M Y').': the published timetables would put them in two classes at once.'],
                $clashes,
            )]);
        }
    }

    private function teacherName(int $teacherId): ?string
    {
        return StaffProfile::with('user')->find($teacherId)?->user?->name;
    }
}
