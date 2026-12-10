<?php

namespace Tests\Feature;

use App\Models\ReportRule;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\Subject;
use App\Services\ReportCardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * L6, answered on 9 December 2026: the Grade 10 card's Final column is MYUM's DHSC result (the
 * mark per subject, the total and class in the G.P.A row, no position), blank with a note until
 * the Registrar enters it. Terms 1 to 3 keep the school's own averages and positions, and other
 * grades keep the year in their Final column. Invented names and marks only.
 */
class DhscFinalColumnTest extends TestCase
{
    use BuildsResults, RefreshDatabase, SeedsCoreData;

    private const SCIENCE = ['MORAL', 'MYAN', 'ENG', 'MATH', 'BIO', 'CHEM', 'PHYS'];

    private StaffProfile $registrar;

    private Section $section;

    private Student $student;

    private Student $classmate;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedYearWithTerms();
        $this->registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local');
        $this->section = $this->levelSection('Grade 10-A', '10');
        $this->student = $this->pupil('Ten Candidate', $this->section);
        $this->classmate = $this->pupil('Ten Classmate', $this->section);
        foreach ([$this->student, $this->classmate] as $i => $pupil) {
            $this->setTrack($pupil, 'science');
            foreach ($this->terms as $term) {
                $this->setMarks($pupil, $this->section, $term, array_fill_keys(self::SCIENCE, 70 + 10 * $i));
            }
        }
    }

    private function card(int $term = 4): array
    {
        return app(ReportCardService::class)->build($this->student, $this->terms[$term - 1]);
    }

    private function row(array $card, string $label): array
    {
        return collect($card['subjects'])->firstWhere('label', $label);
    }

    private function enterDhsc(array $marks): void
    {
        $ids = collect(self::SCIENCE)->map(fn ($code) => Subject::whereNull('department_id')->where('code', $code)->value('id'));
        $this->actingAs($this->registrar->user)->put("/dhsc-results/{$this->section->id}/{$this->student->id}", ['marks' => $ids->combine($marks)->all()])
            ->assertSessionHas('status');
    }

    public function test_the_final_column_is_blank_with_a_note_until_the_dhsc_result_is_entered(): void
    {
        $card = $this->card();
        $this->assertSame('', $this->row($card, 'MATHEMATICS')['cells'][4]);
        $this->assertSame(['', ''], [$card['gpaRow'][4], $card['positionRow'][4]]);
        $this->assertContains("Final: the DHSC result from MYUM isn't entered yet. The school's four-term averages are on DHSC Results.", $card['notes']);
        // Terms 1 to 3 keep the school's average and position (L5): the classmate has 80, this student 70.
        $this->assertSame(['70', '70', '70'], [$card['gpaRow'][1], $card['gpaRow'][2], $card['gpaRow'][3]]);
        $this->assertSame('70', $this->row($card, 'MATHEMATICS')['cells'][3]);
        $this->assertNotSame('', $card['positionRow'][1]);
        // The class size and days absent still fill the Final column.
        $this->assertSame('2', $card['totalRow'][4]);
    }

    public function test_the_final_column_shows_myums_marks_total_and_class_and_no_position(): void
    {
        // A 10, B 9, C+ 8, C 7, C- 6, D 5, A 10: 55 points, Second. 100 is printed whole.
        $this->enterDhsc([100, 80, 70, 60, 50, 45, 85]);

        $card = $this->card();
        $this->assertSame(['100', '80', '70', '60'], [
            $this->row($card, 'MORAL/VALUES EDU')['cells'][4],
            $this->row($card, 'MYANMAR')['cells'][4], $this->row($card, 'ENGLISH')['cells'][4], $this->row($card, 'MATHEMATICS')['cells'][4],
        ]);
        $this->assertSame('85', $this->row($card, 'PHYSICS')['cells'][4]);
        // The other track's subjects keep "-", as in the term columns.
        $this->assertSame(['-', '-'], [$this->row($card, 'WORLD HISTORY')['cells'][4], $this->row($card, 'WORLD HISTORY')['cells'][1]]);
        $this->assertSame('55 (Second)', $card['gpaRow'][4]);
        $this->assertSame('', $card['positionRow'][4]);
        $this->assertContains('Final: the DHSC result from MYUM, 55 points · Second.', $card['notes']);
        // Only the Final column changed: term 3 still shows the school's mark and average.
        $this->assertSame(['70', '70'], [$this->row($card, 'MATHEMATICS')['cells'][3], $card['gpaRow'][3]]);
        // An earlier term's card has no Final column yet.
        $this->assertSame('', $this->card(2)['gpaRow'][4]);

        // The printed card (PDF) and the screen card show the same figures.
        $html = $this->actingAs($this->registrar->user)->get("/report-cards/{$this->section->id}/{$this->terms[3]->id}/{$this->student->id}")->assertOk()->getContent();
        $this->assertStringContainsString('55 (Second)', $html);
        $this->actingAs($this->registrar->user)->get("/report-cards/{$this->section->id}/{$this->terms[3]->id}/{$this->student->id}/pdf")
            ->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_a_fail_names_the_subject_below_the_pass_mark(): void
    {
        $this->enterDhsc([90, 90, 90, 30, 90, 90, 90]);
        $card = $this->card();
        $this->assertSame('30', $this->row($card, 'MATHEMATICS')['cells'][4]);
        $this->assertSame('60 (First)', $card['gpaRow'][4]);
        $this->assertNotEmpty(collect($card['notes'])->filter(fn ($n) => str_contains($n, 'Fail because MATHEMATICS is below the pass mark.')));
    }

    public function test_other_grades_keep_the_year_in_their_final_column(): void
    {
        $nine = $this->levelSection('Grade 9-A', '9');
        $pupil = $this->pupil('Nine Pupil', $nine);
        foreach ($this->terms as $term) {
            $this->setMarks($pupil, $nine, $term, ['MATH' => 80]);
        }
        $card = app(ReportCardService::class)->build($pupil, $this->terms[3]);
        $this->assertSame('80', collect($card['subjects'])->firstWhere('label', 'MATHEMATICS')['cells'][4]);
        $this->assertFalse(collect($card['notes'])->contains(fn ($n) => str_contains($n, 'DHSC')));
    }

    public function test_the_l6_flag_is_cleared_and_the_rule_kept(): void
    {
        $this->assertSame(['40', null], [ReportRule::value('dhsc_eligibility_min_mark'), ReportRule::where('key', 'dhsc_eligibility_min_mark')->value('pending_question')]);
        $this->actingAs($this->registrar->user)->get("/dhsc-results?section={$this->section->id}")->assertOk()
            ->assertSee('as the school decided.')->assertDontSee('(L6)')->assertDontSee('Waiting on the school (L6)');
    }
}
