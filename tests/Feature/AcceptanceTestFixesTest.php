<?php

namespace Tests\Feature;

use App\Models\DocumentRequest;
use App\Models\Guardian;
use App\Models\Section;
use App\Models\Student;
use App\Models\SunFamilyStatement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * The defects from the acceptance test on staging (13 December 2026): report card buttons for a
 * child without a class, "0 Ks Ks", the attendance figures' periods, a transcript's two statuses,
 * plain attendance messages, and a parent's phone listed twice.
 */
class AcceptanceTestFixesTest extends TestCase
{
    use BuildsResults, RefreshDatabase, SeedsCoreData;

    private Section $section;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedYearWithTerms();
        $this->section = $this->levelSection('Grade 6-A', '6');
        $this->terms[0]->update(['results_released' => true]);
    }

    private function guardianOf(Student ...$children): User
    {
        $user = User::create(['name' => 'Daw Invented Parent', 'email' => 'parent'.$children[0]->id.'@test.local', 'password' => Hash::make('password'), 'status' => 'Active']);
        $user->assignRole('guardian');
        $guardian = Guardian::create(['user_id' => $user->id, 'relationship' => 'Mother']);
        foreach ($children as $child) {
            $guardian->students()->attach($child->id, ['is_primary' => true]);
        }

        return $user;
    }

    private function studentWithoutClass(string $name): Student
    {
        return Student::create([
            'student_id_number' => 'R-'.fake()->unique()->numberBetween(10000, 99999),
            'name' => $name, 'admission_date' => now()->subMonth(),
            'department_id' => $this->resultsDepartment->id, 'enrollment_status' => 'Enrolled',
        ]);
    }

    // 1 ─────────────────────────────────────────────────────────────────────────────────────

    public function test_a_child_without_a_class_gets_a_message_instead_of_a_report_card_button(): void
    {
        $placed = $this->pupil('Maung Invented Placed', $this->section);
        $unplaced = $this->studentWithoutClass('Ma Invented Waiting');
        $parent = $this->guardianOf($placed, $unplaced);

        $this->actingAs($parent)->get('/guardian/grades?child='.$unplaced->id)->assertOk()
            ->assertSee('Ma Invented Waiting has no class this school year yet, so there is no report card.')
            ->assertDontSee(route('guardian.report-cards.show', ['term' => $this->terms[0]->id, 'child' => $unplaced->id]), false)
            ->assertDontSee('First report card');
        // The page the button used to open is still refused.
        $this->actingAs($parent)->get(route('guardian.report-cards.show', ['term' => $this->terms[0]->id, 'child' => $unplaced->id]))->assertNotFound();

        // A child with a class still has the button, and it opens.
        $url = route('guardian.report-cards.show', ['term' => $this->terms[0]->id, 'child' => $placed->id]);
        $this->actingAs($parent)->get('/guardian/grades?child='.$placed->id)->assertOk()
            ->assertSee($url, false)->assertSee('First report card')->assertDontSee('data-no-class', false);
        $this->actingAs($parent)->get($url)->assertOk();
    }

    public function test_a_student_without_a_class_gets_the_same_message(): void
    {
        $student = $this->studentWithoutClass('Saw Invented Waiting');
        $user = User::create(['name' => $student->name, 'email' => 'student@test.local', 'password' => Hash::make('password'), 'status' => 'Active']);
        $user->assignRole('student');
        $student->update(['user_id' => $user->id]);

        $this->actingAs($user)->get('/student/grades')->assertOk()
            ->assertSee('You have no class this school year yet, so there is no report card.')
            ->assertDontSee('First report card');
    }

    // 2 ─────────────────────────────────────────────────────────────────────────────────────

    public function test_the_family_balance_says_ks_once(): void
    {
        $student = $this->pupil('Maung Invented Fees', $this->section);
        foreach (['0' => '0 Ks', '1250000' => '1,250,000 Ks', '-1250' => '1,250 Ks in credit'] as $balance => $shown) {
            $statement = (new SunFamilyStatement)->forceFill(['closing_balance' => $balance, 'content' => ['year_label' => '2026-2027']]);
            $html = view('fees.partials.summary', ['latest' => $statement, 'student' => $student, 'pdfUrl' => '#'])->render();
            $text = preg_replace('/\s+/', ' ', strip_tags($html));

            $this->assertStringContainsString($shown, $text, $balance);
            $this->assertSame(1, substr_count($text, 'Ks'), "Ks once for {$balance}");
        }
    }

    // 3 ─────────────────────────────────────────────────────────────────────────────────────

    public function test_the_attendance_figures_say_which_period_they_count(): void
    {
        $child = $this->pupil('Ma Invented Attendance', $this->section);
        $parent = $this->guardianOf($child);

        $this->actingAs($parent)->get('/guardian/attendance?child='.$child->id)->assertOk()
            ->assertSee('Attendance rate, this school year')->assertSee('Days absent, this school year');
        $this->actingAs($parent)->get('/guardian/attendance?child='.$child->id.'&term='.$this->terms[0]->id)->assertOk()
            ->assertSee('Attendance rate, this term')->assertSee('Days absent, this term');
    }

    // 4 ─────────────────────────────────────────────────────────────────────────────────────

    public function test_a_transcript_shows_one_status_everywhere(): void
    {
        $registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local');
        $student = $this->pupil('Maung Invented Transcript', $this->section);
        $doc = DocumentRequest::create(['student_id' => $student->id, 'type' => 'Transcript', 'status' => 'Pending Approval', 'prepared_by' => $registrar->id]);

        $this->assertSame('Awaiting VP approval', $doc->statusLabel());
        $doc->update(['status' => 'Approved']); // the VP approved; the Principal hasn't yet
        $this->assertSame('Awaiting Principal approval', $doc->fresh()->statusLabel());
        $doc->update(['status' => 'Ready']);
        $this->assertSame('Ready', $doc->fresh()->statusLabel());
        $doc->update(['status' => 'Approved']);

        $page = $this->actingAs($registrar->user)->get('/registrar/documents')->assertOk()
            ->assertSee('Awaiting Principal approval')->assertSee('PDF after the VP and the Principal approve')
            ->assertDontSee('Awaiting two-key approval');
        $this->assertDoesNotMatchRegularExpression('/<span[^>]*>\s*Approved\s*<\/span>/', $page->getContent(), 'no "Approved" badge');

        $this->actingAs($registrar->user)->get('/registrar/students/'.$student->id)->assertOk()
            ->assertSee('Awaiting Principal approval');
    }

    // 5 ─────────────────────────────────────────────────────────────────────────────────────

    public function test_staff_attendance_messages_name_the_staff_member(): void
    {
        $hr = $this->makeStaff('hr_office', 'HR_Office', 'hr@test.local');
        $teacher = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local');
        $name = $teacher->user->name;

        $response = $this->actingAs($hr->user)->from('/hr_office/attendance')->post('/hr_office/attendance', [
            'attendance_date' => today()->toDateString(),
            'statuses' => [
                ['staff_id' => $hr->id, 'status' => 'Present'],
                ['staff_id' => $teacher->id, 'remark' => str_repeat('x', 151)],
            ],
        ])->assertRedirect('/hr_office/attendance');

        $errors = session('errors')->all();
        $this->assertContains("Choose Present, Absent, Late or On leave for {$name}.", $errors);
        $this->assertContains("The remark for {$name} can be at most 150 characters.", $errors);
        foreach ($errors as $error) {
            $this->assertStringNotContainsString('statuses.', $error);
        }
    }

    public function test_class_attendance_messages_name_the_student(): void
    {
        $teacher = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local');
        $this->section->update(['homeroom_teacher_id' => $teacher->id]);
        $student = $this->pupil('Naw Invented Pupil', $this->section);

        $this->actingAs($teacher->user)->from('/teacher/attendance')->post('/teacher/attendance', [
            'section_id' => $this->section->id,
            'attendance_date' => today()->toDateString(),
            'term_id' => $this->terms[0]->id,
            'statuses' => [['student_id' => $student->id, 'status' => 'Asleep']],
        ])->assertRedirect('/teacher/attendance');

        $errors = session('errors')->all();
        $this->assertSame(['Choose Present, Absent, Late or Excused for Naw Invented Pupil.'], $errors);
    }

    // 8 ─────────────────────────────────────────────────────────────────────────────────────

    public function test_a_parent_who_signs_in_with_their_phone_has_it_listed_once(): void
    {
        $registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local');
        $student = $this->pupil('Maung Invented Son', $this->section);
        $user = User::create(['name' => 'U Invented Father', 'login_phone' => '09400111222', 'password' => Hash::make('password'), 'status' => 'Active']);
        $user->assignRole('guardian');
        $father = Guardian::create(['user_id' => $user->id, 'relationship' => 'Father', 'phone' => '09 400 111 222', 'viber' => '09 400 111 222']);
        $father->students()->attach($student->id, ['is_primary' => true]);

        $text = preg_replace('/\s+/', ' ', strip_tags($this->actingAs($registrar->user)->get('/registrar/students/'.$student->id)->assertOk()->getContent()));
        $this->assertStringContainsString('Father · 09 400 111 222 (sign-in, Viber)', $text);
        $this->assertStringNotContainsString('phone 09400111222', $text);
    }
}
