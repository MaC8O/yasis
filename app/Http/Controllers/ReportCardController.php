<?php

namespace App\Http\Controllers;

use App\Http\Requests\Teacher\SavePersonalityRatingsRequest;
use App\Models\AcademicYear;
use App\Models\PersonalityRating;
use App\Models\ReportAcknowledgement;
use App\Models\ReportRule;
use App\Models\ResultFreeze;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentResult;
use App\Models\Term;
use App\Services\AttendanceScoreService;
use App\Services\ClassCheck;
use App\Services\ReportCardActionsService;
use App\Services\ReportCardService;
use App\Services\TeacherScope;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

/**
 * Report cards for staff (§7.1): the homeroom teacher (their own sections: ratings, confirmation,
 * eligibility flags) and the Registrar, VP and Principal (every section, read-only). A card for an
 * open term is provisional. The attendance-eligibility list (§8) is for the VP and Principal.
 */
class ReportCardController extends Controller
{
    public function __construct(private ReportCardService $cards, private ReportCardActionsService $actions) {}

    /** Sections this person may see report cards for in the active year. */
    private function sections(Request $request)
    {
        $year = AcademicYear::where('is_active', true)->first();
        $query = Section::where('academic_year_id', $year?->id)->whereNull('archived_at')->orderByGradeLevel()->orderBy('name');
        if ($this->isTeacherOnly($request)) {
            $query->whereIn('id', app(TeacherScope::class)->homerooms($request->user()->staffProfile ?? 0)->pluck('id'));
        }

        return $query->get();
    }

    private function isTeacherOnly(Request $request): bool
    {
        return ! $request->user()->hasAnyRole(['registrar', 'vp_academic', 'principal']);
    }

    /**
     * Only the class's homeroom teacher, this school year, rates and confirms (phase 11b): after a
     * rollover last year's cards can't be confirmed; the Principal's release is the sign-off, and
     * the Principal is shown last year's unconfirmed classes.
     */
    private function assertHomeroom(Request $request, Section $section, string $what, iterable $studentIds = []): void
    {
        app(ClassCheck::class)->guard($request->user(), $what, fn () => app(TeacherScope::class)->assertHomeroom($request->user()->staffProfile ?? 0, $section->id), $section->id, $studentIds);
    }

    private function assertCanSee(Request $request, Section $section): void
    {
        abort_unless($this->sections($request)->contains('id', $section->id), 403, 'You can only see report cards for your own class.');
    }

    public function index(Request $request, AttendanceScoreService $attendance)
    {
        $sections = $this->sections($request);
        abort_if($sections->isEmpty(), 403, 'You are not the class teacher of any section this year.');
        $section = $sections->firstWhere('id', $request->integer('section')) ?? $sections->first();
        $terms = Term::where('academic_year_id', $section->academic_year_id)->orderBy('sequence')->get();
        $term = $terms->firstWhere('id', $request->integer('term'))
            ?? $terms->first(fn ($t) => $t->start_date->lte(today()) && $t->end_date->gte(today())) ?? $terms->last();

        $roster = Student::whereIn('id', $this->actions->roster($section, $term))->orderBy('name')->get();
        $att = $attendance->forSectionTerm($section, $term)['students'];
        // A locked term shows the figures frozen with it, as the card does, so the two never disagree.
        $freeze = $term->is_locked ? ResultFreeze::active()->where('term_id', $term->id)->latest('id')->first() : null;
        if ($freeze) {
            $frozen = StudentResult::where('result_freeze_id', $freeze->id)->where('section_id', $section->id)->current()
                ->whereNotNull('days_absent')->get(['student_id', 'days_absent', 'attendance_pct'])->keyBy('student_id');
            foreach ($frozen as $studentId => $row) {
                $att[$studentId] = ['days_absent' => (int) $row->days_absent, 'pct' => $row->attendance_pct === null ? null : (string) $row->attendance_pct, 'frozen' => true]
                    + ($att[$studentId] ?? []);
            }
        }
        $minimum = ReportRule::minAttendancePct();
        $left = $this->actions->leftIn($section, $term);
        $acks = ReportAcknowledgement::current()->where('term_id', $term->id)->whereIn('student_id', $roster->pluck('id')->concat($left->pluck('id')))->get();

        return view('report-cards.index', [
            'sections' => $sections,
            'section' => $section,
            'terms' => $terms,
            'term' => $term,
            'roster' => $roster,
            'left' => $left,
            // The class, and those who left with a result in the term.
            'toConfirm' => $this->actions->toConfirm(collect([$section->id]), $term)->get($section->id, collect()),
            'attendance' => $att,
            'minimum' => $minimum,
            'below' => collect($this->actions->belowMinimumAttendance($term, collect([$section])))->keyBy('student_id'),
            'aboveSubject' => collect($this->actions->aboveSubjectAbsence($term, collect([$section])))->keyBy('student_id'),
            'checksYear' => ReportCardActionsService::checksYear(),
            'wholePeriod' => ReportCardActionsService::wholePeriod(),
            'subjectLimit' => ReportCardActionsService::subjectAbsenceLimit(),
            'confirmed' => $acks->where('role', ReportAcknowledgement::CLASS_TEACHER)->pluck('student_id')->all(),
            'guardianAcks' => $acks->where('role', ReportAcknowledgement::GUARDIAN)->pluck('student_id')->all(),
            // The teacher sees a pending edit (made while the class is reopened, PR B) in place of the published rating.
            'ratings' => PersonalityRating::where('term_id', $term->id)->whereIn('student_id', $roster->pluck('id'))->get()->groupBy('student_id')
                ->map(fn ($rows) => $rows->mapWithKeys(fn ($r) => [$r->trait => $r->pending_rating ?? $r->rating])),
            'openReopening' => \App\Models\TermReopening::with(['requestedBy', 'decidedBy'])->open()->where('term_id', $term->id)
                ->whereHas('sections', fn ($q) => $q->where('section_id', $section->id))->latest('id')->first(),
            'isHomeroom' => app(TeacherScope::class)->isHomeroom($request->user()->staffProfile ?? 0, $section->id),
        ]);
    }

    public function show(Request $request, Section $section, Term $term, Student $student)
    {
        $this->assertCanSee($request, $section);
        $card = $this->card($student, $term, $section);

        return view('report-cards.show', ['card' => $card, 'pdfUrl' => route('report-cards.pdf', [$section, $term, $student]),
            'backUrl' => route('report-cards.index', ['section' => $section->id, 'term' => $term->id])]);
    }

    public function pdf(Request $request, Section $section, Term $term, Student $student)
    {
        $this->assertCanSee($request, $section);

        return self::stream($this->card($student, $term, $section));
    }

    public function savePersonality(SavePersonalityRatingsRequest $request, Section $section, Term $term)
    {
        $data = $request->validated();
        $label = fn ($trait) => ucfirst(strtolower(PersonalityRating::TRAITS[$trait] ?? (string) $trait));
        $typed = collect($data['ratings'] ?? [])->map(fn ($traits) => collect($traits)->filter(fn ($r) => $r !== null && $r !== '')->map(fn ($r, $trait) => $label($trait).': '.$r)->implode(' · '))
            ->filter(fn ($text) => $text !== '');
        $this->assertHomeroom($request, $section, 'Personality ratings', $typed->keys());
        abort_unless($term->academic_year_id === $section->academic_year_id, 404);
        app(ClassCheck::class)->assertOnList($request->user(), 'Personality ratings', $section, $typed->all(), $this->actions->roster($section, $term));
        $changed = $this->actions->savePersonality($section, $term, $data['ratings'] ?? [], $request->user());

        return back()->with('status', $changed ? "Saved {$changed} ".str('rating')->plural($changed).'.' : 'No ratings changed.');
    }

    public function confirm(Request $request, Section $section, Term $term)
    {
        $this->assertHomeroom($request, $section, 'Confirm reports');
        abort_unless($term->academic_year_id === $section->academic_year_id, 404);
        $count = $this->actions->confirm($section, $term, $request->user());

        return back()->with('status', "Confirmed {$count} ".str('report')->plural($count)." for {$term->name}.");
    }

    /** VP and Principal: students below the minimum attendance this term (§8). Flagged only. */
    public function attendance(Request $request)
    {
        $year = AcademicYear::where('is_active', true)->first();
        $terms = $year?->terms()->orderBy('sequence')->get() ?? collect();
        $term = $terms->firstWhere('id', $request->integer('term'))
            ?? $terms->first(fn ($t) => $t->start_date->lte(today()) && $t->end_date->gte(today())) ?? $terms->last();

        return view('report-cards.attendance', [
            'terms' => $terms,
            'term' => $term,
            'minimum' => ReportRule::minAttendancePct(),
            'below' => $term ? $this->actions->belowMinimumAttendance($term) : [],
            'aboveSubject' => $term ? $this->actions->aboveSubjectAbsence($term) : [],
            'checksYear' => ReportCardActionsService::checksYear(),
            'wholePeriod' => ReportCardActionsService::wholePeriod(),
            'subjectLimit' => ReportCardActionsService::subjectAbsenceLimit(),
            'rules' => AttendanceScoreService::rules(),
        ]);
    }

    private function card(Student $student, Term $term, Section $section): array
    {
        $card = $this->cards->build($student, $term);
        abort_if(! $card || $card['section']->id !== $section->id, 404, 'This student has no report card in this section for that term.');

        return $card;
    }

    /** The booklet PDF: A4 landscape, two columns per page, two pages. */
    public static function stream(array $card)
    {
        $name = 'report-card-'.$card['student']->student_id_number.'-'.str($card['term']->name)->slug().'.pdf';

        return Pdf::loadView('report-cards.pdf', ['card' => $card])->setPaper('a4', 'landscape')->stream($name);
    }

    /** Student or guardian access: released terms only. */
    public static function assertReleased(Term $term): void
    {
        abort_unless($term->results_released, 403, "This term's results have not been released yet.");
    }
}
