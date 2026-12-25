<?php

namespace App\Http\Controllers\Teacher;

use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Imports\AssessmentScoresImport;
use App\Models\AcademicYear;
use App\Models\Assessment;
use App\Models\AssessmentCategory;
use App\Models\Grade;
use App\Models\GradeChangeRequest;
use App\Models\GradingScheme;
use App\Models\ReportCardComment;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectOffering;
use App\Models\SubjectStatus;
use App\Models\Term;
use App\Models\TermReopening;
use App\Services\AttendanceScoreService;
use App\Services\AuditService;
use App\Services\ClassCheck;
use App\Services\GradebookTemplateService;
use App\Services\ResultService;
use App\Services\SubjectStatusService;
use App\Services\TeacherScope;
use App\Services\TermReopeningService;
use Illuminate\Database\Eloquent\Collection as Students;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Maatwebsite\Excel\Facades\Excel;

class TeacherGradebookController extends Controller
{
    /** What the teacher teaches this school year (TeacherScope, phase 11b). */
    protected function assignments(StaffProfile $teacher)
    {
        return app(TeacherScope::class)->assignments($teacher);
    }

    /** Every gradebook write is limited to a class + subject the teacher teaches this school year. */
    protected function assertTeaches(Request $request, int $sectionId, int $subjectId): void
    {
        app(TeacherScope::class)->assertTeaches($request->user()->staffProfile, $sectionId, $subjectId);
    }

    /** The same for a save about students: a refused attempt is recorded in the audit log. */
    private function assertTeachesFor(Request $request, string $what, int $sectionId, int $subjectId, iterable $studentIds = []): void
    {
        app(ClassCheck::class)->guard($request->user(), $what, fn () => $this->assertTeaches($request, $sectionId, $subjectId), $sectionId, $studentIds);
    }

    /** The students whose marks can be saved: the class now, or in a reopened class those with a result in the term. */
    protected function rosterIds(int $sectionId, ?TermReopening $reopening = null)
    {
        if ($reopening) {
            return app(TermReopeningService::class)->correctable($reopening, Section::findOrFail($sectionId));
        }

        return \App\Models\Enrollment::where('section_id', $sectionId)->where('status', 'Active')->pluck('student_id');
    }

    /**
     * Governance control (§3.6): once the Principal locks a term, its gradebook is
     * read-only for teachers — changes after finalisation require the VP + Principal
     * two-key path, so a mark cannot be quietly altered after report cards go out.
     */
    protected function assertTermUnlocked(?Term $term, ?int $sectionId = null): void
    {
        if ($term?->is_locked) {
            // PR B: a reopened class's items and categories still stay as they were (decision 2).
            if ($sectionId && \App\Models\TermReopening::approvedFor($sectionId, $term->id)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'term' => "{$term->name} is reopened for corrections, but items and categories stay as they were. Only marks, SUPW words, comments and ratings can be corrected.",
                ]);
            }
            throw \Illuminate\Validation\ValidationException::withMessages([
                'term' => "{$term->name} is locked by the Principal. To correct a mark, send a grade change request from this gradebook: the VP Academic approves it, then the Principal.",
            ]);
        }
    }

    /**
     * Marks (and comments) can be written while the term is open, or while the Principal's reopen of
     * this class is approved (PR B). Returns that reopen, for the audit row.
     */
    protected function assertScoresOpen(?Term $term, int $sectionId): ?\App\Models\TermReopening
    {
        if (! $term?->is_locked) {
            return null;
        }
        $reopening = \App\Models\TermReopening::approvedFor($sectionId, $term->id);
        if (! $reopening) {
            $this->assertTermUnlocked($term);
        }

        return $reopening;
    }

    /**
     * Inside the transaction that writes marks: the term is held, as "Lock again" and locking hold it, and
     * checked once more, so a mark or comment can't be saved just after the class was locked. Then the items,
     * so two saves of the same item wait for each other. Both before any plain read.
     *
     * @param  array<int>  $assessmentIds
     */
    private function holdScoresOpen(?int $termId, int $sectionId, ?TermReopening $reopening, array $assessmentIds = []): void
    {
        $term = $termId ? Term::sharedLock()->findOrFail($termId) : null;
        if ($assessmentIds) {
            Assessment::whereIn('id', $assessmentIds)->orderBy('id')->lockForUpdate()->get(['id']);
        }
        if ($this->assertScoresOpen($term, $sectionId)?->id !== $reopening?->id) {
            throw \Illuminate\Validation\ValidationException::withMessages(['term' => "{$term->name} was locked or reopened while you were saving. Nothing was saved. Open the gradebook again."]);
        }
    }

    /** The approved reopen of the class, when the term is locked. */
    private function reopeningOf(?Term $term, int $sectionId): ?TermReopening
    {
        return $term?->is_locked ? TermReopening::approvedFor($sectionId, $term->id) : null;
    }

    /**
     * The rows of a gradebook page. While the class is reopened: everyone with a result in the term, those
     * who left included; `without` are the students of the class who have none, so take no marks.
     *
     * @return array{rows: Students, without: Students}
     */
    private function gradebookRows(Section $section, Students $class, ?TermReopening $reopening): array
    {
        if (! $reopening) {
            return ['rows' => $class, 'without' => new Students];
        }
        $ids = $this->rosterIds($section->id, $reopening);
        $lastDays = $section->leftPlaces()->pluck('last_day', 'student_id');
        $others = Student::whereIn('id', $ids->diff($class->modelKeys()))->orderBy('name')->get(Student::BASIC)
            ->each(fn (Student $s) => $s->setAttribute('left_on', $lastDays[$s->id] ?? null));

        return ['rows' => $class->whereIn('id', $ids)->concat($others)->values(), 'without' => $class->whereNotIn('id', $ids)->values()];
    }

    /** In a reopened class, a student with no result in the term takes no marks unless the VP approved counting them again. */
    private function refuseWithoutResult(int $sectionId, ?TermReopening $reopening, iterable $studentIds): void
    {
        if (! $reopening) {
            return;
        }
        $ids = collect($studentIds)->map(fn ($id) => (int) $id)->intersect($this->rosterIds($sectionId))->diff($this->rosterIds($sectionId, $reopening));
        if ($ids->isNotEmpty()) {
            $names = Student::whereIn('id', $ids)->orderBy('name')->pluck('name')->implode(', ');
            throw new ActionRefused("{$names}: no result in {$reopening->term->name} when it was locked, so no marks can be entered. Nothing was saved. The rest of what you typed is still on the page.");
        }
    }

    /** What a student who left has in this gradebook: each item's score, and the result. */
    private function leftLine(int $studentId, $categories, ?string $result): string
    {
        $trim = fn ($n) => rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.');
        $items = $categories->reject->isAttendance()->flatMap->assessments
            ->map(function ($a) use ($studentId, $trim) {
                $grade = $a->grades->firstWhere('student_id', $studentId);

                return $a->name.': '.($grade ? $trim($grade->score).' / '.$trim($a->max_score) : 'blank');
            });

        return ($items->isEmpty() ? 'No items' : $items->implode(' · ')).'. Result: '.($result ?? '—');
    }

    public function index(Request $request, ResultService $resultService, GradebookTemplateService $templates, AttendanceScoreService $attendanceScores)
    {
        $teacher = $request->user()->staffProfile;
        $scope = app(TeacherScope::class);
        $assignments = $scope->assignments($teacher);
        // This year's classes and subjects they no longer teach: read-only (phase 11b).
        $earlier = $scope->earlierAssignments($teacher);
        abort_if($assignments->isEmpty() && $earlier->isEmpty(), 403, 'No subject assignments this school year.');

        // A teacher can hold several subjects in one section, so pick by assignment (or section + subject)
        // before falling back to the section alone.
        $all = $assignments->concat($earlier);
        $assignment = $all->firstWhere('id', $request->integer('assignment'))
            ?? $all->first(fn ($a) => $a->section_id === $request->integer('section') && $a->subject_id === $request->integer('subject'))
            ?? $all->firstWhere('section_id', $request->integer('section'))
            ?? $all->first();
        $section = Section::findOrFail($assignment->section_id);
        $subject = Subject::findOrFail($assignment->subject_id);
        $readOnly = ! $scope->canTeach($teacher, $section->id, $subject->id);

        $activeYear = AcademicYear::where('is_active', true)->first();
        $terms = $activeYear?->terms()->orderBy('sequence')->get() ?? collect();
        // QA finding 8: without a chosen term, open on the current one (where marks are being entered).
        $current = \App\Http\Controllers\Principal\GovernanceController::currentTermFor();
        $term = $terms->firstWhere('id', $request->integer('term')) ?? $terms->firstWhere('id', $current?->id) ?? $terms->first();

        // PR B: a reopen of this class (open: waiting or approved; approved: marks can be corrected).
        $openReopening = $term ? \App\Models\TermReopening::with(['requestedBy', 'decidedBy'])->open()->where('term_id', $term->id)
            ->whereHas('sections', fn ($q) => $q->where('section_id', $section->id))->latest('id')->first() : null;
        $reopening = $openReopening?->status === \App\Models\TermReopening::APPROVED && $term->is_locked ? $openReopening : null;

        // SUPW (Grades 5-12) has a word per student, not a mark: no categories, no template (Q5).
        $section->loadMissing('gradeLevel');
        $offering = $section->gradeLevel
            ? SubjectOffering::where('grade_level_id', $section->grade_level_id)->where('subject_id', $subject->id)->active()->first()
            : null;
        if ($offering?->usesCompletion()) {
            $class = new Students($section->enrollments()->with('student')->where('status', 'Active')->get()->pluck('student')->sortBy('name')->values());
            ['rows' => $roster, 'without' => $without] = $this->gradebookRows($section, $class, $reopening);

            return view('teacher.gradebook.completion', [
                'assignments' => $assignments, 'earlier' => $earlier, 'readOnly' => $readOnly, 'section' => $section, 'subject' => $subject, 'terms' => $terms, 'term' => $term,
                'offering' => $offering, 'roster' => $roster, 'without' => $without,
                'counted' => $reopening ? app(TermReopeningService::class)->counted($reopening)[$section->id] ?? [] : [],
                'left' => $left = $term ? app(\App\Services\ReportCardActionsService::class)->leftIn($section, $term)->whereNotIn('id', $reopening ? $roster->modelKeys() : [])->values() : collect(),
                'leftLines' => $left->isEmpty() ? [] : collect($resultService->words($section, $term))->map(fn ($words) => $words[$subject->id] ?? null)->filter()->all(),
                'openReopening' => $openReopening, 'reopening' => $reopening,
                'familiesHaveIt' => $term && app(\App\Services\ResultRevisionService::class)->lateCompleteShows($term, $section),
                'words' => $term ? app(SubjectStatusService::class)->words($section, $subject->id, $term, $reopening) : [],
            ]);
        }

        // KG1 to Grade 12: an open term's gradebook is put on the school's fixed template first (§4.1).
        $usesTemplate = $templates->appliesTo($section);
        if ($usesTemplate && $term && ! $term->is_locked && ! $readOnly) {
            $templates->adopt($section, $subject->id, $term, $request->user());
        }

        $allCategories = AssessmentCategory::where('section_id', $section->id)
            ->where('subject_id', $subject->id)
            ->where('term_id', $term?->id)
            ->with(['assessments' => fn ($q) => $q->whereNull('archived_at')->with('grades')])
            ->get();
        $archivedItems = Assessment::whereIn('category_id', $allCategories->pluck('id'))->whereNotNull('archived_at')
            ->with('category')->withCount('grades')->orderBy('archived_at')->get();
        $order = $templates->template()->pluck('sort_order', 'key');
        $categories = $allCategories->whereNull('archived_at')
            ->sortBy(fn ($c) => [$c->template_key ? $order[$c->template_key] ?? 99 : 99, $c->id])->values();
        // Archived categories: a teacher's own ones (restorable) and those emptied or set aside when a gradebook
        // moved onto the template (shown only while they still hold items).
        $archivedCategories = $allCategories->whereNotNull('archived_at')
            ->filter(fn ($c) => $c->assessments->isNotEmpty() || ! $usesTemplate)->values();

        $class = new Students($section->enrollments()->with('student')->where('status', 'Active')->get()->pluck('student'));
        ['rows' => $roster, 'without' => $without] = $this->gradebookRows($section, $class, $reopening);

        // The Attendance category's figures, and students with section school days that have no record for them.
        $attendance = $usesTemplate && $term ? $attendanceScores->forSectionTerm($section, $term) : null;
        $missingAttendance = $attendance
            ? $roster->filter(fn ($s) => ($attendance['students'][$s->id]['missing'] ?? 0) > 0)
                ->map(fn ($s) => ['name' => $s->name, 'missing' => $attendance['students'][$s->id]['missing']])->values()
            : collect();

        // One-time notices: items moved when a gradebook was put on the template.
        $notices = $request->user()->unreadNotifications()->where('data->kind', 'gradebook_template')->get();
        $notices->markAsRead();

        // A locked term shows its frozen figures; an unlocked one is previewed live in the grid (provisional).
        $sectionResults = $term ? $resultService->sectionTerm($section, $term) : null;
        $frozenRows = $sectionResults?->frozen
            ? $roster->mapWithKeys(fn ($student) => [$student->id => $sectionResults->for($student)?->subject($subject->code)])
            : null;

        $isHomeroom = ! $readOnly && $scope->isHomeroom($teacher, $section->id);
        $commentRows = $roster->concat($without);
        $comments = $isHomeroom
            ? ReportCardComment::where('term_id', $term?->id)->whereIn('student_id', $commentRows->pluck('id'))->get()->keyBy('student_id')
            : collect();

        $changeRequests = GradeChangeRequest::where('term_id', $term?->id)
            ->where('requested_by', $teacher->id)
            ->whereHas('assessment.category', fn ($q) => $q->where('section_id', $section->id)->where('subject_id', $subject->id))
            ->with(['assessment', 'student'])
            ->latest()->get();

        $left = $term ? app(\App\Services\ReportCardActionsService::class)->leftIn($section, $term)->whereNotIn('id', $reopening ? $roster->modelKeys() : [])->values() : collect();

        // The section's grading scheme, so the grid can preview the letter as scores are typed, with the
        // same rounding and bands ResultService uses. A subject outside the curriculum has no letter.
        $scheme = $section->gradeLevel?->grading_scheme_id ? GradingScheme::find($section->gradeLevel->grading_scheme_id) : null;
        $previewRules = $scheme && $offering ? $resultService->rules($scheme) : null;

        $listed = $term?->is_locked ? app(\App\Services\ResultFreezeService::class)->listedIn($term, $section) : null;

        return view('teacher.gradebook.index', [
            'changeRequests' => $changeRequests,
            'openReopening' => $openReopening,
            'reopening' => $reopening,
            'assignments' => $assignments,
            'earlier' => $earlier,
            'readOnly' => $readOnly,
            'endedOn' => $readOnly ? $earlier->first(fn ($a) => $a->section_id === $section->id && $a->subject_id === $subject->id)?->ended_on : null,
            'section' => $section,
            'subject' => $subject,
            'terms' => $terms,
            'term' => $term,
            'categories' => $categories,
            'archivedCategories' => $archivedCategories,
            'archivedItems' => $archivedItems,
            'usesTemplate' => $usesTemplate,
            'attendance' => $attendance,
            'missingAttendance' => $missingAttendance,
            'notices' => $notices,
            'roster' => $roster,
            'without' => $without,
            'counted' => $reopening ? app(TermReopeningService::class)->counted($reopening)[$section->id] ?? [] : [],
            'commentRows' => $commentRows,
            'left' => $left,
            // The grade change form lists only students with a result in the locked term.
            'correctable' => $listed === null ? $roster->concat($left) : $roster->concat($left)->whereIn('id', $listed)->values(),
            'leftLines' => $left->mapWithKeys(fn ($s) => [$s->id => $this->leftLine($s->id, $categories, $sectionResults?->for($s)?->subject($subject->code)?->roundedMark)])->all(),
            'frozenRows' => $frozenRows,
            'frozenAt' => $sectionResults?->freeze?->frozen_at,
            'totalWeight' => (float) $categories->sum('weight_pct'),
            'isHomeroom' => $isHomeroom,
            'comments' => $comments,
            'preview' => $previewRules ? [
                'bands' => collect($previewRules->markBands)->map(fn ($b) => ['label' => $b['label'], 'min' => (float) $b['min'], 'max' => (float) $b['max'], 'fail' => $b['is_fail']])->values(),
                'decimals' => $previewRules->markDecimals,
                'mode' => $previewRules->roundingMode,
                'passFail' => $offering->grading_mode === 'pass_fail',
            ] : null,
        ]);
    }

    /**
     * SUPW's words for a term (Pass, Incomplete, Complete). Once the term is locked only Incomplete
     * can still become Complete; the service refuses anything else.
     */
    public function saveWords(Request $request, SubjectStatusService $statuses)
    {
        $data = $request->validate([
            'section_id' => ['required', 'exists:sections,id'],
            'subject_id' => ['required', 'exists:subjects,id'],
            'term_id' => ['required', 'exists:terms,id'],
            'words' => ['array'],
            'words.*' => ['nullable', 'in:'.implode(',', SubjectStatus::STATUSES)],
        ], ['words.*.in' => 'SUPW is Pass, Incomplete or Complete.']);
        $typed = collect($data['words'] ?? [])->filter(fn ($word) => $word !== null && $word !== '');
        $this->assertTeachesFor($request, 'SUPW words', (int) $data['section_id'], (int) $data['subject_id'], $typed->keys());
        $section = Section::with('gradeLevel')->findOrFail($data['section_id']);
        $offering = SubjectOffering::where('grade_level_id', $section->grade_level_id)->where('subject_id', $data['subject_id'])->active()->first();
        abort_unless($offering?->usesCompletion(), 404);
        $term = Term::findOrFail($data['term_id']);
        abort_unless($term->academic_year_id === $section->academic_year_id, 404);
        $reopening = $this->reopeningOf($term, $section->id);
        $this->refuseWithoutResult($section->id, $reopening, $typed->keys());
        app(ClassCheck::class)->assertOnList($request->user(), 'SUPW words', $section, $typed->all(), $this->rosterIds($section->id, $reopening));

        try {
            $changed = $statuses->save($section, Subject::findOrFail($data['subject_id']), $term, $data['words'] ?? [], $request->user());
        } catch (ActionRefused $e) {
            return back()->with('warning', $e->getMessage());
        }

        $revised = $statuses->cardsRevised;

        return back()->with('status', $changed ? "Saved {$changed} ".str('word')->plural($changed).'.'
            .($revised ? " {$revised} released report ".str('card')->plural($revised).' '.($revised === 1 ? 'is' : 'are').' now marked Revised. Families with a sign-in get a notice.' : '') : 'Nothing changed.');
    }

    public function storeCategory(Request $request, AuditService $audit, GradebookTemplateService $templates)
    {
        $data = $request->validate([
            'section_id' => ['required', 'exists:sections,id'],
            'subject_id' => ['required', 'exists:subjects,id'],
            'term_id' => ['required', 'exists:terms,id'],
            'name' => ['required', 'string', 'max:255'],
            'weight_pct' => ['required', 'numeric', 'min:0.01', 'max:100'],
        ]);

        $this->assertTeaches($request, (int) $data['section_id'], (int) $data['subject_id']);
        $this->assertTermUnlocked(Term::find($data['term_id']));
        $this->refuseFixedCategories(Section::findOrFail($data['section_id']), $templates);

        $existingTotal = AssessmentCategory::where('section_id', $data['section_id'])
            ->where('subject_id', $data['subject_id'])->where('term_id', $data['term_id'])->sum('weight_pct');

        if ($existingTotal + $data['weight_pct'] > 100) {
            return back()->withErrors(['weight_pct' => 'Category weights cannot exceed 100% in total (currently at '.$existingTotal.'%).']);
        }

        $category = AssessmentCategory::create($data);
        $audit->log($request->user(), 'Added assessment category', 'AssessmentCategory', $category->id);

        return back()->with('status', "Category \"{$category->name}\" added.");
    }

    public function destroyCategory(Request $request, AssessmentCategory $assessmentCategory, AuditService $audit, GradebookTemplateService $templates)
    {
        $this->assertTeaches($request, $assessmentCategory->section_id, $assessmentCategory->subject_id);
        $this->assertTermUnlocked($assessmentCategory->term, $assessmentCategory->section_id);
        if ($assessmentCategory->isArchived()) {
            throw new ActionRefused("“{$assessmentCategory->name}” is already archived.");
        }
        if ($assessmentCategory->isTemplate()) {
            throw new ActionRefused("“{$assessmentCategory->name}” is one of the school's fixed categories and can't be archived.");
        }
        $this->refuseFixedCategories($assessmentCategory->section, $templates);

        // Archived, never deleted: its items and their grades are kept but no longer count.
        $assessmentCategory->update(['archived_at' => now()]);
        $audit->log($request->user(), 'Archived assessment category', 'AssessmentCategory', $assessmentCategory->id, [
            'name' => $assessmentCategory->name,
            'items' => $assessmentCategory->assessments()->count(),
            'grades' => \App\Models\Grade::whereIn('assessment_id', $assessmentCategory->assessments()->pluck('id'))->count(),
        ]);

        return back()->with('status', "Category “{$assessmentCategory->name}” archived. Its items and scores are kept but no longer count; you can restore it while the term is open.");
    }

    /** Bring back a teacher's own category archived in an open term (Grades 11-12). */
    public function restoreCategory(Request $request, AssessmentCategory $assessmentCategory, AuditService $audit, GradebookTemplateService $templates)
    {
        $this->assertTeaches($request, $assessmentCategory->section_id, $assessmentCategory->subject_id);
        $this->assertTermUnlocked($assessmentCategory->term, $assessmentCategory->section_id);
        if (! $assessmentCategory->isArchived()) {
            throw new ActionRefused("“{$assessmentCategory->name}” is not archived.");
        }
        if ($assessmentCategory->isTemplate() || $templates->appliesTo($assessmentCategory->section)) {
            throw new ActionRefused("{$assessmentCategory->section->name} uses the school's fixed categories, so “{$assessmentCategory->name}” can't be restored. Move its items into a current category instead.");
        }
        $total = (float) AssessmentCategory::where('section_id', $assessmentCategory->section_id)->where('subject_id', $assessmentCategory->subject_id)
            ->where('term_id', $assessmentCategory->term_id)->active()->sum('weight_pct');
        if ($total + (float) $assessmentCategory->weight_pct > 100) {
            throw new ActionRefused("Restoring “{$assessmentCategory->name}” would take the weights above 100% (currently {$total}%). Lower another category's weight first.");
        }

        $assessmentCategory->update(['archived_at' => null]);
        $audit->log($request->user(), 'Restored assessment category', 'AssessmentCategory', $assessmentCategory->id, ['name' => $assessmentCategory->name]);

        return back()->with('status', "Category “{$assessmentCategory->name}” restored; its items count again.");
    }

    public function storeAssessment(Request $request, AuditService $audit)
    {
        $data = $request->validate([
            'category_id' => ['required', 'exists:assessment_categories,id'],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['nullable', \Illuminate\Validation\Rule::in(array_keys(Assessment::TYPES))],
            'max_score' => ['required', 'numeric', 'min:1', 'max:1000'],
        ]);

        $category = AssessmentCategory::findOrFail($data['category_id']);
        $this->assertTeaches($request, $category->section_id, $category->subject_id);
        $this->assertTermUnlocked($category->term, $category->section_id);
        if ($category->isAttendance()) {
            throw new ActionRefused('Attendance has no items: its score comes from the attendance records.');
        }
        if ($category->isArchived()) {
            throw new ActionRefused("“{$category->name}” is archived. Add the item to one of the current categories.");
        }

        $assessment = Assessment::create($data);
        $audit->log($request->user(), 'Created assessment', 'Assessment', $assessment->id);

        return back()->with('status', "Assessment \"{$assessment->name}\" created.");
    }

    public function updateAssessment(Request $request, Assessment $assessment, AuditService $audit)
    {
        $category = $this->assertTeachesAssessment($request, $assessment);
        $this->assertTermUnlocked($category->term, $category->section_id);
        $this->refuseArchived($assessment);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'type' => ['nullable', \Illuminate\Validation\Rule::in(array_keys(Assessment::TYPES))],
            'max_score' => ['required', 'numeric', 'min:1', 'max:1000'],
        ]);
        if (empty($data['type'])) {
            unset($data['type']); // keep the current type when the form doesn't send one
        }

        // Lowering the maximum below a score already entered would make that grade impossible
        // (>100%); block it and tell the teacher which score is in the way.
        $highest = $assessment->grades()->max('score');
        if ($highest !== null && (float) $data['max_score'] < (float) $highest) {
            return back()->withErrors([
                'max_score' => "Max score can't be below the highest score already entered ({$highest}).",
            ]);
        }

        $assessment->update($data);
        $audit->log($request->user(), 'Updated assessment', 'Assessment', $assessment->id);

        return back()->with('status', "Item \"{$assessment->name}\" updated.");
    }

    public function destroyAssessment(Request $request, Assessment $assessment, AuditService $audit)
    {
        $category = $this->assertTeachesAssessment($request, $assessment);
        $this->assertTermUnlocked($category->term, $category->section_id);

        // Archived, never deleted: its grades are kept but count in no mark.
        $assessment->update(['archived_at' => now()]);
        $audit->log($request->user(), 'Archived assessment', 'Assessment', $assessment->id, [
            'name' => $assessment->name, 'category' => $category->name, 'grades' => $assessment->grades()->count(),
        ]);

        return back()->with('status', "Item “{$assessment->name}” archived. Its scores are kept but no longer count; you can restore it while the term is open.");
    }

    public function restoreAssessment(Request $request, Assessment $assessment, AuditService $audit)
    {
        $category = $this->assertTeachesAssessment($request, $assessment);
        $this->assertTermUnlocked($category->term, $category->section_id);
        if (! $assessment->isArchived()) {
            throw new ActionRefused("“{$assessment->name}” is not archived.");
        }
        if ($category->isArchived()) {
            throw new ActionRefused("“{$assessment->name}” is in the archived category “{$category->name}”. Restore the category, or move the item into a current one.");
        }

        $assessment->update(['archived_at' => null]);
        $audit->log($request->user(), 'Restored assessment', 'Assessment', $assessment->id, ['name' => $assessment->name, 'category' => $category->name]);

        return back()->with('status', "Item “{$assessment->name}” restored; its scores count again.");
    }

    /** An archived item takes no new scores or edits until it is restored. */
    protected function refuseArchived(Assessment $assessment): void
    {
        if ($assessment->isArchived()) {
            throw new ActionRefused("“{$assessment->name}” is archived. Restore it before changing it or entering scores.");
        }
    }

    /**
     * Move an item, with its grades, to another category of the same gradebook (KG1 to Grade 12:
     * a template category other than Attendance). Audited.
     */
    public function moveAssessment(Request $request, Assessment $assessment, AuditService $audit)
    {
        $from = $this->assertTeachesAssessment($request, $assessment);
        $this->assertTermUnlocked($from->term, $from->section_id);
        $this->refuseArchived($assessment);
        $data = $request->validate(['category_id' => ['required', 'integer']]);

        $to = AssessmentCategory::where('id', $data['category_id'])->where('section_id', $from->section_id)
            ->where('subject_id', $from->subject_id)->where('term_id', $from->term_id)->active()->first();
        if (! $to || $to->id === $from->id) {
            throw new ActionRefused('Choose another current category in the same gradebook.');
        }
        if ($to->isAttendance()) {
            throw new ActionRefused('Attendance has no items: its score comes from the attendance records.');
        }

        $assessment->update(['category_id' => $to->id]);
        $audit->log($request->user(), 'Moved assessment to another category', 'Assessment', $assessment->id, [
            'item' => $assessment->name, 'from' => $from->name, 'to' => $to->name, 'grades' => $assessment->grades()->count(),
        ]);

        return back()->with('status', "“{$assessment->name}” moved to {$to->name}, with its scores.");
    }

    /** Every grade (KG1 to Grade 12) uses the school's fixed categories: teachers can't add or remove categories. */
    protected function refuseFixedCategories(Section $section, GradebookTemplateService $templates): void
    {
        if ($templates->appliesTo($section)) {
            throw new ActionRefused("{$section->name} uses the school's fixed gradebook categories. Teachers add items inside them; the Admin edits the categories on Gradebook Template.");
        }
    }

    /**
     * A teacher may only touch an assessment that lives in a category for a section + subject
     * they are actually assigned to teach — the same scoping the gradebook index enforces.
     */
    protected function assertTeachesAssessment(Request $request, Assessment $assessment): AssessmentCategory
    {
        $category = $assessment->category;
        abort_if($category === null, 404);

        $this->assertTeaches($request, $category->section_id, $category->subject_id);

        return $category;
    }

    /**
     * Download a per-assessment score sheet pre-filled with the section roster so the teacher
     * only has to type the score column, then re-upload it via importScores().
     */
    public function scoresTemplate(Request $request, Assessment $assessment): Response
    {
        $category = $this->assertTeachesAssessment($request, $assessment);
        $section = Section::findOrFail($category->section_id);

        $class = new Students($section->enrollments()->with('student')->where('status', 'Active')->get()->pluck('student'));
        $roster = $this->gradebookRows($section, $class, $this->reopeningOf($category->term, $section->id))['rows'];

        $csv = "student_id_number,name,score\n";
        foreach ($roster as $student) {
            $name = str_replace('"', '""', (string) $student->name);
            $csv .= "{$student->student_id_number},\"{$name}\",\n";
        }

        $filename = 'scores_'.\Illuminate\Support\Str::slug($assessment->name).'.csv';

        return response($csv, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * Bulk-import scores for a single assessment from the filled-in template. Rows are matched to
     * the roster by student_id_number; a row is reported and skipped (never partially saved) when
     * the student is not in this section, the score is blank, non-numeric, negative, or above the
     * assessment's max score. Mirrors the Registrar's student importer for a familiar workflow.
     */
    public function importScores(Request $request, Assessment $assessment, AuditService $audit)
    {
        abort_if($assessment->category === null, 404);
        $category = $assessment->category;
        $this->assertTeachesFor($request, 'Score file', $category->section_id, $category->subject_id);
        $reopening = $this->assertScoresOpen($category->term, $category->section_id);
        $this->refuseArchived($assessment);

        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:10240'],
        ]);

        $teacher = $request->user()->staffProfile;
        $section = Section::findOrFail($category->section_id);
        $inClass = $this->rosterIds($section->id);
        $rosterIds = $this->rosterIds($section->id, $reopening);

        $import = new AssessmentScoresImport;
        Excel::import($import, $request->file('file'));

        $updated = [];
        $skipped = [];
        $errors = [];
        $changes = [];
        $outside = [];

        \Illuminate\Support\Facades\DB::transaction(function () use ($import, $assessment, $category, $section, $teacher, $reopening, $inClass, $rosterIds, &$updated, &$skipped, &$errors, &$changes, &$outside) {
            $this->holdScoresOpen($category->term_id, $section->id, $reopening, [$assessment->id]);
            foreach ($import->rows as $i => $row) {
                $rowNum = $i + 2;

                $idNumber = trim((string) ($row['student_id_number'] ?? ''));
                $rawScore = trim((string) ($row['score'] ?? ''));

                if ($idNumber === '') {
                    $errors[] = "Row {$rowNum}: missing student_id_number.";

                    continue;
                }

                if ($rawScore === '') {
                    $skipped[] = "Row {$rowNum}: {$idNumber} — blank score, skipped.";

                    continue;
                }

                if (! is_numeric($rawScore)) {
                    $errors[] = "Row {$rowNum}: {$idNumber} — score \"{$rawScore}\" is not a number.";

                    continue;
                }

                $score = (float) $rawScore;
                if ($score < 0 || $score > (float) $assessment->max_score) {
                    $errors[] = "Row {$rowNum}: {$idNumber} — score {$rawScore} is outside 0–{$assessment->max_score}.";

                    continue;
                }

                $student = Student::where('student_id_number', $idNumber)->first();
                if ($student && $reopening && $inClass->contains($student->id) && ! $rosterIds->contains($student->id)) {
                    $errors[] = "Row {$rowNum}: {$idNumber} has no result in {$category->term->name} — skipped.";

                    continue;
                }
                if (! $student || ! $rosterIds->contains($student->id)) {
                    $errors[] = "Row {$rowNum}: {$idNumber} is not enrolled in {$section->name} — skipped.";
                    $outside[] = $student?->id;

                    continue;
                }

                $existing = Grade::where('assessment_id', $assessment->id)->where('student_id', $student->id)->first();
                if ($existing === null || (float) $existing->score !== $score) {
                    $changes[] = [
                        'assessment_id' => $assessment->id,
                        'student_id' => $student->id,
                        'from' => $existing?->score,
                        'to' => $score,
                    ];
                }

                Grade::updateOrCreate(
                    ['assessment_id' => $assessment->id, 'student_id' => $student->id],
                    ['score' => $score, 'entered_by' => $teacher->id]
                );

                $updated[] = "Row {$rowNum}: {$idNumber} — {$score}";
            }
        });

        // One entry a file for rows of students in another class (a mistyped ID number is no student).
        if ($outside = array_filter($outside)) {
            app(ClassCheck::class)->record($request->user(), ClassCheck::NOT_IN_CLASS, 'Score file', collect([$section]), $outside);
        }
        $audit->log($request->user(), "Bulk-imported scores for assessment \"{$assessment->name}\" (".count($updated).' saved)', 'Assessment', $assessment->id, ($changes || $reopening ? array_filter(['changes' => $changes ?: null, 'reopening' => $reopening?->id]) : null));

        return back()
            ->with('status', count($updated).' score(s) imported, '.count($skipped).' skipped, '.count($errors).' error(s).')
            ->with('scoreImportResults', ['assessment' => $assessment->name, 'updated' => $updated, 'skipped' => $skipped, 'errors' => $errors]);
    }

    public function saveScores(Request $request, AuditService $audit)
    {
        $data = $request->validate([
            'section_id' => ['required', 'exists:sections,id'],
            'subject_id' => ['required', 'exists:subjects,id'],
            'term_id' => ['required', 'exists:terms,id'],
            'scores' => ['array'],
            'scores.*.*' => ['nullable', 'numeric', 'min:0'],
        ]);

        $this->assertTeachesFor($request, 'Scores', (int) $data['section_id'], (int) $data['subject_id'], collect($data['scores'] ?? [])->flatMap(fn ($row) => array_keys((array) $row)));
        $reopening = $this->assertScoresOpen(Term::find($data['term_id']), (int) $data['section_id']);

        $changes = $this->writeScores($request, 'Scores', (int) $data['section_id'], (int) $data['subject_id'], $data['scores'] ?? [], (int) $data['term_id'], $reopening);

        $audit->log($request->user(), 'Entered grades', 'Section', $data['section_id'], array_filter(['changes' => $changes ?: null, 'reopening' => $reopening?->id]) ?: null);

        return back()->with('status', 'Gradebook saved.');
    }

    /**
     * Validate and save [assessmentId => [studentId => score]] for one section + subject, all or
     * nothing. Every assessment must belong to that section + subject (and to $termId, the term whose
     * lock was checked, so an open term's id can't change a locked term's mark), every student must be on
     * its active roster (in a reopened class: have a result in the term), and each score must be within 0..max_score. Blank scores are skipped.
     *
     * @return list<array{assessment_id: int, student_id: int, from: mixed, to: float}>
     */
    protected function writeScores(Request $request, string $what, int $sectionId, int $subjectId, array $scores, ?int $termId = null, ?TermReopening $reopening = null): array
    {
        $assessments = Assessment::with('category')->whereIn('id', array_keys($scores))->get()->keyBy('id');
        $errors = [];
        $typed = [];
        $check = app(ClassCheck::class);

        foreach ($scores as $assessmentId => $studentScores) {
            $assessment = $assessments->get((int) $assessmentId);
            $check->guard($request->user(), $what, fn () => abort_if(! $assessment || $assessment->category->section_id !== $sectionId || $assessment->category->subject_id !== $subjectId
                || ($termId !== null && (int) $assessment->category->term_id !== $termId),
                403, 'That item does not belong to your class and subject in this term.'), $sectionId, array_keys((array) $studentScores), details: ['assessment' => (int) $assessmentId]);
            $this->refuseArchived($assessment);
            foreach (array_filter((array) $studentScores, fn ($score) => $score !== null && $score !== '') as $studentId => $score) {
                $typed[$studentId][] = "{$assessment->name}: {$score}";
            }
        }
        $this->refuseWithoutResult($sectionId, $reopening, array_keys($typed));
        $check->assertOnList($request->user(), $what, Section::findOrFail($sectionId), array_map(fn ($lines) => implode(' · ', $lines), $typed), $this->rosterIds($sectionId, $reopening));

        foreach ($scores as $assessmentId => $studentScores) {
            $assessment = $assessments->get((int) $assessmentId);
            foreach ((array) $studentScores as $studentId => $score) {
                if ($score === null || $score === '') {
                    continue;
                }
                if ((float) $score > (float) $assessment->max_score) {
                    $errors["scores.{$assessmentId}.{$studentId}"] = "A score of {$score} is above the maximum of ".rtrim(rtrim(number_format($assessment->max_score, 2), '0'), '.')." for {$assessment->name}.";
                }
            }
        }

        if ($errors) {
            throw \Illuminate\Validation\ValidationException::withMessages($errors);
        }

        $teacher = $request->user()->staffProfile;
        $changes = [];

        \Illuminate\Support\Facades\DB::transaction(function () use ($scores, $teacher, $assessments, $sectionId, $reopening, &$changes) {
            if ($assessments->isNotEmpty()) {
                // One page is one term's: every item was checked against it above.
                $this->holdScoresOpen($assessments->first()->category->term_id, $sectionId, $reopening, $assessments->modelKeys());
            }
            foreach ($scores as $assessmentId => $studentScores) {
                foreach ((array) $studentScores as $studentId => $score) {
                    if ($score === null || $score === '') {
                        continue;
                    }

                    $existing = Grade::where('assessment_id', $assessmentId)->where('student_id', $studentId)->first();

                    // Record only genuine value changes (a new grade, or a different score) so the
                    // audit detail reconstructs exactly what a teacher altered.
                    if ($existing === null || (float) $existing->score !== (float) $score) {
                        $changes[] = [
                            'assessment_id' => (int) $assessmentId,
                            'student_id' => (int) $studentId,
                            'from' => $existing?->score,
                            'to' => (float) $score,
                        ];
                    }

                    Grade::updateOrCreate(
                        ['assessment_id' => $assessmentId, 'student_id' => $studentId],
                        ['score' => $score, 'entered_by' => $teacher->id]
                    );
                }
            }
        });

        return $changes;
    }

    /**
     * One item, whole class: a fast entry screen (one row per student, Enter/Tab to move on,
     * one save for everyone).
     */
    public function itemScores(Request $request, Assessment $assessment)
    {
        $category = $this->assertTeachesAssessment($request, $assessment);
        $section = Section::findOrFail($category->section_id);
        $term = $category->term;

        $class = new Students($section->enrollments()->with('student')->where('status', 'Active')->get()
            ->pluck('student')->filter()->sortBy('name')->values());
        $reopening = $this->reopeningOf($term, $section->id);
        ['rows' => $roster, 'without' => $without] = $this->gradebookRows($section, $class, $reopening);
        $grades = $assessment->grades()->whereIn('student_id', $roster->pluck('id'))->get()->keyBy('student_id');

        // Neighbouring items in the same category, for quick next/previous navigation.
        $siblings = Assessment::where('category_id', $category->id)->orderBy('id')->get(['id', 'name']);
        $index = $siblings->search(fn ($s) => $s->id === $assessment->id);

        return view('teacher.gradebook.item-scores', [
            'assessment' => $assessment,
            'category' => $category,
            'section' => $section,
            'subject' => Subject::find($category->subject_id),
            'term' => $term,
            'roster' => $roster,
            'without' => $without,
            'reopening' => $reopening,
            'counted' => $reopening ? app(TermReopeningService::class)->counted($reopening)[$section->id] ?? [] : [],
            'grades' => $grades,
            'previous' => $index > 0 ? $siblings[$index - 1] : null,
            'next' => $index !== false && $index < $siblings->count() - 1 ? $siblings[$index + 1] : null,
            'backUrl' => route('teacher.gradebook.index', ['section' => $section->id, 'subject' => $category->subject_id, 'term' => $term?->id]),
        ]);
    }

    public function saveItemScores(Request $request, Assessment $assessment, AuditService $audit)
    {
        abort_if($assessment->category === null, 404);
        $category = $assessment->category;
        $this->assertTeachesFor($request, 'Scores for one item', $category->section_id, $category->subject_id, array_keys((array) $request->input('scores')));
        $reopening = $this->assertScoresOpen($category->term, $category->section_id);
        $this->refuseArchived($assessment);

        $data = $request->validate([
            'scores' => ['array'],
            'scores.*' => ['nullable', 'numeric', 'min:0'],
        ], ['scores.*.numeric' => 'Scores must be numbers.', 'scores.*.min' => 'Scores cannot be negative.']);

        $changes = $this->writeScores($request, 'Scores for one item', $category->section_id, $category->subject_id, [$assessment->id => $data['scores'] ?? []], reopening: $reopening);

        $audit->log($request->user(), "Entered scores for item \"{$assessment->name}\"", 'Assessment', $assessment->id, array_filter(['changes' => $changes ?: null, 'reopening' => $reopening?->id]) ?: null);

        $saved = collect($data['scores'] ?? [])->filter(fn ($s) => $s !== null && $s !== '')->count();

        return back()->with('status', "Saved {$saved} ".str('score')->plural($saved)." for {$assessment->name} (".count($changes).' changed).');
    }

    public function saveComment(Request $request, AuditService $audit)
    {
        $data = $request->validate([
            'student_id' => ['required', 'exists:students,id'],
            'term_id' => ['required', 'exists:terms,id'],
            'comment' => ['required', 'string', 'max:500'],
        ]);

        $teacher = $request->user()->staffProfile;

        // Report-card comments are written by the student's homeroom teacher only, this school year.
        $homeroomSection = $this->commentSections($request, 'Report-card comment', [$data['student_id'] => $data['comment']], Term::find($data['term_id']), single: true)->get((int) $data['student_id']);
        $reopening = $this->assertScoresOpen(Term::find($data['term_id']), (int) $homeroomSection);

        $comment = \Illuminate\Support\Facades\DB::transaction(function () use ($data, $homeroomSection, $teacher, $reopening) {
            $this->holdScoresOpen((int) $data['term_id'], (int) $homeroomSection, $reopening);

            return $this->writeComment((int) $data['student_id'], (int) $data['term_id'], $teacher->id, $data['comment'], $reopening);
        });

        $audit->log($request->user(), 'Saved report-card comment', 'ReportCardComment', $comment->id, $reopening ? ['reopening' => $reopening->id, 'pending' => true] : null);

        return back()->with('status', $reopening ? 'Comment saved. Families see it when the class is locked again.' : 'Comment saved.');
    }

    /**
     * Every homeroom student's comment in one save (usability review TCH-2). Blank boxes are skipped;
     * every other comment must be for a homeroom student of this school year, or nothing is saved.
     */
    public function saveComments(Request $request, AuditService $audit)
    {
        $data = $request->validate([
            'term_id' => ['required', 'exists:terms,id'],
            'comments' => ['required', 'array'],
            'comments.*' => ['nullable', 'string', 'max:500'],
        ], ['comments.*.max' => 'A comment can be at most 500 characters.']);

        $term = Term::find($data['term_id']);
        $teacher = $request->user()->staffProfile;

        $written = collect($data['comments'])->map(fn ($c) => trim((string) $c))->filter(fn ($c) => $c !== '');
        $sectionOf = $this->commentSections($request, 'Report-card comments', $written->all(), $term);
        if ($sectionOf->isEmpty()) {
            $this->assertTermUnlocked($term);
        }
        // Locked: every class written to must be reopened (PR B); its comments wait as pending edits.
        $reopenings = $sectionOf->unique()->mapWithKeys(fn ($sectionId) => [$sectionId => $this->assertScoresOpen($term, (int) $sectionId)]);

        $changed = 0;
        \Illuminate\Support\Facades\DB::transaction(function () use ($written, $data, $teacher, $request, $audit, $sectionOf, $reopenings, &$changed) {
            // The term first, as "Lock again" does: the two can't block each other, and a reopen just closed is seen.
            $locked = Term::sharedLock()->findOrFail($data['term_id']);
            $reopenings = $reopenings->map(fn ($r, $sectionId) => $this->assertScoresOpen($locked, (int) $sectionId));
            $existing = ReportCardComment::where('term_id', $data['term_id'])->whereIn('student_id', $written->keys())->get()->keyBy('student_id');
            foreach ($written as $studentId => $text) {
                $reopening = $reopenings[$sectionOf[$studentId]] ?? null;
                $row = $existing->get($studentId);
                if (($reopening ? ($row?->pending_comment ?? $row?->comment) : $row?->comment) === $text) {
                    continue;
                }
                $comment = $this->writeComment((int) $studentId, (int) $data['term_id'], $teacher->id, $text, $reopening);
                $audit->log($request->user(), 'Saved report-card comment', 'ReportCardComment', $comment->id, $reopening ? ['reopening' => $reopening->id, 'pending' => true] : null);
                $changed++;
            }
        });

        return back()->with('status', $changed === 0 ? 'No comments changed.' : "{$changed} ".str('comment')->plural($changed).' saved.'
            .($reopenings->filter()->isNotEmpty() ? ' Families see them when the class is locked again.' : ''));
    }

    /**
     * The homeroom class of each student a comment is written for. A teacher with no homeroom class gets
     * a 403; a student not in it (any more) refuses the save and keeps what was typed. While the class is
     * reopened, those who left with a result in the term are in it too.
     *
     * @param  array<int|string, string>  $written  student id => comment
     * @return \Illuminate\Support\Collection<int, int> student id => section id
     */
    private function commentSections(Request $request, string $what, array $written, ?Term $term, bool $single = false): \Illuminate\Support\Collection
    {
        $check = app(ClassCheck::class);
        $homerooms = app(TeacherScope::class)->homerooms($request->user()->staffProfile);
        $check->guard($request->user(), $what, fn () => abort_if($homerooms->isEmpty(), 403, 'Only the homeroom teacher can write report-card comments.'), null, array_keys($written));
        $sectionOf = \App\Models\Enrollment::where('status', 'Active')->whereIn('section_id', $homerooms->pluck('id'))
            ->whereIn('student_id', array_keys($written))->pluck('section_id', 'student_id');
        foreach ($homerooms as $homeroom) {
            if ($reopening = $this->reopeningOf($term, $homeroom->id)) {
                $sectionOf = $sectionOf->union($this->rosterIds($homeroom->id, $reopening)->intersect(array_keys($written))->mapWithKeys(fn ($id) => [$id => $homeroom->id]));
            }
        }
        $check->assertOnList($request->user(), $what, $homerooms, $written, $sectionOf->keys(), single: $single);

        return $sectionOf;
    }

    /** Saves a comment, or while the class is reopened a pending edit published when it is frozen again. */
    private function writeComment(int $studentId, int $termId, int $staffId, string $text, ?\App\Models\TermReopening $reopening): ReportCardComment
    {
        $row = ReportCardComment::firstOrNew(['student_id' => $studentId, 'term_id' => $termId]);
        $row->staff_id = $staffId;
        if ($reopening) {
            $row->pending_comment = $text;
        } else {
            $row->comment = $text;
        }
        $row->save();

        return $row;
    }
}
