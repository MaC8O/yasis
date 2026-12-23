<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\GradeLevel;
use App\Models\ResultFreeze;
use App\Models\Section;
use App\Models\Student;
use App\Models\Term;
use App\Models\TermReopening;
use App\Models\User;
use App\Services\Behavior\BehaviorStanding;
use App\Services\FamilyAttendanceService;
use App\Services\ResultFreezeService;
use App\Services\StudentOverview;
use App\Services\TermReopeningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\MakesPortalAccounts;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Admin review, December 2026: the Admin's read-only student overview and released report cards.
 * Private fields, fees and unreleased results are never shown and never read from the database.
 */
class AdminStudentOverviewTest extends TestCase
{
    use BuildsResults, MakesPortalAccounts, RefreshDatabase, SeedsCoreData;

    private const PRIVATE = ['religious_background' => 'Zz-Religion', 'ethnicity' => 'Zz-Ethnicity', 'blood_type' => 'AB-', 'denomination' => 'Zz-Denomination',
        'church' => 'Zz-Church', 'baptism_date' => '2011-11-11', 'nrc_number' => '12/ZZZ(N)987654', 'nationality' => 'Zz-Nation'];

    private User $admin;

    private Section $section;

    private Student $student;

    private User $studentUser;

    private Guardian $guardian;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedYearWithTerms();
        $this->admin = $this->makeStaff('admin', 'Admin', 'admin@test.local')->user;
        $homeroom = $this->makeStaff('teacher', 'Teacher', 'homeroom@test.local');
        $homeroom->user->update(['name' => 'Daw Homeroom']);
        $this->section = $this->levelSection('Grade 12-A', '12');
        $this->section->update(['homeroom_teacher_id' => $homeroom->id]);
        $this->student = $this->grade12Example($this->section, $this->terms[0]);
        // Unmistakable marks for the second term, which is not released.
        $this->setMarks($this->student, $this->section, $this->terms[1], array_fill_keys(array_keys(self::G12_EXAMPLE), 41));
        $this->studentUser = $this->makeAccount('student', 'pupil@test.local');
        $this->student->update(self::PRIVATE + ['user_id' => $this->studentUser->id]);
        $this->guardian = $this->makeGuardian('mother@test.local');
        $this->guardian->students()->attach($this->student->id, ['is_primary' => true]);
        $this->lock($this->terms[0]);
        $this->terms[0]->update(['results_released' => true]);
        $this->actingAs($this->admin);
    }

    private function lock(Term $term): void
    {
        app(ResultFreezeService::class)->lock($term, $this->admin);
        $term->refresh();
    }

    /** @return list<string> actions about report cards in the audit log */
    private function cardEntries(): array
    {
        return AuditLog::whereIn('action', ['Viewed report card', 'Opened report card PDF'])->pluck('action')->all();
    }

    private function page()
    {
        return $this->get(route('admin.users.student', $this->student->id));
    }

    private function card(int $term = 0, bool $pdf = false): string
    {
        return route('admin.users.student.report-card'.($pdf ? '.pdf' : ''), [$this->student->id, $this->terms[$term]]);
    }

    /** @return list<string> the SQL a request ran */
    private function queries(callable $request): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $request();
        DB::disableQueryLog();

        return array_column(DB::getQueryLog(), 'query');
    }

    private function assertNothingPrivate(string $html, string $where): void
    {
        foreach (array_merge(array_values(self::PRIVATE), ['987654', '11 Nov 2011', 'Religion', 'Ethnicity', 'Blood type', 'Baptism', 'NRC', '777123', '777,123']) as $text) {
            $this->assertStringNotContainsString($text, $html, "{$where}: {$text}");
        }
    }

    public function test_it_shows_the_record_with_the_other_pages_figures(): void
    {
        foreach (['Present', 'Present', 'Tardy', 'Absent', 'Excused'] as $i => $status) {
            AttendanceRecord::create(['student_id' => $this->student->id, 'section_id' => $this->section->id, 'term_id' => $this->terms[0]->id,
                'attendance_date' => $this->terms[0]->start_date->copy()->addDays($i), 'status' => $status, 'recorded_by' => $this->section->homeroom_teacher_id]);
        }
        $last = AcademicYear::create(['year_label' => '2025-2026', 'is_active' => false]);
        $old = Section::create(['academic_year_id' => $last->id, 'department_id' => $this->resultsDepartment->id, 'name' => 'Grade 11-B', 'capacity' => 30]);
        Enrollment::create(['student_id' => $this->student->id, 'section_id' => $old->id, 'status' => 'Completed']);

        $page = $this->page()->assertOk()
            ->assertSee($this->student->name)->assertSee($this->student->student_id_number)->assertSee('Enrolled')
            ->assertSee('Grade 12-A')->assertSee('Homeroom teacher: Daw Homeroom')
            ->assertSee('Grade 11-B')->assertSee('Mother')->assertSee('Primary')->assertSee('pupil@test.local');
        $this->assertStringContainsString('Grade 11-B', substr($page->getContent(), strpos($page->getContent(), 'data-past-classes'), 900));

        $figures = app(FamilyAttendanceService::class)->forStudent($this->student->fresh());
        $this->assertSame(5, $figures['recorded']);
        $this->assertSame($figures, $page->viewData('attendance') === null ? null : array_replace($page->viewData('attendance'), ['year' => $figures['year']]));
        $page->assertSee($figures['rate'].'%');
        $summary = app(BehaviorStanding::class)->summary($this->student);
        $this->assertSame([$summary['score'], $summary['office_visits']], [$page->viewData('behavior')['score'], $page->viewData('behavior')['office_visits']]);
        $page->assertDontSee('<form method="POST" action="'.url('/registrar'), false);
    }

    public function test_private_fields_fees_and_unreleased_results_never_appear_and_are_never_read(): void
    {
        $batch = DB::table('import_batches')->insertGetId(['uploaded_by' => $this->makeStaff('treasurer', 'Treasurer')->id, 'period' => '2026-07', 'source_file' => 'x.csv', 'row_count' => 1, 'uploaded_at' => now(), 'published_at' => now()]);
        DB::table('imported_fee_records')->insert(['import_batch_id' => $batch, 'student_id' => $this->student->id, 'raw_student_key' => 'x', 'txn_date' => '2026-07-01', 'amount' => 777123, 'balance' => 777123, 'status' => 'Owed']);
        // Term 2 has started, is locked and still not released.
        $this->travelTo($this->terms[1]->start_date->copy()->addWeeks(2));
        AttendanceRecord::create(['student_id' => $this->student->id, 'section_id' => $this->section->id, 'term_id' => $this->terms[1]->id,
            'attendance_date' => $this->terms[1]->start_date->copy()->addDays(2), 'status' => 'Absent', 'recorded_by' => $this->section->homeroom_teacher_id]);
        $this->lock($this->terms[1]);

        $pages = [
            'overview' => route('admin.users.student', $this->student->id),
            'student account profile' => route('admin.users.show', $this->studentUser),
            'student account panel' => route('admin.users.panel', $this->studentUser),
            'student account edit' => route('admin.users.edit', $this->studentUser),
            'user list' => route('admin.users.index', ['selected' => $this->studentUser->id]),
            'guardian panel' => route('admin.users.panel', $this->guardian->user),
            'guardian profile' => route('admin.users.show', $this->guardian->user),
            'guardian edit' => route('admin.users.edit', $this->guardian->user),
            'sign-ins' => route('admin.users.family', ['q' => $this->student->student_id_number]),
        ];
        $cards = ['card' => $this->card(), 'card PDF' => $this->card(0, true)];
        $daysAbsentRead = false;
        foreach ($pages + $cards as $name => $url) {
            $sql = $this->queries(function () use ($url, $name) {
                $this->assertNothingPrivate($this->get($url)->assertOk()->getContent(), $name);
            });
            foreach ($sql as $query) {
                $this->assertDoesNotMatchRegularExpression('/religious_background|ethnicity|blood_type|denomination|church|baptism_date|nrc_number/', $query, $name);
                // Every column of a student would bring the private ones along (an exists() check returns none).
                $this->assertDoesNotMatchRegularExpression('/^select (`students`\.)?\*[^(]* from `students`/', $query, $name);
                $this->assertDoesNotMatchRegularExpression('/(from|join) `(imported_fee_records|import_batches|sun_\w+|fee_\w+)`/', $query, $name);
                if (isset($cards[$name])) {
                    continue; // a card reads the results it prints
                }
                $this->assertDoesNotMatchRegularExpression('/(from|join) `(grades|assessments|student_subject_results|report_card_comments|personality_ratings|dhsc_\w+)`/', $query, $name);
                // Days absent of a locked term is the one stored figure read, as on the family pages.
                if (str_contains($query, 'from `student_results`')) {
                    $this->assertStringStartsWith('select `days_absent` from `student_results`', $query, $name);
                    $daysAbsentRead = true;
                }
            }
        }
        $this->assertTrue($daysAbsentRead);
        $this->assertSame(1, $this->page()->viewData('attendance')['days_absent']);
        $this->assertSame(1, app(FamilyAttendanceService::class)->forStudent($this->student->fresh())['days_absent']);
    }

    public function test_a_released_card_opens_on_screen_and_as_a_pdf_and_each_opening_is_audited(): void
    {
        $this->page()->assertSee($this->card(), false)->assertDontSee($this->card(1), false);
        $html = $this->get($this->card())->assertOk()->assertSee('data-report-card', false)
            ->assertSee(route('admin.users.student', $this->student->id), false)->getContent();
        $this->assertNothingPrivate($html, 'card');
        $this->assertStringNotContainsString('data-provisional', $html);
        $this->assertStringNotContainsString('I acknowledge this report', $html);

        // The real PDF; what it prints is read from the view it is made from.
        $printed = [];
        View::composer('report-cards.pdf', function ($view) use (&$printed) {
            $printed = $view->getData()['card'];
        });
        $this->get($this->card(0, true))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertNothingPrivate(view('report-cards.pdf', ['card' => $printed])->render(), 'pdf');
        $this->assertEqualsCanonicalizing(StudentOverview::COLUMNS, array_keys($printed['student']->getAttributes()));

        $logs = AuditLog::where('user_id', $this->admin->id)->where('entity_type', 'Student')->where('entity_id', $this->student->id)->orderBy('id')->get();
        $this->assertSame(['Viewed student overview', 'Viewed report card', 'Opened report card PDF'], $logs->pluck('action')->all());
        // The entry names the card, and doesn't count as a change.
        foreach ([$logs[1], $logs[2]] as $log) {
            $this->assertSame([$this->terms[0]->name.', 2026-2027', 0], [$log->details['report_card'], $log->changeCount()]);
        }
        $this->assertSame(2, substr_count($this->get(route('admin.audit-logs.index', ['search' => 'report card']))->assertOk()
            ->assertSee($this->terms[0]->name.', 2026-2027')->assertDontSee('value change(s)')->getContent(), 'data-report-card>'));
    }

    public function test_an_unreleased_card_is_refused_and_not_audited(): void
    {
        foreach ([$this->card(1), $this->card(1, true)] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->assertSame([], $this->cardEntries());

        // Withdrawing the release closes it again.
        $this->terms[0]->update(['results_released' => false]);
        $this->get($this->card())->assertForbidden();
        $this->page()->assertSee('None released yet.');
    }

    public function test_a_card_that_would_print_an_unreleased_earlier_term_stays_closed(): void
    {
        $this->lock($this->terms[1]);
        $this->terms[0]->update(['results_released' => false]);
        $this->terms[1]->update(['results_released' => true]);
        $this->page()->assertOk()->assertSee('data-report-card-held', false)->assertDontSee('data-report-card-link', false);
        $this->get($this->card(1))->assertForbidden();
        $this->get($this->card(1, true))->assertForbidden();

        $this->terms[0]->update(['results_released' => true]);
        $this->get($this->card(1))->assertOk();
    }

    public function test_a_card_prints_nothing_of_a_later_term_that_is_not_released(): void
    {
        $this->lock($this->terms[1]);
        $card = $this->get($this->card())->assertOk()->viewData('card');
        foreach (['gpaRow', 'positionRow', 'totalRow', 'daysAbsentRow'] as $row) {
            $this->assertSame([], array_filter(array_diff_key($card[$row], [1 => true])), $row);
        }
        $this->assertNotSame('', $card['totalRow'][1]);
        foreach ($card['subjects'] as $row) {
            $this->assertNotContains('41', array_map('strval', $row['cells']), $row['name'] ?? '');
        }
    }

    public function test_a_released_term_that_is_not_locked_is_provisional_and_stays_closed(): void
    {
        $this->terms[1]->update(['results_released' => true]);
        $page = $this->page()->assertOk()->assertSee('Results are still provisional. The card opens when they are locked.')->assertSee($this->card(), false)->assertDontSee($this->card(1), false);
        $this->assertSame(1, substr_count($page->getContent(), 'data-report-card-provisional'));
        $this->get($this->card(1))->assertForbidden();
        $this->get($this->card(1, true))->assertForbidden();
        $this->assertSame([], $this->cardEntries());

        $this->lock($this->terms[1]);
        $this->page()->assertDontSee('data-report-card-provisional', false);
        $this->get($this->card(1))->assertOk()->assertDontSee('data-provisional', false);

        // Locked without frozen results (a term locked before freezing existed) is still worked out live.
        ResultFreeze::where('term_id', $this->terms[1]->id)->update(['lifted_at' => now()]);
        $this->page()->assertSee('data-report-card-provisional', false);
        $this->get($this->card(1))->assertForbidden();
    }

    public function test_an_unlocked_earlier_term_keeps_a_later_locked_card_closed(): void
    {
        $this->lock($this->terms[1]);
        $this->terms[1]->update(['results_released' => true]);
        $this->get($this->card(1))->assertOk();

        // Term 1 released, but its lock lifted.
        ResultFreeze::where('term_id', $this->terms[0]->id)->update(['lifted_at' => now()]);
        $this->terms[0]->update(['is_locked' => false]);
        $page = $this->page()->assertDontSee('data-report-card-link', false);
        $this->assertSame(2, substr_count($page->getContent(), 'data-report-card-provisional'));
        foreach ([$this->card(0), $this->card(1), $this->card(0, true), $this->card(1, true)] as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    public function test_a_reopened_term_stays_locked_and_its_frozen_card_still_opens(): void
    {
        $before = $this->get($this->card())->viewData('card')['totalRow'][1];
        $principal = $this->makeStaff('principal', 'Principal', 'principal@test.local')->user;
        $vp = $this->makeStaff('vp_academic', 'VP_Academic', 'vp@test.local')->user;
        $reopenings = app(TermReopeningService::class);
        $reopening = $reopenings->request($this->terms[0], [$this->section->id], 'A wrong mark (invented reason).', $principal);
        $reopenings->decide($reopening, true, null, $vp);
        $this->setMark($this->student, $this->section, 'MYAN', $this->terms[0], 1);

        $this->assertSame([TermReopening::APPROVED, true], [$reopening->fresh()->status, $this->terms[0]->fresh()->is_locked]);
        $this->page()->assertSee($this->card(), false)->assertDontSee('data-report-card-provisional', false);
        $this->assertSame($before, $this->get($this->card())->assertOk()->assertDontSee('data-provisional', false)->viewData('card')['totalRow'][1]);
        $this->get($this->card(0, true))->assertOk();
    }

    /** A term of an earlier year, released and locked, with the student in a class of that year. */
    private function pastTerm(string $status): Term
    {
        $year = AcademicYear::create(['year_label' => '2025-2026', 'is_active' => false]);
        $section = Section::create(['grade_level_id' => GradeLevel::where('code', '11')->value('id'), 'academic_year_id' => $year->id, 'department_id' => $this->resultsDepartment->id, 'name' => 'Grade 11-A', 'capacity' => 40]);
        $this->pupil('Past Classmate', $section);
        Enrollment::create(['student_id' => $this->student->id, 'section_id' => $section->id, 'status' => $status]);
        $term = Term::create(['academic_year_id' => $year->id, 'name' => 'Past Term', 'sequence' => 1, 'start_date' => '2025-06-01', 'end_date' => '2025-08-01']);
        $this->lock($term);
        $term->update(['results_released' => true]);

        return $term;
    }

    public function test_a_past_years_card_opens(): void
    {
        $url = route('admin.users.student.report-card', [$this->student->id, $this->pastTerm('Completed')]);
        $this->page()->assertSee($url, false)->assertSee('2025-2026 · Past Term');
        $this->get($url)->assertOk()->assertSee('Grade 11-A');
    }

    public function test_a_year_the_student_withdrew_from_offers_no_card(): void
    {
        $url = route('admin.users.student.report-card', [$this->student->id, $this->pastTerm('Withdrawn')]);
        $this->page()->assertDontSee($url, false)->assertDontSee('2025-2026 · Past Term');
        $this->get($url)->assertForbidden();
    }

    public function test_a_term_of_a_year_the_student_was_not_here_is_refused(): void
    {
        $other = AcademicYear::create(['year_label' => '2024-2025', 'is_active' => false]);
        $term = Term::create(['academic_year_id' => $other->id, 'name' => 'Old', 'sequence' => 1, 'start_date' => '2024-06-01', 'end_date' => '2024-08-01', 'results_released' => true]);
        $this->lock($term);
        $this->get(route('admin.users.student.report-card', [$this->student->id, $term]))->assertForbidden();
        foreach (['999999', '99999999999999999999'] as $id) {
            $this->get(url("/admin/students/{$id}"))->assertNotFound();
            $this->get(url("/admin/students/{$id}/report-cards/{$this->terms[0]->id}"))->assertNotFound();
        }
    }

    public function test_every_other_role_is_refused(): void
    {
        foreach (['principal', 'vp_academic', 'registrar', 'teacher', 'treasurer', 'hr_office', 'guardian', 'student'] as $role) {
            $this->actingAs($this->makeAccount($role, "refused.{$role}@test.local"));
            foreach ([route('admin.users.student', $this->student->id), $this->card(), $this->card(0, true), route('admin.users.show', $this->studentUser)] as $url) {
                $this->get($url)->assertForbidden();
            }
        }
        auth()->logout();
        $this->page()->assertRedirect(route('login'));
    }

    public function test_links_join_the_overview_the_profiles_and_the_sign_ins_page(): void
    {
        $overview = route('admin.users.student', $this->student->id);
        $withoutLogin = Guardian::create(['name' => 'U Nologin', 'relationship' => 'Father']);
        $withoutLogin->students()->attach($this->student->id, ['is_primary' => false]);

        foreach (['admin.users.panel', 'admin.users.show', 'admin.users.edit'] as $route) {
            $this->get(route($route, $this->guardian->user))->assertOk()->assertSee('href="'.$overview.'"', false);
            $this->get(route($route, $this->studentUser))->assertOk()->assertSee('href="'.$overview.'"', false);
        }
        $this->get(route('admin.users.family', ['q' => $this->student->student_id_number]))->assertSee('href="'.$overview.'"', false);

        $page = $this->page()
            ->assertSee('href="'.route('admin.users.show', $this->guardian->user).'"', false)
            ->assertSee('href="'.route('admin.users.show', $this->studentUser).'"', false)
            ->assertSee('href="'.route('behavior.students.show', $this->student->id).'"', false)
            ->assertSee('U Nologin')->assertSee('no sign-in');
        $this->assertSame(1, substr_count($page->getContent(), 'data-guardian-link'));
        $this->get(route('behavior.students.show', $this->student->id))->assertOk();

        // A student with no sign-in still has an overview, with the way to give one.
        $this->student->update(['user_id' => null]);
        $this->page()->assertOk()->assertSee('No sign-in yet.')->assertSee(route('admin.users.family', ['q' => $this->student->student_id_number]), false);
    }
}
