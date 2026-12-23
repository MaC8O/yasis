<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\ReportAcknowledgement;
use App\Models\ReportRule;
use App\Models\Section;
use App\Models\SystemSetting;
use App\Models\Term;
use App\Models\User;
use App\Services\ResultFreezeService;
use App\Services\TermReopeningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * The Principal releases any locked term of the active year, not only the current one, and withdraws
 * a release with a reason (ResultRelease). The dashboard and the year switch name the terms waiting.
 */
class ReleaseAnyTermTest extends TestCase
{
    use BuildsResults, RefreshDatabase, SeedsCoreData;

    private User $principal;

    private Section $section;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedYearWithTerms();
        ReportRule::where('key', 'registrar_review')->update(['value' => 'warn']);
        $this->principal = $this->makeStaff('principal', 'Principal')->user;
        $this->section = $this->levelSection('Grade 2-A', '2');
        $pupil = $this->pupil('Invented Pupil', $this->section);
        foreach ($this->terms as $term) {
            $this->setMarks($pupil, $this->section, $term, self::KG_EXAMPLE);
        }
        // Today is in the third term: First and Second have ended.
        $this->travelTo($this->terms[2]->start_date->copy()->addWeek());
    }

    private function lock(int ...$numbers): void
    {
        foreach ($numbers as $n) {
            app(ResultFreezeService::class)->lock($this->terms[$n - 1], $this->principal);
        }
    }

    private function release(Term $term)
    {
        return $this->actingAs($this->principal)->post("/principal/governance/terms/{$term->id}/release");
    }

    private function withdraw(Term $term, ?string $reason)
    {
        return $this->actingAs($this->principal)->post("/principal/governance/terms/{$term->id}/withdraw-release", ['withdraw_term' => $term->id, 'withdraw_reason' => $reason]);
    }

    private function released(int $n): bool
    {
        return (bool) $this->terms[$n - 1]->fresh()->results_released;
    }

    private function page(): string
    {
        $this->app['session']->flush();

        return html_entity_decode($this->actingAs($this->principal)->get('/principal/governance')->assertOk()->getContent(), ENT_QUOTES);
    }

    /** A term's state and next action on the calendar card, as text. */
    private function calendar(string $html, int $n): string
    {
        $id = $this->terms[$n - 1]->id;
        $this->assertSame(1, preg_match('/<tr id="term-'.$id.'".*?<\/tr>.*?<tr[^>]*data-term-next="'.$id.'".*?<\/tr>/s', $html, $m));

        return $m[0];
    }

    public function test_an_ended_locked_term_that_is_not_the_current_one_is_released(): void
    {
        $this->lock(1);
        $this->assertStringContainsString('Release First results', $this->calendar($this->page(), 1));

        $this->release($this->terms[0])->assertSessionHas('status', "First's results are released. Families can see them now.")
            ->assertSessionHas('warning', ['First results are released, but these classes have report cards the class teacher has not confirmed: Grade 2-A (1 of 1).',
                "First results are released, but the Registrar hasn't reviewed these classes: Grade 2-A."]);

        $this->assertTrue($this->released(1));
        $this->assertFalse($this->released(3)); // the current term isn't touched
        $row = ReportAcknowledgement::current()->where('role', ReportAcknowledgement::PRINCIPAL)->sole();
        $this->assertSame([$this->terms[0]->id, $this->principal->id], [$row->term_id, $row->user_id]);
        $this->assertSame($this->terms[0]->id, AuditLog::where('action', 'Signed off term reports (results released)')->sole()->entity_id);
        $this->release($this->terms[0])->assertSessionHas('warning', "First's results are already released.");
    }

    public function test_every_release_needs_a_locked_term(): void
    {
        $html = $this->page();
        $second = $this->calendar($html, 2);
        $this->assertStringContainsString('Lock Second before you release it.', $second);
        $this->assertStringContainsString('href="#late-lock-'.$this->terms[1]->id.'"', $second);
        $this->assertStringContainsString('id="late-lock-'.$this->terms[1]->id.'"', $html);
        // The current term is locked in the section at the top.
        $third = $this->calendar($html, 3);
        $this->assertStringContainsString('Lock Third before you release it.', $third);
        $this->assertStringContainsString('href="#lock-term"', $third);
        $this->assertStringNotContainsString('data-release-term', $html);
        $this->assertStringNotContainsString('data-unconfirmed-sections', $html); // cards are confirmed after the lock

        foreach ([2 => 'Second', 3 => 'Third'] as $n => $name) { // ended; running
            $this->release($this->terms[$n - 1])->assertSessionHas('warning', "Lock {$name} before you release it.");
            $this->assertFalse($this->released($n));
        }
        // Between two terms the one that just ended is the current one: the link goes to the top section.
        $this->travelTo($this->terms[3]->end_date->copy()->addDay());
        $this->assertStringContainsString('href="#lock-term"', $this->calendar($this->page(), 4));
        $this->assertSame(0, ReportAcknowledgement::where('role', ReportAcknowledgement::PRINCIPAL)->count());
    }

    public function test_the_current_term_locked_early_can_be_released_and_a_later_term_cannot(): void
    {
        $this->lock(3, 4);
        $this->release($this->terms[3])->assertSessionHas('warning', "Final hasn't started yet (it starts on {$this->terms[3]->start_date->format('j M Y')}).");
        $this->assertFalse($this->released(4));
        $this->release($this->terms[2])->assertSessionHas('status');
        $this->assertTrue($this->released(3));
    }

    public function test_earlier_terms_not_released_are_named_but_do_not_stop_the_release(): void
    {
        $this->lock(2, 3);
        $line = "First isn't released yet. Second's report card leaves that term empty.";
        $this->assertStringContainsString($line.' You can still release Second.', $this->calendar($this->page(), 2));
        $this->release($this->terms[1])->assertSessionHas('status');
        $this->assertSame($line, session('warning')[0]);
        $this->assertTrue($this->released(2));

        $this->terms[1]->update(['results_released' => false]);
        $this->release($this->terms[2]);
        $this->assertSame("First and Second aren't released yet. Third's report card leaves those terms empty.", session('warning')[0]);
        $this->assertTrue($this->released(3));
    }

    public function test_a_missing_registrar_review_refuses_an_older_term_when_required(): void
    {
        ReportRule::where('key', 'registrar_review')->update(['value' => 'require']);
        $this->lock(1);
        $row = $this->calendar($this->page(), 1);
        $this->assertStringContainsString('Releasing is refused until every class is reviewed', $row);
        $this->assertStringNotContainsString('data-release-term', $row);
        $this->release($this->terms[0])->assertSessionHas('warning', "First results can't be released yet: the Registrar hasn't reviewed these classes: Grade 2-A.");
        $this->assertFalse($this->released(1));
    }

    public function test_a_waiting_or_open_reopen_refuses_the_release_and_its_withdrawal(): void
    {
        $this->lock(1, 2);
        $this->release($this->terms[1]);
        $reopens = app(TermReopeningService::class);
        $first = $reopens->request($this->terms[0], null, 'Invented', $this->principal);
        $second = $reopens->request($this->terms[1], null, 'Invented', $this->principal);

        $check = function () use ($first, $second) {
            $html = $this->page();
            $this->assertStringContainsString("First can't be released until the reopen below is locked again", $this->calendar($html, 1));
            $this->assertStringContainsString("The release can't change until the reopen below is locked again", $this->calendar($html, 2));
            $this->release($this->terms[0])->assertSessionHas('warning', "Changing First's release waits until the reopen of First (#{$first->id}) is locked again.");
            $this->withdraw($this->terms[1], 'Invented')->assertSessionHas('warning', "Changing Second's release waits until the reopen of Second (#{$second->id}) is locked again.");
            $this->assertSame([false, true], [$this->released(1), $this->released(2)]);
        };
        $check(); // waiting for the VP
        \App\Models\TermReopening::query()->update(['status' => \App\Models\TermReopening::APPROVED, 'decided_at' => now()]);
        $check(); // open
    }

    public function test_the_calendar_shows_each_terms_state_and_next_action(): void
    {
        $this->lock(1, 2);
        $this->release($this->terms[0]);
        $html = $this->page();

        $first = $this->calendar($html, 1);
        $this->assertStringContainsString('Released', $first);
        $this->assertStringContainsString(today()->format('j M Y'), $first);
        $this->assertStringContainsString('Withdraw release', $first);
        $second = $this->calendar($html, 2);
        $this->assertStringContainsString('Locked', $second);
        $this->assertStringContainsString('Release Second results', $second);
        $this->assertStringContainsString('Not locked', $this->calendar($html, 3));
        $final = $this->calendar($html, 4);
        $this->assertStringContainsString('Not locked', $final);
        $this->assertStringContainsString('Nothing to do until it starts on '.$this->terms[3]->start_date->format('j M Y').'.', $final);
    }

    public function test_withdrawing_needs_a_reason_and_keeps_it_in_the_audit_log(): void
    {
        $this->lock(1);
        $this->release($this->terms[0]);
        // The confirmation says what families lose (the text sits escaped in the form's confirm()).
        $this->assertMatchesRegularExpression('/return confirm\(.*Withdraw First.*Families will no longer see these results until they are released again\./', $this->page());

        $this->withdraw($this->terms[0], '   ')->assertSessionHasErrors(['withdraw_reason' => "Say why First's release is being withdrawn."]);
        $this->assertTrue($this->released(1));
        $this->withdraw($this->terms[0], str_repeat('x', 1001))->assertSessionHasErrors('withdraw_reason');
        $this->assertTrue($this->released(1));

        $this->withdraw($this->terms[0], ' A wrong class list (invented) ')->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->assertFalse($this->released(1));
        $this->assertSame(0, ReportAcknowledgement::current()->where('role', ReportAcknowledgement::PRINCIPAL)->count());
        $entry = AuditLog::where('action', 'Withdrew term report sign-off (results unreleased)')->sole();
        $changes = is_array($entry->details) ? $entry->details : json_decode($entry->details, true);
        $this->assertSame(['First', 'A wrong class list (invented)'], [$changes['term'], $changes['reason']]);
        $this->withdraw($this->terms[0], 'Again')->assertSessionHas('warning', "First's results aren't released.");

        // A release from before sign-offs were kept: the reason is still recorded.
        $this->terms[0]->update(['results_released' => true]);
        $this->withdraw($this->terms[0], 'Older release');
        $this->assertSame(2, AuditLog::where('action', 'Withdrew term report sign-off (results unreleased)')->count());
    }

    public function test_a_guardians_signature_does_not_outlive_a_withdrawn_release(): void
    {
        $this->lock(1);
        $this->release($this->terms[0]);
        $student = \App\Models\Student::sole();
        $guardian = $this->makeStaff('teacher', 'Teacher', 'signer@test.local')->user; // any account: the service records who signed
        $actions = app(\App\Services\ReportCardActionsService::class);
        $actions->guardianAcknowledge($student, $this->terms[0]->fresh(), $guardian);
        $signed = fn () => ReportAcknowledgement::current()->where('role', ReportAcknowledgement::GUARDIAN)->count();
        $this->assertSame(1, $signed());

        $this->withdraw($this->terms[0], 'A wrong mark (invented)');
        $this->assertSame(0, $signed());
        $this->assertSame(1, AuditLog::where('action', 'Withdrew term report sign-off (results unreleased)')->sole()->details['guardian_acknowledgements_withdrawn']);
        $this->release($this->terms[0]);
        $this->assertSame(0, $signed());
        $actions->guardianAcknowledge($student, $this->terms[0]->fresh(), $guardian); // can sign what is released now
        $this->assertSame(1, $signed());
    }

    public function test_before_the_year_starts_no_term_can_be_released(): void
    {
        $this->travelTo($this->terms[0]->start_date->copy()->subWeek());
        $html = $this->page();
        foreach ([1, 2, 3, 4] as $n) {
            $this->assertStringContainsString('Nothing to do until it starts', $this->calendar($html, $n));
        }
        $this->lock(4); // the "current" term before the year starts is its last
        $why = "Final hasn't started yet (it starts on {$this->terms[3]->start_date->format('j M Y')}).";
        $this->assertStringContainsString($why, $this->calendar($this->page(), 4));
        $this->release($this->terms[3])->assertSessionHas('warning', $why);
        $this->assertFalse($this->released(4));
    }

    public function test_saving_the_controls_never_changes_a_release(): void
    {
        $this->lock(1, 3);
        $this->release($this->terms[2]); // the current term, which the old tickbox belonged to
        $this->actingAs($this->principal)->put('/principal/governance', ['promotion_window_open' => '0'])->assertSessionHas('status');
        $this->assertTrue($this->released(3));
        $this->withdraw($this->terms[2], 'Invented');
        $this->actingAs($this->principal)->put('/principal/governance', ['results_released' => '1']);
        $this->assertFalse($this->released(3));
        $this->assertSame('0', SystemSetting::get('promotion_window_open'));
        $this->assertStringNotContainsString('name="results_released"', $this->page());
    }

    public function test_only_the_principal_and_only_the_active_year(): void
    {
        $this->lock(1);
        $admin = $this->makeStaff('admin', 'Admin', 'admin@test.local')->user;
        foreach (['release', 'withdraw-release'] as $action) {
            $this->actingAs($admin)->post("/principal/governance/terms/{$this->terms[0]->id}/{$action}", ['withdraw_reason' => 'x'])->assertForbidden();
        }
        AcademicYear::query()->update(['is_active' => false]);
        AcademicYear::create(['year_label' => '2040-2041', 'is_active' => true]);
        $this->release($this->terms[0])->assertSessionHas('warning', "First isn't in the current school year.");
        $this->assertFalse($this->released(1));
    }

    public function test_the_dashboard_reminds_the_principal_of_each_ended_term_not_released(): void
    {
        $line = fn (int $n) => "{$this->terms[$n - 1]->name} ended on {$this->terms[$n - 1]->end_date->format('j M Y')} and isn't released.";
        $this->lock(1);
        $page = fn () => $this->actingAs($this->principal)->get(route('principal.dashboard'))->assertOk();
        $page()->assertSee($line(1), false)->assertSee($line(2), false) // locked or not
            ->assertSee(route('principal.governance.index').'#term-'.$this->terms[0]->id, false)
            ->assertDontSee($line(3), false)->assertDontSee($line(4), false);

        $this->release($this->terms[0]);
        $page()->assertDontSee($line(1), false)->assertSee($line(2), false);
        $this->terms[1]->update(['results_released' => true]);
        $page()->assertDontSee('data-waiting-for-release', false);
        // Another year's terms aren't mentioned.
        AcademicYear::query()->update(['is_active' => false]);
        $this->terms[1]->update(['results_released' => false]);
        $page()->assertDontSee('data-waiting-for-release', false);
    }

    public function test_the_year_switch_preview_names_terms_not_released_and_does_not_block(): void
    {
        $admin = $this->makeStaff('admin', 'Admin', 'admin@test.local')->user;
        $start = $this->terms[3]->end_date->copy()->addMonth();
        $next = AcademicYear::create(['year_label' => '2040-2041', 'is_active' => false]);
        Term::create(['academic_year_id' => $next->id, 'name' => 'New term', 'sequence' => 1, 'start_date' => $start, 'end_date' => $start->copy()->addWeeks(9)]);
        $this->terms[0]->update(['results_released' => true]);
        $label = $this->terms[0]->academicYear->year_label;
        $preview = fn () => $this->actingAs($admin)->get("/admin/academic-year/{$next->id}/activate")->assertOk();

        $preview()->assertSee("Results not released in {$label}: Second, Third and Final")->assertSee("These terms can't be released once the year changes.")
            ->assertSee('data-activate-submit', false);
        Term::whereIn('id', [$this->terms[1]->id, $this->terms[2]->id])->update(['results_released' => true]);
        $html = $preview()->assertSee("Results not released in {$label}: Final")->assertSee("This term can't be released once the year changes.")->getContent();

        preg_match('/name="expected" value="(\d+)"/', $html, $m);
        $this->actingAs($admin)->post("/admin/academic-year/{$next->id}/activate", ['expected' => $m[1], 'confirm_low_enrolment' => '1'])->assertSessionHas('status');
        $this->assertTrue((bool) $next->fresh()->is_active); // a warning, not a block

        AcademicYear::whereKey($next->id)->update(['is_active' => false]);
        $this->terms[0]->academicYear->update(['is_active' => true]);
        $this->terms[3]->update(['results_released' => true]);
        $preview()->assertDontSee('data-unreleased-terms', false);
    }
}
