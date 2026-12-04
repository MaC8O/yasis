<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\DhscResult;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\Subject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\MakesPortalAccounts;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * L5: the Registrar enters a Grade 10 student's DHSC result from MYUM. Letters, points, total and
 * class come from the Grade 10 scheme; MYUM's printed class can be set by hand with a reason. The
 * VP and the Principal read it. Invented names only.
 */
class DhscResultTest extends TestCase
{
    use BuildsResults, MakesPortalAccounts, RefreshDatabase, SeedsCoreData;

    private const SCIENCE = ['MORAL', 'MYAN', 'ENG', 'MATH', 'BIO', 'CHEM', 'PHYS'];

    private StaffProfile $registrar;

    private Section $section;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedYearWithTerms();
        $this->registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local');
        $this->section = $this->levelSection('Grade 10-A', '10');
        $this->student = $this->pupil('Myum Candidate', $this->section);
        $this->setTrack($this->student, 'science');
    }

    /** @param  list<int|string>  $marks  in the order of self::SCIENCE */
    private function payload(array $marks, array $extra = []): array
    {
        $ids = collect(self::SCIENCE)->map(fn ($code) => Subject::whereNull('department_id')->where('code', $code)->value('id'));

        return ['marks' => $ids->combine($marks)->all()] + $extra;
    }

    private function save(array $payload, ?Student $student = null)
    {
        return $this->actingAs($this->registrar->user)->put("/dhsc-results/{$this->section->id}/".($student ?? $this->student)->id, $payload);
    }

    public function test_the_registrar_enters_the_marks_and_the_scheme_gives_letters_points_total_and_class(): void
    {
        $this->actingAs($this->registrar->user)->get("/dhsc-results/{$this->section->id}/{$this->student->id}")->assertOk()
            ->assertSee('MATHEMATICS')->assertSee('BIOLOGY')->assertDontSee('WORLD HISTORY');
        $this->actingAs($this->registrar->user)->get('/dhsc-results')->assertOk()->assertSee('Enter DHSC result');

        // A 10, B 9, C+ 8, C 7, C- 6, D 5, A 10: 55 points, Second.
        $this->save($this->payload([90, 80, 70, 60, 50, 45, 85]))
            ->assertRedirect("/dhsc-results?section={$this->section->id}")
            ->assertSessionHas('status', "Myum Candidate's DHSC result is saved: 55 points · Second, pass.");

        $result = DhscResult::with('subjects')->sole();
        $this->assertSame(['55', 'Second', 'Second', true, null], [$result->total(), $result->class_label, $result->calculated_class, $result->passed, $result->class_reason]);
        $this->assertSame(['A', 'B', 'C+', 'C', 'C-', 'D', 'A'], $result->subjects->pluck('letter')->all());
        $this->assertSame(['10', '9', '8', '7', '6', '5', '10'], $result->subjects->map->pointsText()->all());

        $log = AuditLog::where('action', 'Entered DHSC result')->sole();
        $this->assertSame(['registrar', 'Student', $this->student->id], [$log->role, $log->entity_type, $log->entity_id]);
        $this->assertSame(['total' => '55', 'class' => 'Second'], array_intersect_key($log->details['to'], ['total' => 1, 'class' => 1]));
        $this->assertArrayNotHasKey('from', $log->details);

        // A subject below 40 fails the result (Fail band, 0 points), whatever the total.
        $this->save($this->payload([90, 90, 90, 30, 90, 90, 90]))->assertSessionHas('status');
        $result->refresh();
        $this->assertSame(['60', 'First', false], [$result->total(), $result->class_label, $result->passed]);
        $log = AuditLog::where('action', 'Changed DHSC result')->sole();
        $this->assertSame(['55', '60'], [$log->details['from']['total'], $log->details['to']['total']]);
        // QA suggestion: "First · Fail" says which subject is below the pass mark.
        $failing = $result->subjects->where('is_fail', true)->pluck('report_label')->all();
        $this->assertCount(1, $failing);
        $this->assertSame("Fail because {$failing[0]} is below the pass mark.", $result->load('subjects')->failNote());
        $this->actingAs($this->registrar->user)->get("/dhsc-results?section={$this->section->id}")->assertOk()
            ->assertSee('data-fail-note', false)->assertSee("Fail because {$failing[0]} is below the pass mark.");

        $this->save($this->payload([90, 90, 90, 30, 90, 90, 90]))->assertSessionHas('warning', 'Nothing was changed.');
        $this->save($this->payload([90, 90, 90, 101, 90, 90, 90]))->assertSessionHasErrors('marks.'.Subject::whereNull('department_id')->where('code', 'MATH')->value('id'));
        $this->save($this->payload([90, 90, 90, '', 90, 90, 90]))->assertSessionHas('warning', "Enter MYUM's mark for MATHEMATICS (0 to 100).");
    }

    public function test_the_class_can_be_set_to_myums_printed_one_with_a_reason(): void
    {
        // Seven D (5 points): 35, in the Fail band of the totals.
        $marks = [45, 45, 45, 45, 45, 45, 45];
        $this->save($this->payload($marks, ['class_label' => 'Third']))
            ->assertSessionHas('warning', "The marks give Fail. Say why the class is Third (for example, as printed on MYUM's result).");
        $this->assertSame(0, DhscResult::count());
        $this->save($this->payload($marks, ['class_label' => 'Platinum', 'class_reason' => 'x']))->assertSessionHas('warning', 'Platinum is not a class in the Grade 10 scheme.');

        $this->save($this->payload($marks, ['class_label' => 'Third', 'class_reason' => "MYUM's result prints Third for 35 points"]))->assertSessionHas('status');
        $result = DhscResult::sole();
        $this->assertSame(['35', 'Fail', 'Third', true], [$result->total(), $result->calculated_class, $result->class_label, $result->passed]);
        $this->assertSame('35 points · Third (set by hand)', $result->summary());
        $this->assertSame("MYUM's result prints Third for 35 points", AuditLog::where('action', 'Entered DHSC result')->sole()->details['to']['class_reason']);

        // Back to the calculated class: the reason is dropped.
        $this->save($this->payload($marks))->assertSessionHas('status');
        $this->assertSame(['Fail', null, false], [$result->fresh()->class_label, $result->fresh()->class_reason, $result->fresh()->passed]);
        // A Fail class needs no note.
        $this->assertNull($result->fresh()->failNote());
    }

    public function test_the_vp_and_principal_read_it_and_others_are_refused(): void
    {
        $this->save($this->payload([90, 80, 70, 60, 50, 45, 85]))->assertSessionHas('status');

        foreach ([$this->makeStaff('vp_academic', 'VP_Academic', 'vp@test.local'), $this->makeStaff('principal', 'Principal', 'principal@test.local')] as $staff) {
            $this->actingAs($staff->user)->get('/dhsc-results')->assertOk()
                ->assertSee('Myum Candidate')->assertSee('55 points · Second')->assertDontSee('Enter DHSC result')->assertDontSee('Change DHSC result');
            $this->actingAs($staff->user)->get("/dhsc-results/{$this->section->id}/{$this->student->id}")->assertForbidden();
            $this->actingAs($staff->user)->put("/dhsc-results/{$this->section->id}/{$this->student->id}", $this->payload([1, 1, 1, 1, 1, 1, 1]))->assertForbidden();
        }
        $teacher = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local');
        $guardian = $this->makeGuardian();
        foreach ([$teacher->user, $guardian->user] as $user) {
            $this->actingAs($user)->get('/dhsc-results')->assertForbidden();
        }
        $this->assertSame(1, AuditLog::where('action', 'like', '%DHSC result')->count());
    }

    public function test_only_grade_10_and_a_student_with_a_track(): void
    {
        $two = $this->levelSection('Grade 2-A', '2');
        $pupil = $this->pupil('Grade Two Pupil', $two);
        $this->actingAs($this->registrar->user)->get("/dhsc-results/{$two->id}/{$pupil->id}")->assertNotFound();
        $this->actingAs($this->registrar->user)->put("/dhsc-results/{$two->id}/{$pupil->id}", $this->payload([50, 50, 50, 50, 50, 50, 50]))->assertNotFound();

        $noTrack = $this->pupil('No Track Ten', $this->section);
        $this->actingAs($this->registrar->user)->get("/dhsc-results/{$this->section->id}/{$noTrack->id}")->assertOk()->assertSee('has no track');
        $this->save($this->payload([50, 50, 50, 50, 50, 50, 50]), $noTrack)->assertSessionHas('warning', fn ($m) => str_contains($m, 'has no track'));
        // Not in the class.
        $this->actingAs($this->registrar->user)->get("/dhsc-results/{$this->section->id}/{$pupil->id}")->assertNotFound();
        $this->save($this->payload([50, 50, 50, 50, 50, 50, 50]), $pupil)->assertSessionHas('warning', 'Grade Two Pupil is not in Grade 10-A.');
        $this->assertSame(0, DhscResult::count());
    }
}
