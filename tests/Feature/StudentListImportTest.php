<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\GradeLevel;
use App\Models\Guardian;
use App\Models\Section;
use App\Models\Student;
use App\Models\Term;
use App\Models\User;
use App\Services\StudentList\StudentListImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use StudentListWorkbook;
use Tests\Feature\Concerns\MakesPortalAccounts;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

require_once __DIR__.'/../fixtures/StudentListWorkbook.php';

/**
 * C8: the school's student list import, against the synthetic workbook (made-up names, IDs and
 * numbers) in tests/fixtures. Nothing is saved before Import; Import is one transaction.
 */
class StudentListImportTest extends TestCase
{
    use MakesPortalAccounts;
    use RefreshDatabase;
    use SeedsCoreData;

    private User $registrar;

    private Term $term;

    private Department $department;

    private Section $class2a;

    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('student_imports');
        $this->seedRoles();
        $this->department = $this->seedDepartment('Elementary');
        $this->term = $this->seedAcademicCalendar();
        $this->registrar = $this->makeStaff('registrar', 'Registrar')->user;
        $this->class2a = $this->section('2', 'A', 35);
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $f) {
            @unlink($f);
        }
        parent::tearDown();
    }

    private function section(string $grade, string $letter, int $capacity, ?int $yearId = null): Section
    {
        $level = GradeLevel::where('code', $grade)->firstOrFail();

        return Section::create(['academic_year_id' => $yearId ?? $this->term->academic_year_id, 'department_id' => $this->department->id,
            'grade_level_id' => $level->id, 'letter' => $letter, 'name' => Section::buildName($level->name, $letter), 'capacity' => $capacity]);
    }

    private function workbook(?array $sheets = null, ?array $headings = null): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'list').'.xlsx';
        $this->tempFiles[] = $path;
        StudentListWorkbook::write($path, $sheets, $headings);

        return new UploadedFile($path, 'Student List.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    /** Upload; returns the token. */
    private function stage(?array $sheets = null, ?array $headings = null): string
    {
        $response = $this->actingAs($this->registrar)->post('/registrar/student-list/upload', ['file' => $this->workbook($sheets, $headings)]);
        $response->assertSessionHasNoErrors();
        parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $q);
        $this->assertNotEmpty($q['upload'] ?? null);

        return $q['upload'];
    }

    private function plan(string $token, array $choices = []): array
    {
        return app(StudentListImport::class)->plan($token, $this->registrar, $choices);
    }

    private function row(array $plan, int $row, int $sheet = 0): array
    {
        return collect($plan['sheets'][$sheet]['rows'])->firstWhere('row', $row);
    }

    private function import(string $token, array $choices = [])
    {
        return $this->actingAs($this->registrar)->post('/registrar/student-list/submit', ['upload' => $token, 'do' => 'import'] + $choices);
    }

    private function sheet(array $rows): array
    {
        return ['G. 2' => $rows];
    }

    // ── Reading ──────────────────────────────────────────────────────────────────────────────

    public function test_the_layout_is_read_and_nothing_is_saved_before_import(): void
    {
        $token = $this->stage();
        $plan = $this->plan($token);

        $this->assertSame([], $plan['blocking']);
        $this->assertSame(4, $plan['totals']['new']);
        $this->assertSame(1, $plan['totals']['notes'], 'the merged "Ad = Admission" row is skipped as a note');
        $this->assertSame(['2018-06-04', '2018-11-14', '2019-02-01', '2018-12-31'],
            array_map(fn ($r) => $r['student']['date_of_birth'], $plan['sheets'][0]['rows']), 'padded and unpadded dates');
        $this->assertSame('Naw Invented Second, Lily', $this->row($plan, 5)['student']['name'], 'names exactly as written');
        $this->assertSame($this->class2a->id, $plan['sheets'][0]['target']['section']->id, 'the only Grade 2 class is chosen until changed');

        $this->get("/registrar/student-list?upload={$token}")->assertOk()
            ->assertSee('4 new', false)->assertSee('Naw Invented Second, Lily')->assertSee('Grade 2-A');
        $this->assertSame(0, Student::count());
        $this->assertSame(0, Guardian::count());
        $this->assertSame(0, AuditLog::where('action', 'Imported student list')->count());
    }

    public function test_an_impossible_date_refuses_that_row_only(): void
    {
        $sample = StudentListWorkbook::sample();
        $sample['G. 2'][3]['DOB'] = '31.2.2018';
        $sample['G. 2'][5]['Ad. Date'] = '4.13.2026';
        $token = $this->stage($sample);
        $plan = $this->plan($token);

        $this->assertSame('refused', $this->row($plan, 3)['status']);
        $this->assertStringContainsString('DOB is not a real date', implode(';', $this->row($plan, 3)['problems']));
        $this->assertStringContainsString('Ad. Date is not a real date', implode(';', $this->row($plan, 5)['problems']));
        $this->import($token)->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing(['Q103', 'Q104'], Student::pluck('student_id_number')->all());
    }

    public function test_an_excel_date_is_read_too(): void
    {
        $token = $this->stage($this->sheet([3 => StudentListWorkbook::row(['DOB' => 43255])])); // 4 June 2018
        $this->assertSame('2018-06-04', $this->row($this->plan($token), 3)['student']['date_of_birth']);
    }

    public function test_an_unknown_or_missing_heading_stops_the_import(): void
    {
        $headings = StudentListWorkbook::HEADINGS;
        $headings[17] = 'Mobile';
        $token = $this->stage(null, $headings);
        $plan = $this->plan($token);
        $this->assertStringContainsString('Unknown heading "Mobile"', implode(' ', $plan['blocking']));
        $this->assertStringContainsString('Missing heading(s) in row 2: "Pho.no"', implode(' ', $plan['blocking']));
        $this->assertFalse($plan['can_import']);

        $this->import($token)->assertSessionHasErrors('file');
        $this->assertSame(0, Student::count());
    }

    // ── Saving ───────────────────────────────────────────────────────────────────────────────

    public function test_import_saves_students_and_parents_as_records_with_one_audit_entry(): void
    {
        $users = User::count();
        $token = $this->stage();
        $this->import($token)->assertRedirect('/registrar/student-list')->assertSessionHas('status');

        $student = Student::where('student_id_number', 'Q101')->sole();
        $this->assertSame(['Saw Invented Tester', 'Male', '101', 'Myanmar', 'Karen', 'Christian', 'Seventh-day Adventist', 'XYZ', 'O', 'ABC'],
            [$student->name, $student->gender, $student->admission_number, $student->nationality, $student->ethnicity,
                $student->religious_background, $student->denomination, $student->church, $student->blood_type, $student->last_school]);
        $this->assertSame('2026-06-04', $student->admission_date->toDateString());
        $this->assertTrue(Enrollment::where('student_id', $student->id)->where('section_id', $this->class2a->id)->where('status', 'Active')->exists());
        $this->assertSame('Buddhist', Student::where('student_id_number', 'Q103')->value('religious_background'));
        $this->assertSame('Q102', Student::where('name', 'Naw Invented Second, Lily')->value('student_id_number'), 'IDs saved in their standard form');

        // Father first (primary), mother second; first number to the father, second to the mother.
        $father = $student->guardians()->where('relationship', 'Father')->sole();
        $mother = $student->guardians()->where('relationship', 'Mother')->sole();
        $this->assertSame(['U Invented Father', 'Farmer', '09400000101', '09400000101', 'family101@example.com', true, 1],
            [$father->name, $father->occupation, $father->phone, $father->viber, $father->contact_email, $father->contact_to_check, $father->pivot->is_primary]);
        $this->assertSame(['Daw Invented Mother', 'Teacher', '09400000102', null, null, true, 0],
            [$mother->name, $mother->occupation, $mother->phone, $mother->viber, $mother->contact_email, $mother->contact_to_check, $mother->pivot->is_primary]);
        $this->assertSame('No. 1, Example Road, Example Town', $father->address);
        $this->assertNull($father->user_id, 'records only, no sign-in');
        $this->assertSame($users, User::count());

        $audit = AuditLog::where('action', 'Imported student list')->sole();
        $this->assertSame('registrar', $audit->details['role']);
        $this->assertSame([4, 0, 0, 8], [$audit->details['new'], $audit->details['returning'], $audit->details['updated'], $audit->details['guardians_created']]);
        $this->assertStringNotContainsString('Invented', json_encode($audit->details));
        $this->assertSame([], Storage::disk('student_imports')->allFiles(), 'the upload is deleted after Import');
    }

    public function test_several_phones_with_viber_labels(): void
    {
        $token = $this->stage($this->sheet([
            3 => StudentListWorkbook::row(['Pho.no' => '09-40000301 (V, Tel)/09-4000302']),
            5 => StudentListWorkbook::row(['ID' => 'Q105', 'Pho.no' => '09-400000501, 09-400000502 (V), 09-400000503 (V), 12']),
            7 => StudentListWorkbook::row(['ID' => 'Q106', 'Parent Name' => 'U Invented Only', 'Pho.no' => '09-400000601, 09-400000602 (V)']),
        ]));
        $this->import($token)->assertSessionHasNoErrors();

        $one = Student::where('student_id_number', 'Q101')->sole()->guardians;
        $this->assertSame(['0940000301', '0940000301'], [$one->firstWhere('relationship', 'Father')->phone, $one->firstWhere('relationship', 'Father')->viber]);
        $this->assertSame(['094000302', null], [$one->firstWhere('relationship', 'Mother')->phone, $one->firstWhere('relationship', 'Mother')->viber]);

        $five = Student::where('student_id_number', 'Q105')->sole()->guardians;
        $this->assertSame('09400000502', $five->firstWhere('relationship', 'Mother')->viber);
        $this->assertSame('09400000503 (V), 12', $five->firstWhere('relationship', 'Father')->other_phones);

        // One parent: they get the first number, the rest go to other phones.
        $six = Student::where('student_id_number', 'Q106')->sole()->guardians->sole();
        $this->assertSame(['Father', '09400000601', '09400000602 (V)'], [$six->relationship, $six->phone, $six->other_phones]);
    }

    // ── IDs ──────────────────────────────────────────────────────────────────────────────────

    public function test_a_duplicate_id_in_the_file_refuses_both_rows(): void
    {
        $token = $this->stage($this->sheet([
            3 => StudentListWorkbook::row(),
            5 => StudentListWorkbook::row(['Name of Students' => 'Naw Invented Copy', 'ID' => 'q101']),
            7 => StudentListWorkbook::row(['ID' => 'Q103']),
        ]));
        $plan = $this->plan($token);
        foreach ([3, 5] as $r) {
            $this->assertSame('refused', $this->row($plan, $r)['status']);
            $this->assertStringContainsString('appears 2 times in the file', implode(';', $this->row($plan, $r)['problems']));
        }
        $this->import($token)->assertSessionHasNoErrors();
        $this->assertSame(['Q103'], Student::pluck('student_id_number')->all());
    }

    private function existing(array $over = []): Student
    {
        return Student::create(array_merge(['student_id_number' => 'Q101', 'name' => 'Saw Invented Tester', 'date_of_birth' => '2018-06-04',
            'gender' => 'Male', 'department_id' => $this->department->id, 'enrollment_status' => 'Transferred',
            'admission_date' => '2024-06-01', 'nationality' => 'Thai'], $over));
    }

    public function test_an_id_already_issued_to_another_student_is_refused(): void
    {
        $this->existing(['name' => 'Ma Someone Else', 'date_of_birth' => '2017-01-01']);
        $token = $this->stage($this->sheet([3 => StudentListWorkbook::row()]));
        $row = $this->row($this->plan($token), 3);

        $this->assertSame('refused', $row['status']);
        $this->assertStringContainsString('belongs to another student', implode(';', $row['problems']));
        $this->import($token)->assertSessionHasErrors('file');
        $this->assertSame(1, Student::count());
    }

    public function test_an_erased_records_id_is_never_given_again(): void
    {
        $student = $this->existing();
        app(\App\Services\RetentionService::class)->eraseStudent($student, 'Invented request', $this->makeAccount('admin', 'a@test.local'));
        $row = $this->row($this->plan($this->stage($this->sheet([3 => StudentListWorkbook::row()]))), 3);
        $this->assertSame('refused', $row['status']);
        $this->assertStringContainsString('never given again', implode(';', $row['problems']));
    }

    public function test_a_returning_student_gets_their_record_back_filled_not_overwritten(): void
    {
        $student = $this->existing(['last_school' => null]);
        $token = $this->stage($this->sheet([3 => StudentListWorkbook::row()]));
        $row = $this->row($this->plan($token), 3);

        $this->assertSame('returning', $row['status']);
        $this->assertContains('Nationality: record "Thai", list "Myanmar"', $row['differences']);
        $this->get("/registrar/student-list?upload={$token}")->assertSee('Nationality: record &quot;Thai&quot;, list &quot;Myanmar&quot;', false);

        $this->import($token)->assertSessionHasNoErrors();
        $student->refresh();
        $this->assertSame(1, Student::count());
        $this->assertSame(['Enrolled', 'Thai', 'ABC'], [$student->enrollment_status, $student->nationality, $student->last_school]);
        $this->assertTrue(Enrollment::where('student_id', $student->id)->where('section_id', $this->class2a->id)->where('status', 'Active')->exists());
        $this->assertSame(1, AuditLog::where('action', 'Imported student list')->sole()->details['returning']);
    }

    public function test_a_student_who_left_this_year_is_refused_until_the_leaving_is_undone(): void
    {
        $student = $this->existing(['enrollment_status' => 'Enrolled']);
        Enrollment::create(['student_id' => $student->id, 'section_id' => $this->class2a->id, 'status' => 'Active']);
        $this->actingAs($this->registrar)->post("/registrar/students/{$student->id}/transfer", ['last_day' => today()->toDateString()])->assertSessionHas('status');

        $row = $this->row($this->plan($this->stage($this->sheet([3 => StudentListWorkbook::row()]))), 3);
        $this->assertSame('refused', $row['status']);
        $this->assertStringContainsString('use Undo leaving', implode(';', $row['problems']));

        // A year later the same student comes back: the place that was left stays, and the time away has an end.
        $this->class2a->academicYear->update(['is_active' => false]);
        $next = \App\Models\AcademicYear::create(['year_label' => (now()->year + 1).'-'.(now()->year + 2), 'is_active' => true]);
        \App\Models\Term::create(['academic_year_id' => $next->id, 'name' => 'First', 'sequence' => 1, 'start_date' => today()->addMonths(10), 'end_date' => today()->addMonths(12)]);
        $again = $this->section('2', 'A', 35, $next->id);
        $token = $this->stage($this->sheet([3 => StudentListWorkbook::row()]));
        $this->import($token)->assertSessionHasNoErrors();
        $this->assertSame(['Left', 'Active'], [Enrollment::where('section_id', $this->class2a->id)->value('status'), Enrollment::where('section_id', $again->id)->value('status')]);
        $this->assertSame('Enrolled', $student->fresh()->enrollment_status);
        $this->assertTrue(\App\Models\StudentLeaving::sole()->return_date->gt(\App\Models\Term::where('academic_year_id', $this->class2a->academic_year_id)->max('end_date')));
    }

    public function test_a_student_graduated_by_a_promotion_batch_isnt_enrolled_in_the_same_year(): void
    {
        $vp = $this->makeStaff('vp_academic', 'VP_Academic', 'vp@test.local')->user;
        $principal = $this->makeStaff('principal', 'Principal', 'principal@test.local')->user;
        $student = $this->existing(['enrollment_status' => 'Enrolled']);
        $place = Enrollment::create(['student_id' => $student->id, 'section_id' => $this->class2a->id, 'status' => 'Active']);
        app(\App\Services\ResultFreezeService::class)->lock($this->term, $principal);
        $this->actingAs($this->registrar)->post("/registrar/promotions/{$this->class2a->id}", ['actions' => [['student_id' => $student->id, 'action' => 'Graduate']]])->assertSessionHasNoErrors();
        $batch = \App\Models\PromotionBatch::sole();
        $this->actingAs($vp)->post("/vp_academic/approvals/promotions/{$batch->id}/approve")->assertSessionHasNoErrors();
        $this->actingAs($principal)->post("/principal/approvals/promotions/{$batch->id}/approve")->assertSessionHasNoErrors();
        $this->assertSame(['Graduated', 'Completed'], [$student->fresh()->enrollment_status, $place->fresh()->status]);

        $token = $this->stage($this->sheet([3 => StudentListWorkbook::row()]));
        $row = $this->row($this->plan($token), 3);
        $this->assertSame('refused', $row['status']);
        $this->assertStringContainsString("the student graduated from Grade 2-A in {$this->class2a->academicYear->year_label}, so they can't be enrolled again in that school year", implode(';', $row['problems']));
        $this->import($token)->assertSessionHasErrors('file');
        $this->assertSame(['Graduated', 'Completed'], [$student->fresh()->enrollment_status, $place->fresh()->status]);
        $this->assertSame(1, Enrollment::count());

        // In a later school year they can come back.
        $this->class2a->academicYear->update(['is_active' => false]);
        $next = AcademicYear::create(['year_label' => (now()->year + 1).'-'.(now()->year + 2), 'is_active' => true]);
        Term::create(['academic_year_id' => $next->id, 'name' => 'First', 'sequence' => 1, 'start_date' => today()->addMonths(10), 'end_date' => today()->addMonths(12)]);
        $again = $this->section('2', 'A', 35, $next->id);
        $this->import($this->stage($this->sheet([3 => StudentListWorkbook::row()])))->assertSessionHasNoErrors();
        $this->assertSame(['Enrolled', 'Active', 'Completed'], [$student->fresh()->enrollment_status, Enrollment::where('section_id', $again->id)->value('status'), $place->fresh()->status]);
    }

    public function test_a_student_promoted_and_then_marked_graduated_is_pointed_to_undo_leaving(): void
    {
        $student = $this->existing(['enrollment_status' => 'Enrolled']);
        $planned = AcademicYear::create(['year_label' => (now()->year + 1).'-'.(now()->year + 2), 'is_active' => false]);
        $next = $this->section('3', 'A', 35, $planned->id);
        Enrollment::create(['student_id' => $student->id, 'section_id' => $this->class2a->id, 'status' => 'Completed']);
        Enrollment::create(['student_id' => $student->id, 'section_id' => $next->id, 'status' => 'Active']);
        $this->actingAs($this->registrar)->post("/registrar/students/{$student->id}/graduate", ['last_day' => today()->toDateString()])->assertSessionHas('status');

        $row = $this->row($this->plan($this->stage($this->sheet([3 => StudentListWorkbook::row()]))), 3);
        $this->assertSame('refused', $row['status']);
        $this->assertStringContainsString('is marked Graduated. If that was a mistake, use Undo leaving', implode(';', $row['problems']));
    }

    public function test_a_finished_place_is_never_opened_again_and_the_rest_imports(): void
    {
        $student = $this->existing(['enrollment_status' => 'Enrolled', 'last_school' => null]);
        $planned = AcademicYear::create(['year_label' => '2099-2100', 'is_active' => false, 'starts_on' => '2099-06-01', 'ends_on' => '2100-03-31']);
        $next = $this->section('3', 'A', 35, $planned->id);
        Enrollment::create(['student_id' => $student->id, 'section_id' => $this->class2a->id, 'status' => 'Completed']);
        Enrollment::create(['student_id' => $student->id, 'section_id' => $next->id, 'status' => 'Active']);
        $class2b = $this->section('2', 'B', 35);
        $new = StudentListWorkbook::row(['Name of Students' => 'Naw Invented Second', 'ID' => 'Q103']);

        // The class they finished, and another class of the year they finished.
        foreach ([$this->class2a, $class2b] as $i => $class) {
            $choices = ['sheets' => [0 => ['target' => "section:{$class->id}"]]];
            $token = $this->stage($this->sheet([3 => StudentListWorkbook::row(), 5 => ['ID' => "Q103{$i}"] + $new]));
            $row = $this->row($this->plan($token, $choices), 3);
            $this->assertSame(['refused', false, null], [$row['status'], $row['included'], $row['placement']]);
            $this->assertSame(["the student finished Grade 2-A in {$this->class2a->academicYear->year_label}, and a finished class isn't opened again"], $row['problems']);

            $this->import($token, $choices)->assertSessionHasNoErrors();
            $this->assertSame(['Completed', 'Active'], $student->enrollments()->orderBy('id')->pluck('status')->all());
            $this->assertNull($student->fresh()->last_school, 'a skipped row changes nothing');
            $this->assertSame($i + 1, Enrollment::whereIn('section_id', [$this->class2a->id, $class2b->id])->where('status', 'Active')->count(), 'the other row is imported');
            $details = AuditLog::where('action', 'Imported student list')->latest('id')->first()->details;
            $this->assertSame([1, 1, 0], [$details['refused_rows'], $details['new'], $details['updated']]);
        }
    }

    public function test_a_student_never_gets_a_second_active_place(): void
    {
        $student = $this->existing(['enrollment_status' => 'Enrolled']);
        $year = $this->class2a->academicYear;
        $planned = AcademicYear::create(['year_label' => '2099-2100', 'is_active' => false, 'starts_on' => '2099-06-01', 'ends_on' => '2100-03-31']);
        $next = $this->section('2', 'A', 35, $planned->id);
        $token = $this->stage($this->sheet([3 => StudentListWorkbook::row(), 5 => StudentListWorkbook::row(['Name of Students' => 'Naw Invented Second', 'ID' => 'Q103'])]));
        $toNext = ['sheets' => [0 => ['target' => "section:{$next->id}"]]];
        $toThis = ['sheets' => [0 => ['target' => "section:{$this->class2a->id}"]]];

        // A place next year already: this year's list doesn't add one.
        $place = Enrollment::create(['student_id' => $student->id, 'section_id' => $next->id, 'status' => 'Active']);
        $this->assertSame(['the student has a place in Grade 2-A (2099-2100), and this import never gives a second one'], $this->row($this->plan($token, $toThis), 3)['problems']);

        // The same when that year has begun and isn't activated yet, so it is neither active nor planned.
        $planned->update(['year_label' => (substr($year->year_label, 0, 4) + 1).'-'.(substr($year->year_label, 0, 4) + 2), 'starts_on' => today()->subDay()]);
        Term::create(['academic_year_id' => $planned->id, 'name' => 'First', 'sequence' => 1, 'start_date' => today()->subDay(), 'end_date' => today()->addMonths(2)]);
        $this->assertFalse(app(StudentListImport::class)->years()->contains('id', $planned->id));
        $this->assertSame('refused', $this->row($this->plan($token, $toThis), 3)['status']);
        Term::where('academic_year_id', $planned->id)->delete();
        $planned->update(['starts_on' => today()->addMonths(6)]);

        // In class this year: next year's list waits for the promotion or the new year.
        $place->update(['section_id' => $this->class2a->id]);
        $this->assertSame(["the student has a place in Grade 2-A ({$year->year_label}), and this import never gives a second one."
            .' Apply their promotion first, then import this list again. If they are held or repeating the grade, wait until the new school year is active'], $this->row($this->plan($token, $toNext), 3)['problems']);
        $this->import($token, $toNext)->assertSessionHasNoErrors();
        $this->assertSame([1, 1], [$student->enrollments()->count(), Enrollment::where('section_id', $next->id)->count()]);

        // Marked as left without a last school day: that comes first.
        $student->update(['enrollment_status' => 'Transferred']);
        $token = $this->stage($this->sheet([3 => StudentListWorkbook::row()]));
        $this->assertStringEndsWith("Record the last school day on the student's page first", $this->row($this->plan($token, $toNext), 3)['problems'][0]);
        $student->update(['enrollment_status' => 'Enrolled']);

        // Never promoted: the old year is over, its place stays as it is and the new year's list places them.
        Term::where('academic_year_id', $year->id)->update(['start_date' => today()->subYear(), 'end_date' => today()->subMonths(9)]);
        $year->update(['is_active' => false]);
        $planned->update(['is_active' => true]);
        $this->import($this->stage($this->sheet([3 => StudentListWorkbook::row()])))->assertSessionHasNoErrors();
        $this->assertSame([$this->class2a->id, $next->id], $student->enrollments()->where('status', 'Active')->orderBy('id')->pluck('section_id')->all());
    }

    public function test_held_and_repeating_students_are_placed_normally_once_the_new_year_is_active(): void
    {
        $vp = $this->makeStaff('vp_academic', 'VP_Academic', 'vp@test.local')->user;
        $principal = $this->makeStaff('principal', 'Principal', 'principal@test.local')->user;
        $admin = $this->makeStaff('admin', 'Admin', 'admin@test.local')->user;
        $repeats = $this->existing(['enrollment_status' => 'Enrolled']);
        $held = $this->existing(['student_id_number' => 'Q103', 'name' => 'Naw Invented Second', 'date_of_birth' => '2018-07-01', 'enrollment_status' => 'Enrolled']);
        $login = $this->makeAccount('student', 'held@test.local');
        $held->update(['user_id' => $login->id]);
        foreach ([$repeats, $held] as $student) {
            Enrollment::create(['student_id' => $student->id, 'section_id' => $this->class2a->id, 'status' => 'Active']);
        }
        $start = (int) substr($this->class2a->academicYear->year_label, 0, 4) + 1;
        $next = AcademicYear::create(['year_label' => $start.'-'.($start + 1), 'is_active' => false]);
        $class = $this->section('2', 'A', 35, $next->id);
        $token = $this->stage($this->sheet([3 => StudentListWorkbook::row()]));
        $toNext = ['sheets' => [0 => ['target' => "section:{$class->id}"]]];

        // The batch is applied: both keep this year's class, so next year's list still says to wait.
        $batch = \App\Models\PromotionBatch::create(['from_section_id' => $this->class2a->id, 'prepared_by' => $this->registrar->id, 'status' => 'VP_Approved',
            'vp_approved_by' => $vp->id, 'vp_approved_at' => now()]);
        $batch->items()->createMany([['student_id' => $repeats->id, 'action' => 'Retain'], ['student_id' => $held->id, 'action' => 'Hold']]);
        $this->actingAs($principal)->post("/principal/approvals/promotions/{$batch->id}/approve")->assertSessionHas('status');
        $this->assertSame('Applied', $batch->fresh()->status);
        $this->assertSame(['Active', 'Active'], Enrollment::orderBy('id')->pluck('status')->all());
        $this->assertStringEndsWith('If they are held or repeating the grade, wait until the new school year is active', $this->row($this->plan($token, $toNext), 3)['problems'][0]);

        // The Admin activates the new year; the held student's sign-in is off until they have a class.
        $expected = app(\App\Services\YearStartAccounts::class)->plan($next)['archive']->count();
        $this->actingAs($admin)->post("/admin/academic-year/{$next->id}/activate", ['expected' => $expected, 'confirm_low_enrolment' => 1])->assertSessionHas('status');
        $this->assertTrue($next->fresh()->is_active);
        $this->assertSame('Inactive', $login->fresh()->status);

        // Both are listed as not placed. One comes in with the new year's list, the other on Class Placement.
        $listed = $this->actingAs($this->registrar)->get('/registrar/placement')->assertOk()->viewData('unplaced')->pluck('id');
        $this->assertEqualsCanonicalizing([$repeats->id, $held->id], $listed->all());
        $this->import($token, $toNext)->assertSessionHasNoErrors();
        $this->actingAs($this->registrar)->post('/registrar/placement/place', ['student_ids' => [$held->id], 'section_id' => $class->id])->assertSessionHasNoErrors();
        foreach ([$repeats, $held] as $student) {
            $this->assertSame([[$this->class2a->id, 'Active'], [$class->id, 'Active']], $student->enrollments()->orderBy('id')->get()->map(fn ($e) => [$e->section_id, $e->status])->all());
            $this->assertSame([$class->id], $student->fresh()->currentSectionIds()->all(), 'one class in the active year; the old year keeps its record');
        }
        $this->assertSame('Active', $login->fresh()->status);
        $this->assertCount(0, $this->actingAs($this->registrar)->get('/registrar/placement')->viewData('unplaced'));
    }

    public function test_a_place_that_was_left_isnt_opened_again(): void
    {
        // Left this year and already enrolled again for a later one, without a class yet.
        $student = $this->existing(['enrollment_status' => 'Enrolled']);
        Enrollment::create(['student_id' => $student->id, 'section_id' => $this->class2a->id, 'status' => 'Left']);
        $row = $this->row($this->plan($this->stage($this->sheet([3 => StudentListWorkbook::row()]))), 3);
        $this->assertSame(["the student left Grade 2-A in {$this->class2a->academicYear->year_label}, and a class place that has ended isn't opened again"], $row['problems']);
    }

    public function test_a_student_promoted_and_then_marked_transferred_is_pointed_to_undo_leaving(): void
    {
        $student = $this->existing(['enrollment_status' => 'Enrolled']);
        $planned = AcademicYear::create(['year_label' => '2099-2100', 'is_active' => false, 'starts_on' => '2099-06-01', 'ends_on' => '2100-03-31']);
        Enrollment::create(['student_id' => $student->id, 'section_id' => $this->class2a->id, 'status' => 'Completed']);
        Enrollment::create(['student_id' => $student->id, 'section_id' => $this->section('3', 'A', 35, $planned->id)->id, 'status' => 'Active']);
        $this->actingAs($this->registrar)->post("/registrar/students/{$student->id}/transfer", ['last_day' => today()->toDateString()])->assertSessionHas('status');
        $row = $this->row($this->plan($this->stage($this->sheet([3 => StudentListWorkbook::row()]))), 3);
        $this->assertStringEndsWith("a finished class isn't opened again. If marking them as left was a mistake, use Undo leaving on the student's record", $row['problems'][0]);
    }

    public function test_a_move_back_to_a_class_with_an_earlier_place_is_refused(): void
    {
        $student = $this->existing(['enrollment_status' => 'Enrolled']);
        Enrollment::create(['student_id' => $student->id, 'section_id' => $this->class2a->id, 'status' => 'Completed']);
        Enrollment::create(['student_id' => $student->id, 'section_id' => $this->section('2', 'B', 35)->id, 'status' => 'Active']);
        $token = $this->stage($this->sheet([3 => StudentListWorkbook::row(), 5 => StudentListWorkbook::row(['Name of Students' => 'Naw Invented Second', 'ID' => 'Q103'])]));
        $choices = ['sheets' => [0 => ['target' => "section:{$this->class2a->id}"]]];
        $this->assertSame(["the student has an earlier Completed place in Grade 2-A, so can't be moved there from Grade 2-B"], $this->row($this->plan($token, $choices), 3)['problems']);
        $this->import($token, $choices)->assertSessionHasNoErrors();
        $this->assertSame(['Completed', 'Active'], $student->enrollments()->orderBy('id')->pluck('status')->all());
    }

    public function test_one_of_name_and_birth_date_matching_needs_a_tick(): void
    {
        $student = $this->existing(['date_of_birth' => '2018-06-05', 'enrollment_status' => 'Enrolled']);
        $token = $this->stage($this->sheet([3 => StudentListWorkbook::row(), 5 => StudentListWorkbook::row(['ID' => 'Q103'])]));
        $row = $this->row($this->plan($token), 3);
        $this->assertSame('check', $row['status']);
        $this->assertFalse($row['included']);

        // Not ticked: left out.
        $this->import($token)->assertSessionHasNoErrors();
        $this->assertSame(0, Enrollment::where('student_id', $student->id)->count());

        // Ticked: included as the same student, nothing overwritten.
        $token = $this->stage($this->sheet([3 => StudentListWorkbook::row()]));
        $this->import($token, ['confirm' => ['0:3']])->assertSessionHasNoErrors();
        $this->assertSame('2018-06-05', $student->fresh()->date_of_birth->toDateString());
        $this->assertTrue(Enrollment::where('student_id', $student->id)->where('section_id', $this->class2a->id)->exists());
        $this->assertSame(1, AuditLog::where('action', 'Imported student list')->latest('id')->first()->details['updated']);
    }

    public function test_a_non_standard_id_is_saved_with_a_warning(): void
    {
        $token = $this->stage($this->sheet([3 => StudentListWorkbook::row(['ID' => 'YAS-2026-0500'])]));
        $this->assertNotEmpty($this->row($this->plan($token), 3)['warnings']);
        $this->import($token)->assertSessionHasNoErrors();
        $this->assertTrue(Student::where('student_id_number', 'YAS-2026-0500')->exists());
    }

    // ── Siblings ─────────────────────────────────────────────────────────────────────────────

    public function test_a_shared_phone_suggests_siblings_and_only_a_tick_joins_them(): void
    {
        $rows = [
            3 => StudentListWorkbook::row(),
            5 => StudentListWorkbook::row(['ID' => 'Q102', 'Name of Students' => 'Naw Invented Sibling', 'Pho.no' => '09-400000999, 09 400 000 101 (V)']),
        ];
        $token = $this->stage($this->sheet($rows));
        $family = collect($this->plan($token)['families'])->sole();
        $this->assertSame(['file', ['0:3', '0:5']], [$family['kind'], $family['rows']]);

        // Not ticked: each gets their own parent records.
        $this->import($token)->assertSessionHasNoErrors();
        $this->assertSame(4, Guardian::count());

        // Ticked: the second student shares the first one's parents (other IDs and numbers).
        $token = $this->stage($this->sheet([
            3 => StudentListWorkbook::row(['ID' => 'Q201', 'Pho.no' => '09-400000701 (V), 09-400000702']),
            5 => StudentListWorkbook::row(['ID' => 'Q202', 'Name of Students' => 'Naw Invented Sister', 'Pho.no' => '09-400000702']),
        ]));
        $family = collect($this->plan($token)['families'])->sole();
        $this->import($token, ['families' => [$family['id']]])->assertSessionHasNoErrors();
        $this->assertSame(6, Guardian::count());
        $this->assertSame(Student::where('student_id_number', 'Q201')->sole()->guardians->pluck('id')->sort()->values()->all(),
            Student::where('student_id_number', 'Q202')->sole()->guardians->pluck('id')->sort()->values()->all());
        $this->assertSame(1, AuditLog::where('action', 'Imported student list')->latest('id')->first()->details['families_linked']);
    }

    public function test_a_phone_shared_with_a_family_in_the_system_is_suggested(): void
    {
        $known = Guardian::create(['name' => 'Daw Invented Known', 'phone' => '+95 9 400 000 102']);
        $token = $this->stage($this->sheet([3 => StudentListWorkbook::row()]));
        $family = collect($this->plan($token)['families'])->sole();
        $this->assertSame(['existing', [$known->id]], [$family['kind'], $family['guardians']]);

        $this->import($token, ['families' => [$family['id']]])->assertSessionHasNoErrors();
        $this->assertSame([$known->id], Student::sole()->guardians->pluck('id')->all());
        $this->assertSame(1, Guardian::count());
    }

    // ── Classes ──────────────────────────────────────────────────────────────────────────────

    public function test_the_target_class_is_chosen_per_sheet_existing_or_new(): void
    {
        $class3a = $this->section('3', 'A', 30);
        $this->section('2', 'B', 30);
        $planned = AcademicYear::create(['year_label' => '2099-2100', 'is_active' => false, 'starts_on' => '2099-06-01', 'ends_on' => '2100-03-31']);
        $sheets = ['G. 2' => [3 => StudentListWorkbook::row()], 'G. 3' => [3 => StudentListWorkbook::row(['ID' => 'Q301', 'Grade' => 3])]];
        $token = $this->stage($sheets);

        // Two Grade 2 classes: nothing chosen yet, so Import waits.
        $plan = $this->plan($token);
        $this->assertStringContainsString('choose the class', implode(' ', $plan['blocking']));
        $this->assertSame($class3a->id, $plan['sheets'][1]['target']['section']->id);
        $this->assertTrue($plan['years']->contains('id', $planned->id), 'the planned next year is offered');

        $this->import($token, ['sheets' => [0 => ['target' => "new:{$planned->id}", 'letter' => 'c', 'capacity' => 20], 1 => ['target' => "section:{$class3a->id}"]]])
            ->assertSessionHasNoErrors();
        $new = Section::where('academic_year_id', $planned->id)->sole();
        $this->assertSame(['Grade 2-C', 'C', 20], [$new->name, $new->letter, $new->capacity]);
        $this->assertTrue(Enrollment::where('section_id', $new->id)->whereHas('student', fn ($q) => $q->where('student_id_number', 'Q101'))->exists());
        $this->assertTrue(Enrollment::where('section_id', $class3a->id)->whereHas('student', fn ($q) => $q->where('student_id_number', 'Q301'))->exists());
        $this->assertSame(1, AuditLog::where('action', 'Imported student list')->sole()->details['classes_created']);
    }

    public function test_a_class_without_the_seats_is_refused(): void
    {
        $this->class2a->update(['capacity' => 3]);
        $token = $this->stage();
        $plan = $this->plan($token);
        $this->assertStringContainsString('has 3 open seat(s); this list places 4', implode(' ', $plan['blocking']));
        $this->assertFalse($plan['can_import']);

        $this->import($token)->assertSessionHasErrors('file');
        $this->assertSame(0, Student::count());
        $this->assertSame(0, Guardian::count());
    }

    public function test_placement_follows_the_class_placement_rules(): void
    {
        $class2b = $this->section('2', 'B', 30);
        $class3a = $this->section('3', 'A', 30);
        $moving = $this->existing(['enrollment_status' => 'Enrolled']);
        Enrollment::create(['student_id' => $moving->id, 'section_id' => $class2b->id, 'status' => 'Active']);
        $stuck = $this->existing(['student_id_number' => 'Q103', 'name' => 'Maung Invented Third', 'date_of_birth' => '2019-02-01', 'enrollment_status' => 'Enrolled']);
        Enrollment::create(['student_id' => $stuck->id, 'section_id' => $class2b->id, 'status' => 'Active']);
        AttendanceRecord::create(['student_id' => $stuck->id, 'section_id' => $class2b->id, 'term_id' => $this->term->id,
            'attendance_date' => today(), 'status' => 'Present', 'recorded_by' => $this->registrar->id]);
        $other = $this->existing(['student_id_number' => 'Q104', 'name' => 'Ma Invented Fourth', 'date_of_birth' => '2018-12-31', 'enrollment_status' => 'Enrolled']);
        Enrollment::create(['student_id' => $other->id, 'section_id' => $class3a->id, 'status' => 'Active']);

        $token = $this->stage();
        $plan = $this->plan($token, ['sheets' => [0 => ['target' => "section:{$this->class2a->id}"]]]);
        $this->assertSame('move', $this->row($plan, 3)['placement']);
        $this->assertStringContainsString('has attendance in Grade 2-B', implode(';', $this->row($plan, 9)['problems']));
        $this->assertStringContainsString('another grade', implode(';', $this->row($plan, 12)['problems']));

        $this->import($token, ['sheets' => [0 => ['target' => "section:{$this->class2a->id}"]]])->assertSessionHasNoErrors();
        $this->assertSame($this->class2a->id, Enrollment::where('student_id', $moving->id)->where('status', 'Active')->sole()->section_id);
        $this->assertSame($class2b->id, Enrollment::where('student_id', $stuck->id)->sole()->section_id);
        $this->assertSame($class3a->id, Enrollment::where('student_id', $other->id)->sole()->section_id);
    }

    public function test_a_change_made_while_the_list_is_importing_imports_nothing(): void
    {
        $class2b = $this->section('2', 'B', 30);
        $student = $this->existing(['enrollment_status' => 'Enrolled']);
        $token = $this->stage($this->sheet([3 => StudentListWorkbook::row(), 5 => StudentListWorkbook::row(['Name of Students' => 'Naw Invented Second', 'ID' => 'Q103'])]));
        $choices = ['sheets' => [0 => ['target' => "section:{$this->class2a->id}"]]];

        // Someone changes the student after the plan is worked out and before the rows are locked.
        $race = function (callable $change) use ($token, $choices) {
            $once = true;
            \Illuminate\Support\Facades\DB::listen(function ($q) use (&$once, $change) {
                if ($once && str_contains($q->sql, 'from `students`') && str_ends_with($q->sql, 'for update')) {
                    $once = false;
                    $change();
                }
            });
            // The listener runs just after the students are locked, so the places are read after the change.
            $this->import($token, $choices)->assertSessionHasErrors(['file' => 'Nothing was imported: Saw Invented Tester changed while the list was being imported. Check the list again.']);
        };
        $race(fn () => Enrollment::create(['student_id' => $student->id, 'section_id' => $class2b->id, 'status' => 'Active']));
        // (The simulated change shares the connection, so it is rolled back with the import.)
        $this->assertSame([1, 0], [Student::count(), Enrollment::count()]);
        // A class finished meanwhile, or a place in another year.
        $race(fn () => Enrollment::create(['student_id' => $student->id, 'section_id' => $this->class2a->id, 'status' => 'Completed']));
        $planned = AcademicYear::create(['year_label' => '2099-2100', 'is_active' => false, 'starts_on' => '2099-06-01', 'ends_on' => '2100-03-31']);
        $next = $this->section('3', 'A', 35, $planned->id);
        $race(fn () => Enrollment::create(['student_id' => $student->id, 'section_id' => $next->id, 'status' => 'Active']));
        $this->assertSame([1, 0], [Student::count(), Enrollment::count()]);

        // Now a move; a mark or a register taken meanwhile stops it.
        Enrollment::create(['student_id' => $student->id, 'section_id' => $class2b->id, 'status' => 'Active']);
        $this->assertSame('move', $this->row($this->plan($token, $choices), 3)['placement']);
        $race(fn () => AttendanceRecord::create(['student_id' => $student->id, 'section_id' => $class2b->id, 'term_id' => $this->term->id,
            'attendance_date' => today(), 'status' => 'Present', 'recorded_by' => $this->registrar->id]));
        $this->assertSame($class2b->id, Enrollment::sole()->section_id);
    }

    // ── Access and the upload ────────────────────────────────────────────────────────────────

    public function test_only_the_registrar_can_import(): void
    {
        foreach (['admin', 'principal', 'teacher', 'treasurer'] as $role) {
            $user = $this->makeAccount($role, "{$role}@test.local");
            $this->actingAs($user)->get('/registrar/student-list')->assertForbidden();
            $this->actingAs($user)->post('/registrar/student-list/upload', ['file' => $this->workbook()])->assertForbidden();
        }
        $this->assertSame([], Storage::disk('student_imports')->allFiles());
        $this->actingAs($this->registrar)->get('/registrar/students/import')->assertOk(); // the CSV import is still there
    }

    public function test_an_upload_belongs_to_its_registrar_and_expires(): void
    {
        $token = $this->stage();
        $other = $this->makeAccount('registrar', 'second.registrar@test.local');
        $this->actingAs($other)->get("/registrar/student-list?upload={$token}")->assertRedirect('/registrar/student-list')->assertSessionHasErrors('file');
        $this->actingAs($other)->post('/registrar/student-list/submit', ['upload' => $token, 'do' => 'import'])->assertSessionHasErrors('file');
        $this->assertSame(0, Student::count());

        foreach (Storage::disk('student_imports')->files('pending') as $f) {
            touch(Storage::disk('student_imports')->path($f), now()->subMinutes(61)->getTimestamp());
        }
        $this->import($token)->assertSessionHasErrors('file');
        $this->assertSame(0, Student::count());
    }

    public function test_a_file_that_is_not_a_workbook_is_refused(): void
    {
        $this->actingAs($this->registrar)->post('/registrar/student-list/upload', ['file' => UploadedFile::fake()->createWithContent('list.xlsx', 'not a workbook')])
            ->assertSessionHasErrors('file');
        $this->assertSame([], Storage::disk('student_imports')->allFiles());
    }

    public function test_the_registrar_clears_the_check_which_parent_flag(): void
    {
        $this->import($this->stage())->assertSessionHasNoErrors();
        $father = Guardian::where('name', 'U Invented Father')->sole();
        $this->get("/registrar/guardians/{$father->id}")->assertOk()->assertSee('data-contact-to-check', false)->assertSee('family101@example.com');

        $this->put("/registrar/guardians/{$father->id}", ['name' => $father->name, 'phone' => $father->phone, 'contact_email' => 'family101@example.com', 'contact_checked' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertFalse($father->fresh()->contact_to_check);
    }

    public function test_a_checked_list_that_is_waiting_is_offered_again_until_imported_discarded_or_expired(): void
    {
        // Usability review REG-4 (owner's decision, 11 December 2026).
        $this->actingAs($this->registrar)->get('/registrar/student-list')->assertOk()->assertDontSee('data-pending-import', false);
        $token = $this->stage();

        // Leaving the preview and coming back from the menu: the bar names the file and goes back to it.
        $this->get('/registrar/student-list')->assertOk()
            ->assertSee('data-pending-import', false)->assertSee('Student List.xlsx')
            ->assertSee('is waiting: nothing from it is saved yet', false)
            ->assertSee(route('registrar.student-list.index', ['upload' => $token]), false)
            ->assertSee('name="upload" value="'.$token.'"', false);
        $this->get("/registrar/student-list?upload={$token}")->assertOk()->assertDontSee('data-pending-import', false);

        // Another registrar doesn't see it.
        $other = $this->makeStaff('registrar', 'Registrar', 'registrar2@test.local')->user;
        $this->actingAs($other)->get('/registrar/student-list')->assertOk()->assertDontSee('data-pending-import', false);

        // Discard removes the file and its name; nothing was saved.
        $this->actingAs($this->registrar)->post('/registrar/student-list/cancel', ['upload' => $token])->assertSessionHas('status', 'Upload cancelled. Nothing was saved.');
        $this->assertSame([], Storage::disk('student_imports')->allFiles());
        $this->get('/registrar/student-list')->assertDontSee('data-pending-import', false);
        $this->assertSame(0, Student::count());

        // Imported: no bar.
        $token = $this->stage();
        $this->import($token)->assertSessionHasNoErrors();
        $this->get('/registrar/student-list')->assertDontSee('data-pending-import', false);
        $this->assertSame([], Storage::disk('student_imports')->allFiles());

        // Expired after an hour: no bar.
        $this->stage();
        $this->travel(StudentListImport::PENDING_MINUTES + 1)->minutes();
        $this->get('/registrar/student-list')->assertDontSee('data-pending-import', false);
    }
}
