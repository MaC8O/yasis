<?php

namespace App\Services;

use App\Exceptions\ActionRefused;
use App\Models\AbsenceNotice;
use App\Models\AttendanceRecord;
use App\Models\LessonAttendance;
use App\Models\ReportRule;
use App\Models\Section;
use App\Models\StudentTrack;
use App\Models\Term;
use App\Models\TimetableVersion;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Lesson attendance, PR 1: attendance in each timetabled lesson, apart from the daily register.
 *
 * A lesson is one subject (and track) in one class on one date, in one period or, for a double
 * period, two running on. Lessons come from the published timetable in force that day; the teacher
 * from the dated teacher assignment. Chapel and other timetable-only subjects have none while the
 * administrator's rule `lesson_timetable_only` says no.
 *
 * Who may record (`check()`): the lesson's teacher, or the class's homeroom teacher while
 * `lesson_homeroom_may_record` says yes, up to `lesson_edit_school_days` school days after the
 * lesson and never in a locked term; the Registrar any day up to today (a locked term gives the
 * frozen-results warning). Nobody records a lesson that is still to come.
 *
 * The list is pre-filled from the daily register: absent all day is Absent, an Excused day or a
 * guardian's notice is Excused; everyone else Present. Saving never changes the daily register.
 */
class LessonAttendanceService
{
    public const STATUSES = ['Present', 'Absent', 'Tardy', 'Excused'];

    public function __construct(private TimetableClock $clock, private SchoolDays $schoolDays, private TeacherScope $scope, private AuditService $audit) {}

    /**
     * The class's lessons on the date, in time order:
     * [['key', 'periods' => [int], 'subject_id', 'subject', 'track', 'teacher_id', 'teacher', 'start', 'end']].
     */
    public function lessons(Section $section, Carbon $date): array
    {
        $date = $date->copy()->startOfDay();
        if (! in_array($date->dayOfWeekIso, SchoolDays::weekDays(), true) || $this->schoolDays->closedOn($date, $date) !== []) {
            return [];
        }

        return $this->build($this->clock->on($section, $date)['periods'], $date, ReportRule::value('lesson_timetable_only', 'no') === 'yes');
    }

    /**
     * Lesson attendance PR 2: the class's lessons on every school day from $from to $to, as lessons()
     * gives one day: [Y-m-d => lessons]. One query for the timetable versions, one for the closed
     * days; each day's lessons are then worked out in memory (the clock keeps schedules and teachers).
     *
     * @return array<string, array>
     */
    public function lessonsBetween(Section $section, Carbon $from, Carbon $to): array
    {
        if ($from->gt($to)) {
            return [];
        }
        $days = $this->schoolDays->between($from, $to);
        $versions = TimetableVersion::with('entries.subject')->where('section_id', $section->id)->published()
            ->whereDate('effective_from', '<=', $to->toDateString())
            ->where(fn ($q) => $q->whereNull('effective_until')->orWhereDate('effective_until', '>=', $from->toDateString()))
            ->orderByDesc('effective_from')->get();
        $withOnly = ReportRule::value('lesson_timetable_only', 'no') === 'yes';
        $out = [];
        foreach ($days as $day) {
            $date = Carbon::parse($day)->startOfDay();
            $version = $versions->first(fn ($v) => $v->effective_from->lte($date) && (! $v->effective_until || $v->effective_until->gte($date)));
            if ($version && ($lessons = $this->build($this->clock->resolve($section, $version, $date)['periods'], $date, $withOnly)) !== []) {
                $out[$day] = $lessons;
            }
        }

        return $out;
    }

    /** The day's timetable periods grouped into lessons: a double period's second half joins the first. */
    private function build(array $periods, Carbon $date, bool $withOnly): array
    {
        $periods = collect($periods)
            ->filter(fn ($p) => $p['entry']->day === $date->dayOfWeekIso && ($withOnly || ! $p['entry']->subject?->timetable_only))
            ->sortBy(fn ($p) => [$p['slot']->start(), $p['entry']->track ?? ''])->values();
        $lessons = [];
        foreach ($periods as $p) {
            $e = $p['entry'];
            // The second half of a double joins the lesson before it (same subject and track, the period before).
            if ($e->joins_previous) {
                foreach ($lessons as $k => $l) {
                    if ($l['subject_id'] === $e->subject_id && $l['track'] === $e->track && end($l['periods']) === $e->period_number - 1) {
                        $lessons[$k]['periods'][] = $e->period_number;
                        $lessons[$k]['end'] = $p['slot']->end();

                        continue 2;
                    }
                }
            }
            $lessons[] = ['key' => $e->period_number.'-'.$e->subject_id, 'periods' => [$e->period_number], 'subject_id' => $e->subject_id,
                'subject' => ($e->subject?->name ?? 'Subject').($e->track ? ' ('.ucfirst($e->track).')' : ''), 'track' => $e->track,
                'teacher_id' => $p['teacher_id'], 'teacher' => $p['teacher'], 'start' => $p['slot']->start(), 'end' => $p['slot']->end()];
        }

        return $lessons;
    }

    /** The lesson holding the period and subject on the date, or null. */
    public function lesson(Section $section, Carbon $date, int $period, int $subjectId): ?array
    {
        return collect($this->lessons($section, $date))->first(fn ($l) => $l['subject_id'] === $subjectId && in_array($period, $l['periods'], true));
    }

    /** Who is on the lesson's list that day: the class's students, one who left up to their last school day; for a track lesson that track's, and those with no track yet. */
    public function roster(Section $section, array $lesson, Carbon $date): Collection
    {
        $students = $section->rosterOn($date)->sortBy('name')->values();
        if (! $lesson['track']) {
            return $students;
        }
        $tracks = StudentTrack::where('academic_year_id', $section->academic_year_id)->whereIn('student_id', $students->pluck('id'))->pluck('track', 'student_id');
        $untracked = ReportRule::value('lesson_untracked_students', 'both_tracks') === 'both_tracks';

        return $students->filter(fn ($s) => $tracks->get($s->id) === $lesson['track'] || ($untracked && ! $tracks->has($s->id)))->values()
            ->each(fn ($s) => $s->setAttribute('no_track', ! $tracks->has($s->id)));
    }

    /** The term the date falls in, in the class's school year. */
    public function termOn(Section $section, Carbon $date): ?Term
    {
        return Term::where('academic_year_id', $section->academic_year_id)->whereDate('start_date', '<=', $date)->whereDate('end_date', '>=', $date)->first();
    }

    /**
     * May the user record this lesson? ['allowed' => bool, 'reason' => ?string, 'warning' => ?string].
     * The reason says why not, in words for the page.
     */
    public function check(User $user, Section $section, Carbon $date, array $lesson): array
    {
        $no = fn (string $reason) => ['allowed' => false, 'reason' => $reason, 'warning' => null];
        if ($date->copy()->startOfDay()->gt(today())) {
            return $no('This lesson is still to come. Attendance is taken on the day.');
        }
        $term = $this->termOn($section, $date);
        if (! $term) {
            return $no('The date is outside the terms of the school year.');
        }
        if ($user->hasRole('registrar')) {
            return ['allowed' => true, 'reason' => null,
                'warning' => $term->is_locked ? "{$term->name} is locked, so the report card keeps the figures frozen with the term until the class's results are frozen again." : null];
        }
        $me = $user->staffProfile?->id;
        $isTeacher = $me !== null && $lesson['teacher_id'] === $me;
        $isHomeroom = $me !== null && $this->scope->isHomeroom($me, $section->id) && ReportRule::value('lesson_homeroom_may_record', 'yes') === 'yes';
        if (! $isTeacher && ! $isHomeroom) {
            return ['not_theirs' => true] + $no("Only the lesson's teacher".(ReportRule::value('lesson_homeroom_may_record', 'yes') === 'yes' ? ' or the homeroom teacher' : '').' can record it.');
        }
        if ($term->is_locked) {
            return $no("{$term->name} is locked. Only the Registrar can correct its attendance.");
        }
        $window = max(0, (int) ReportRule::value('lesson_edit_school_days', '2'));
        $after = count($this->schoolDays->between($date->copy()->addDay()->startOfDay(), today()));
        if ($after > $window) {
            return $no("Lessons can be recorded or changed up to {$window} school ".($window === 1 ? 'day' : 'days').' after they meet. Ask the Registrar to record this one.');
        }

        return ['allowed' => true, 'reason' => null, 'warning' => null];
    }

    /**
     * Each student's status for the list: the saved one, else from the daily register (Absent, or
     * Excused with its notice), else a guardian's notice for the day (Excused), else Present.
     *
     * @return array<int, array{status: string, remark: ?string, from: string, notice_id: ?int}>
     */
    public function prefill(Section $section, Carbon $date, array $lesson, Collection $roster): array
    {
        $ids = $roster->pluck('id');
        $saved = LessonAttendance::where('section_id', $section->id)->whereDate('lesson_date', $date)->where('period_number', $lesson['periods'][0])
            ->where('subject_id', $lesson['subject_id'])->whereIn('student_id', $ids)->get()->keyBy('student_id');
        $daily = AttendanceRecord::where('section_id', $section->id)->whereDate('attendance_date', $date)->whereIn('student_id', $ids)->get()->keyBy('student_id');
        $notices = $this->notices($ids, $date);
        $rows = [];
        foreach ($roster as $s) {
            if ($r = $saved->get($s->id)) {
                $rows[$s->id] = ['status' => $r->status, 'remark' => $r->remark, 'from' => 'saved', 'notice_id' => $r->absence_notice_id];
            } elseif (in_array($daily->get($s->id)?->status, ['Absent', 'Excused'], true)) {
                $d = $daily->get($s->id);
                $rows[$s->id] = ['status' => $d->status, 'remark' => null, 'from' => 'daily', 'notice_id' => $d->absence_notice_id ?? $notices->get($s->id)?->id];
            } elseif ($n = $notices->get($s->id)) {
                $rows[$s->id] = ['status' => 'Excused', 'remark' => null, 'from' => 'notice', 'notice_id' => $n->id];
            } else {
                $rows[$s->id] = ['status' => 'Present', 'remark' => null, 'from' => 'default', 'notice_id' => null];
            }
        }

        return $rows;
    }

    /**
     * Save the list for every period of the lesson. $statuses[studentId] = ['status', 'remark'].
     * Refused (ActionRefused) when check() says no, or a student isn't on the list (ClassCheck).
     */
    public function save(User $user, Section $section, Carbon $date, array $lesson, array $statuses): array
    {
        $check = $this->check($user, $section, $date, $lesson);
        if (! $check['allowed']) {
            if ($check['not_theirs'] ?? false) {
                app(ClassCheck::class)->record($user, ClassCheck::NOT_THEIR_CLASS, 'Lesson attendance', collect([$section]), array_keys($statuses), ['subject' => $lesson['subject']]);
            }
            throw new ActionRefused($check['reason']);
        }
        $roster = $this->roster($section, $lesson, $date);
        app(ClassCheck::class)->assertOnList($user, 'Lesson attendance', $section, collect($statuses)
            ->map(fn ($row) => \App\Support\AttendanceStatus::label($row['status']).(($row['remark'] ?? '') !== '' ? ' · '.$row['remark'] : ''))->all(),
            $roster->pluck('id'), $date, lesson: $lesson['subject']);
        $term = $this->termOn($section, $date);
        $notices = $this->notices($roster->pluck('id'), $date);
        $by = $user->staffProfile?->id ?? throw new ActionRefused('Your account has no staff profile, so it cannot record attendance.');
        $counts = array_fill_keys(self::STATUSES, 0);
        DB::transaction(function () use ($statuses, $lesson, $section, $date, $term, $notices, $by, &$counts) {
            foreach ($statuses as $studentId => $row) {
                $status = $row['status'];
                $counts[$status]++;
                foreach ($lesson['periods'] as $period) {
                    LessonAttendance::updateOrCreate(
                        ['student_id' => (int) $studentId, 'section_id' => $section->id, 'lesson_date' => $date->toDateString(), 'period_number' => $period, 'subject_id' => $lesson['subject_id']],
                        ['term_id' => $term->id, 'status' => $status, 'remark' => $row['remark'] ?? null, 'teacher_id' => $lesson['teacher_id'], 'recorded_by' => $by,
                            'absence_notice_id' => $status === 'Excused' ? $notices->get((int) $studentId)?->id : null],
                    );
                }
            }
        });
        $this->audit->log($user, 'Recorded lesson attendance', 'Section', $section->id,
            ['lesson' => ['date' => $date->toDateString(), 'periods' => $lesson['periods'], 'subject' => $lesson['subject']], 'counts' => $counts]);

        return ['counts' => $counts, 'warning' => $check['warning']];
    }

    /** How many students have a saved record for each lesson of the day: key => count. */
    public function taken(Section $section, Carbon $date): array
    {
        return LessonAttendance::where('section_id', $section->id)->whereDate('lesson_date', $date)
            ->selectRaw('period_number, subject_id, COUNT(*) as n')->groupBy('period_number', 'subject_id')->get()
            ->mapWithKeys(fn ($r) => [$r->period_number.'-'.$r->subject_id => (int) $r->n])->all();
    }

    private function notices(Collection $studentIds, Carbon $date): Collection
    {
        return AbsenceNotice::whereIn('student_id', $studentIds)->whereIn('status', ['Submitted', 'Acknowledged'])
            ->whereDate('from_date', '<=', $date)->whereDate('to_date', '>=', $date)->get()->keyBy('student_id');
    }
}
