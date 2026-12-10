<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\AssessmentCategory;
use App\Models\Grade;
use App\Models\GradebookTemplateCategory;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Services\GradebookTemplateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Opening a gradebook that is already on the template takes no lock (the load test on 10 December:
 * two teachers opening gradebooks at once deadlocked on the lock every open took). A gradebook off
 * the template is still converted when it is opened.
 */
class GradebookOpenLockTest extends TestCase
{
    use BuildsResults, RefreshDatabase, SeedsCoreData;

    private StaffProfile $teacher;

    private Section $section;

    private Student $student;

    private int $math;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedYearWithTerms();
        $this->teacher = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local');
        $this->section = $this->levelSection('Grade 5-A', '5');
        $this->math = Subject::where('code', 'MATH')->whereNull('department_id')->value('id');
        TeachingAssignment::create(['section_id' => $this->section->id, 'subject_id' => $this->math, 'teacher_id' => $this->teacher->id]);
        $this->student = $this->pupil('Grade Five', $this->section);
    }

    private function open(): TestResponse
    {
        return $this->actingAs($this->teacher->user)->get(route('teacher.gradebook.index', [
            'section' => $this->section->id, 'subject' => $this->math, 'term' => $this->terms[0]->id,
        ]));
    }

    /** @return list<string> the statements run while $fn ran */
    private function statements(callable $fn): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $fn();
        DB::disableQueryLog();

        return array_map(fn ($q) => strtolower($q['query']), DB::getQueryLog());
    }

    public function test_a_gradebook_off_the_template_is_converted_when_it_is_opened(): void
    {
        $quiz = AssessmentCategory::create(['section_id' => $this->section->id, 'subject_id' => $this->math,
            'term_id' => $this->terms[0]->id, 'name' => 'Quiz', 'weight_pct' => 100]);
        $item = Assessment::create(['category_id' => $quiz->id, 'name' => 'Quiz 1', 'type' => 'quiz', 'max_score' => 100]);
        Grade::create(['assessment_id' => $item->id, 'student_id' => $this->student->id, 'score' => 80, 'entered_by' => $this->teacher->id]);

        $statements = $this->statements(fn () => $this->open()->assertOk());

        $this->assertNotEmpty(array_filter($statements, fn ($s) => str_ends_with($s, 'for update')), 'a conversion takes the lock');
        $keys = AssessmentCategory::where('section_id', $this->section->id)->where('term_id', $this->terms[0]->id)->active()->pluck('template_key')->sort()->values();
        $this->assertEquals(GradebookTemplateCategory::pluck('key')->sort()->values(), $keys);
        $this->assertSame('quizzes', $quiz->fresh()->template_key);
        $this->assertSame('80.00', (string) Grade::where('assessment_id', $item->id)->value('score'));
    }

    public function test_opening_a_gradebook_already_on_the_template_takes_no_lock_and_changes_nothing(): void
    {
        $this->open()->assertOk(); // the first open puts it on the template
        $before = AssessmentCategory::orderBy('id')->get()->toArray();

        $statements = $this->statements(fn () => $this->open()->assertOk());

        $this->assertSame([], array_values(array_filter($statements, fn ($s) => str_contains($s, 'for update'))));
        $this->assertSame([], array_values(array_filter($statements, fn ($s) => preg_match('/^(insert|update|delete)\b.*assessment_categories/', $s))));
        $this->assertSame($before, AssessmentCategory::orderBy('id')->get()->toArray());
    }

    public function test_a_category_missing_from_the_template_or_off_it_still_counts_as_needing_conversion(): void
    {
        $templates = app(GradebookTemplateService::class);
        $templates->adopt($this->section, $this->math, $this->terms[0], $this->teacher->user);

        // One template category archived: the next open creates it again.
        AssessmentCategory::where('section_id', $this->section->id)->where('template_key', 'quizzes')->update(['archived_at' => now()]);
        $report = $templates->adopt($this->section, $this->math, $this->terms[0], $this->teacher->user);
        $this->assertSame([GradebookTemplateCategory::where('key', 'quizzes')->value('name')], $report['created']);
        $this->assertSame(1, AssessmentCategory::where('section_id', $this->section->id)->where('template_key', 'quizzes')->active()->count());

        // A teacher's own category added later: it is merged into the template one.
        AssessmentCategory::create(['section_id' => $this->section->id, 'subject_id' => $this->math,
            'term_id' => $this->terms[0]->id, 'name' => 'Homework', 'weight_pct' => 10]);
        $report = $templates->adopt($this->section, $this->math, $this->terms[0], $this->teacher->user);
        $this->assertNotSame([], array_filter($report));
        $this->assertSame(0, AssessmentCategory::where('section_id', $this->section->id)->whereNull('template_key')->active()->count());
    }

    public function test_one_gradebooks_categories_have_their_own_index(): void
    {
        $columns = collect(Schema::getIndexes('assessment_categories'))->firstWhere('name', 'assessment_categories_gradebook_index')['columns'] ?? null;
        $this->assertSame(['section_id', 'subject_id', 'term_id'], $columns);
    }
}
