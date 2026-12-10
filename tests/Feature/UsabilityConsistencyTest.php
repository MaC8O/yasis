<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Announcement;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\GradeLevel;
use App\Models\Guardian;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\Term;
use App\Services\ResetCodeService;
use App\Support\AttendanceWording;
use App\Support\LeaveYear;
use App\Support\RoleName;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\MakesPortalAccounts;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Usability review of 10 December 2026, PR 2 (consistency): the small findings that change no
 * behaviour. One test per page or group. All names are invented.
 */
class UsabilityConsistencyTest extends TestCase
{
    use MakesPortalAccounts;
    use RefreshDatabase;
    use SeedsCoreData;

    private AcademicYear $year;

    private Department $department;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedLeaveTypes();
        $this->department = Department::create(['name' => 'High School', 'level' => 'Secondary']);
        $this->year = AcademicYear::create(['year_label' => '2026-2027', 'is_active' => true]);
        Term::create(['academic_year_id' => $this->year->id, 'name' => 'Term 1', 'sequence' => 1, 'start_date' => today()->subWeeks(2), 'end_date' => today()->addWeeks(7)]);
    }

    private function section(string $code, string $letter, ?StaffProfile $homeroom = null): Section
    {
        return Section::create([
            'academic_year_id' => $this->year->id, 'department_id' => $this->department->id, 'grade_level_id' => GradeLevel::where('code', $code)->value('id'),
            'letter' => $letter, 'name' => "Grade {$code}-{$letter}", 'capacity' => 30, 'homeroom_teacher_id' => $homeroom?->id,
        ]);
    }

    private function pupil(string $name, Section $section): Student
    {
        $student = $this->makeStudent();
        $student->update(['name' => $name]);
        Enrollment::create(['student_id' => $student->id, 'section_id' => $section->id, 'status' => 'Active']);

        return $student;
    }

    // ── All roles ───────────────────────────────────────────────────────────

    public function test_menu_labels_match_page_titles_and_role_names_read_as_people_say_them(): void
    {
        // ALL-3: one name per page.
        $registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local')->user;
        foreach (['/registrar/sections' => 'Classes', '/registrar/students' => 'Students', '/registrar/guardians' => 'Guardians', '/registrar/promotions' => 'Promotions'] as $url => $title) {
            $this->actingAs($registrar)->get($url)->assertOk()->assertSee('<title>'.$title, false);
        }
        $hr = $this->makeStaff('hr_office', 'HR_Office', 'hr@test.local')->user;
        $this->actingAs($hr)->get('/hr_office/attendance')->assertOk()->assertSee('<title>Staff Attendance', false)
            ->assertSee('On leave')->assertDontSee('>On-Leave<', false)->assertDontSee('On-Leave is');

        $this->assertSame('HR Office', RoleName::label('hr_office'));
        $this->assertSame('VP Academic', RoleName::label('vp_academic'));
        $this->assertSame('Registrar', RoleName::label('registrar'));
        $admin = $this->makeStaff('admin', 'Admin', 'admin@test.local')->user;
        $this->actingAs($admin)->get('/admin/users')->assertOk()->assertSee('>HR Office</option>', false)->assertDontSee('Hr Office')
            // ADM-2: Data Retention is folded; ALL-1: the details panel comes first on a phone, and is hidden while empty.
            ->assertSee('data-retention-fold', false)->assertSee('data-user-panel', false)->assertSee('order-first xl:order-none', false);
    }

    public function test_no_build_codes_or_developer_notes_in_the_text(): void
    {
        // ALL-4 and HR-1.
        $hr = $this->makeStaff('hr_office', 'HR_Office', 'hr@test.local')->user;
        $this->actingAs($hr)->get('/hr_office/dashboard')->assertOk()
            ->assertDontSee('Scope note')->assertDontSee('later iteration')
            ->assertSee('Attendance today')->assertSee('No attendance marked today')->assertDontSee('>0%<', false)
            ->assertSee('Leave requests, '.now()->year);
        $this->actingAs($hr)->get('/leave-settings')->assertOk()->assertDontSee('(L18)');
        $admin = $this->makeStaff('admin', 'Admin', 'admin@test.local')->user;
        $this->actingAs($admin)->get('/admin/audit-logs')->assertOk()->assertDontSee('non-repudiation');
        $this->actingAs($admin)->get('/admin/report-rules')->assertOk()->assertDontSee('(L5)')->assertDontSee('(L6)')->assertDontSee('(L7)')->assertDontSee('(Q3)');
        foreach (['resources/views/teacher/attendance/index.blade.php', 'resources/views/principal/approvals/index.blade.php'] as $view) {
            $this->assertStringNotContainsString('non-repudiation', file_get_contents(base_path($view)));
        }
    }

    // ── HR ──────────────────────────────────────────────────────────────────

    public function test_hr_sees_each_requests_balance_and_an_alphabetical_staff_list(): void
    {
        $hr = $this->makeStaff('hr_office', 'HR_Office', 'hr@test.local');
        $zaw = $this->makeStaff('teacher', 'Teacher', 'zaw@test.local');
        $zaw->user->update(['name' => 'Zaw Invented']);
        $aye = $this->makeStaff('teacher', 'Teacher', 'aye@test.local');
        $aye->user->update(['name' => 'Aye Invented']);
        $sick = LeaveType::where('name', 'Sick')->first();
        LeaveBalance::create(['staff_id' => $zaw->id, 'leave_type_id' => $sick->id, 'year' => LeaveYear::current(), 'allocated' => 5, 'used' => 1, 'pending' => 4]);
        LeaveRequest::create(['staff_id' => $zaw->id, 'leave_type_id' => $sick->id, 'from_date' => today()->addDay(), 'to_date' => today()->addDays(4), 'days' => 4, 'status' => 'Pending', 'submitted_by' => $zaw->id]);

        $page = $this->actingAs($hr->user)->get('/hr_office/leave')->assertOk()
            // HR-2: 5 allocated, 1 used, nothing else waiting: 4 left beside this 4-day request.
            ->assertSee('Sick leave: 4 of 5 days left; this request is 4 days.')
            ->assertSee('Sick leave')->assertDontSee('Sick Leave');
        // HR-3: alphabetical.
        $this->assertLessThan(strpos($page->getContent(), '>Zaw Invented</option>'), strpos($page->getContent(), '>Aye Invented</option>'));

        // HR-5: who edits a staff member's details.
        $this->actingAs($hr->user)->get('/hr_office/staff/'.$zaw->id)->assertOk()->assertSee('changed by the Admin (User Management)');
    }

    public function test_leave_wording_names_the_days_left(): void
    {
        // TCH-4.
        $sick = LeaveType::where('name', 'Sick')->first();
        $this->assertSame('You have 1 sick-leave day left; this request is 3 days.', $sick->shortfallMessage(1, 3));
        $this->assertSame('You have 0 sick-leave days left; this request is 1 day.', $sick->shortfallMessage(-2, 1));

        $teacher = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local');
        LeaveBalance::create(['staff_id' => $teacher->id, 'leave_type_id' => $sick->id, 'year' => LeaveYear::current(), 'allocated' => 5, 'used' => 4, 'pending' => 0]);
        $this->actingAs($teacher->user)->get('/teacher/leave')->assertOk()->assertSee('1 of 5 days left');
        $this->actingAs($teacher->user)->from('/teacher/leave')->post('/teacher/leave', [
            'leave_type_id' => $sick->id, 'from_date' => today()->addDays(7)->next('Monday')->toDateString(), 'to_date' => today()->addDays(7)->next('Monday')->addDays(2)->toDateString(), 'reason' => 'Invented',
        ])->assertSessionHasErrors(['from_date' => 'You have 1 sick-leave day left; this request is 3 days.']);
    }

    public function test_my_attendance_says_when_hr_has_recorded_nothing(): void
    {
        // TCH-5.
        $teacher = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local');
        $this->actingAs($teacher->user)->get('/my-attendance')->assertOk()
            ->assertSee('data-attendance-empty', false)->assertSee("HR hasn't recorded your attendance for this school year yet.");
    }

    // ── Teacher ─────────────────────────────────────────────────────────────

    public function test_my_classes_counts_a_class_once_and_the_gradebook_puts_scores_first(): void
    {
        // TCH-6: two subjects in one class: Classes 1, Subjects 2, its students once.
        $teacher = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local');
        $nineA = $this->section('9', 'A');
        $this->pupil('Invented One', $nineA);
        $this->pupil('Invented Two', $nineA);
        foreach (['MATH', 'SUPW'] as $code) {
            TeachingAssignment::create(['section_id' => $nineA->id, 'subject_id' => Subject::where('code', $code)->value('id'), 'teacher_id' => $teacher->id]);
        }
        $page = $this->actingAs($teacher->user)->get('/teacher/classes')->assertOk()->assertDontSee('>Sections<', false);
        $this->assertMatchesRegularExpression('/Classes.*?>\s*1\s*<.*?Subjects.*?>\s*2\s*<.*?Students.*?>\s*2\s*</s', $page->getContent());

        // TCH-3: Enter scores comes before Categories & items; the button is "Save scores".
        $gradebook = file_get_contents(base_path('resources/views/teacher/gradebook/index.blade.php'));
        $this->assertLessThan(strpos($gradebook, 'title="Categories & items"'), strpos($gradebook, 'title="Enter scores"'));
        $this->assertStringContainsString('>Save scores</button>', $gradebook);
        $this->assertStringContainsString('data-bulk-import', $gradebook);
    }

    // ── Parent and student ──────────────────────────────────────────────────

    public function test_family_pages_label_attendance_and_link_report_card_notices(): void
    {
        $nineA = $this->section('9', 'A');
        $child = $this->pupil('Invented Child', $nineA);
        $guardian = $this->makeGuardian();
        $guardian->students()->attach($child->id, ['is_primary' => true]);

        // PAR-2: the tile and the rules in words.
        $this->actingAs($guardian->user)->get('/guardian/dashboard')->assertOk()
            ->assertSee('Present or late')->assertDontSee('>Attendance rate<', false)
            ->assertDontSee('3 lates are one');
        $this->assertSame('an excused day counts as an absence, and 3 lates in the same term count as one absence', AttendanceWording::rules());

        // PAR-6: a notice about report cards links to them.
        $author = $this->makeStaff('principal', 'Principal', 'principal@test.local');
        Announcement::create(['title' => 'Term 1 report cards released', 'body' => 'Invented notice.', 'audience_type' => 'School', 'author_id' => $author->id, 'published_at' => now()]);
        $this->actingAs($guardian->user)->get('/guardian/notices')->assertOk()->assertSee('data-report-card-link', false)->assertSee('Open the report cards');
    }

    public function test_after_a_reset_code_the_sign_in_field_is_filled_in(): void
    {
        // PAR-7: redeem a code issued by the Admin; sign-in opens with the login just used.
        $admin = $this->makeAccount('admin', 'admin@test.local');
        $guardian = $this->makeGuardian('mother@test.local', 'Active');
        $code = app(ResetCodeService::class)->issueAtLoginSetup($admin, $guardian->user);
        $this->post('/reset-code', ['login' => 'mother@test.local', 'code' => $code, 'password' => 'New-pass123', 'password_confirmation' => 'New-pass123'])
            ->assertRedirect('/login')->assertSessionHas('status', 'Your new password is set. Sign in with it now.');
        $this->get('/login')->assertSee('value="mother@test.local"', false);
    }

    // ── Leadership ──────────────────────────────────────────────────────────

    public function test_the_vp_dashboard_counts_the_vps_queues_and_classes_fold(): void
    {
        // LEAD-3.
        $vp = $this->makeStaff('vp_academic', 'VP_Academic', 'vp@test.local')->user;
        $this->actingAs($vp)->get('/vp_academic/dashboard')->assertOk()->assertSee('data-vp-queues', false)
            ->assertSee('Grade changes awaiting review')->assertSee('Lesson plans awaiting review')->assertSee('Behavior reports awaiting review');

        // LEAD-5: each class folds; one with a subject still to assign is open.
        $this->section('9', 'A');
        $this->section('9', 'B');
        $page = $this->actingAs($vp)->get('/vp_academic/classes')->assertOk()->assertSee('data-class-fold', false);
        $this->assertSame(2, preg_match_all('/data-class-fold\s+open/', $page->getContent()));
    }

    // ── Registrar ───────────────────────────────────────────────────────────

    public function test_registrar_pages(): void
    {
        $registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local')->user;
        $nineA = $this->section('9', 'A');
        $child = $this->pupil('Invented Child', $nineA);
        $noLogin = Guardian::create(['name' => 'U Invented Father', 'relationship' => 'Father', 'phone' => '09 400 555 666']);
        $noLogin->students()->attach($child->id, ['is_primary' => false]);

        // REG-3: the parent links to their page, with "Give a sign-in".
        $this->actingAs($registrar)->get('/registrar/students/'.$child->id)->assertOk()
            ->assertSee('data-guardian-link', false)->assertSee(route('registrar.guardians.show', $noLogin).'#sign-in', false)->assertSee('Give a sign-in');
        $this->actingAs($registrar)->get('/registrar/guardians/'.$noLogin->id)->assertOk()->assertSee('id="sign-in"', false);

        // REG-4: one importer named as the main one.
        $this->actingAs($registrar)->get('/registrar/students')->assertOk()->assertSee('Student List Import')->assertDontSee('>Bulk Import<', false);
        $this->actingAs($registrar)->get('/registrar/students/import')->assertOk()->assertSee('<title>CSV import (old)', false);

        // REG-5: required fields marked.
        $this->actingAs($registrar)->get('/registrar/students/create')->assertOk()->assertSee('Fields marked * are required.');

        // REG-8: the quick actions are the jobs, with counts; the chart is in grade order.
        $this->section('1', 'A');
        $page = $this->actingAs($registrar)->get('/registrar/dashboard')->assertOk()
            ->assertSee('Place students not yet in a class (0)')->assertSee('Give parents a sign-in (1 without one)');
        $chart = substr($page->getContent(), strpos($page->getContent(), 'Enrollment by class'));
        $this->assertLessThan(strpos($chart, 'Grade 9-A'), strpos($chart, 'Grade 1-A'));
    }

    // ── Admin ───────────────────────────────────────────────────────────────

    public function test_system_settings_say_who_each_group_affects(): void
    {
        // ADM-5.
        $admin = $this->makeStaff('admin', 'Admin', 'admin@test.local')->user;
        $this->actingAs($admin)->get('/admin/settings')->assertOk()->assertSee('for everyone who signs in: staff, parents and students');
    }

    public function test_small_controls_have_a_44px_hit_area_on_touch_screens(): void
    {
        // ALL-6: the utility exists and the listed controls use it.
        $css = file_get_contents(base_path('resources/css/app.css'));
        $this->assertMatchesRegularExpression('/@media \(pointer: coarse\).*?\.tap \{[^}]*min-height: 44px/s', $css);
        foreach (['admin/users/index', 'report-cards/index', 'registrar/guardians/index', 'registrar/attendance/index'] as $view) {
            $this->assertStringContainsString('class="tap ', file_get_contents(base_path("resources/views/{$view}.blade.php")), $view);
        }
        $this->assertStringNotContainsString('w-9 h-9', file_get_contents(base_path('resources/views/calendar/index.blade.php')));
    }

    public function test_wide_tables_get_one_shared_scroll_hint(): void
    {
        // ALL-1: one mechanism in app.js; teacher attendance keeps its own.
        $js = file_get_contents(base_path('resources/js/app.js'));
        $this->assertStringContainsString('Scroll sideways for more columns', $js);
        $this->assertStringContainsString("hasAttribute('data-attendance-scroller')", $js);
    }

    public function test_layout_only_findings_are_in_their_views(): void
    {
        $view = fn (string $name) => file_get_contents(base_path("resources/views/{$name}.blade.php"));

        // REG-6: the preview shows the ID as saved. REG-7: one eligibility line, reasons on a tap, a subject key.
        $this->assertStringContainsString("(\$row['id'] ?? null) ?: (\$row['id_written'] ?? '—')", $view('registrar/student-list/index'));
        $this->assertStringContainsString("@include('dhsc-results.partials.eligibility'", $view('dhsc-results/index'));
        $this->assertStringContainsString('data-subject-key', $view('dhsc-results/index'));
        $this->assertStringContainsString('<details>', $view('dhsc-results/partials/eligibility'));

        // TRE-2: settings at the end, folded. TRE-3: the category is a badge with Change. TRE-4: names beside codes.
        $review = $view('treasurer/ledger/review');
        $this->assertGreaterThan(strpos($review, "'Accounts to match ("), strpos($review, 'data-ledger-settings-fold'));
        $this->assertStringContainsString('data-line-category', $view('treasurer/ledger/account'));
        $this->assertStringContainsString('data-account-name', $view('treasurer/ledger/partials/lines'));

        // ADM-3: counts by kind first, the names in a fold.
        $this->assertStringContainsString('data-archive-counts', $view('admin/academic-year/activate'));
        $this->assertStringContainsString('data-archive-list', $view('admin/academic-year/activate'));
    }
}
