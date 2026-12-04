<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\GradeLevel;
use App\Models\Section;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Finding 6 of the QA report of 4 December 2026: a student placed in a planned year's class showed on
 * the Students list as "Grade 5-A · Enrolled", like a child in this year's Grade 5-A. All names are
 * invented.
 */
class StudentsListPlannedClassTest extends TestCase
{
    use BuildsResults, RefreshDatabase, SeedsCoreData;

    private User $registrar;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedYearWithTerms();
        $this->registrar = $this->makeStaff('registrar', 'Registrar')->user;
    }

    public function test_a_class_in_a_planned_year_is_shown_with_its_year(): void
    {
        $now = $this->levelSection('Grade 5-A', '5');
        $planned = AcademicYear::create(['year_label' => '2027-2028', 'is_active' => false,
            'starts_on' => today()->addYear(), 'ends_on' => today()->addYears(2)->subDay()]);
        $next = Section::create(['academic_year_id' => $planned->id, 'department_id' => $this->resultsDepartment->id,
            'grade_level_id' => GradeLevel::where('code', '5')->value('id'), 'name' => 'Grade 5-A', 'capacity' => 30]);

        $this->pupil('Invented Current Child', $now);
        $this->pupil('Invented Starting Child', $next);
        // Promoted ahead: this year's class and next year's. This year's is shown.
        $both = $this->pupil('Invented Both Child', $now);
        Enrollment::create(['student_id' => $both->id, 'section_id' => $next->id, 'status' => 'Active']);

        $page = $this->actingAs($this->registrar)->get('/registrar/students')->assertOk()->getContent();
        $row = fn (string $name) => preg_match('/'.preg_quote($name, '/').'.*?<td[^>]*>([^<]*)<\/td>/s', $page, $m) ? trim(html_entity_decode($m[1])) : null;

        $this->assertSame('Results School · Grade 5-A (2027-2028, planned)', $row('Invented Starting Child'));
        $this->assertSame('Results School · Grade 5-A', $row('Invented Current Child'));
        $this->assertSame('Results School · Grade 5-A', $row('Invented Both Child'));
    }
}
