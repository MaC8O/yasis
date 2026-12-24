<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Section;
use App\Services\LessonAttendanceService;
use App\Services\LessonAttendanceSummary;
use App\Services\TeacherScope;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Lesson attendance, PR 1: one page for teachers and the Registrar. Choose a class and a day; the
 * day's lessons are listed with how many students are recorded; choose a lesson to see or take its
 * list. Teachers see the classes they work in this year; the Registrar every class of the year.
 */
class LessonAttendanceController extends Controller
{
    public function __construct(private LessonAttendanceService $lessons) {}

    public function index(Request $request)
    {
        $request->validate(['date' => ['nullable', 'date'], 'section' => ['nullable', 'integer'], 'period' => ['nullable', 'integer'], 'subject' => ['nullable', 'integer']]);
        $portal = $this->portal($request);
        $sections = $this->sections($request, $portal);
        $section = $sections->firstWhere('id', $request->integer('section')) ?? $sections->first();
        abort_if($request->filled('section') && ! $sections->contains('id', $request->integer('section')), 403, 'That class is not one of yours.');
        $date = Carbon::parse($request->query('date') ?: today())->startOfDay();

        $lessons = $section ? $this->lessons->lessons($section, $date) : [];
        $taken = $section ? $this->lessons->taken($section, $date) : [];
        $lesson = $section && $request->filled('period') ? $this->lessons->lesson($section, $date, $request->integer('period'), $request->integer('subject')) : null;
        $sheet = null;
        if ($lesson) {
            $roster = $this->lessons->roster($section, $lesson, $date);
            $sheet = ['roster' => $roster, 'rows' => $this->lessons->prefill($section, $date, $lesson, $roster), 'check' => $this->lessons->check($request->user(), $section, $date, $lesson)];
        }

        // Lesson attendance PR 2: the teacher's own lessons still to take, and whether they have a homeroom ("By subject").
        $teacher = $portal === 'teacher' ? $request->user()->staffProfile : null;
        $toTake = $teacher ? app(LessonAttendanceSummary::class)->stillToTake($teacher) : [];
        $hasHomeroom = $teacher && app(TeacherScope::class)->homerooms($teacher)->isNotEmpty();

        return view('lesson-attendance.index', compact('portal', 'sections', 'section', 'date', 'lessons', 'taken', 'lesson', 'sheet', 'toTake', 'hasHomeroom'));
    }

    /**
     * Lesson attendance PR 2: the homeroom teacher's class, per subject and per student, for a term,
     * with "present for the day but missed a lesson". Homeroom classes only.
     */
    public function subjects(Request $request, LessonAttendanceSummary $summary)
    {
        $request->validate(['section' => ['nullable', 'integer'], 'term' => ['nullable', 'integer']]);
        $teacher = $request->user()->staffProfile;
        abort_unless($teacher, 403);
        $homerooms = app(TeacherScope::class)->homerooms($teacher)->load('gradeLevel')->sortBy('name')->values();
        abort_if($request->filled('section') && ! $homerooms->contains('id', $request->integer('section')), 403, 'Only your homeroom classes are shown here.');
        $section = $homerooms->firstWhere('id', $request->integer('section')) ?? $homerooms->first();
        [$terms, $term] = LessonAttendanceSummary::terms($request->integer('term') ?: null);

        return view('lesson-attendance.subjects', [
            'homerooms' => $homerooms, 'section' => $section, 'terms' => $terms, 'term' => $term,
            'grid' => $section && $term ? $summary->grid($section, $term) : null,
            'missed' => $section && $term ? $summary->missed($section, $term) : collect(),
        ]);
    }

    public function store(Request $request)
    {
        $portal = $this->portal($request);
        $data = $request->validate([
            'section_id' => ['required', 'integer'], 'date' => ['required', 'date', 'before_or_equal:today'],
            'period' => ['required', 'integer'], 'subject_id' => ['required', 'integer'],
            'statuses' => ['required', 'array'],
            'statuses.*.status' => ['required', Rule::in(LessonAttendanceService::STATUSES)],
            'statuses.*.remark' => ['nullable', 'string', 'max:150'],
        ], ['date.before_or_equal' => 'This lesson is still to come. Attendance is taken on the day.']);
        $section = $this->sections($request, $portal)->firstWhere('id', (int) $data['section_id']);
        app(\App\Services\ClassCheck::class)->guard($request->user(), 'Lesson attendance', fn () => abort_unless($section, 403, 'That class is not one of yours.'), (int) $data['section_id'], array_keys($data['statuses']));
        $date = Carbon::parse($data['date'])->startOfDay();
        $lesson = $this->lessons->lesson($section, $date, (int) $data['period'], (int) $data['subject_id']);
        abort_unless($lesson, 404, 'No such lesson on the timetable that day.');

        $result = $this->lessons->save($request->user(), $section, $date, $lesson, $data['statuses']);
        $c = $result['counts'];
        $response = redirect()->route($portal.'.lesson-attendance.index', ['section' => $section->id, 'date' => $date->toDateString(), 'period' => $lesson['periods'][0], 'subject' => $lesson['subject_id']])
            ->with('status', "{$lesson['subject']}, ".$date->format('j M').': saved for '.array_sum($c).' '.(array_sum($c) === 1 ? 'student' : 'students')." ({$c['Present']} present, {$c['Absent']} absent, {$c['Tardy']} late, {$c['Excused']} excused).");

        return $result['warning'] ? $response->with('warning', $result['warning']) : $response;
    }

    private function portal(Request $request): string
    {
        return $request->routeIs('registrar.*') ? 'registrar' : 'teacher';
    }

    private function sections(Request $request, string $portal)
    {
        if ($portal === 'registrar') {
            $year = AcademicYear::where('is_active', true)->first();

            return $year ? Section::with('gradeLevel')->where('academic_year_id', $year->id)->active()->orderByGradeLevel()->get() : collect();
        }
        $teacher = $request->user()->staffProfile;
        abort_unless($teacher, 403);

        return app(TeacherScope::class)->sections($teacher);
    }
}
