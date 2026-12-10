<?php

namespace App\Services;

use App\Exceptions\ActionRefused;
use App\Models\AcademicYear;
use App\Models\DhscResult;
use App\Models\DhscResultSubject;
use App\Models\Enrollment;
use App\Models\GradingScheme;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentTrack;
use App\Models\SubjectOffering;
use App\Models\User;
use App\Services\Results\SchemeRules;
use App\Services\Results\StudentResultData;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Grade 10's DHSC result (L5, L6). The DHSC is MYUM's examination, published in May; the school's
 * term results only decide whether a student is eligible to sit it (every counted subject's year
 * mark at least the `dhsc_eligibility_min_mark` rule, 40 by default, flagged L6; nothing is
 * blocked). The Registrar enters MYUM's mark for each counted subject (the compulsory subjects
 * and the student's track); the letters, points, total and class follow from the Grade 10 scheme
 * as it is now. When MYUM printed a different class (for example for a total of 35 to 39), the
 * Registrar sets it by hand with a reason, and the pass follows that class. Every entry and
 * change is audited with from and to.
 */
class DhscResultService
{
    public function __construct(private ResultService $results, private AuditService $audit) {}

    /** The year's classes whose grade level uses a point-total scheme (Grade 10). */
    public function sections(AcademicYear $year): Collection
    {
        return Section::where('academic_year_id', $year->id)->whereNull('archived_at')
            ->whereHas('gradeLevel.gradingScheme', fn ($q) => $q->where('result_basis', 'point_total'))
            ->with('gradeLevel.gradingScheme')->orderByGradeLevel()->orderBy('name')->get();
    }

    public function isDhscSection(Section $section): bool
    {
        $section->loadMissing('gradeLevel.gradingScheme');

        return $section->gradeLevel?->gradingScheme?->result_basis === 'point_total';
    }

    /**
     * One row per student of the class: the year result (marks, average, eligibility) and the DHSC
     * result, if entered.
     *
     * @return Collection<int, array{student: Student, year: ?StudentResultData, eligibility: string, eligible: ?bool, dhsc: ?DhscResult, subjects: Collection}>
     */
    public function overview(Section $section): Collection
    {
        $year = $this->results->sectionYear($section);
        $roster = Enrollment::where('section_id', $section->id)->where('status', '!=', 'Withdrawn')->pluck('student_id');
        $students = Student::whereIn('id', $roster)->orderBy('name')->get();
        $dhsc = DhscResult::with('subjects')->where('academic_year_id', $section->academic_year_id)
            ->whereIn('student_id', $roster)->get()->keyBy('student_id');
        $minMark = $year->freeze
            ? ResultService::resultRulesFrom($year->freeze->result_rules)['dhsc_min_mark']
            : ResultService::currentResultRules()['dhsc_min_mark'];

        return $students->map(function (Student $student) use ($section, $year, $dhsc, $minMark) {
            $r = $year->for($student);
            $eligible = $r?->isComplete() ? $r->dhscEligible : null;

            return [
                'student' => $student,
                'year' => $r,
                'eligible' => $eligible,
                'eligibility' => match (true) {
                    $eligible === true => 'Eligible',
                    $eligible === false => 'Not eligible. '.$this->results->ineligibleText($r, $minMark),
                    $r?->isComplete() => 'Not worked out for this year (frozen before eligibility existed).',
                    default => 'Year not complete'.($r && $r->reasons ? ': '.implode(' ', $r->reasons) : '.'),
                },
                // REG-7: one line per student on the page; the reasons above open on a tap.
                'eligibility_short' => $eligible !== null || $r?->isComplete() ? null : $this->incompleteLine($r),
                'dhsc' => $dhsc->get($student->id),
                'subjects' => $this->subjectsFor($section, $student),
            ];
        });
    }

    /** The year's DHSC eligibility mark as the page shows it (from the year's freeze once frozen). */
    public function minMark(Section $section): int
    {
        $freeze = $this->results->yearFreeze($section->academic_year_id);

        return $freeze ? ResultService::resultRulesFrom($freeze->result_rules)['dhsc_min_mark'] : ResultService::currentResultRules()['dhsc_min_mark'];
    }

    /** The subjects MYUM marks for this student: Grade 10's counted subjects, with the student's track. Empty without a track. */
    public function subjectsFor(Section $section, Student $student): Collection
    {
        $section->loadMissing('gradeLevel');
        $offerings = $this->results->curriculum($section->gradeLevel->id);
        $track = StudentTrack::where('academic_year_id', $section->academic_year_id)->where('student_id', $student->id)->value('track');
        if ($track === null && $offerings->whereNotNull('track')->isNotEmpty()) {
            return collect();
        }

        return $offerings->filter(fn (SubjectOffering $o) => $o->counts_in_result && $o->grading_mode !== 'completion'
            && ($o->track !== null ? $o->track === $track : (bool) $o->is_compulsory))->values();
    }

    /**
     * Enter or change a student's DHSC result.
     *
     * @param  array<int|string, mixed>  $marks  subject id => MYUM's mark (0 to 100)
     * @param  ?string  $classLabel  MYUM's printed class when it isn't the calculated one (needs $reason)
     */
    public function save(Section $section, Student $student, array $marks, ?string $classLabel, ?string $reason, User $actor): DhscResult
    {
        $c = $this->compute($section, $student, $marks, $classLabel, $reason);
        [$scheme, $rows, $class, $label, $passed, $reason] = [$c['scheme'], $c['rows'], $c['class'], $c['label'], $c['passed'], $c['reason']];

        return DB::transaction(function () use ($section, $student, $scheme, $rows, $class, $label, $passed, $reason, $actor) {
            $existing = DhscResult::with('subjects')->where('student_id', $student->id)
                ->where('academic_year_id', $section->academic_year_id)->lockForUpdate()->first();
            $before = $existing ? $this->describe($existing) : null;

            $result = $existing ?? new DhscResult(['student_id' => $student->id, 'academic_year_id' => $section->academic_year_id, 'entered_by' => $actor->id]);
            $result->fill([
                'section_id' => $section->id, 'grading_scheme_id' => $scheme->id, 'total_points' => $class['value'],
                'calculated_class' => $class['label'], 'class_label' => $label, 'passed' => $passed,
                'class_reason' => $reason === null ? null : mb_substr($reason, 0, 500),
            ] + ($existing ? ['updated_by' => $actor->id] : []))->save();
            $result->subjects()->delete();
            foreach ($rows as $row) {
                DhscResultSubject::create(['dhsc_result_id' => $result->id] + $row);
            }
            $result->load('subjects');
            $after = $this->describe($result);

            if ($before === $after) {
                throw new ActionRefused('Nothing was changed.');
            }
            $this->audit->log($actor, $existing ? 'Changed DHSC result' : 'Entered DHSC result', 'Student', $student->id, [
                'student' => $student->name, 'section' => $section->name, 'school_year_id' => $section->academic_year_id,
            ] + ($before ? ['from' => $before] : []) + ['to' => $after]);

            return $result;
        });
    }

    /**
     * The result the marks give, without saving anything: the subjects' letters and points, the
     * total and class (or the hand-set class with its reason). Refuses (ActionRefused) what save()
     * refuses. Used by save() and by the upload's preview, so the two can't disagree.
     *
     * @return array{scheme: GradingScheme, rows: list<array>, class: array, label: string, passed: bool, reason: ?string}
     */
    public function compute(Section $section, Student $student, array $marks, ?string $classLabel, ?string $reason): array
    {
        if (! $this->isDhscSection($section)) {
            throw new ActionRefused("{$section->name} has no DHSC result: only Grade 10 sits MYUM's examination.");
        }
        if (! Enrollment::where('section_id', $section->id)->where('student_id', $student->id)->where('status', '!=', 'Withdrawn')->exists()) {
            throw new ActionRefused("{$student->name} is not in {$section->name}.");
        }
        $subjects = $this->subjectsFor($section, $student);
        if ($subjects->isEmpty()) {
            throw new ActionRefused("{$student->name} has no track (science or arts), so it isn't known which subjects MYUM marked. The Registrar sets it on Tracks.");
        }

        $scheme = GradingScheme::findOrFail($section->gradeLevel->grading_scheme_id);
        $rules = $this->results->rules($scheme);
        $rows = [];
        foreach ($subjects as $o) {
            $raw = $marks[$o->subject_id] ?? null;
            if ($raw === null || $raw === '' || ! is_numeric($raw) || (float) $raw < 0 || (float) $raw > 100) {
                throw new ActionRefused("Enter MYUM's mark for {$o->report_label} (0 to 100).");
            }
            $mark = $this->results->round((string) $raw, $rules->markDecimals, $rules->roundingMode);
            $band = $this->results->band($rules->markBands, $mark);
            $rows[] = [
                'subject_id' => $o->subject_id, 'report_label' => $o->report_label, 'sort_order' => $o->sort_order,
                'mark' => $mark, 'letter' => $band['label'] ?? null, 'points' => $band['value'] ?? null,
                'is_fail' => (bool) ($band['is_fail'] ?? true),
            ];
        }

        $total = array_reduce($rows, fn (BigDecimal $sum, array $row) => $sum->plus($row['points'] ?? '0'), BigDecimal::zero());
        $class = $this->results->classify($rules, (string) $total);
        $subjectFails = match ($rules->subjectFailRule) {
            'any_counted', 'any_compulsory' => collect($rows)->contains('is_fail', true),
            default => false,
        };
        $calculatedPass = ! $class['is_fail'] && ! $subjectFails;

        $classLabel = trim((string) $classLabel);
        $reason = trim((string) $reason);
        if ($classLabel === '' || $classLabel === $class['label']) {
            $label = $class['label'];
            $passed = $calculatedPass;
            $reason = null;
        } else {
            $band = collect($rules->resultBands)->firstWhere('label', $classLabel);
            if (! $band) {
                throw new ActionRefused("{$classLabel} is not a class in the {$rules->name} scheme.");
            }
            if ($reason === '') {
                throw new ActionRefused("The marks give {$class['label']}. Say why the class is {$classLabel} (for example, as printed on MYUM's result).");
            }
            $label = $band['label'];
            $passed = ! $band['is_fail'];
        }

        return ['scheme' => $scheme, 'rows' => $rows, 'class' => $class, 'label' => $label, 'passed' => $passed, 'reason' => $reason];
    }

    /** What the audit log would keep of a computed result: compared with a saved one to tell a change. */
    public function describeComputed(array $c): array
    {
        $result = new DhscResult(['total_points' => $c['class']['value'], 'calculated_class' => $c['class']['label'],
            'class_label' => $c['label'], 'passed' => $c['passed'], 'class_reason' => $c['reason'] === null ? null : mb_substr($c['reason'], 0, 500)]);
        $result->setRelation('subjects', collect($c['rows'])->map(fn ($row) => new DhscResultSubject($row)));

        return $this->describe($result);
    }

    /** What the audit log keeps of a saved result. */
    public function describeSaved(DhscResult $r): array
    {
        return $this->describe($r->loadMissing('subjects'));
    }

    /** What the audit log keeps of a result. */
    private function describe(DhscResult $r): array
    {
        return [
            'marks' => $r->subjects->mapWithKeys(fn (DhscResultSubject $s) => [$s->report_label => $s->markText().' '.$s->letter.' '.$s->pointsText()])->all(),
            'total' => $r->total(),
            'class' => $r->class_label,
            'calculated_class' => $r->calculated_class,
            'class_reason' => $r->class_reason,
            'passed' => (bool) $r->passed,
        ];
    }

    /** The scheme's classes, for the hand-set class list. */
    public function classes(Section $section): array
    {
        $rules = SchemeRules::fromScheme(GradingScheme::findOrFail($section->gradeLevel->grading_scheme_id));

        return array_column($rules->resultBands, 'label');
    }

    /** "Year not complete: 4 subjects without a year mark" (REG-7). */
    private function incompleteLine($r): string
    {
        $missing = $r ? collect($r->subjects ?? [])->filter(fn ($s) => $s->counted && $s->mark === null)->count() : 0;

        return 'Year not complete'.($missing > 0 ? ': '.$missing.' '.($missing === 1 ? 'subject' : 'subjects').' without a year mark' : '');
    }
}
