<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\GradeLevel;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\SubjectOffering;
use Illuminate\Support\Collection;

/**
 * Phase 11a: a school year's classes and teachers, two ways. By class: every curriculum subject
 * with its current teacher (unassigned ones stand out), subjects assigned outside the curriculum,
 * and ended assignments. By teacher: their homeroom classes and class · subject assignments.
 * Read by the Registrar's Teacher Assignment page and the read-only Classes & Teachers page.
 */
class ClassesOverview
{
    public function __construct(private SectionService $sections) {}

    /**
     * @return array{classes: Collection<int, array>, teachers: Collection<int, array>, unassigned: int}
     *
     * With a grade level: that level's classes, and the teachers who teach them.
     */
    public function forYear(AcademicYear $year, ?GradeLevel $level = null): array
    {
        $sections = Section::active()->where('academic_year_id', $year->id)->when($level, fn ($q) => $q->where('grade_level_id', $level->id))
            ->with(['gradeLevel', 'department', 'homeroomTeacher.user', 'teachingAssignments' => fn ($q) => $q->with(['subject', 'teacher.user'])->orderBy('starts_on')])
            ->orderByGradeLevel()->get();
        // The by-teacher list names each assignment's class: point them at the loaded classes.
        $sections->each(fn ($section) => $section->teachingAssignments->each->setRelation('section', $section));
        $offeringsByLevel = SubjectOffering::active()->with('subject')
            ->whereIn('grade_level_id', $sections->pluck('grade_level_id')->filter()->unique())
            ->ordered()->get()->groupBy('grade_level_id');

        $classes = $sections->map(function (Section $section) use ($offeringsByLevel) {
            $expected = $this->sections->expectedSubjects($section, $offeringsByLevel);
            $current = $section->teachingAssignments->whereNull('ended_on')->keyBy('subject_id');
            $rows = $expected->map(fn ($subject) => ['subject' => $subject, 'assignment' => $current->get($subject->id)]);

            return [
                'section' => $section,
                'rows' => $rows,
                'outside' => $current->reject(fn ($a) => $expected->contains('id', $a->subject_id))->values(),
                'ended' => $section->teachingAssignments->whereNotNull('ended_on')->sortByDesc('ended_on')->values(),
                'assigned' => $rows->whereNotNull('assignment')->count(),
                'expected' => $rows->count(),
            ];
        });

        $assignments = $sections->flatMap->teachingAssignments;
        $teacherIds = $assignments->pluck('teacher_id')->merge($sections->pluck('homeroom_teacher_id'))->filter()->unique();
        $teachers = StaffProfile::with('user')
            ->where(fn ($q) => $q->whereIn('id', $teacherIds)->when(! $level, fn ($q) => $q->orWhere(fn ($w) => $w->where('role_type', 'Teacher')->whereIn('status', ['Active', 'Probation']))))
            ->get()->sortBy(fn ($t) => $t->user?->name)->values()
            ->map(fn (StaffProfile $teacher) => [
                'teacher' => $teacher,
                'homerooms' => $sections->where('homeroom_teacher_id', $teacher->id)->values(),
                'current' => $assignments->where('teacher_id', $teacher->id)->whereNull('ended_on')->values(),
                'ended' => $assignments->where('teacher_id', $teacher->id)->whereNotNull('ended_on')->values(),
            ]);

        return [
            'classes' => $classes,
            'teachers' => $teachers,
            'unassigned' => $classes->sum(fn ($c) => $c['expected'] - $c['assigned']),
        ];
    }

    /**
     * The curriculum subjects per class, for the assign form's subject list (class id => [id, name]).
     *
     * @return array<int, list<array{id: int, name: string}>>
     */
    public function subjectsByClass(Collection $classes): array
    {
        return $classes->mapWithKeys(fn ($c) => [$c['section']->id => $c['rows']->map(fn ($r) => [
            'id' => $r['subject']->id, 'name' => $r['subject']->name, 'teacher' => $r['assignment']?->teacher?->user?->name,
        ])->values()->all()])->all();
    }

    /** @return Collection<int, AcademicYear> */
    public function years(): Collection
    {
        return AcademicYear::orderByDesc('year_label')->get();
    }

    public function year(?int $id): ?AcademicYear
    {
        $years = $this->years();

        return $years->firstWhere('id', $id) ?? $years->firstWhere('is_active', true) ?? $years->first();
    }
}
