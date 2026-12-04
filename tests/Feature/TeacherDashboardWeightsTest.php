<?php

namespace Tests\Feature;

use App\Models\AssessmentCategory;
use App\Models\GradingScheme;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Advisor review, 4 December 2026, point 3: the teacher dashboard said gradebooks on the school's
 * fixed template "need category weights" (their categories are only created when the gradebook is
 * first opened, so they summed to 0%). Template gradebooks are skipped; others count only categories
 * that aren't archived.
 */
class TeacherDashboardWeightsTest extends TestCase
{
    use BuildsResults, RefreshDatabase, SeedsCoreData;

    public function test_template_gradebooks_never_need_weights(): void
    {
        $this->seedRoles();
        $this->seedYearWithTerms();
        $teacher = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local');
        $math = Subject::where('code', 'MATH')->whereNull('department_id')->value('id');

        // Grade 5 is on the template; Grade 11 is made a free gradebook for this test.
        GradingScheme::where('code', 'G11_12')->update(['uses_gradebook_template' => false]);
        $five = $this->levelSection('Grade 5-A', '5');
        $eleven = $this->levelSection('Grade 11-A', '11');
        TeachingAssignment::create(['section_id' => $five->id, 'subject_id' => $math, 'teacher_id' => $teacher->id]);
        TeachingAssignment::create(['section_id' => $eleven->id, 'subject_id' => $math, 'teacher_id' => $teacher->id]);

        $page = $this->actingAs($teacher->user)->get('/teacher/dashboard')->assertOk();
        $page->assertSee('1 gradebook(s) need category weights')->assertSee('School template');

        // The free gradebook at 100%, with an archived category left out: nothing needs weights.
        foreach ([[60, null], [40, null], [30, now()]] as [$weight, $archived]) {
            AssessmentCategory::create(['section_id' => $eleven->id, 'subject_id' => $math, 'term_id' => $this->terms[0]->id,
                'name' => "Part {$weight}", 'weight_pct' => $weight, 'archived_at' => $archived]);
        }
        $this->actingAs($teacher->user)->get('/teacher/dashboard')->assertOk()
            ->assertDontSee('need category weights')->assertSee('Ready');

        // Only template gradebooks: never flagged.
        GradingScheme::where('code', 'G11_12')->update(['uses_gradebook_template' => true]);
        AssessmentCategory::query()->delete();
        $this->actingAs($teacher->user)->get('/teacher/dashboard')->assertOk()->assertDontSee('need category weights');
    }
}
