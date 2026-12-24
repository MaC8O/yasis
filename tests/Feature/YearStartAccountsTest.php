<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\ArchivedAccount;
use App\Models\AuditLog;
use App\Models\Enrollment;
use App\Models\GradeLevel;
use App\Models\Guardian;
use App\Models\Section;
use App\Models\Student;
use App\Models\Term;
use App\Models\User;
use App\Services\UserAccountService;
use App\Services\YearStartAccounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Portal walkthrough PR E (approved 10 December 2026): accounts at the start of a school year.
 * Activating the next year deactivates (never deletes) student accounts with no enrolment in it and
 * guardian accounts with no child enrolled in it, after a preview, with one audit entry; staff,
 * erased and inactive accounts are left alone; a re-enrolment reactivates only what the switch
 * archived; fewer than half last year's enrolments needs an extra tick. All names are invented.
 */
class YearStartAccountsTest extends TestCase
{
    use BuildsResults, RefreshDatabase, SeedsCoreData;

    private User $admin;

    private AcademicYear $next;

    private Section $nextSection;

    private Section $now;

    /** @var array<string, Student> */
    private array $students = [];

    /** @var array<string, User> */
    private array $accounts = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedYearWithTerms();
        $this->admin = $this->makeStaff('admin', 'Admin', 'admin@test.local')->user;

        $this->next = AcademicYear::create(['year_label' => '2027-2028', 'is_active' => false]);
        Term::create(['academic_year_id' => $this->next->id, 'name' => 'Term 1', 'sequence' => 1,
            'start_date' => today()->addYear(), 'end_date' => today()->addYear()->addWeeks(9)]);
        $this->now = $this->levelSection('Grade 9-A', '9');
        $this->nextSection = Section::create(['academic_year_id' => $this->next->id, 'department_id' => $this->resultsDepartment->id,
            'grade_level_id' => GradeLevel::where('code', '10')->value('id'), 'name' => 'Grade 10-A', 'capacity' => 30]);

        // Ana: this year and next. Ben: this year only. Cho: next year only. Dee: this year only.
        // Eve: admitted, never placed in a class.
        foreach (['Ana' => [true, true], 'Ben' => [true, false], 'Cho' => [false, true], 'Dee' => [true, false]] as $name => [$now, $next]) {
            $student = $this->pupil("Invented {$name}", $now ? $this->now : $this->nextSection);
            if ($now && $next) {
                Enrollment::create(['student_id' => $student->id, 'section_id' => $this->nextSection->id, 'status' => 'Active']);
            }
            $this->students[$name] = $student;
        }
        $this->students['Eve'] = Student::create(['student_id_number' => 'R-77777', 'name' => 'Invented Eve', 'admission_date' => now(),
            'department_id' => $this->resultsDepartment->id, 'enrollment_status' => 'Enrolled']);

        // Student accounts for Ana, Ben, Dee, Eve.
        foreach (['Ana', 'Ben', 'Dee', 'Eve'] as $name) {
            $this->accounts["student:{$name}"] = $user = $this->account("student.{$name}", 'student');
            $this->students[$name]->update(['user_id' => $user->id]);
        }
        // Guardians: of Ana; of Ben and Cho (one child enrolled next year); of Dee; of Eve;
        // Dee's second guardian still Pending; Dee's third already Inactive; a teacher who is Dee's parent.
        $this->guardian('g:ana', ['Ana']);
        $this->guardian('g:ben-cho', ['Ben', 'Cho']);
        $this->guardian('g:dee', ['Dee']);
        $this->guardian('g:eve', ['Eve']);
        $this->guardian('g:dee-pending', ['Dee'], 'Pending');
        $this->guardian('g:dee-inactive', ['Dee'], 'Inactive');
        $teacher = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local')->user;
        $teacher->assignRole('guardian');
        Guardian::create(['user_id' => $teacher->id, 'relationship' => 'Father', 'phone' => '0911'])->students()->attach($this->students['Dee']->id);
        $this->accounts['teacher-parent'] = $teacher;
        // An erased student account.
        $this->accounts['erased'] = $this->account('gone', 'student', 'Active', 'gone@deleted.yasis.edu');
    }

    private function account(string $key, string $role, string $status = 'Active', ?string $email = null): User
    {
        $user = User::create(['name' => 'Invented '.ucfirst($key), 'email' => $email ?? "{$key}@test.local",
            'password' => Hash::make('password'), 'status' => $status]);
        $user->assignRole($role);

        return $user;
    }

    private function guardian(string $key, array $children, string $status = 'Active'): void
    {
        $this->accounts[$key] = $user = $this->account(str_replace(':', '.', $key), 'guardian', $status);
        $guardian = Guardian::create(['user_id' => $user->id, 'relationship' => 'Mother', 'phone' => '09'.random_int(1000000, 9999999)]);
        $guardian->students()->attach(collect($children)->map(fn ($c) => $this->students[$c]->id)->all());
    }

    private function statusOf(string $key): string
    {
        return $this->accounts[$key]->fresh()->status;
    }

    private function activateNext(array $extra = [])
    {
        $expected = app(YearStartAccounts::class)->plan($this->next)['archive']->count();

        return $this->actingAs($this->admin)->post("/admin/academic-year/{$this->next->id}/activate", ['expected' => $expected] + $extra);
    }

    public function test_preview_then_activation_deactivates_only_accounts_with_nothing_in_the_new_year(): void
    {
        $preview = $this->actingAs($this->admin)->get("/admin/academic-year/{$this->next->id}/activate")->assertOk()
            ->assertSee('Make 2027-2028 the active year')->assertSee('4 account(s) to deactivate')
            ->assertSee('Invented Student.Ben')->assertSee('Invented Student.Dee')->assertSee('Invented G.dee')
            ->assertDontSee('data-low-enrolment', false);
        // Enrolments: Ana and Cho in 2027-2028; Ana, Ben and Dee in 2026-2027.
        $preview->assertSee('<strong data-enrolment-new>2</strong>', false)->assertSee('<strong data-enrolment-previous>3</strong>', false);
        $this->assertSame(['staff_role' => 1, 'erased' => 1, 'already_inactive' => 1, 'waiting_for_a_class' => 2, 'no_linked_child' => 0],
            app(YearStartAccounts::class)->plan($this->next)['skipped']);
        // Nothing has changed yet.
        $this->assertSame('Active', $this->statusOf('student:Ben'));
        $this->assertFalse($this->next->fresh()->is_active);

        $token = $this->accounts['student:Ben']->fresh()->remember_token;
        $this->activateNext()->assertRedirect('/admin/academic-year')->assertSessionHas('status');
        $this->assertTrue($this->next->fresh()->is_active);
        $this->assertFalse($this->year->fresh()->is_active);

        // Deactivated: Ben's and Dee's student accounts, Dee's guardians (Active and Pending).
        foreach (['student:Ben', 'student:Dee', 'g:dee', 'g:dee-pending'] as $key) {
            $this->assertSame('Inactive', $this->statusOf($key), $key);
        }
        $this->assertNotSame($token, $this->accounts['student:Ben']->fresh()->remember_token, 'remember-me cookie voided');
        // Kept: Ana (enrolled next year); the guardian of Ben and Cho (one child enrolled); Eve and
        // her guardian (waiting for a class); the teacher who is Dee's parent; the erased account.
        foreach (['student:Ana', 'g:ana', 'g:ben-cho', 'student:Eve', 'g:eve', 'teacher-parent', 'erased'] as $key) {
            $this->assertSame('Active', $this->statusOf($key), $key);
        }
        // Never deleted; each listed in the archive with what it was before.
        $this->assertSame(4, ArchivedAccount::where('academic_year_id', $this->next->id)->count());
        $this->assertSame('Pending', ArchivedAccount::where('user_id', $this->accounts['g:dee-pending']->id)->value('status_before'));
        $this->assertSame(['student', 'student', 'guardian', 'guardian'], ArchivedAccount::orderBy('id')->pluck('kind')->all());

        // One audit entry, with the counts, the IDs and the enrolment check.
        $logs = AuditLog::where('action', 'Activated academic year')->get();
        $this->assertCount(1, $logs);
        $details = $logs[0]->details;
        $this->assertSame(['students' => 2, 'guardians' => 2], $details['deactivated']);
        $this->assertEqualsCanonicalizing([$this->accounts['student:Ben']->id, $this->accounts['student:Dee']->id], $details['deactivated_user_ids']['student']);
        $this->assertSame(['new_year' => 2, 'year_before' => 3, 'year_before_label' => '2026-2027'], $details['enrolments']);
        $this->assertSame(1, $details['left_alone']['staff_role']);
        $this->assertSame(0, AuditLog::where('action', 'Deactivated user')->count());

        // A deactivated account can't sign in.
        $this->post('/logout');
        $this->post('/login', ['email' => 'student.Ben@test.local', 'password' => 'password'])->assertSessionHasErrors();
        $this->assertGuest();

        // The archive lists them, for the Admin and the Registrar.
        $registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local')->user;
        foreach ([$this->admin, $registrar] as $viewer) {
            $this->actingAs($viewer)->get('/archived-accounts')->assertOk()
                ->assertSee('4 deactivated, 4 still deactivated')->assertSee('Invented Student.Ben')->assertDontSee('Invented Student.Ana');
        }
    }

    public function test_re_enrolment_by_any_path_reactivates_only_archived_accounts(): void
    {
        $this->activateNext();

        // Dee is enrolled in 2027-2028 (as any route saves an enrolment).
        $enrollment = Enrollment::create(['student_id' => $this->students['Dee']->id, 'section_id' => $this->nextSection->id, 'status' => 'Active']);
        $this->assertSame('Active', $this->statusOf('student:Dee'));
        $this->assertSame('Active', $this->statusOf('g:dee'));
        $this->assertSame('Pending', $this->statusOf('g:dee-pending'), 'back to Pending, as it was');
        // Deactivated by hand before the switch: not archived, so it stays Inactive.
        $this->assertSame('Inactive', $this->statusOf('g:dee-inactive'));
        $row = ArchivedAccount::where('user_id', $this->accounts['student:Dee']->id)->sole();
        $this->assertSame(['re-enrolment', $enrollment->id], [$row->reactivated_how, $row->reactivated_enrollment_id]);
        $this->assertSame(3, AuditLog::where('action', 'Reactivated after re-enrolment')->count());

        // Ben: a Withdrawn enrolment brings nothing back, a change to Active does.
        $withdrawn = Enrollment::create(['student_id' => $this->students['Ben']->id, 'section_id' => $this->nextSection->id, 'status' => 'Withdrawn']);
        $this->assertSame('Inactive', $this->statusOf('student:Ben'));
        $withdrawn->update(['status' => 'Active']);
        $this->assertSame('Active', $this->statusOf('student:Ben'));
        $this->assertSame($withdrawn->id, ArchivedAccount::where('user_id', $this->accounts['student:Ben']->id)->value('reactivated_enrollment_id'));

        // The guardian of Ben and Cho was never archived: unchanged.
        $this->assertSame('Active', $this->statusOf('g:ben-cho'));
    }

    public function test_an_account_reactivated_by_hand_is_then_left_alone(): void
    {
        $this->activateNext();
        $registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local')->user;
        $accounts = app(UserAccountService::class);
        $ben = $this->accounts['student:Ben']->fresh();

        // The Registrar reactivates Ben by hand, then deactivates him by hand.
        $accounts->reactivate($registrar, $ben);
        $this->assertSame('by hand', ArchivedAccount::where('user_id', $ben->id)->value('reactivated_how'));
        $accounts->deactivate($registrar, $ben->fresh());

        // A later enrolment doesn't undo the Registrar's decision.
        Enrollment::create(['student_id' => $this->students['Ben']->id, 'section_id' => $this->nextSection->id, 'status' => 'Active']);
        $this->assertSame('Inactive', $this->statusOf('student:Ben'));
    }

    public function test_fewer_than_half_last_years_enrolments_needs_an_extra_tick(): void
    {
        // Four more students this year: 7 in 2026-2027, 2 in 2027-2028.
        foreach (range(1, 4) as $i) {
            $this->pupil("Invented Extra {$i}", $this->now);
        }
        $this->actingAs($this->admin)->get("/admin/academic-year/{$this->next->id}/activate")->assertOk()
            ->assertSee('data-low-enrolment', false)->assertSee('Enrolment may not be finished.')
            ->assertSee('2027-2028 has 2 enrolment(s), less than half of 2026-2027\'s 7.', false)
            ->assertSee('data-confirm-low', false);

        // Without the tick: refused, nothing changes, the year isn't activated.
        $this->activateNext()->assertSessionHas('warning', fn ($m) => str_contains($m, 'Enrolment may not be finished: 2 in 2027-2028, 7 in 2026-2027'));
        $this->assertFalse($this->next->fresh()->is_active);
        $this->assertSame('Active', $this->statusOf('student:Ben'));
        $this->assertSame(0, ArchivedAccount::count());
        $this->assertSame(0, AuditLog::where('action', 'Activated academic year')->count());

        // With the tick: done, and the audit entry says it was confirmed.
        $this->activateNext(['confirm_low_enrolment' => 1])->assertSessionHas('status');
        $this->assertTrue($this->next->fresh()->is_active);
        $this->assertSame('Inactive', $this->statusOf('student:Ben'));
        $details = AuditLog::where('action', 'Activated academic year')->sole()->details;
        $this->assertTrue($details['low_enrolment_warning']);
        $this->assertTrue($details['low_enrolment_confirmed']);
    }

    public function test_the_preview_warns_about_supw_still_incomplete_and_does_not_block(): void
    {
        $preview = fn (AcademicYear $year) => $this->actingAs($this->admin)->get("/admin/academic-year/{$year->id}/activate")->assertOk();
        $preview($this->next)->assertDontSee('data-supw-incomplete', false);

        // Ana twice (two terms) counts once; Dee has left the school.
        foreach ([['Ana', 0], ['Ana', 1], ['Ben', 0], ['Dee', 0]] as [$name, $term]) {
            $this->setWord($this->students[$name], $this->now, $this->terms[$term], 'Incomplete');
        }
        $this->students['Dee']->update(['enrollment_status' => 'Transferred']);
        $preview($this->next)->assertSee("SUPW still Incomplete in {$this->year->year_label}: 2 students")->assertSee('Grade 9-A: 2.')->assertDontSee('Invented Ana:');

        $this->activateNext(['confirm_low_enrolment' => '1'])->assertSessionHas('status');
        $this->assertTrue((bool) $this->next->fresh()->is_active);
        // Going back to the earlier year: no warning.
        $preview($this->year)->assertDontSee('data-supw-incomplete', false);
    }

    public function test_a_changed_preview_is_refused_and_going_back_changes_no_account(): void
    {
        // The preview showed 4, then a fifth student loses their place before the Admin confirms: refused.
        Enrollment::where('student_id', $this->students['Ana']->id)->where('section_id', $this->nextSection->id)->delete();
        $this->actingAs($this->admin)->post("/admin/academic-year/{$this->next->id}/activate", ['expected' => 4])
            ->assertSessionHas('warning', fn ($m) => str_contains($m, 'changed since the preview (now 6)'));
        $this->assertFalse($this->next->fresh()->is_active);
        $this->assertSame('Active', $this->statusOf('student:Ben'));

        // Checked again: 6 (Ana and her guardian too); 1 enrolment against 3 now needs the tick as well.
        $this->actingAs($this->admin)->post("/admin/academic-year/{$this->next->id}/activate", ['expected' => 6, 'confirm_low_enrolment' => 1])->assertSessionHas('status');
        $this->assertTrue($this->next->fresh()->is_active);

        // Back to 2026-2027 (a mistake): no account changes in either direction.
        $before = User::pluck('status', 'id')->all();
        $this->actingAs($this->admin)->get("/admin/academic-year/{$this->year->id}/activate")->assertOk()
            ->assertSee('going back changes no account');
        $this->actingAs($this->admin)->post("/admin/academic-year/{$this->year->id}/activate", ['expected' => 0])->assertSessionHas('status');
        $this->assertTrue($this->year->fresh()->is_active);
        $this->assertSame($before, User::pluck('status', 'id')->all());

    }

    public function test_only_the_admin_switches_years_and_staff_see_the_archive(): void
    {
        $registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local')->user;
        $this->actingAs($registrar)->get("/admin/academic-year/{$this->next->id}/activate")->assertForbidden();
        $this->actingAs($registrar)->post("/admin/academic-year/{$this->next->id}/activate", ['expected' => 4])->assertForbidden();
        $this->assertFalse($this->next->fresh()->is_active);

        $this->actingAs($registrar)->get('/archived-accounts')->assertOk()->assertSee('No school-year switch has deactivated an account.');
        $this->actingAs($this->accounts['teacher-parent'])->get('/archived-accounts')->assertForbidden();
        $this->actingAs($this->accounts['g:ana'])->get('/archived-accounts')->assertForbidden();
    }

    public function test_the_registrars_class_list_reactivates_through_http(): void
    {
        $this->activateNext();
        $registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local')->user;

        $this->actingAs($registrar)->post("/registrar/sections/{$this->nextSection->id}/enroll", ['student_ids' => [$this->students['Dee']->id]])
            ->assertSessionHasNoErrors();
        $this->assertSame('Active', $this->statusOf('student:Dee'));
        $this->assertSame('Active', $this->statusOf('g:dee'));
        $log = AuditLog::where('action', 'Reactivated after re-enrolment')->where('entity_id', $this->accounts['student:Dee']->id)->sole();
        $this->assertSame($registrar->id, $log->user_id, 'logged as the Registrar who enrolled');
        $this->assertTrue($log->details['automatic']);
    }

    public function test_closing_last_years_enrolments_brings_nobody_back_but_a_later_year_does(): void
    {
        $this->activateNext(['confirm_low_enrolment' => 1]);

        // Promotions applied after the switch close last year's enrolments (Completed); a move inside
        // last year saves one too. Neither is a place in 2027-2028: Ben and Dee stay deactivated.
        foreach (['Ben', 'Dee'] as $name) {
            Enrollment::where('student_id', $this->students[$name]->id)->where('section_id', $this->now->id)->sole()->update(['status' => 'Completed']);
        }
        $other = $this->levelSection('Grade 9-B', '9');
        Enrollment::where('student_id', $this->students['Dee']->id)->where('section_id', $this->now->id)->sole()->update(['section_id' => $other->id]);
        foreach (['student:Ben', 'student:Dee', 'g:dee', 'g:dee-pending'] as $key) {
            $this->assertSame('Inactive', $this->statusOf($key), $key);
        }
        $this->assertSame(0, AuditLog::where('action', 'Reactivated after re-enrolment')->count());

        // Ben is placed in a class of the year after (2028-2029): his account comes back, so the
        // next switch doesn't take it for one deactivated by hand.
        $later = AcademicYear::create(['year_label' => '2028-2029', 'is_active' => false]);
        Term::create(['academic_year_id' => $later->id, 'name' => 'Term 1', 'sequence' => 1, 'start_date' => today()->addYears(2), 'end_date' => today()->addYears(2)->addWeeks(9)]);
        $laterSection = Section::create(['academic_year_id' => $later->id, 'department_id' => $this->resultsDepartment->id,
            'grade_level_id' => GradeLevel::where('code', '10')->value('id'), 'name' => 'Grade 10-B', 'capacity' => 30]);
        Enrollment::create(['student_id' => $this->students['Ben']->id, 'section_id' => $laterSection->id, 'status' => 'Active']);
        $this->assertSame('Active', $this->statusOf('student:Ben'));

        // But a place in a year before the one archived for doesn't count: Dee back in 2026-2027.
        Enrollment::where('student_id', $this->students['Dee']->id)->where('section_id', $other->id)->sole()->update(['status' => 'Active']);
        $this->assertSame('Inactive', $this->statusOf('student:Dee'));
    }
}
