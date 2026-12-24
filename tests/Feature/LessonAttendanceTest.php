<?php

namespace Tests\Feature;

use App\Models\AbsenceNotice;
use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\GradeLevel;
use App\Models\Guardian;
use App\Models\LessonAttendance;
use App\Models\ReportRule;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\StudentTrack;
use App\Models\Subject;
use App\Models\SubjectOffering;
use App\Models\TeachingAssignment;
use App\Models\Term;
use App\Models\TimetableEntry;
use App\Models\User;
use App\Services\TimetablePdf;
use App\Services\TimetableSettingsService;
use App\Services\TimetableWeek;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Lesson attendance, PR 1: each lesson's attendance, taken by its teacher (or the homeroom teacher)
 * and pre-filled from the daily register; double periods, tracks, Chapel; the 2-school-day window,
 * locked terms and future days; the daily register's new checks; the links from the Today card, My
 * Timetable and the daily register; the Registrar's flag; the administrator's rules; the two PDF fixes.
 * The clock is fixed on Monday 1 March 2027, in the school's time zone.
 */
class LessonAttendanceTest extends TestCase
{
    use RefreshDatabase, SeedsCoreData;

    private const MONDAY = '2027-03-01';

    private StaffProfile $registrar;

    private StaffProfile $thida;

    private StaffProfile $aung;

    private StaffProfile $kyaw;

    private AcademicYear $year;

    private Term $term;

    private Department $department;

    private Section $nineA;

    private int $maths;

    private int $english;

    protected function setUp(): void
    {
        parent::setUp();
        $this->at('09:10');
        $this->seedRoles();
        $this->department = $this->seedDepartment();
        $this->term = $this->seedAcademicCalendar();
        $this->year = $this->term->academicYear;
        $this->registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local');
        foreach (['thida' => 'Daw Thida', 'aung' => 'U Aung', 'kyaw' => 'U Kyaw'] as $key => $name) {
            $this->{$key} = $this->makeStaff('teacher', 'Teacher', "{$key}@test.local");
            $this->{$key}->user->update(['name' => $name]);
        }
        app(TimetableSettingsService::class)->startDefaults($this->year, $this->registrar->user);
        $this->nineA = $this->section('9', 'A', $this->kyaw);
        [$this->maths, $this->english] = $this->subjects('9', 2);
        $this->assign($this->nineA, $this->maths, $this->thida);
        $this->assign($this->nineA, $this->english, $this->aung);
        // Monday: maths as a double in periods 1 and 2, English in period 4.
        $this->publish($this->nineA, [[1, 1, $this->maths], [1, 4, $this->english]], doubleAt: [1, 1]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function at(string $time, string $date = self::MONDAY): void
    {
        Carbon::setTestNow(Carbon::parse("{$date} {$time}", config('app.timezone')));
        // A fresh session: moving the clock on would otherwise trip the idle sign-out.
        $this->flushSession();
    }

    private function section(string $grade, string $letter, ?StaffProfile $homeroom = null): Section
    {
        $level = GradeLevel::where('code', $grade)->sole();

        return Section::create(['academic_year_id' => $this->year->id, 'department_id' => $this->department->id, 'grade_level_id' => $level->id,
            'letter' => $letter, 'name' => Section::buildName($level->name, $letter), 'homeroom_teacher_id' => $homeroom?->id]);
    }

    private function subjects(string $grade, int $n, ?string $track = null): array
    {
        return SubjectOffering::active()->ordered()->where('grade_level_id', GradeLevel::where('code', $grade)->sole()->id)
            ->when($track, fn ($q) => $q->where('track', $track), fn ($q) => $q->whereNull('track'))->limit($n)->pluck('subject_id')->all();
    }

    private function assign(Section $section, int $subject, StaffProfile $teacher): void
    {
        TeachingAssignment::create(['section_id' => $section->id, 'subject_id' => $subject, 'teacher_id' => $teacher->id, 'starts_on' => TeachingAssignment::yearStart($section->id)]);
    }

    private function publish(Section $section, array $cells, ?array $doubleAt = null): void
    {
        $as = fn () => $this->actingAs($this->registrar->user)->from("/registrar/timetables/{$section->id}");
        $as()->post("/registrar/timetables/{$section->id}/draft")->assertSessionHasNoErrors();
        foreach ($cells as [$day, $period, $subject]) {
            $as()->post("/registrar/timetables/{$section->id}/entries", ['day' => $day, 'period' => $period, 'subject_id' => $subject])->assertSessionHasNoErrors();
        }
        if ($doubleAt) {
            $entry = TimetableEntry::where('day', $doubleAt[0])->where('period_number', $doubleAt[1])->latest('id')->first();
            $as()->post("/registrar/timetables/entries/{$entry->id}/double")->assertSessionHasNoErrors();
        }
        $as()->post("/registrar/timetables/{$section->id}/publish", ['effective_from' => today()->toDateString()])->assertSessionHasNoErrors();
    }

    private function student(string $name, ?Section $section = null, ?string $track = null): Student
    {
        $user = User::create(['name' => $name, 'email' => str()->slug($name).'@test.local', 'password' => Hash::make('password'), 'status' => 'Active']);
        $user->assignRole('student');
        $student = Student::create(['student_id_number' => 'T-'.fake()->unique()->numberBetween(10000, 99999), 'name' => $name, 'admission_date' => now()->subMonth(),
            'department_id' => $this->department->id, 'enrollment_status' => 'Enrolled', 'user_id' => $user->id]);
        Enrollment::create(['student_id' => $student->id, 'section_id' => ($section ?? $this->nineA)->id, 'status' => 'Active']);
        if ($track) {
            StudentTrack::create(['student_id' => $student->id, 'academic_year_id' => $this->year->id, 'track' => $track]);
        }

        return $student;
    }

    private function page(User $user, int $period, int $subject, ?Section $section = null, string $date = self::MONDAY, string $portal = 'teacher')
    {
        return $this->actingAs($user)->get("/{$portal}/lesson-attendance?section=".($section ?? $this->nineA)->id."&date={$date}&period={$period}&subject={$subject}");
    }

    private function save(User $user, int $period, int $subject, array $statuses, ?Section $section = null, string $date = self::MONDAY, string $portal = 'teacher')
    {
        $rows = collect($statuses)->map(fn ($status) => ['status' => $status])->all();

        return $this->actingAs($user)->from("/{$portal}/lesson-attendance")->post("/{$portal}/lesson-attendance",
            ['section_id' => ($section ?? $this->nineA)->id, 'date' => $date, 'period' => $period, 'subject_id' => $subject, 'statuses' => $rows]);
    }

    public function test_the_lessons_teacher_takes_it_pre_filled_from_the_daily_register_and_a_double_saves_both_periods(): void
    {
        [$absent, $excused, $noticed, $here] = [$this->student('Maung Absent'), $this->student('Ma Excused'), $this->student('Ko Noticed'), $this->student('Ma Here')];
        $guardian = Guardian::create(['name' => 'Daw Invented Mother', 'relationship' => 'Mother']);
        $notice = AbsenceNotice::create(['student_id' => $noticed->id, 'guardian_id' => $guardian->id, 'from_date' => self::MONDAY, 'to_date' => self::MONDAY, 'reason' => 'Invented clinic visit', 'status' => 'Submitted']);
        foreach ([[$absent, 'Absent'], [$excused, 'Excused'], [$here, 'Present']] as [$s, $status]) {
            AttendanceRecord::create(['student_id' => $s->id, 'section_id' => $this->nineA->id, 'term_id' => $this->term->id, 'attendance_date' => self::MONDAY, 'status' => $status, 'recorded_by' => $this->kyaw->id]);
        }

        $html = $this->page($this->thida->user, 2, $this->maths)->assertOk()->assertSee('a double period: saved for both periods')->getContent();
        $this->assertStringContainsString('data-lesson-row="'.$absent->id.'" data-from="daily"', $html);
        $this->assertStringContainsString('data-lesson-row="'.$excused->id.'" data-from="daily"', $html);
        $this->assertStringContainsString('data-lesson-row="'.$noticed->id.'" data-from="notice"', $html);
        $this->assertStringContainsString('data-lesson-row="'.$here->id.'" data-from="default"', $html);
        $this->assertStringNotContainsString('data-lesson-refused', $html);
        $checked = fn (Student $s) => preg_match('/name="statuses\['.$s->id.'\]\[status\]" value="(\w+)" checked/', $html, $m) ? $m[1] : null;
        $this->assertSame(['Absent', 'Excused', 'Excused', 'Present'], [$checked($absent), $checked($excused), $checked($noticed), $checked($here)]);

        $this->save($this->thida->user, 1, $this->maths, [$absent->id => 'Absent', $excused->id => 'Excused', $noticed->id => 'Excused', $here->id => 'Tardy'])
            ->assertSessionHasNoErrors()->assertSessionHas('status', fn ($s) => str_contains($s, 'saved for 4 students (0 present, 1 absent, 1 late, 2 excused)'));
        // A double period: a row for each period.
        $this->assertSame(8, LessonAttendance::count());
        $this->assertSame([1, 2], LessonAttendance::where('student_id', $here->id)->orderBy('period_number')->pluck('period_number')->all());
        $row = LessonAttendance::where('student_id', $noticed->id)->first();
        $this->assertSame([$this->thida->id, $this->thida->id, $notice->id, $this->term->id], [$row->teacher_id, $row->recorded_by, $row->absence_notice_id, $row->term_id]);
        // The daily register is untouched.
        $this->assertSame('Present', AttendanceRecord::where('student_id', $here->id)->value('status'));
        $this->assertSame(3, AttendanceRecord::count());
        $this->assertSame(1, AuditLog::where('action', 'Recorded lesson attendance')->count());

        // Saved: the page now shows the saved statuses, and the lesson is "Taken".
        $html = $this->page($this->thida->user, 1, $this->maths)->getContent();
        $this->assertStringContainsString('data-lesson-row="'.$here->id.'" data-from="saved"', $html);
        $this->assertMatchesRegularExpression('/data-lesson="1-'.$this->maths.'".*?Taken/s', $html);
        $this->assertMatchesRegularExpression('/data-lesson="4-'.$this->english.'".*?Not taken/s', $html);
    }

    public function test_the_lessons_teacher_or_the_homeroom_teacher_records_it_and_nobody_else(): void
    {
        $s = $this->student('Maung Invented');
        // U Aung teaches 9-A, but not maths.
        $this->page($this->aung->user, 1, $this->maths)->assertOk()->assertSee('data-lesson-refused', false)->assertSee("Only the lesson's teacher or the homeroom teacher can record it.");
        $this->save($this->aung->user, 1, $this->maths, [$s->id => 'Present'])->assertSessionHas('warning');
        $this->assertSame(0, LessonAttendance::count());
        $entry = \App\Models\AuditLog::where('action', \App\Services\ClassCheck::NOT_THEIR_CLASS)->sole();
        $this->assertSame([$this->aung->id, 'Lesson attendance', [$s->id]], [$entry->user_id, $entry->details['tried'], $entry->details['student_ids']]);

        // The homeroom teacher may, and the record keeps who did; the lesson's teacher stays.
        $this->save($this->kyaw->user, 1, $this->maths, [$s->id => 'Absent'])->assertSessionHasNoErrors()->assertSessionMissing('warning');
        $row = LessonAttendance::first();
        $this->assertSame([$this->thida->id, $this->kyaw->id], [$row->teacher_id, $row->recorded_by]);

        // The administrator can turn that off.
        ReportRule::where('key', 'lesson_homeroom_may_record')->update(['value' => 'no']);
        $this->page($this->kyaw->user, 1, $this->maths)->assertSee("Only the lesson's teacher can record it.");

        // Another teacher's class: not on their list at all.
        $other = $this->makeStaff('teacher', 'Teacher', 'other@test.local');
        $this->page($other->user, 1, $this->maths)->assertForbidden();
        // Other roles: no page.
        $this->actingAs($s->user)->get('/teacher/lesson-attendance')->assertForbidden();
        $this->actingAs($this->makeStaff('treasurer', 'Treasurer', 'treasurer@test.local')->user)->get('/registrar/lesson-attendance')->assertForbidden();
    }

    public function test_future_days_the_two_school_day_window_and_locked_terms(): void
    {
        $s = $this->student('Maung Invented');
        // Tomorrow is still to come.
        $this->save($this->thida->user, 1, $this->maths, [$s->id => 'Present'], date: '2027-03-02')->assertSessionHasErrors('date');

        // Wednesday: two school days after Monday, still the teacher's.
        $this->at('09:00', '2027-03-03');
        $this->save($this->thida->user, 1, $this->maths, [$s->id => 'Present'])->assertSessionHasNoErrors()->assertSessionMissing('warning');
        // Thursday: three school days after, only the Registrar.
        $this->at('09:00', '2027-03-04');
        $this->page($this->thida->user, 1, $this->maths)->assertSee('up to 2 school days after they meet');
        $this->save($this->thida->user, 1, $this->maths, [$s->id => 'Absent'])->assertSessionHas('warning');
        $this->assertSame('Present', LessonAttendance::where('student_id', $s->id)->value('status'));
        $this->page($this->registrar->user, 1, $this->maths, portal: 'registrar')->assertOk()->assertDontSee('data-lesson-refused', false);
        $this->save($this->registrar->user, 1, $this->maths, [$s->id => 'Absent'], portal: 'registrar')->assertSessionHasNoErrors()->assertSessionMissing('warning');
        $this->assertSame([$this->registrar->id], LessonAttendance::where('student_id', $s->id)->pluck('recorded_by')->unique()->values()->all());
        // The administrator's window.
        ReportRule::where('key', 'lesson_edit_school_days')->update(['value' => '3']);
        $this->save($this->thida->user, 1, $this->maths, [$s->id => 'Present'])->assertSessionMissing('warning');

        // A locked term: the teacher is refused, the Registrar warned.
        $this->term->update(['is_locked' => true]);
        $this->at('09:00');
        $this->page($this->thida->user, 1, $this->maths)->assertSee('is locked. Only the Registrar can correct its attendance.');
        $this->save($this->thida->user, 1, $this->maths, [$s->id => 'Absent'])->assertSessionHas('warning');
        $this->save($this->registrar->user, 1, $this->maths, [$s->id => 'Tardy'], portal: 'registrar')->assertSessionHas('warning', fn ($w) => str_contains($w, 'keeps the figures frozen'));
        $this->assertSame('Tardy', LessonAttendance::where('student_id', $s->id)->value('status'));
    }

    public function test_track_lessons_list_their_track_and_students_without_one_and_chapel_has_none(): void
    {
        $tenA = $this->section('10', 'A');
        $science = $this->subjects('10', 1, 'science')[0];
        $arts = $this->subjects('10', 1, 'arts')[0];
        // Teachers free in period 1 (Daw Thida teaches 9-A then).
        $sciTeacher = $this->makeStaff('teacher', 'Teacher', 'science@test.local');
        $artTeacher = $this->makeStaff('teacher', 'Teacher', 'arts@test.local');
        $this->assign($tenA, $science, $sciTeacher);
        $this->assign($tenA, $arts, $artTeacher);
        $chapel = Subject::where('code', 'CHAPEL')->value('id');
        $this->publish($tenA, [[1, 1, $science], [1, 1, $arts], [1, 3, $chapel]]);
        $sci = $this->student('Maung Science', $tenA, 'science');
        $art = $this->student('Ma Arts', $tenA, 'arts');
        $none = $this->student('Ko Undecided', $tenA);

        $html = $this->page($sciTeacher->user, 1, $science, $tenA)->assertOk()->getContent();
        $this->assertStringContainsString('data-lesson-row="'.$sci->id.'"', $html);
        $this->assertStringContainsString('data-lesson-row="'.$none->id.'"', $html);
        $this->assertStringNotContainsString('data-lesson-row="'.$art->id.'"', $html);
        $this->assertSame(1, substr_count($html, 'data-no-track'));
        $this->save($sciTeacher->user, 1, $science, [$sci->id => 'Present', $none->id => 'Present'], $tenA)->assertSessionHasNoErrors();
        $this->save($artTeacher->user, 1, $arts, [$art->id => 'Present', $none->id => 'Absent'], $tenA)->assertSessionHasNoErrors();
        // The student without a track has a record in each track's lesson of the same period.
        $this->assertSame(2, LessonAttendance::where('student_id', $none->id)->where('period_number', 1)->count());
        // A student of the other track is refused on this list.
        $this->save($sciTeacher->user, 1, $science, [$art->id => 'Present'], $tenA)->assertSessionHas('warning');

        // Chapel: no lesson attendance (the administrator's default), so it isn't listed.
        $html = $this->actingAs($this->registrar->user)->get("/registrar/lesson-attendance?section={$tenA->id}&date=".self::MONDAY)->assertOk()->getContent();
        $this->assertSame(2, substr_count($html, 'data-lesson="'));
        ReportRule::where('key', 'lesson_timetable_only')->update(['value' => 'yes']);
        $html = $this->actingAs($this->registrar->user)->get("/registrar/lesson-attendance?section={$tenA->id}&date=".self::MONDAY)->getContent();
        $this->assertSame(3, substr_count($html, 'data-lesson="'));

        // The Registrar's dashboard counts the student without a track.
        $this->actingAs($this->registrar->user)->get('/registrar/dashboard')->assertOk()
            ->assertSeeInOrder(['Students without a track', '1', 'Set tracks']);
    }

    public function test_the_daily_register_refuses_future_days_and_locked_terms_for_teachers(): void
    {
        $s = $this->student('Maung Invented');
        $post = fn (string $date) => $this->actingAs($this->kyaw->user)->from('/teacher/attendance')->post('/teacher/attendance',
            ['section_id' => $this->nineA->id, 'attendance_date' => $date, 'term_id' => $this->term->id, 'statuses' => [['student_id' => $s->id, 'status' => 'Present']]]);
        $post('2027-03-02')->assertSessionHasErrors(['attendance_date' => 'Attendance can only be taken for today or an earlier day.']);
        $this->actingAs($this->kyaw->user)->get('/teacher/attendance?section='.$this->nineA->id.'&date=2027-03-02')->assertSee('data-register-closed', false);
        $post(self::MONDAY)->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->assertSame(1, AttendanceRecord::count());

        $this->term->update(['is_locked' => true]);
        $post(self::MONDAY)->assertSessionHas('warning', fn ($w) => str_contains($w, 'is locked. Ask the Registrar'));
        $this->actingAs($this->kyaw->user)->get('/teacher/attendance?section='.$this->nineA->id.'&date='.self::MONDAY)->assertSee('data-register-closed', false);
        // The Registrar's correction still works, with the frozen-results warning.
        $record = AttendanceRecord::first();
        $this->actingAs($this->registrar->user)->from('/registrar/attendance-corrections')->put("/registrar/attendance-corrections/{$record->id}", ['status' => 'Absent'])
            ->assertSessionHas('warning');
        $this->assertSame('Absent', $record->fresh()->status);
    }

    public function test_links_from_the_today_card_my_timetable_and_the_daily_register(): void
    {
        $this->student('Maung Invented');
        $url = e(route('teacher.lesson-attendance.index', ['section' => $this->nineA->id, 'date' => self::MONDAY, 'period' => 1, 'subject' => $this->maths]));
        $html = $this->actingAs($this->thida->user)->get('/teacher/dashboard')->assertOk()->getContent();
        $this->assertSame(2, substr_count($html, 'data-take-attendance'));
        $this->assertStringContainsString($url, $html);

        // My Timetable: today's periods link to their lesson; next week's don't.
        $html = $this->actingAs($this->thida->user)->get('/teacher/timetable')->assertOk()->getContent();
        $this->assertStringContainsString($url, $html);
        $this->assertStringNotContainsString('data-take-attendance', $this->actingAs($this->thida->user)->get('/teacher/timetable?week=2027-03-08')->getContent());

        // The daily register lists the day's lessons.
        $html = $this->actingAs($this->kyaw->user)->get('/teacher/attendance?section='.$this->nineA->id.'&date='.self::MONDAY)->assertOk()->getContent();
        $this->assertStringContainsString('data-day-lessons', $html);
        $this->assertSame(2, substr_count($html, 'Not taken'));

        // Students and guardians see no attendance links.
        $this->assertStringNotContainsString('data-take-attendance', $this->actingAs(Student::first()->user)->get('/student/dashboard')->getContent());
    }

    public function test_the_administrators_rules_carry_no_question_number(): void
    {
        $rows = ReportRule::whereIn('key', ReportRule::ADMIN_SET)->get();
        $this->assertCount(6, $rows);
        $this->assertSame([null], $rows->pluck('pending_question')->unique()->values()->all());
        $this->assertSame(['2', 'yes', 'no', 'left_out', 'summary', 'both_tracks'],
            collect(ReportRule::ADMIN_SET)->map(fn ($k) => $rows->firstWhere('key', $k)->value)->all());
        $admin = $this->makeStaff('admin', 'Admin', 'admin@test.local');
        $html = $this->actingAs($admin->user)->get('/admin/report-rules')->assertOk()->getContent();
        $this->assertSame(6, substr_count($html, 'data-admin-set'));
        foreach (ReportRule::ADMIN_SET as $key) {
            [$label] = ReportRule::RULES[$key];
            $this->assertDoesNotMatchRegularExpression('/\bL\d+\b/', $label);
        }
    }

    public function test_the_class_pdf_prints_dashes_before_the_timetable_and_no_break_shading_on_an_empty_period_row(): void
    {
        $before = TimetableWeek::weekOf(today())->subWeek();
        $week = app(TimetableWeek::class)->forSection($this->nineA, $before);
        $grid = TimetablePdf::grid($week);
        $this->assertTrue($grid['p1'][$before->toDateString()]['none']);

        $monday = TimetableWeek::weekOf(today());
        $week = app(TimetableWeek::class)->forSection($this->nineA, $monday);
        $html = view('timetables.pdf.week', ['week' => $week, 'title' => '9-A', 'monday' => $monday, 'grid' => TimetablePdf::grid($week), 'effective' => null, 'printed' => now()])->render();
        // Period 7 has nothing placed all week: a plain row, not a break.
        $this->assertMatchesRegularExpression('/<tr class="">\s*<th class="time">Period 7/', $html);
        $this->assertMatchesRegularExpression('/<tr class="break">\s*<th class="time">Lunch/', $html);
        // Empty cells print "—", as in a teacher's week.
        $this->assertGreaterThan(20, substr_count($html, '<span class="empty">—</span>'));
    }

    public function test_a_student_who_left_is_on_the_lesson_list_and_in_its_figures_only_up_to_the_last_day(): void
    {
        [$stays, $leaves] = [$this->student('Stays Here', $this->nineA), $this->student('Leaves Today', $this->nineA)];
        $this->save($this->thida->user, 1, $this->maths, [$stays->id => 'Present', $leaves->id => 'Absent'])->assertSessionHasNoErrors();
        $sunday = today()->subDay()->toDateString();
        $lessons = app(\App\Services\LessonAttendanceService::class);
        $lesson = $lessons->lesson($this->nineA, today(), 1, $this->maths);
        $grid = fn () => app(\App\Services\LessonAttendanceSummary::class)->grid($this->nineA, $this->term);
        $this->assertNotNull($grid()['cells'][$leaves->id][$this->maths] ?? null);

        $service = app(\App\Services\StudentLeavingService::class);
        $service->leave($this->registrar->user, $leaves->fresh(), 'Transferred', today());
        $this->assertCount(2, $lessons->roster($this->nineA, $lesson, today()), 'the last day itself counts');
        $service->undo($this->registrar->user, $leaves->fresh(), 'Invented.');
        $service->leave($this->registrar->user, $leaves->fresh(), 'Transferred', \Illuminate\Support\Carbon::parse($sunday));
        $this->assertSame([$stays->id], $lessons->roster($this->nineA, $lesson, today())->pluck('id')->all());
        $this->assertNull($grid()['cells'][$leaves->id][$this->maths] ?? null, 'a lesson after the last day counts nowhere');
        $this->save($this->thida->user, 1, $this->maths, [$leaves->id => 'Present'])->assertSessionHas('warning');
        $this->assertSame('Absent', LessonAttendance::where('student_id', $leaves->id)->value('status'));
    }

    public function test_a_refused_lesson_keeps_the_page_names_only_the_classs_own_students_and_is_recorded(): void
    {
        [$stays, $leaves] = [$this->student('Ma Stays'), $this->student('Ko Leaves')];
        $stranger = $this->student('Ko Stranger', $this->section('9', 'B'));
        $refusals = fn () => \App\Models\AuditLog::where('action', 'like', 'Refused: %')->orderBy('id')->get()->map(fn ($log) => [$log->action, $log->details['tried'], $log->details['student_ids'], $log->user_id])->all();

        $this->save($this->thida->user, 1, $this->maths, [$stays->id => 'Present', $stranger->id => 'Absent'])
            ->assertSessionHas('warning', fn ($w) => str_starts_with($w, "1 student in this save isn't in Grade 9-A.") && ! str_contains($w, 'Stranger'));
        $this->save($this->aung->user, 1, $this->maths, [$stranger->id => 'Absent'], $stranger->enrollments()->first()->section)->assertForbidden();
        $expected = [[\App\Services\ClassCheck::NOT_IN_CLASS, 'Lesson attendance', [$stranger->id], $this->thida->id], [\App\Services\ClassCheck::NOT_THEIR_CLASS, 'Lesson attendance', [$stranger->id], $this->aung->id]];
        $this->assertSame($expected, $refusals());

        // Left while the page was open.
        app(\App\Services\StudentLeavingService::class)->leave($this->registrar->user, $leaves->fresh(), 'Transferred', today()->subDay());
        $url = "/teacher/lesson-attendance?section={$this->nineA->id}&date=".self::MONDAY."&period=1&subject={$this->maths}";
        $this->actingAs($this->thida->user)->from($url)->followingRedirects()->post('/teacher/lesson-attendance', ['section_id' => $this->nineA->id, 'date' => self::MONDAY, 'period' => 1, 'subject_id' => $this->maths,
            'statuses' => [$stays->id => ['status' => 'Tardy', 'remark' => 'Came from the clinic'], $leaves->id => ['status' => 'Absent', 'remark' => 'Not seen']]])->assertOk()
            ->assertSee('Ko Leaves left the school.')->assertSeeInOrder(['data-not-saved', 'Ko Leaves:', 'Absent · Not seen'], false)->assertSee('Came from the clinic');
        $this->assertCount(3, $refusals());
        $this->assertSame(0, LessonAttendance::count());
        // The Registrar's own page has the same check.
        $this->save($this->registrar->user, 1, $this->maths, [$stays->id => 'Present', $stranger->id => 'Absent'], portal: 'registrar')->assertSessionHas('warning');
        $this->assertCount(4, $refusals());
        $this->assertSame(0, LessonAttendance::count());
        $this->save($this->thida->user, 1, $this->maths, [$stays->id => 'Tardy'])->assertSessionHas('status');
    }
}
