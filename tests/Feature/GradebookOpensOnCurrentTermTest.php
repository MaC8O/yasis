<?php

namespace Tests\Feature;

use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Services\ResultFreezeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Finding 8 of the QA report of 4 December 2026: the gradebook opened on Term 1 (locked) instead of
 * the term marks are being entered in. It now opens on the current term; a chosen term still wins.
 */
class GradebookOpensOnCurrentTermTest extends TestCase
{
    use BuildsResults, RefreshDatabase, SeedsCoreData;

    public function test_the_gradebook_opens_on_the_current_term_and_a_chosen_term_still_wins(): void
    {
        $this->seedRoles();
        $this->seedYearWithTerms();
        $principal = $this->makeStaff('principal', 'Principal');
        $teacher = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local');
        $section = $this->levelSection('Grade 5-A', '5');
        $this->pupil('Invented Pupil', $section);
        TeachingAssignment::create(['section_id' => $section->id, 'subject_id' => Subject::where('code', 'MATH')->whereNull('department_id')->value('id'), 'teacher_id' => $teacher->id]);

        // Today is in the third term; the first is locked.
        $this->travelTo($this->terms[2]->start_date->copy()->addWeek());
        app(ResultFreezeService::class)->lock($this->terms[0], $principal->user);

        $selected = fn ($response) => preg_match('/<select[^>]*name="term".*?<option value="(\d+)" selected>/s', $response->getContent(), $m) ? (int) $m[1] : null;

        $page = $this->actingAs($teacher->user)->get('/teacher/gradebook')->assertOk();
        $this->assertSame($this->terms[2]->id, $selected($page));
        $page->assertDontSee('is locked by the Principal');

        $this->assertSame($this->terms[0]->id, $selected($this->actingAs($teacher->user)->get('/teacher/gradebook?term='.$this->terms[0]->id)));

        // Between two terms: the one that just ended.
        $this->terms[2]->update(['start_date' => $this->terms[1]->end_date->copy()->addWeeks(2)]);
        $this->travelTo($this->terms[1]->end_date->copy()->addWeek());
        $this->assertSame($this->terms[1]->id, $selected($this->actingAs($teacher->user)->get('/teacher/gradebook')));
    }
}
