<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\DhscResult;
use App\Models\PersonalityRating;
use App\Models\PromotionBatch;
use App\Models\ReportAcknowledgement;
use App\Models\ReportCardComment;
use App\Models\ReportRule;
use App\Models\Section;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Term;
use App\Models\TermReopening;
use App\Models\User;
use App\Services\FamilyResults;
use App\Services\ReportCardService;
use App\Services\ResultFreezeService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\MakesPortalAccounts;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Privacy PR (December 2026): what a guardian and a student see of a term during it, once it ended or
 * is locked, and once it is released, on Grades, the dashboard, and the report card and its PDF.
 * Marks are looked for in the page without its random parts (tokens, generated ids, record ids), and the
 * student ID has no digits, so a two-digit mark is never found by accident.
 */
class FamilyMarksPrivacyTest extends TestCase
{
    use BuildsResults, MakesPortalAccounts, RefreshDatabase, SeedsCoreData;

    private const CHECKING = 'Results are being checked. They will appear here when the Principal releases them.';

    private const COMMENT = 'Zz homeroom comment';

    private Section $section;

    private Student $student;

    private User $studentUser;

    private User $guardianUser;

    private User $principal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        // Record ids with a 61 in them, as a long test run can reach: they must not count as a mark.
        $department = Department::create(['name' => 'Ids', 'level' => 'Secondary']);
        DB::table('users')->insert(['id' => 6100, 'name' => 'x', 'email' => 'ids@test.local', 'password' => 'x', 'status' => 'Inactive']);
        DB::table('students')->insert(['id' => 6100, 'student_id_number' => 'IDS', 'name' => 'x', 'admission_date' => '2026-01-01', 'department_id' => $department->id, 'enrollment_status' => 'Transferred']);
        $year = AcademicYear::create(['year_label' => '2001-2002', 'is_active' => false]);
        DB::table('terms')->insert(['id' => 6100, 'academic_year_id' => $year->id, 'name' => 'x', 'sequence' => 1, 'start_date' => '2001-06-01', 'end_date' => '2001-08-01']);
        $this->seedYearWithTerms();
        $this->principal = $this->makeStaff('principal', 'Principal', 'principal@test.local')->user;
        $this->section = $this->levelSection('Grade 2-A', '2');
        $this->student = $this->pupil('Family Pupil', $this->section);
        $this->student->update(['student_id_number' => 'R-PUPIL']);
        $this->family($this->student);
        $this->marks($this->terms[0], 61);
        ReportCardComment::create(['student_id' => $this->student->id, 'term_id' => $this->terms[0]->id, 'staff_id' => $this->markTeacherId, 'comment' => self::COMMENT]);
    }

    private function family(Student $student): void
    {
        $key = strtr((string) $student->id, '0123456789', 'abcdefghij'); // no digits: the name is on every page
        $this->studentUser = $this->makeAccount('student', "s{$key}@test.local");
        $student->update(['user_id' => $this->studentUser->id]);
        $guardian = $this->makeGuardian("g{$key}@test.local");
        $guardian->students()->attach($student->id, ['is_primary' => true]);
        $this->guardianUser = $guardian->user;
    }

    /** The same mark in every counted subject, so the average is that mark too. */
    private function marks(Term $term, int|float $mark, ?Student $student = null): void
    {
        $this->setMarks($student ?? $this->student, $this->section, $term, array_fill_keys(self::KG_CODES, $mark));
    }

    private function release(int ...$terms): void
    {
        foreach ($terms as $n) {
            $this->terms[$n - 1]->update(['results_released' => true]);
        }
    }

    /** @return array<string, array{0: User, 1: string}> the four pages that show a term's marks, with the term typed in the address */
    private function pages(Term $term): array
    {
        return [
            'student grades' => [$this->studentUser, "/student/grades?term={$term->id}"],
            'student dashboard' => [$this->studentUser, "/student/dashboard?term={$term->id}"],
            'guardian grades' => [$this->guardianUser, "/guardian/grades?term={$term->id}&child={$this->student->id}"],
            'guardian dashboard' => [$this->guardianUser, "/guardian/dashboard?term={$term->id}&child={$this->student->id}"],
        ];
    }

    /** @return array<string, array{0: User, 1: string}> */
    private function cards(Term $term): array
    {
        return [
            'student card' => [$this->studentUser, "/student/report-cards/{$term->id}"],
            'student PDF' => [$this->studentUser, "/student/grades/report-card?term={$term->id}"],
            'guardian card' => [$this->guardianUser, "/guardian/report-cards/{$term->id}?child={$this->student->id}"],
            'guardian PDF' => [$this->guardianUser, "/guardian/grades/report-card?term={$term->id}&child={$this->student->id}"],
        ];
    }

    /** The page without its tokens, generated field ids, links and form values (they hold record ids). */
    private function page(User $user, string $url): string
    {
        $html = $this->actingAs($user)->get($url)->assertOk()->getContent();

        return preg_replace(['/ (href|action|src|value)="[^"]*"/', '/[A-Za-z0-9]{40}/', '/"f[A-Za-z0-9]{8}"/', '/(assets\/[a-z-]+-)[\w-]+/'], ['', '', '""', '$1'], $html);
    }

    private function assertNoResults(string $html, string $where): void
    {
        foreach (['Class of pass:', 'data-band', 'Term average', 'Latest average', 'Position', self::COMMENT, 'data-label="Letter"'] as $text) {
            $this->assertStringNotContainsString($text, $html, "{$where}: {$text}");
        }
    }

    /** The PDFs asked for, as [card, HTML]; the real PDF is binary. */
    private array $pdfs = [];

    /** @return array<string, array{0: array, 1: string}> the card and HTML both accounts get, on screen and as a PDF */
    private function familyCards(int $term): array
    {
        if (! $this->pdfs) {
            Pdf::shouldReceive('loadView')->andReturnUsing(function ($view, $data) {
                $this->pdfs[] = [$data['card'], view($view, $data)->render()];
                $pdf = \Mockery::mock(\Barryvdh\DomPDF\PDF::class);
                $pdf->shouldReceive('setPaper')->andReturnSelf();
                $pdf->shouldReceive('stream')->andReturn(response('%PDF'));

                return $pdf;
            });
        }
        $cards = [];
        foreach ($this->cards($this->terms[$term - 1]) as $name => [$user, $url]) {
            $before = count($this->pdfs);
            $page = $this->actingAs($user)->get($url)->assertOk();
            if (str_contains($name, 'PDF')) {
                $this->assertCount($before + 1, $this->pdfs);
                $cards[$name] = end($this->pdfs);
            } else {
                $cards[$name] = [$page->viewData('card'), $page->getContent()];
            }
        }

        return $cards;
    }

    public function test_during_the_term_families_see_item_and_running_marks_marked_provisional_and_nothing_else(): void
    {
        $this->setMark($this->student, $this->section, 'MATH', $this->terms[0], 12); // a failing mark
        foreach ($this->pages($this->terms[0]) as $name => [$user, $url]) {
            $html = $this->page($user, $url);
            foreach (['Provisional', 'can still change', '61'] as $text) {
                $this->assertStringContainsString($text, $html, $name);
            }
            $this->assertNoResults($html, $name);
            foreach (['PASS', 'FAIL', '>Fail', 'text-tint-pink-ink">12'] as $text) {
                $this->assertStringNotContainsString($text, $html, "{$name}: {$text}");
            }
            if (str_contains($name, 'grades')) {
                $this->assertStringContainsString('Exam: 61/100', $html);
                $this->assertSame(count(self::KG_CODES), substr_count($html, 'data-items'));
            }
        }
        foreach ($this->cards($this->terms[0]) as [$user, $url]) {
            $this->actingAs($user)->get($url)->assertForbidden();
        }
    }

    public function test_during_the_term_supws_word_is_hidden(): void
    {
        $this->section = $this->levelSection('Grade 12-A', '12');
        $this->student = $this->grade12Example($this->section, $this->terms[0]);
        $this->family($this->student);
        foreach ($this->pages($this->terms[0]) as $name => [$user, $url]) {
            $html = $this->actingAs($user)->get($url)->assertOk()->assertSee('66')->assertDontSee('SUPW')->assertDontSee('GPA')->getContent();
            $this->assertNoResults($html, $name);
        }
    }

    public function test_with_the_setting_off_families_see_no_marks_until_release(): void
    {
        ReportRule::create(['key' => 'families_see_marks', 'value' => 'no']);
        foreach ($this->pages($this->terms[0]) as $name => [$user, $url]) {
            $html = $this->page($user, $url);
            $this->assertStringContainsString('Marks will appear here when the Principal releases them.', $html);
            $this->assertStringNotContainsString('61', $html, $name);
            $this->assertStringNotContainsString('Provisional', $html, $name);
            $this->assertNoResults($html, $name);
        }
        $this->release(1);
        foreach ($this->pages($this->terms[0]) as [$user, $url]) {
            $this->assertStringContainsString('61', $this->page($user, $url));
        }
    }

    public function test_an_ended_or_locked_term_that_is_not_released_shows_no_marks_or_comments(): void
    {
        $check = function (string $case) {
            foreach ($this->pages($this->terms[0]) as $name => [$user, $url]) {
                $html = $this->page($user, $url);
                $this->assertStringContainsString(self::CHECKING, $html);
                $this->assertStringNotContainsString('61', $html, "{$case}, {$name}");
                $this->assertStringNotContainsString('Provisional', $html, "{$case}, {$name}");
                $this->assertNoResults($html, "{$case}, {$name}");
            }
            foreach ($this->cards($this->terms[0]) as [$user, $url]) {
                $this->actingAs($user)->get($url)->assertForbidden();
            }
        };

        // The last day still belongs to the term; the day after doesn't.
        $this->travelTo($this->terms[0]->end_date->copy()->setTime(15, 0));
        $this->assertSame(FamilyResults::DURING, FamilyResults::stage($this->terms[0]->fresh()));
        $this->travelTo($this->terms[0]->end_date->copy()->addDay()->setTime(0, 5));
        $check('ended');
        $this->travelBack();

        app(ResultFreezeService::class)->lock($this->terms[0], $this->principal);
        $check('locked before its end');
    }

    public function test_a_released_term_shows_the_official_results_locked_or_not(): void
    {
        $this->release(1);
        $check = function () {
            foreach ($this->pages($this->terms[0]) as $name => [$user, $url]) {
                $page = $this->actingAs($user)->get($url)->assertOk()->assertSee('61')->assertDontSee(self::CHECKING);
                str_contains($name, 'grades')
                    ? $page->assertSeeInOrder(['Term average', '61%'])->assertSee('Class of pass')->assertSee('data-band', false)->assertSee(self::COMMENT)
                    : $page->assertSee('average')->assertSee('61%')->assertSee('Letter');
            }
            foreach ($this->familyCards(1) as $name => [$card]) {
                $this->assertSame('61', $card['gpaRow'][1], $name);
                $this->assertFalse($card['unreleased'], $name);
            }
        };
        $check(); // released before it was locked: only older data, since every release needs a locked term (L41)
        app(ResultFreezeService::class)->lock($this->terms[0], $this->principal);
        $this->travelTo($this->terms[0]->end_date->copy()->addWeek());
        $this->app['session']->flush(); // not the idle sign-out
        $check();
    }

    public function test_corrections_in_a_reopened_released_class_do_not_show_until_they_are_published(): void
    {
        app(ResultFreezeService::class)->lock($this->terms[0], $this->principal);
        $this->release(1);
        $reopening = TermReopening::create(['term_id' => $this->terms[0]->id, 'reason' => 'x', 'status' => TermReopening::APPROVED,
            'requested_by' => $this->principal->id, 'requested_at' => now()]);
        $reopening->sections()->create(['section_id' => $this->section->id]);
        $this->marks($this->terms[0], 97);
        ReportCardComment::query()->update(['pending_comment' => 'Zz pending comment']);

        foreach ($this->pages($this->terms[0]) as [$user, $url]) {
            $html = $this->page($user, $url);
            $this->assertStringContainsString('61', $html);
            $this->assertStringNotContainsString('97', $html);
            $this->assertStringNotContainsString('Zz pending comment', $html);
        }
    }

    public function test_a_released_card_leaves_an_unreleased_terms_column_signatures_and_notes_empty(): void
    {
        $classmate = $this->pupil('Family Classmate', $this->section);
        foreach ([1 => 61, 2 => 73, 3 => 84, 4 => 92] as $n => $mark) {
            $this->marks($this->terms[$n - 1], $mark);
            $this->marks($this->terms[$n - 1], 50, $classmate);
        }
        $this->setMark($this->student, $this->section, 'MATH', $this->terms[0], null); // an incomplete term has a note
        PersonalityRating::create(['student_id' => $this->student->id, 'term_id' => $this->terms[0]->id, 'trait' => array_key_first(PersonalityRating::TRAITS), 'rating' => 'A', 'rated_by' => $this->principal->id]);
        ReportRule::where('key', 'personality_shown')->update(['value' => 'latest_term']);
        foreach ([1, 2] as $n) {
            ReportAcknowledgement::create(['term_id' => $this->terms[$n - 1]->id, 'student_id' => $this->student->id, 'user_id' => $this->principal->id,
                'role' => ReportAcknowledgement::CLASS_TEACHER, 'acknowledged_at' => now()]);
        }
        $this->release(2);

        foreach ($this->familyCards(2) as $name => [$card, $html]) {
            $this->assertSame(['', '73', '', ''], array_values($card['subjects'][0]['cells']), $name);
            foreach (['gpaRow' => ['', '73', '', ''], 'positionRow' => ['', '1st', '', ''], 'totalRow' => ['', '2', '', '']] as $row => $expected) {
                $this->assertSame($expected, array_map(fn ($v) => $v === '1' ? '1st' : $v, array_values($card[$row])), "{$name}: {$row}");
            }
            $this->assertSame('', $card['daysAbsentRow'][1], $name);
            $this->assertSame([], $card['notes'], $name);
            $this->assertNull($card['personality']['term'], $name);
            $this->assertSame([null, null, null], array_values($card['acknowledgements'][1]), $name);
            $this->assertNotNull($card['acknowledgements'][2][ReportAcknowledgement::CLASS_TEACHER], $name);
            $this->assertStringNotContainsString('>61<', preg_replace('/\s+/', '', $html), $name);
            if (! str_contains($name, 'PDF')) {
                $this->assertStringContainsString('data-unreleased', $html);
            }
        }

        // Staff check the card before it is released, so theirs still shows every term.
        $staff = app(ReportCardService::class)->build($this->student, $this->terms[1]);
        $this->assertSame(['61', '73'], array_slice(array_values($staff['subjects'][0]['cells']), 0, 2));
        $this->assertNotSame([], $staff['notes']);
        $this->assertNotNull($staff['acknowledgements'][1][ReportAcknowledgement::CLASS_TEACHER]);
        $this->assertFalse($staff['unreleased']);
    }

    public function test_the_final_column_promotion_and_placement_wait_until_every_term_is_released(): void
    {
        foreach ([1 => 61, 2 => 73, 3 => 84, 4 => 92] as $n => $mark) {
            $this->marks($this->terms[$n - 1], $mark);
        }
        $next = AcademicYear::create(['year_label' => '2027-2028', 'is_active' => false]);
        $three = Section::create(['academic_year_id' => $next->id, 'department_id' => $this->resultsDepartment->id, 'name' => 'Grade 3-A', 'capacity' => 30]);
        PromotionBatch::create(['from_section_id' => $this->section->id, 'prepared_by' => $this->makeStaff('registrar', 'Registrar')->id, 'status' => 'Applied'])
            ->items()->create(['student_id' => $this->student->id, 'action' => 'Promote', 'to_section_id' => $three->id]);
        $this->release(1, 3, 4);

        foreach ($this->familyCards(4) as $name => [$card, $html]) {
            $this->assertSame(['61', '', '84', ''], array_values($card['subjects'][0]['cells']), $name);
            $this->assertSame(['61', '', '84', ''], array_values($card['gpaRow']), $name);
            $this->assertSame(['', '', ''], [$card['positionRow'][4], $card['totalRow'][4], $card['daysAbsentRow'][4]], $name);
            $this->assertNull($card['placement'], $name);
            $this->assertFalse($card['promotionHeld'], $name);
            $this->assertStringNotContainsString('Grade 3-A', $html, $name);
        }

        $this->release(2);
        foreach ($this->familyCards(4) as $name => [$card]) {
            $this->assertNotContains('', $card['subjects'][0]['cells'], $name);
            $this->assertNotSame('', $card['gpaRow'][4], $name);
            $this->assertSame('Grade 3-A', $card['placement']['grade'], $name);
            $this->assertFalse($card['unreleased'], $name);
        }
    }

    public function test_promotion_held_shows_only_when_every_term_is_released(): void
    {
        $this->section = $this->levelSection('Grade 12-A', '12');
        $this->student = $this->grade12Example($this->section, $this->terms[0]);
        $this->family($this->student);
        foreach (array_slice($this->terms, 1) as $term) {
            $this->setMarks($this->student, $this->section, $term, self::G12_EXAMPLE);
            $this->setWord($this->student, $this->section, $term, 'Incomplete');
        }
        $this->release(2, 3, 4);
        $staff = app(ReportCardService::class)->build($this->student, $this->terms[3]);
        $this->assertTrue($staff['promotionHeld']);
        foreach ($this->familyCards(4) as $name => [$card]) {
            $this->assertFalse($card['promotionHeld'], $name);
        }
        $this->release(1);
        foreach ($this->familyCards(4) as $name => [$card]) {
            $this->assertTrue($card['promotionHeld'], $name);
        }
    }

    public function test_grade_10_keeps_its_dhsc_marks_without_the_class_size_and_days_absent(): void
    {
        $this->section = $this->levelSection('Grade 10-A', '10');
        $this->student = $this->pupil('Ten Pupil', $this->section);
        $this->family($this->student);
        $this->setTrack($this->student, 'science');
        $codes = ['MORAL', 'MYAN', 'ENG', 'MATH', 'BIO', 'CHEM', 'PHYS'];
        foreach ($this->terms as $term) {
            $this->setMarks($this->student, $this->section, $term, array_fill_keys($codes, 70));
        }
        $registrar = $this->makeStaff('registrar', 'Registrar')->user;
        $ids = collect($codes)->map(fn ($c) => Subject::whereNull('department_id')->where('code', $c)->value('id'));
        $this->actingAs($registrar)->put("/dhsc-results/{$this->section->id}/{$this->student->id}", ['marks' => $ids->combine([100, 80, 70, 60, 50, 45, 85])->all()]);
        $this->assertSame(1, DhscResult::count());
        $this->release(1, 3, 4);

        $full = app(ReportCardService::class)->build($this->student, $this->terms[3]);
        foreach ($this->familyCards(4) as $name => [$card]) {
            // The Final column is the same as on the staff card: MYUM's marks, "-" for the other track.
            $final = fn ($c) => array_map(fn ($s) => $s['cells'][4], $c['subjects']);
            $this->assertSame($final($full), $final($card), $name);
            $this->assertContains('100', $final($card));
            $this->assertContains('-', $final($card));
            $this->assertSame('55 (Second)', $card['gpaRow'][4], $name);
            $this->assertSame(['', ''], [$card['totalRow'][4], $card['daysAbsentRow'][4]], $name);
            $this->assertSame('', $card['gpaRow'][2], $name);
        }
    }

    public function test_the_rule_shows_on_the_rules_page_without_a_row_and_is_saved_and_audited(): void
    {
        $admin = $this->makeStaff('admin', 'Admin', 'admin@test.local')->user;
        $this->assertDatabaseMissing('report_rules', ['key' => 'families_see_marks']);
        foreach ([[$admin, '/admin/report-rules'], [$this->principal, '/principal/report-rules']] as [$user, $url]) {
            $this->actingAs($user)->get($url)->assertOk()->assertSee('Families see marks during the term')->assertSee('L40');
        }

        $values = ReportRule::allWithDefaults()->pluck('value', 'key')->all();
        // Saving the page unchanged records nothing.
        $this->actingAs($admin)->put('/admin/report-rules', ['values' => $values]);
        $this->assertSame(0, AuditLog::where('action', 'Updated report card rules')->count());
        $this->assertTrue(ReportRule::familiesSeeMarksDuringTerm());

        $this->actingAs($admin)->put('/admin/report-rules', ['values' => ['families_see_marks' => 'no'] + $values])->assertSessionHas('status');
        $this->assertFalse(ReportRule::familiesSeeMarksDuringTerm());
        $this->assertSame('L40', ReportRule::where('key', 'families_see_marks')->value('pending_question'));
        $log = AuditLog::where('action', 'Updated report card rules')->sole();
        $this->assertSame(['from' => 'yes', 'to' => 'no'], $log->details['changes']['families_see_marks']['value']);

        // Confirming it as it is also saves it, without its question number.
        ReportRule::where('key', 'families_see_marks')->delete();
        $this->actingAs($admin)->put('/admin/report-rules', ['values' => $values, 'confirmed' => ['families_see_marks']])->assertSessionHas('status');
        $this->assertSame(['yes', null], array_values(ReportRule::where('key', 'families_see_marks')->sole()->only('value', 'pending_question')));
    }
}
