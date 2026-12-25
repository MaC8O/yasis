<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Assessment;
use App\Models\AuditLog;
use App\Models\Grade;
use App\Models\Guardian;
use App\Models\ReportCardComment;
use App\Models\ReportCardRevision;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\StudentResult;
use App\Models\Subject;
use App\Models\SubjectStatus;
use App\Models\TeachingAssignment;
use App\Models\Term;
use App\Models\TermReopening;
use App\Models\TermReopeningSection;
use App\Models\User;
use App\Services\ReportCardService;
use App\Services\ResultFreezeService;
use App\Services\ResultService;
use App\Services\TermReopeningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * "Count this student again" in a reopen, for a student marked as left by mistake when the term was
 * locked; and whose marks a reopened class takes: those with a result in the term, whoever left since.
 */
class CountStudentAgainTest extends TestCase
{
    use BuildsResults, RefreshDatabase, SeedsCoreData;

    private StaffProfile $principal;

    private StaffProfile $vp;

    private StaffProfile $registrar;

    private StaffProfile $teacher;

    private Section $section;

    private Section $other;

    /** @var array<string, Student> */
    private array $class = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedYearWithTerms();
        $this->principal = $this->makeStaff('principal', 'Principal');
        $this->vp = $this->makeStaff('vp_academic', 'VP_Academic', 'vp@test.local');
        $this->registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local');
        $this->teacher = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local');
        $this->section = $this->levelSection('Grade 2-A', '2');
        $this->other = $this->levelSection('Grade 2-B', '2');
        $this->section->update(['homeroom_teacher_id' => $this->teacher->id]);
        TeachingAssignment::create(['section_id' => $this->section->id, 'subject_id' => $this->mathId(), 'teacher_id' => $this->teacher->id]);
        foreach (['First' => 95, 'Second' => 90, 'Third' => 85, 'Fourth' => 80, 'Fifth' => 75] as $name => $mark) {
            $this->class[$name] = $this->pupil("{$name} Pupil", $this->section);
            $this->marks($name, $this->terms[0], $mark);
        }
    }

    private function mathId(): int
    {
        return Subject::where('code', 'MATH')->whereNull('department_id')->value('id');
    }

    private function marks(string $name, Term $term, int $mark): void
    {
        $this->setMarks($this->class[$name], $this->section, $term, array_fill_keys(self::KG_CODES, $mark));
    }

    private function leave(string $name, string $lastDay): void
    {
        $this->actingAs($this->registrar->user)->post("/registrar/students/{$this->class[$name]->id}/transfer", ['last_day' => $lastDay])->assertSessionHas('status');
        $this->travel(1)->minutes();
    }

    private function undo(string $name): void
    {
        $this->travel(1)->minutes();
        $this->actingAs($this->registrar->user)->post("/registrar/students/{$this->class[$name]->id}/undo-leaving", ['undo_reason' => 'Wrong student (invented).'])->assertSessionHasNoErrors();
        $this->assertSame('Enrolled', $this->class[$name]->fresh()->enrollment_status);
        $this->travel(1)->minutes();
    }

    private function lock(Term $term, bool $release = false): void
    {
        app(ResultFreezeService::class)->lock($term, $this->principal->user);
        $term->refresh()->update(['results_released' => $release]);
        $this->travel(1)->minutes();
    }

    /** Second was marked as left before Term 1 was locked, by mistake, and it was undone after. */
    private function markedAsLeftByMistake(bool $release = false): void
    {
        $this->leave('Second', today()->toDateString());
        $this->lock($this->terms[0], $release);
        $this->undo('Second');
    }

    private function ask(array $students = [], ?Term $term = null, array $fields = [])
    {
        return $this->actingAs($this->principal->user)->from('/principal/governance')->post('/principal/reopenings', $fields + [
            'term_id' => ($term ?? $this->terms[0])->id, 'scope' => 'classes', 'sections' => [$this->section->id], 'reason' => 'Invented reason.',
            'count_again' => $students ? [$this->section->id => array_map(fn ($n) => $this->class[$n]->id, $students)] : [],
        ]);
    }

    private function approve(TermReopening $r)
    {
        return $this->actingAs($this->vp->user)->from('/vp_academic/approvals')->post("/vp_academic/approvals/reopenings/{$r->id}/approve");
    }

    private function open(array $students = [], ?Term $term = null): TermReopening
    {
        $this->ask($students, $term)->assertSessionHasNoErrors()->assertSessionMissing('warning');
        $r = TermReopening::latest('id')->first();
        $this->approve($r)->assertSessionHas('status');

        return $r->fresh();
    }

    private function close(TermReopening $r): array
    {
        $this->travel(1)->minutes();
        $this->actingAs($this->principal->user)->post("/principal/reopenings/{$r->id}/close")->assertSessionHas('status');

        return $r->fresh()->close_summary;
    }

    /** Position, how many are ranked, and the card's total number in class. */
    private function places(Term $term): array
    {
        $this->app->forgetInstance(ResultService::class);
        $results = app(ResultService::class)->sectionTerm($this->section, $term);

        return collect($this->class)->map(function ($s) use ($results, $term) {
            $total = app(ReportCardService::class)->build($s->fresh(), $term)['totalRow'][$term->sequence] ?? null;

            return [$results->for($s)?->position, $results->for($s)?->rankedCount, $total === null ? null : (int) $total];
        })->all();
    }

    private function exam(string $code = 'MATH', ?Term $term = null): Assessment
    {
        return Assessment::whereHas('category', fn ($q) => $q->where('section_id', $this->section->id)
            ->where('subject_id', Subject::where('code', $code)->whereNull('department_id')->value('id'))->where('term_id', ($term ?? $this->terms[0])->id))->sole();
    }

    private function saveMath(string $name, int $score)
    {
        return $this->actingAs($this->teacher->user)->from('/teacher/gradebook')->put("/teacher/gradebook/assessments/{$this->exam()->id}/scores", ['scores' => [$this->class[$name]->id => $score]]);
    }

    private function mathOf(string $name): ?float
    {
        $score = Grade::where('assessment_id', $this->exam()->id)->where('student_id', $this->class[$name]->id)->value('score');

        return $score === null ? null : (float) $score;
    }

    private function countable(?Term $term = null): array
    {
        return array_map('array_keys', app(TermReopeningService::class)->countable($term ?? $this->terms[0], Section::all()));
    }

    // --- Who is offered ---------------------------------------------------------------------------

    public function test_it_is_offered_only_for_a_leaving_undone_after_the_lock(): void
    {
        $this->marks('Fifth', $this->terms[0], 20); // fails, so has no position either
        $this->leave('Second', today()->toDateString());
        $this->leave('Third', today()->toDateString()); // really left
        $this->lock($this->terms[0]);
        $this->assertSame([], $this->countable(), 'nothing was undone yet');
        $this->leave('Fourth', today()->toDateString()); // after the lock: still counted there
        $this->undo('Fourth');
        $this->assertSame([], $this->countable());
        $this->undo('Second');
        $this->class['Joined'] = $this->pupil('Joined Later', $this->section);

        $this->assertSame([$this->section->id => [$this->class['Second']->id]], $this->countable());
        $this->actingAs($this->principal->user)->get('/principal/governance')->assertOk()->assertSee('data-count-again', false)
            ->assertSee('name="count_again['.$this->section->id.'][]" value="'.$this->class['Second']->id.'"', false)
            ->assertDontSee('value="'.$this->class['Fifth']->id.'"', false);

        // The server checks too, whatever is sent.
        foreach (['Third' => 'Third Pupil', 'Fourth' => 'Fourth Pupil', 'Fifth' => 'Fifth Pupil', 'Joined' => 'Joined Later'] as $key => $name) {
            $this->ask([$key])->assertSessionHas('warning', fn ($w) => str_starts_with($w, "{$name} can't be counted again in First."));
        }
        $this->ask(['Second'], fields: ['sections' => [$this->other->id]])->assertSessionHas('warning', 'Choose Grade 2-A too: a student is counted again only in a class you reopen.');
        $this->assertSame(0, TermReopening::count());
    }

    public function test_someone_who_left_again_before_the_terms_end_isnt_offered_and_is_left_out_at_every_step(): void
    {
        $this->markedAsLeftByMistake(release: true);
        $before = $this->places($this->terms[0]);
        $this->ask(['Second'])->assertSessionHasNoErrors();
        $r = TermReopening::sole();
        $this->leave('Second', today()->toDateString());
        $this->assertSame([], $this->countable());
        $this->approve($r)->assertSessionHas('warning', "Second Pupil can't be counted again in First any more. Reject the request with a note, and the Principal can ask again.");
        $this->actingAs($this->vp->user)->get('/vp_academic/approvals')->assertOk()->assertSee('data-gone', false)->assertDontSee('data-total', false);

        // Approved first, left again after: the class can still be locked again, without them.
        $this->undo('Second');
        $this->approve($r)->assertSessionHas('status');
        $this->leave('Second', today()->toDateString());
        $this->actingAs($this->principal->user)->get("/principal/reopenings/{$r->id}")->assertOk()->assertSee('data-not-counted', false);
        $this->assertSame(0, $this->close($r)['changed']);
        $this->assertSame($before, $this->places($this->terms[0]));
        $this->assertNull($r->sections()->sole()->counted_students);
    }

    // --- What it does -----------------------------------------------------------------------------

    public function test_the_vp_sees_what_changes_and_locking_again_does_exactly_that(): void
    {
        $this->markedAsLeftByMistake(release: true);
        // Third leaves for real after the lock, and someone joins: neither place may move.
        $this->leave('Third', today()->toDateString());
        $this->class['Joined'] = $this->pupil('Joined Later', $this->section);
        $this->marks('Joined', $this->terms[0], 100);
        $before = $this->places($this->terms[0]);
        $this->assertSame([[1, 4, 4], [null, null, 4], [2, 4, 4], [3, 4, 4], [4, 4, 4], [null, null, 4]], array_values($before));

        $this->ask(['Second'])->assertSessionHasNoErrors();
        $r = TermReopening::sole();
        $this->assertSame([$this->class['Second']->id], AuditLog::where('action', 'Requested reopening')->sole()->details['counted_again']);
        $preview = app(TermReopeningService::class)->countAgainPreview($r)[0];
        $this->assertSame(['from' => '4', 'to' => '5'], $preview['total']);
        $this->assertSame([['Fifth Pupil', '4', '5'], ['Fourth Pupil', '3', '4'], ['Second Pupil', null, '2'], ['Third Pupil', '2', '3']],
            array_map(fn ($p) => [$p['name'], $p['from'], $p['to']], $preview['positions']));
        $this->assertSame(['now' => 6, 'waiting' => 0], $preview['cards'], 'every released card of the class, the one who joined later included');
        $this->actingAs($this->vp->user)->get('/vp_academic/approvals')->assertOk()
            ->assertSee('Count again in Grade 2-A: Second Pupil')->assertSee('Total number in class: 4 → 5')
            ->assertSee('Position of Second Pupil: none → 2')->assertSee('Position of Third Pupil: 2 → 3')->assertSee('6 released report cards will be marked Revised.');

        // Looking changes nothing, and neither do approving and waiting.
        $stored = fn () => [AuditLog::count(), DatabaseNotification::count(), StudentResult::count(), ReportCardRevision::count(), TermReopeningSection::all()->toArray()];
        $then = $stored();
        app(TermReopeningService::class)->countAgainPreview($r->fresh());
        app(TermReopeningService::class)->summary($r->fresh());
        $this->assertSame($then, $stored());
        $this->assertSame(TermReopening::REQUESTED, $r->fresh()->status);
        $this->assertSame($before, $this->places($this->terms[0]));
        $this->approve($r)->assertSessionHas('status');
        $this->assertSame($before, $this->places($this->terms[0]), 'until it is locked again');
        $this->actingAs($this->principal->user)->get("/principal/reopenings/{$r->id}")->assertOk()->assertSee('Count again in Grade 2-A:')->assertSee('Total number in class: 4 → 5');
        $this->assertSame($before, $this->places($this->terms[0]));

        $summary = $this->close($r);
        $this->assertSame([6, 6], [$summary['changed'], $summary['revised']]);
        $after = $this->places($this->terms[0]);
        $this->assertSame([[1, 5, 5], [2, 5, 5], [3, 5, 5], [4, 5, 5], [5, 5, 5], [null, null, 5]], array_values($after));
        $this->assertSame(collect($this->class)->map->id->sort()->values()->all(), ReportCardRevision::orderBy('student_id')->pluck('student_id')->all());
        $this->assertSame(0, StudentResult::where('student_id', $this->class['Joined']->id)->count());

        // It lasts: not offered again, and a later reopen or leaving moves nobody.
        $this->assertSame([], $this->countable());
        $this->leave('Fourth', today()->toDateString());
        $again = $this->open();
        $this->saveMath('Fifth', 76)->assertSessionHasNoErrors();
        $this->assertSame(1, $this->close($again)['changed']);
        $this->assertSame($after, $this->places($this->terms[0]));
    }

    public function test_a_reopen_without_the_tick_and_a_rejected_one_move_nobody(): void
    {
        $this->markedAsLeftByMistake();
        $before = $this->places($this->terms[0]);
        $this->close($this->open());
        $this->assertSame($before, $this->places($this->terms[0]));

        $this->ask(['Second'])->assertSessionHasNoErrors();
        $r = TermReopening::latest('id')->first();
        $this->actingAs($this->vp->user)->post("/vp_academic/approvals/reopenings/{$r->id}/reject", ['note' => 'Not now.'])->assertSessionHas('status');
        $this->assertSame($before, $this->places($this->terms[0]));
        $this->assertSame([$this->section->id => [$this->class['Second']->id]], $this->countable(), 'can be asked again');
    }

    public function test_a_student_with_no_result_gets_one_only_with_the_tick(): void
    {
        // Last day before Term 2 began, so Term 2 was locked without them.
        foreach (['First' => 95, 'Third' => 85, 'Fourth' => 80, 'Fifth' => 75] as $name => $mark) {
            $this->marks($name, $this->terms[1], $mark);
        }
        $this->travelTo($this->terms[1]->start_date->copy()->addDays(5));
        $this->leave('Second', $this->terms[0]->end_date->toDateString());
        $this->lock($this->terms[1]);
        $this->undo('Second');
        $this->assertSame([null, null, 4], $this->places($this->terms[1])['Second']);
        $save = fn () => $this->actingAs($this->teacher->user)->from('/teacher/gradebook')
            ->put("/teacher/gradebook/assessments/{$this->exam('MATH', $this->terms[1])->id}/scores", ['scores' => [$this->class['Second']->id => 90]]);

        // Without the tick: no marks taken, no row.
        $r = $this->open(term: $this->terms[1]);
        $page = "/teacher/gradebook?section={$this->section->id}&subject={$this->mathId()}&term={$this->terms[1]->id}";
        $this->actingAs($this->teacher->user)->get($page)->assertOk()->assertSee('data-without-result', false)->assertDontSee("][{$this->class['Second']->id}]\"", false);
        $save()->assertSessionHas('warning', fn ($w) => str_starts_with($w, 'Second Pupil: no result in Second when it was locked, so no marks can be entered.'));
        $this->assertSame(0, Grade::where('student_id', $this->class['Second']->id)->where('assessment_id', $this->exam('MATH', $this->terms[1])->id)->count());
        $this->close($r);

        // With it: the VP sees the total, and that they have no position yet.
        $this->ask(['Second'], $this->terms[1])->assertSessionHasNoErrors();
        $r = TermReopening::latest('id')->first();
        $this->actingAs($this->vp->user)->get('/vp_academic/approvals')->assertSee('Total number in class: 4 → 5')->assertSee('data-unranked', false)->assertSee('No position changes with the marks entered so far.');
        $this->approve($r)->assertSessionHas('status');
        $this->actingAs($this->teacher->user)->get($page)->assertOk()->assertSee('data-counted-row="'.$this->class['Second']->id.'"', false)->assertDontSee('data-without-result', false);
        $save()->assertSessionHasNoErrors()->assertSessionMissing('warning');
        $this->marks('Second', $this->terms[1], 90);
        $this->close($r);
        $this->assertSame([[1, 5, 5], [2, 5, 5], [3, 5, 5], [4, 5, 5], [5, 5, 5]], array_values($this->places($this->terms[1])));
    }

    public function test_the_last_term_also_counts_them_in_the_locked_year(): void
    {
        foreach ([1, 2, 3] as $i) {
            foreach (['First' => 95, 'Second' => 90, 'Third' => 85, 'Fourth' => 80, 'Fifth' => 75] as $name => $mark) {
                $this->marks($name, $this->terms[$i], $mark);
            }
        }
        $this->travelTo($this->terms[3]->end_date);
        foreach ([0, 1, 2] as $i) {
            $this->lock($this->terms[$i], release: true);
        }
        $this->leave('Second', today()->subDay()->toDateString());
        $this->lock($this->terms[3], release: true);
        $this->undo('Second');
        $year = function () {
            $this->app->forgetInstance(ResultService::class);
            $results = app(ResultService::class)->sectionYear($this->section);

            return [$results->classTotal(), collect($this->class)->map(fn ($s) => $results->for($s)?->position)->values()->all()];
        };
        $this->assertSame([4, [1, null, 2, 3, 4]], $year());
        $this->ask(['Second'], $this->terms[3])->assertSessionHasNoErrors();
        $r = TermReopening::sole();
        $preview = app(TermReopeningService::class)->countAgainPreview($r)[0];
        $this->assertSame(['from' => '4', 'to' => '5'], $preview['year_total']);
        $this->assertSame(5, $preview['cards']['now']);
        // The VP reads both on the page before deciding: the term's and the year's.
        $page = $this->actingAs($this->vp->user)->get('/vp_academic/approvals')->assertOk()
            ->assertSee('Total number in class: 4 → 5')->assertSee('Total number in class for the year: 4 → 5');
        foreach (['Second' => 'none → 2', 'Third' => '2 → 3', 'Fourth' => '3 → 4', 'Fifth' => '4 → 5'] as $name => $move) {
            $page->assertSee("Position of {$name} Pupil: {$move}")->assertSee("Year position of {$name} Pupil: {$move}");
        }
        $this->approve($r);
        $this->assertSame([4, [1, null, 2, 3, 4]], $year());
        $this->assertSame(5, $this->close($r)['revised']);
        $this->assertSame([5, [1, 2, 3, 4, 5]], $year());
    }

    public function test_released_cards_of_later_terms_print_the_total_too(): void
    {
        foreach ([1, 2] as $i) {
            foreach (['First' => 95, 'Second' => 90, 'Third' => 85, 'Fourth' => 80, 'Fifth' => 75] as $name => $mark) {
                $this->marks($name, $this->terms[$i], $mark);
            }
        }
        $this->markedAsLeftByMistake(release: true);
        $this->lock($this->terms[1], release: true);
        $this->lock($this->terms[2], release: true);
        $r = $this->open(['Second']);
        $this->assertSame(['now' => 15, 'waiting' => 0], app(TermReopeningService::class)->countAgainPreview($r)[0]['cards'], 'five students, three cards each');
        $this->close($r);
        $this->assertSame(15, ReportCardRevision::count());
    }

    public function test_grade_10s_last_card_prints_the_years_total(): void
    {
        $ten = $this->section = $this->levelSection('Grade 10-A', '10');
        $this->class = ['Stays' => $this->pupil('Stays Here', $ten), 'Second' => $this->pupil('Second Pupil', $ten)];
        foreach ($this->terms as $term) {
            $this->setMark($this->class['Stays'], $ten, 'MATH', $term, 70);
            $this->setMark($this->class['Second'], $ten, 'MATH', $term, 80);
        }
        $this->travelTo($this->terms[3]->end_date);
        foreach ([0, 1, 2] as $i) {
            $this->lock($this->terms[$i], release: true);
        }
        $this->leave('Second', today()->subDay()->toDateString());
        $this->lock($this->terms[3], release: true);
        $this->undo('Second');
        $r = $this->open(['Second'], $this->terms[3]);
        $this->assertSame(['now' => 2, 'waiting' => 0], app(TermReopeningService::class)->countAgainPreview($r)[0]['cards']);
        $this->close($r);
        $this->assertSame(2, ReportCardRevision::count());
    }

    public function test_a_card_that_doesnt_exist_isnt_counted_or_marked(): void
    {
        $this->lock($this->terms[0], release: true);
        foreach (['First' => 95, 'Second' => 90, 'Third' => 85, 'Fourth' => 80] as $name => $mark) {
            $this->marks($name, $this->terms[1], $mark);
        }
        $this->travelTo($this->terms[1]->start_date->copy()->addDays(5));
        $this->leave('Fifth', $this->terms[0]->end_date->toDateString());
        $this->travelTo($this->terms[1]->end_date->copy()->addDay());
        $this->flushSession();
        $this->lock($this->terms[1], release: true);
        $r = $this->open();
        $this->saveMath('Fifth', 76)->assertSessionHasNoErrors();
        $this->close($r);
        $this->assertSame([$this->terms[0]->id], ReportCardRevision::pluck('term_id')->all(), 'they were away for all of Term 2, so only Term 1 has a card');
    }

    public function test_leaving_again_before_it_is_locked_leaves_them_out_and_the_audit_log_says_so(): void
    {
        $this->markedAsLeftByMistake();
        $before = $this->places($this->terms[0]);
        $r = $this->open(['Second']);
        $this->leave('Second', today()->toDateString());
        $this->close($r);
        $this->assertSame($before, $this->places($this->terms[0]));
        $details = AuditLog::where('action', 'Closed reopening')->sole()->details;
        $this->assertSame([[$this->class['Second']->id], false], [$details['not_counted'], isset($details['counted_again'])]);
    }

    public function test_the_registrar_is_told_about_a_reopen_only_while_the_year_is_active(): void
    {
        $this->leave('Second', today()->toDateString());
        $this->leave('Third', today()->toDateString());
        $this->lock($this->terms[0]);
        $show = fn () => $this->actingAs($this->registrar->user)->get("/registrar/students/{$this->class['Second']->id}")->assertOk()->assertSee('data-locked-without', false);
        $show()->assertSee('unless the Principal asks to count them again');
        $this->undo('Third');
        $this->assertStringContainsString('The Principal can ask to count them again', session('warning'));
        AcademicYear::create(['year_label' => '2027-2028', 'is_active' => false]);
        AcademicYear::query()->update(['is_active' => DB::raw("year_label = '2027-2028'")]);
        $show()->assertDontSee('unless the Principal asks');
        $this->undo('Second');
        $this->assertStringNotContainsString('The Principal can ask', (string) session('warning'));
        $this->assertStringContainsString('no position there', session('warning'));
    }

    public function test_a_withdrawn_release_keeps_the_revisions_waiting(): void
    {
        $this->markedAsLeftByMistake(release: true);
        app(\App\Services\ReportCardActionsService::class)->setPrincipalRelease($this->terms[0], true, $this->principal->user);
        app(\App\Services\ReportCardActionsService::class)->setPrincipalRelease($this->terms[0], false, $this->principal->user, 'Invented.');
        $this->terms[0]->update(['results_released' => false]);
        $this->ask(['Second'])->assertSessionHasNoErrors();
        $r = TermReopening::sole();
        $this->assertSame(['now' => 0, 'waiting' => 5], app(TermReopeningService::class)->countAgainPreview($r)[0]['cards']);
        $this->actingAs($this->vp->user)->get('/vp_academic/approvals')->assertSee('5 report cards will be marked Revised when the results are released again.')->assertDontSee('0 released');
        $this->approve($r);
        $this->assertSame(0, $this->close($r)['revised']);
        $this->assertSame(5, ReportCardRevision::waiting()->count());
    }

    public function test_the_family_is_told_only_when_the_class_is_locked_again(): void
    {
        $guardian = User::create(['name' => 'Sample Guardian', 'email' => 'guardian@test.local', 'password' => Hash::make('password'), 'status' => 'Active']);
        $guardian->assignRole('guardian');
        Guardian::create(['user_id' => $guardian->id, 'relationship' => 'Mother', 'phone' => '09'])->students()->attach($this->class['First']->id, ['is_primary' => true]);
        $this->markedAsLeftByMistake(release: true);
        $r = $this->open(['Second']);
        $this->assertSame(0, $guardian->notifications()->where('data->kind', 'report_revised')->count());
        $this->close($r);
        $this->assertSame(1, $guardian->notifications()->where('data->kind', 'report_revised')->count(), 'only the total changed on this card, and it is marked too');
        $card = app(ReportCardService::class)->build($this->class['First']->fresh(), $this->terms[0], family: true);
        $this->assertSame('5', $card['totalRow'][1]);
        $this->assertNotNull($card['revision']);
    }

    // --- Marks in a reopened class ------------------------------------------------------------------

    public function test_a_student_who_left_is_corrected_only_during_a_reopen(): void
    {
        $this->lock($this->terms[0]);
        $this->leave('Third', today()->toDateString());
        $id = $this->class['Third']->id;
        $page = "/teacher/gradebook?section={$this->section->id}&subject={$this->mathId()}&term={$this->terms[0]->id}";
        $this->saveMath('Third', 60)->assertSessionHasErrors('term');
        $this->actingAs($this->teacher->user)->get($page)->assertOk()->assertSee('data-left-student="'.$id.'"', false)->assertDontSee('data-left-row', false);

        $r = $this->open();
        $this->actingAs($this->teacher->user)->get($page)->assertOk()->assertSee('data-left-row="'.$id.'"', false)
            ->assertSee("][{$id}]\"", false)->assertSee('id="comment-'.$id.'"', false)->assertDontSee('data-left-student="'.$id.'"', false);
        $this->actingAs($this->teacher->user)->get("/teacher/gradebook/assessments/{$this->exam()->id}/scores")->assertOk()->assertSee("name=\"scores[{$id}]\"", false);
        $this->saveMath('Third', 100)->assertSessionHasNoErrors()->assertSessionMissing('warning');
        $this->assertSame(100.0, $this->mathOf('Third'));

        // The whole grid, a score file and the comment take them too.
        $this->actingAs($this->teacher->user)->post('/teacher/gradebook/scores', ['section_id' => $this->section->id, 'subject_id' => $this->mathId(), 'term_id' => $this->terms[0]->id,
            'scores' => [$this->exam()->id => [$id => 99, $this->class['First']->id => 95]]])->assertSessionHasNoErrors()->assertSessionMissing('warning');
        $this->assertSame(99.0, $this->mathOf('Third'));
        $this->assertStringContainsString((string) $this->class['Third']->student_id_number, $this->actingAs($this->teacher->user)->get("/teacher/gradebook/assessments/{$this->exam()->id}/scores-template")->getContent());
        $file = UploadedFile::fake()->createWithContent('scores.csv', "student_id_number,name,score\n{$this->class['Third']->student_id_number},x,98\n");
        $this->actingAs($this->teacher->user)->post("/teacher/gradebook/assessments/{$this->exam()->id}/scores-import", ['file' => $file])->assertSessionHas('status', '1 score(s) imported, 0 skipped, 0 error(s).');
        $this->actingAs($this->teacher->user)->post('/teacher/gradebook/comments/all', ['term_id' => $this->terms[0]->id, 'comments' => [$id => 'Invented comment.']])->assertSessionMissing('warning');
        $this->assertSame('Invented comment.', ReportCardComment::where('student_id', $id)->sole()->pending_comment);

        $this->close($r);
        $this->assertSame('98', app(ResultService::class)->sectionTerm($this->section, $this->terms[0])->for($this->class['Third'])->subject('MATH')->roundedMark);
        $this->saveMath('Third', 50)->assertSessionHasErrors('term');
        $this->assertSame(98.0, $this->mathOf('Third'));
    }

    public function test_someone_who_joined_after_the_lock_takes_no_marks_in_a_reopen(): void
    {
        $this->lock($this->terms[0]);
        $this->class['Joined'] = $this->pupil('Joined Later', $this->section);
        $id = $this->class['Joined']->id;
        $r = $this->open();
        $refused = fn ($w) => str_starts_with($w, 'Joined Later: no result in First when it was locked');
        $this->saveMath('Joined', 60)->assertSessionHas('warning', $refused);
        $this->actingAs($this->teacher->user)->from('/teacher/gradebook')->post('/teacher/gradebook/scores', ['section_id' => $this->section->id, 'subject_id' => $this->mathId(), 'term_id' => $this->terms[0]->id,
            'scores' => [$this->exam()->id => [$id => 60, $this->class['First']->id => 50]]])->assertSessionHas('warning', $refused);
        $this->assertSame([null, 95.0], [$this->mathOf('Joined'), $this->mathOf('First')], 'nothing of that save is kept');

        $file = UploadedFile::fake()->createWithContent('scores.csv', "student_id_number,name,score\n{$this->class['Joined']->student_id_number},x,60\n{$this->class['First']->student_id_number},x,96\n");
        $this->actingAs($this->teacher->user)->post("/teacher/gradebook/assessments/{$this->exam()->id}/scores-import", ['file' => $file])->assertSessionHas('status', '1 score(s) imported, 0 skipped, 1 error(s).');
        $this->assertSame([null, 96.0], [$this->mathOf('Joined'), $this->mathOf('First')]);
        $this->close($r);
        $this->assertSame(0, StudentResult::where('student_id', $id)->count());
    }

    /** The class is locked again after the page was checked, before the marks are written. */
    public function test_marks_sent_just_as_the_class_is_locked_again_are_refused(): void
    {
        $this->lock($this->terms[0]);
        $r = $this->open();
        $id = $this->class['Third'];
        $file = fn () => UploadedFile::fake()->createWithContent('s.csv', "student_id_number,score\n{$id->student_id_number},60\n");
        $sends = [
            fn () => $this->saveMath('Third', 60),
            fn () => $this->post('/teacher/gradebook/scores', ['section_id' => $this->section->id, 'subject_id' => $this->mathId(), 'term_id' => $this->terms[0]->id, 'scores' => [$this->exam()->id => [$id->id => 60]]]),
            fn () => $this->post("/teacher/gradebook/assessments/{$this->exam()->id}/scores-import", ['file' => $file()]),
        ];
        $armed = 0; // the reopen is closed right after this many reads of it, the last before the write
        $checked = 0;
        DB::listen(function ($query) use (&$armed, &$checked, $r) {
            if ($armed && str_starts_with($query->sql, 'select') && str_contains($query->sql, 'from `term_reopenings`') && --$armed === 0) {
                $checked++;
                DB::table('term_reopenings')->where('id', $r->id)->update(['status' => TermReopening::CLOSED]);
            }
        });
        foreach ($sends as $n => $send) {
            DB::table('term_reopenings')->where('id', $r->id)->update(['status' => TermReopening::APPROVED]);
            $this->actingAs($this->teacher->user)->from('/teacher/gradebook');
            $armed = 1;
            $send()->assertSessionHasErrors('term');
            $this->assertSame([$n + 1, 85.0], [$checked, $this->mathOf('Third')], "way {$n}");
        }

        DB::table('term_reopenings')->where('id', $r->id)->update(['status' => TermReopening::APPROVED]);
        $armed = 2;
        $this->post('/teacher/gradebook/comments', ['student_id' => $id->id, 'term_id' => $this->terms[0]->id, 'comment' => 'Invented.'])->assertSessionHasErrors('term');
        $this->assertSame([4, 0], [$checked, ReportCardComment::count()]);
    }

    /** An open term, locked after the page was read and before the ratings or marks are written. */
    public function test_ratings_and_marks_sent_just_as_the_term_is_locked_are_refused(): void
    {
        $stale = $this->terms[3]->fresh();
        $this->terms[3]->update(['is_locked' => true]);
        try {
            app(\App\Services\ReportCardActionsService::class)->savePersonality($this->section, $stale, [$this->class['First']->id => [array_key_first(\App\Models\PersonalityRating::TRAITS) => 'A']], $this->teacher->user);
            $this->fail('A rating was saved in a locked term.');
        } catch (\App\Exceptions\ActionRefused $e) {
            $this->assertStringContainsString('is locked', $e->getMessage());
        }
        $this->assertSame(0, \App\Models\PersonalityRating::count());

        $armed = true;
        DB::listen(function ($query) use (&$armed) {
            if ($armed && str_starts_with($query->sql, 'select') && str_contains($query->sql, 'from `grades`') === false && str_contains($query->sql, 'from `enrollments`')) {
                $armed = false;
                DB::table('terms')->where('id', $this->terms[0]->id)->update(['is_locked' => true]);
            }
        });
        $this->saveMath('Third', 60)->assertSessionHasErrors('term');
        $this->assertSame([false, 85.0], [$armed, $this->mathOf('Third')]);
    }

    public function test_a_word_being_corrected_doesnt_reach_the_locked_year_before_the_class_is_locked_again(): void
    {
        $six = $this->section = $this->levelSection('Grade 6-A', '6');
        $this->class = ['Stays' => $this->pupil('Stays Here', $six)];
        foreach ($this->terms as $term) {
            $this->setMark($this->class['Stays'], $six, 'MATH', $term, 70);
            $this->setWord($this->class['Stays'], $six, $term, 'Pass');
        }
        $this->travelTo($this->terms[3]->end_date);
        array_map(fn ($t) => $this->lock($t), $this->terms);
        $year = function () {
            $this->app->forgetInstance(ResultService::class);

            return app(ResultService::class)->sectionYear($this->section)->for($this->class['Stays'])->subject('SUPW')->bandLabel;
        };
        $last = $this->open(term: $this->terms[3]);
        $this->setWord($this->class['Stays'], $six, $this->terms[3], 'Incomplete');
        app(ResultFreezeService::class)->recalculateSection($six, $this->terms[0], 'a grade change in Term 1');
        $this->assertSame('PASS', $year());
        $this->close($last);
        $this->assertSame('INCOMPLETE', $year());
    }

    public function test_supw_words_follow_the_same_rule(): void
    {
        $section = $this->levelSection('Grade 6-A', '6');
        $supw = Subject::where('code', 'SUPW')->whereNull('department_id')->value('id');
        TeachingAssignment::create(['section_id' => $section->id, 'subject_id' => $supw, 'teacher_id' => $this->teacher->id]);
        $this->class = ['Stays' => $this->pupil('Stays Here', $section), 'Leaves' => $this->pupil('Leaves Later', $section)];
        foreach ($this->class as $student) {
            SubjectStatus::create(['student_id' => $student->id, 'subject_id' => $supw, 'term_id' => $this->terms[0]->id, 'section_id' => $section->id, 'status' => 'Pass', 'recorded_by' => $this->teacher->user_id]);
        }
        $this->lock($this->terms[0]);
        $this->leave('Leaves', today()->toDateString());
        $this->class['Joined'] = $this->pupil('Joined Later', $section);
        $save = fn (string $name, string $word) => $this->actingAs($this->teacher->user)->from('/teacher/gradebook')->put('/teacher/gradebook/words', [
            'section_id' => $section->id, 'subject_id' => $supw, 'term_id' => $this->terms[0]->id, 'words' => [$this->class[$name]->id => $word]]);
        $word = fn (string $name) => SubjectStatus::where('student_id', $this->class[$name]->id)->value('status');

        $save('Leaves', 'Incomplete');
        $this->assertSame('Pass', $word('Leaves'), 'read-only outside a reopen');
        $this->section = $section;
        $r = $this->open();
        $this->actingAs($this->teacher->user)->get("/teacher/gradebook?section={$section->id}&subject={$supw}&term={$this->terms[0]->id}")->assertOk()
            ->assertSee('data-left-row="'.$this->class['Leaves']->id.'"', false)->assertDontSee('name="words['.$this->class['Joined']->id.']"', false)->assertSee('data-without-result', false);
        $save('Leaves', 'Incomplete')->assertSessionHas('status', 'Saved 1 word.');
        $save('Joined', 'Pass')->assertSessionHas('warning', fn ($w) => str_starts_with($w, 'Joined Later: no result in First'));
        $this->assertSame(['Incomplete', null], [$word('Leaves'), $word('Joined')]);
        $this->close($r);
        $this->assertSame('INCOMPLETE', app(ResultService::class)->sectionTerm($section, $this->terms[0])->for($this->class['Leaves'])->subject('SUPW')->bandLabel);
    }

    public function test_only_the_principal_asks_and_only_the_vp_approves(): void
    {
        $this->markedAsLeftByMistake();
        $data = ['term_id' => $this->terms[0]->id, 'scope' => 'classes', 'sections' => [$this->section->id], 'reason' => 'x', 'count_again' => [$this->section->id => [$this->class['Second']->id]]];
        foreach ([$this->vp, $this->registrar, $this->teacher] as $who) {
            $this->actingAs($who->user)->post('/principal/reopenings', $data)->assertForbidden();
        }
        $this->ask(['Second'])->assertSessionHasNoErrors();
        $r = TermReopening::sole();
        foreach ([$this->principal, $this->registrar, $this->teacher] as $who) {
            $this->actingAs($who->user)->post("/vp_academic/approvals/reopenings/{$r->id}/approve")->assertForbidden();
        }
        $this->assertSame(TermReopening::REQUESTED, $r->fresh()->status);
    }
}
