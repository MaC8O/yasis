<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\LessonAttendance;
use App\Models\ReportRule;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Term;
use App\Support\TimeAway;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Lesson attendance, PR 2: the figures the views show, all worked out from `lesson_attendance` and
 * the published timetables. None of them feeds the report card, the 10% attendance mark or the 80%
 * rule: those still come from the daily register.
 *
 * One unit everywhere: a period. A double period is two periods held and two records, so held =
 * taken + not taken always adds up (until the school answers L35). Late arrivals are shown as they
 * are, never turned into absences (L37). A lesson never taken is left out of the percentages and
 * listed as not taken (the administrator's rule `lesson_not_taken`).
 *
 * "Held" means the timetabled periods on school days from the term's start up to now: holidays,
 * term breaks and days with no published timetable don't count, nor a period today that hasn't
 * started yet.
 */
class LessonAttendanceSummary
{
    public const LABELS = ['Present' => 'Present', 'Tardy' => 'Late', 'Absent' => 'Absent', 'Excused' => 'Excused'];

    public function __construct(private LessonAttendanceService $lessons, private SchoolDays $schoolDays) {}

    /** The active year's terms that have started, and the chosen one (default: the term today falls in, else the last started). */
    public static function terms(?int $termId): array
    {
        $year = AcademicYear::where('is_active', true)->first();
        $terms = $year ? $year->terms()->whereDate('start_date', '<=', today())->orderBy('sequence')->get() : collect();
        $term = $terms->firstWhere('id', $termId)
            ?? $terms->first(fn (Term $t) => $t->end_date->gte(today())) ?? $terms->last();

        return [$terms, $term];
    }

    /** From the term's start to its end or today, whichever comes first; null before it starts. */
    public static function range(Term $term): ?array
    {
        $to = $term->end_date->copy()->min(today())->startOfDay();

        return $term->start_date->lte($to) ? [$term->start_date->copy()->startOfDay(), $to] : null;
    }

    /**
     * The class's lessons held in the term so far: list of ['date' => Y-m-d, 'lesson' => lesson], a
     * lesson today only once it has started.
     */
    public function held(Section $section, Term $term): array
    {
        if (! ($range = self::range($term))) {
            return [];
        }
        $now = now()->format('H:i');
        $out = [];
        foreach ($this->lessons->lessonsBetween($section, ...$range) as $date => $lessons) {
            foreach ($lessons as $lesson) {
                if ($date < today()->toDateString() || $lesson['start'] <= $now) {
                    $out[] = ['date' => $date, 'lesson' => $lesson];
                }
            }
        }

        return $out;
    }

    /** The periods with at least one record in the term: "Y-m-d|period|subject" => true. */
    public function takenKeys(Section $section, Term $term): array
    {
        return LessonAttendance::where('section_id', $section->id)->where('term_id', $term->id)
            ->select('lesson_date', 'period_number', 'subject_id')->distinct()->get()
            ->mapWithKeys(fn ($r) => [Carbon::parse($r->lesson_date)->toDateString().'|'.$r->period_number.'|'.$r->subject_id => true])->all();
    }

    /**
     * Held, taken and not taken (in periods), and the lessons not taken (a double once), oldest first.
     *
     * @return array{held: int, taken: int, not_taken: int, missing: list<array>}
     */
    public function coverage(Section $section, Term $term, ?int $teacherId = null): array
    {
        $taken = $this->takenKeys($section, $term);
        $out = ['held' => 0, 'taken' => 0, 'not_taken' => 0, 'missing' => []];
        foreach ($this->held($section, $term) as $h) {
            if ($teacherId !== null && $h['lesson']['teacher_id'] !== $teacherId) {
                continue;
            }
            $n = count($h['lesson']['periods']);
            $out['held'] += $n;
            $done = isset($taken[$h['date'].'|'.$h['lesson']['periods'][0].'|'.$h['lesson']['subject_id']]);
            $out[$done ? 'taken' : 'not_taken'] += $n;
            if (! $done) {
                $out['missing'][] = $h + ['section' => $section];
            }
        }

        return $out;
    }

    /** Counts by status with the percentage: (Present + Late) / recorded. */
    public static function figures(iterable $byStatus): array
    {
        $f = ['Present' => 0, 'Tardy' => 0, 'Absent' => 0, 'Excused' => 0];
        foreach ($byStatus as $status => $n) {
            $f[$status] = ($f[$status] ?? 0) + (int) $n;
        }
        $f['recorded'] = $f['Present'] + $f['Tardy'] + $f['Absent'] + $f['Excused'];
        $f['pct'] = $f['recorded'] ? (int) round(100 * ($f['Present'] + $f['Tardy']) / $f['recorded']) : null;

        return $f;
    }

    /** The whole class's figures for the term. */
    public function classFigures(Section $section, Term $term): array
    {
        return self::figures(TimeAway::forSections([$section->id])->exclude(LessonAttendance::where('section_id', $section->id)->where('term_id', $term->id), 'lesson_date')
            ->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status'));
    }

    /**
     * Per student and subject: ['subjects' => [subject_id => name], 'students' => roster,
     * 'cells' => [student_id][subject_id] => figures, 'bySubject' => [subject_id => figures + teacher]].
     * The subjects are those timetabled or recorded in the term; a student off a track subject's list has no cell.
     */
    public function grid(Section $section, Term $term): array
    {
        $held = $this->held($section, $term);
        $away = TimeAway::forSections([$section->id]);
        $rows = $away->exclude(LessonAttendance::where('section_id', $section->id)->where('term_id', $term->id), 'lesson_date')
            ->selectRaw('student_id, subject_id, status, COUNT(*) as n')->groupBy('student_id', 'subject_id', 'status')->get();
        $subjects = [];
        $teachers = [];
        foreach ($held as $h) {
            $subjects[$h['lesson']['subject_id']] ??= $h['lesson']['subject'];
            if ($h['lesson']['teacher']) {
                $teachers[$h['lesson']['subject_id']][$h['lesson']['teacher']] = true;
            }
        }
        $missingNames = Subject::whereIn('id', $rows->pluck('subject_id')->unique()->diff(array_keys($subjects)))->pluck('name', 'id');
        foreach ($missingNames as $id => $name) {
            $subjects[$id] = $name;
        }
        $cells = [];
        foreach ($rows->groupBy('student_id') as $studentId => $byStudent) {
            foreach ($byStudent->groupBy('subject_id') as $subjectId => $r) {
                $cells[$studentId][$subjectId] = self::figures($r->pluck('n', 'status'));
            }
        }
        $coverage = [];
        $taken = $this->takenKeys($section, $term);
        foreach ($held as $h) {
            $c = &$coverage[$h['lesson']['subject_id']];
            $c ??= ['held' => 0, 'not_taken' => 0];
            $c['held'] += count($h['lesson']['periods']);
            if (! isset($taken[$h['date'].'|'.$h['lesson']['periods'][0].'|'.$h['lesson']['subject_id']])) {
                $c['not_taken'] += count($h['lesson']['periods']);
            }
            unset($c);
        }
        $bySubject = [];
        foreach ($subjects as $id => $name) {
            $bySubject[$id] = self::figures($rows->where('subject_id', $id)->groupBy('status')->map->sum('n'))
                + ['held' => $coverage[$id]['held'] ?? 0, 'not_taken' => $coverage[$id]['not_taken'] ?? 0,
                    'teacher' => implode(', ', array_keys($teachers[$id] ?? [])) ?: null];
        }
        // A student who left stays in the terms they were in, with their last school day; one who came back isn't in a term they missed.
        $students = $section->enrollments()->whereIn('status', ['Active', 'Left'])->with(['student' => fn ($q) => $q->select(Student::BASIC)])->get()
            ->reject(fn ($e) => $away->throughout($e->student_id, $term->start_date, $term->end_date))
            ->pluck('student')->filter()->each(fn ($s) => $s->setAttribute('left_on', $away->leftBefore($s->id, $term->end_date)))->sortBy('name')->values();

        return ['subjects' => $subjects, 'students' => $students, 'cells' => $cells, 'bySubject' => $bySubject];
    }

    /**
     * "Present for the day but missed a lesson": the daily register says Present or Late, and the
     * lesson says Absent (an Excused lesson isn't counted). A double period is one line.
     */
    public function missed(Section $section, Term $term): Collection
    {
        $rows = TimeAway::forSections([$section->id])->exclude(DB::table('lesson_attendance as la'), 'la.lesson_date', 'la.student_id')
            ->join('attendance_records as ar', fn ($j) => $j->on('ar.student_id', '=', 'la.student_id')->on('ar.section_id', '=', 'la.section_id')->on('ar.attendance_date', '=', 'la.lesson_date'))
            ->where('la.section_id', $section->id)->where('la.term_id', $term->id)->where('la.status', 'Absent')->whereIn('ar.status', ['Present', 'Tardy'])
            ->orderBy('la.lesson_date')->orderBy('la.period_number')
            ->get(['la.student_id', 'la.lesson_date', 'la.period_number', 'la.subject_id', 'la.teacher_id', 'ar.status as day_status']);
        $students = Student::whereIn('id', $rows->pluck('student_id')->unique())->pluck('name', 'id');
        $subjects = Subject::whereIn('id', $rows->pluck('subject_id')->unique())->pluck('name', 'id');
        $teachers = StaffProfile::with('user')->whereIn('id', $rows->pluck('teacher_id')->filter()->unique())->get()->mapWithKeys(fn ($t) => [$t->id => $t->user?->name]);

        return $rows->groupBy(fn ($r) => $r->student_id.'|'.$r->lesson_date.'|'.$r->subject_id)->map(fn ($g) => [
            'student' => $students[$g[0]->student_id] ?? 'A student', 'date' => Carbon::parse($g[0]->lesson_date),
            'periods' => $g->pluck('period_number')->map(fn ($p) => (int) $p)->all(), 'subject' => $subjects[$g[0]->subject_id] ?? 'Subject',
            'teacher' => $teachers[$g[0]->teacher_id] ?? null, 'day' => $g[0]->day_status === 'Tardy' ? 'Late' : 'Present',
        ])->values();
    }

    /**
     * A student's lesson attendance by subject, for the families' Attendance page: the term's records,
     * or the whole school year's when $term is null. [subject name => figures], by name.
     */
    public function forStudent(Student $student, ?Term $term): array
    {
        $year = $term?->academicYear ?? AcademicYear::where('is_active', true)->first();
        if (! $year) {
            return [];
        }
        $termIds = $term ? [$term->id] : $year->terms()->pluck('id')->all();
        $rows = TimeAway::forStudents([$student->id])->exclude(LessonAttendance::where('student_id', $student->id)->whereIn('term_id', $termIds), 'lesson_date')
            ->whereIn('section_id', $student->currentSectionIds(activeOnly: false))
            ->selectRaw('subject_id, status, COUNT(*) as n')->groupBy('subject_id', 'status')->get();
        $names = Subject::whereIn('id', $rows->pluck('subject_id')->unique())->pluck('name', 'id');

        return $rows->groupBy('subject_id')->mapWithKeys(fn ($r, $id) => [$names[$id] ?? 'Subject' => self::figures($r->pluck('n', 'status'))])
            ->sortKeys()->all();
    }

    /**
     * A teacher's own lessons this term, up to now, with no attendance recorded, oldest first; each
     * says whether the teacher can still record it (inside the window, term not locked).
     */
    public function stillToTake(StaffProfile $teacher): array
    {
        $window = max(0, (int) ReportRule::value('lesson_edit_school_days', '2'));
        $out = [];
        foreach (app(TeacherScope::class)->sections($teacher) as $section) {
            $term = $this->lessons->termOn($section, today());
            if (! $term) {
                continue;
            }
            $days = $this->schoolDays->between($term->start_date, today());
            foreach ($this->coverage($section, $term, $teacher->id)['missing'] as $m) {
                $after = count(array_filter($days, fn ($d) => $d > $m['date']));
                $out[] = $m + ['open' => ! $term->is_locked && $after <= $window];
            }
        }
        usort($out, fn ($a, $b) => [$a['date'], $a['lesson']['start']] <=> [$b['date'], $b['lesson']['start']]);

        return $out;
    }
}
