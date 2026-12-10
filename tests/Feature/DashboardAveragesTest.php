<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Department;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\Term;
use App\Services\MarkAverages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * The Principal's academic average and the VP's per-department averages cover the current school
 * year only, and say which year (owner's decision, 10 December). They are worked out by the
 * database. An empty year shows a dash, never 0%. Invented names only.
 */
class DashboardAveragesTest extends TestCase
{
    use BuildsResults, RefreshDatabase, SeedsCoreData;

    private StaffProfile $principal;

    private StaffProfile $vp;

    private Section $section;

    private Student $pupil;

    private Term $pastTerm;

    private Section $pastSection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedYearWithTerms(); // 2026-2027, the active year
        $this->principal = $this->makeStaff('principal', 'Principal', 'principal@test.local');
        $this->vp = $this->makeStaff('vp_academic', 'VP_Academic', 'vp@test.local');
        $this->section = $this->levelSection('Grade 6-A', '6');
        $this->pupil = $this->pupil('Invented Averages', $this->section);

        // Last school year, with a low mark that would pull the average down if it counted.
        $past = AcademicYear::create(['year_label' => '2025-2026', 'is_active' => false]);
        $this->pastTerm = Term::create(['academic_year_id' => $past->id, 'name' => 'Final', 'sequence' => 4,
            'start_date' => today()->subYear()->subWeeks(9), 'end_date' => today()->subYear()]);
        $this->pastSection = Section::create(['academic_year_id' => $past->id, 'department_id' => $this->section->department_id,
            'grade_level_id' => $this->section->grade_level_id, 'name' => 'Grade 5-A', 'capacity' => 30]);
        $this->setMarks($this->pupil, $this->pastSection, $this->pastTerm, ['MATH' => 10, 'ENG' => 20]);
    }

    /** The text of the stat tile with this label: its label and its figure. */
    private function tile(string $html, string $label): string
    {
        $this->assertMatchesRegularExpression('/'.preg_quote($label, '/').'\s*<\/p>\s*<p[^>]*>([^<]*)<\/p>/', $html);
        preg_match('/'.preg_quote($label, '/').'\s*<\/p>\s*<p[^>]*>([^<]*)<\/p>/', $html, $m);

        return trim(html_entity_decode($m[1]));
    }

    public function test_marks_from_a_past_year_do_not_count(): void
    {
        $this->setMarks($this->pupil, $this->section, $this->terms[0], ['MATH' => 80, 'ENG' => 60]);
        $averages = app(MarkAverages::class);
        $this->assertSame(70.0, $averages->forYear(AcademicYear::where('is_active', true)->sole()));
        $this->assertSame(15.0, $averages->forYear(AcademicYear::where('year_label', '2025-2026')->sole()));

        $page = $this->actingAs($this->principal->user)->get('/principal/dashboard')->assertOk();
        $this->assertSame('70%', $this->tile($page->getContent(), 'Average, 2026-2027'));
        $page->assertDontSee('Academic average');

        $vp = $this->actingAs($this->vp->user)->get('/vp_academic/dashboard')->assertOk()
            ->assertSee('Average, 2026-2027: the assessed score across this school year&#039;s marks.', false);
        $row = $vp->viewData('departmentPerformance')->firstWhere('department', 'Results School');
        $this->assertSame([70.0, 2], [$row->average, $row->gradedCount]);
    }

    public function test_an_empty_current_year_shows_a_dash_not_zero(): void
    {
        // Only last year's marks exist, plus a department with no marks at all.
        Department::create(['name' => 'Invented Primary', 'level' => 'Primary']);
        $this->assertNull(app(MarkAverages::class)->forYear(AcademicYear::where('is_active', true)->sole()));

        $page = $this->actingAs($this->principal->user)->get('/principal/dashboard')->assertOk();
        $this->assertSame('—', $this->tile($page->getContent(), 'Average, 2026-2027'));

        $vp = $this->actingAs($this->vp->user)->get('/vp_academic/dashboard')->assertOk()
            ->assertSee('No marks recorded in 2026-2027 yet (—): Results School, Invented Primary.')
            ->assertDontSee('0%');
        $this->assertTrue($vp->viewData('departmentPerformance')->every(fn ($row) => $row->average === null && $row->gradedCount === 0));
    }
}
