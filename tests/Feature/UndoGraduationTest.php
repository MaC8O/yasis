<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\DocumentRequest;
use App\Models\Enrollment;
use App\Models\PromotionBatch;
use App\Models\PromotionBatchItem;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\SystemSetting;
use App\Services\PromotionService;
use App\Services\ReportCardService;
use App\Services\ResultFreezeService;
use App\Services\StudentLeavingService;
use App\Services\YearStartAccounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/** "Undo graduation": the Principal takes back one student graduated by a promotion batch by mistake. */
class UndoGraduationTest extends TestCase
{
    use BuildsResults, RefreshDatabase, SeedsCoreData;

    private StaffProfile $registrar;

    private StaffProfile $vp;

    private StaffProfile $principal;

    private StaffProfile $teacher;

    private Section $section;

    private Section $next;

    private Student $mistake;

    /** @var list<Student> */
    private array $others = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedYearWithTerms();
        $this->registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local');
        $this->vp = $this->makeStaff('vp_academic', 'VP_Academic', 'vp@test.local');
        $this->principal = $this->makeStaff('principal', 'Principal', 'principal@test.local');
        $this->teacher = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local');
        $this->section = $this->levelSection('Grade 2-A', '2');
        $this->section->update(['homeroom_teacher_id' => $this->teacher->id]);
        $this->mistake = $this->pupil('Mistake Pupil', $this->section);
        $this->others = [$this->pupil('Graduate Pupil', $this->section), $this->pupil('Promoted Pupil', $this->section)];
        foreach ($this->terms as $term) {
            foreach ([$this->mistake, ...$this->others] as $i => $student) {
                $this->setMarks($student, $this->section, $term, array_merge(self::KG_EXAMPLE, ['MATH' => 80 + $i]));
            }
        }
        foreach ($this->terms as $term) {
            app(ResultFreezeService::class)->lock($term, $this->principal->user);
        }
        $year = AcademicYear::create(['year_label' => '2027-2028', 'is_active' => false]);
        $this->next = Section::create(['academic_year_id' => $year->id, 'department_id' => $this->section->department_id, 'name' => 'Grade 3-A', 'capacity' => 30, 'grade_level_id' => \App\Models\GradeLevel::where('code', '3')->value('id')]);
    }

    /** Prepared, approved and applied through the pages. @param  array<int, string>  $actions  student id => decision */
    private function applyBatch(array $actions): PromotionBatch
    {
        $rows = collect($actions)->map(fn ($action, $id) => ['student_id' => $id, 'action' => $action, 'to_section_id' => $action === 'Promote' ? $this->next->id : null, 'override_reason' => 'Invented reason.'])->values()->all();
        $this->actingAs($this->registrar->user)->post("/registrar/promotions/{$this->section->id}", ['actions' => $rows])->assertSessionHasNoErrors();
        $batch = PromotionBatch::latest('id')->first();
        $this->actingAs($this->vp->user)->post("/vp_academic/approvals/promotions/{$batch->id}/approve")->assertSessionHasNoErrors();
        $this->actingAs($this->principal->user)->post("/principal/approvals/promotions/{$batch->id}/approve")->assertSessionHasNoErrors();
        $this->assertSame('Applied', $batch->fresh()->status);

        return $batch->fresh();
    }

    private function graduated(): PromotionBatch
    {
        return $this->applyBatch([$this->mistake->id => 'Graduate', $this->others[0]->id => 'Graduate', $this->others[1]->id => 'Promote']);
    }

    private function undo(PromotionBatch $batch, ?Student $student = null, array $data = ['undo_reason' => 'Wrong student (invented).'], ?StaffProfile $who = null)
    {
        $student ??= $this->mistake;

        return $this->actingAs(($who ?? $this->principal)->user)->from('/principal/approvals')->post("/principal/approvals/promotions/{$batch->id}/graduates/{$student->id}/undo", $data);
    }

    /** Status, then class places by name. */
    private function state(Student $student): array
    {
        return [$student->fresh()->enrollment_status => Enrollment::with('section')->where('student_id', $student->id)->orderBy('id')->get()->mapWithKeys(fn ($e) => [$e->section->name => $e->status])->all()];
    }

    /** Everything stored except the student's own rows. */
    private function everyoneElse(): array
    {
        $id = $this->mistake->id;
        $rows = fn (string $table, string $column) => DB::table($table)->where($column, '!=', $id)->orderBy('id')->get()->toJson();

        return [$rows('students', 'id'), $rows('enrollments', 'student_id'), $rows('promotion_batch_items', 'student_id'), DB::table('promotion_batches')->get()->toJson(),
            DB::table('student_results')->get()->toJson(), DB::table('result_freezes')->get()->toJson(), DB::table('users')->orderBy('id')->get(['id', 'status'])->toJson()];
    }

    private function waiting(): array
    {
        return app(PromotionService::class)->waiting()->map(fn ($row) => [$row['student']->id, $row['reason'], $row['todo']])->all();
    }

    public function test_the_full_round_trip_ends_with_one_active_place(): void
    {
        $batch = $this->graduated();
        $this->assertSame(['Graduated' => ['Grade 2-A' => 'Completed']], $this->state($this->mistake));
        $this->assertSame([], $this->waiting());
        \App\Models\Term::query()->update(['results_released' => true]); // the card then names the next class
        // The first term's card, and the last one's with the year, the outcome and the next class.
        $cards = fn () => collect([$this->terms[0], $this->terms[3]])->map(fn ($term) => collect(app(ReportCardService::class)->build($this->mistake->fresh(), $term->fresh()))->except('student', 'section')->toJson())->all();
        [$others, $before] = [$this->everyoneElse(), $cards()];

        $this->actingAs($this->principal->user)->get('/principal/approvals')->assertOk()->assertSee('data-graduate="'.$this->mistake->id.'"', false)
            ->assertSee('data-graduate="'.$this->others[0]->id.'"', false)->assertDontSee('data-graduate="'.$this->others[1]->id.'"', false);
        $this->undo($batch)->assertRedirect('/principal/approvals')->assertSessionHas('status', fn ($s) => str_starts_with($s, "Mistake Pupil's graduation is undone."))->assertSessionMissing('warning');

        $this->assertSame(['Enrolled' => ['Grade 2-A' => 'Active']], $this->state($this->mistake));
        $this->assertSame($others, $this->everyoneElse(), 'nobody else in the batch changes, and no result does');
        $this->assertSame($before, $cards());
        $this->assertSame([[$this->mistake->id, 'their graduation was undone', 'Prepare a batch for Grade 2-A.']], $this->waiting());
        $this->assertSame([$this->mistake->id], PromotionBatch::undecidedStudentIds($this->section->id)->all());
        $this->actingAs($this->registrar->user)->get('/registrar/promotions')->assertOk()->assertSee('Graduation undone:')->assertSee('Why: their graduation was undone. Prepare a batch for Grade 2-A.');
        $this->actingAs($this->registrar->user)->get("/registrar/promotions/{$this->section->id}/create")->assertOk()->assertSee('Mistake Pupil')->assertDontSee('Graduate Pupil');

        // The history stays: the first batch still names the decision.
        $this->assertSame(['Graduate', 'Undone'], array_values($batch->items()->where('student_id', $this->mistake->id)->sole()->only(['action', 'outcome'])));

        $second = $this->applyBatch([$this->mistake->id => 'Promote']);
        $this->assertSame(['Enrolled' => ['Grade 2-A' => 'Completed', 'Grade 3-A' => 'Active']], $this->state($this->mistake));
        $this->assertSame(1, Enrollment::where('student_id', $this->mistake->id)->where('status', 'Active')->count());
        $placement = app(ReportCardService::class)->build($this->mistake->fresh(), $this->terms[3]->fresh())['placement'];
        $this->assertSame([null, $this->next->gradeLevel->name], [json_decode($before[1], true)['placement'], $placement['grade']], 'the card names the class of the new decision');
        $this->assertSame([], $this->waiting());
        $this->assertSame(array_slice($others, 0, 3), array_slice($this->everyoneElse(), 0, 3));
        $this->assertSame('Applied', $second->items()->sole()->outcome);
        $this->undo($batch)->assertSessionHas('warning', "Mistake Pupil's graduation was already undone. Nothing was changed.");
        $this->undo($second)->assertNotFound();
        $this->assertSame(1, Enrollment::where('student_id', $this->mistake->id)->where('status', 'Active')->count());
    }

    public function test_retained_or_graduated_again_by_the_new_batch(): void
    {
        $batch = $this->graduated();
        $this->undo($batch);
        $again = $this->applyBatch([$this->mistake->id => 'Graduate']);
        $this->assertSame(['Graduated' => ['Grade 2-A' => 'Completed']], $this->state($this->mistake));
        $this->undo($batch)->assertSessionHas('warning', "Mistake Pupil's graduation was already undone. Nothing was changed.");
        $this->assertSame(['Graduated' => ['Grade 2-A' => 'Completed']], $this->state($this->mistake), 'the new decision stands');
        $this->undo($again)->assertSessionMissing('warning');
        $this->applyBatch([$this->mistake->id => 'Retain']);
        $this->assertSame(['Enrolled' => ['Grade 2-A' => 'Active']], $this->state($this->mistake));
        $this->assertSame([], $this->waiting());
    }

    /** Two clicks, or two tabs: both requests pass the page before either is saved. */
    public function test_two_clicks_at_the_same_moment_undo_it_once(): void
    {
        $batch = $this->graduated();
        $notices = DatabaseNotification::count();
        $once = true;
        PromotionBatch::retrieved(function (PromotionBatch $loaded) use (&$once, $batch) {
            if ($once && $loaded->id === $batch->id) {
                $once = false;
                app(PromotionService::class)->undoGraduation($loaded, $this->mistake->id, $this->principal->user, 'First click (invented).');
            }
        });
        $this->undo($batch, data: ['undo_reason' => 'Second click (invented).'])->assertSessionHas('warning', "Mistake Pupil's graduation was already undone. Nothing was changed.");
        $this->assertFalse($once);
        $this->assertSame('First click (invented).', AuditLog::where('action', 'Undid graduation')->sole()->details['reason']);
        $this->assertSame(3, DatabaseNotification::count() - $notices, 'the Registrar, the VP and the class teacher, once each');
        $this->assertSame(['Enrolled' => ['Grade 2-A' => 'Active']], $this->state($this->mistake));
    }

    public function test_the_reason_is_required_and_kept_and_the_right_people_are_told(): void
    {
        $batch = $this->graduated();
        $before = $this->state($this->mistake);
        foreach ([[], ['undo_reason' => '   '], ['undo_reason' => str_repeat('x', 256)]] as $data) {
            $this->undo($batch, data: $data)->assertSessionHasErrors('undo_reason');
        }
        $this->undo($batch, data: ['undo_reason' => '', 'undo_batch' => $batch->id, 'undo_student' => $this->mistake->id]);
        $this->get('/principal/approvals')->assertSee("Say why Mistake Pupil&#039;s graduation is undone.", false);
        $this->assertSame([$before, 0], [$this->state($this->mistake), AuditLog::where('action', 'Undid graduation')->count()]);

        $this->undo($batch);
        $entry = AuditLog::where('action', 'Undid graduation')->sole();
        $this->assertSame(['Student', $this->mistake->id, $this->principal->user_id ?? $this->principal->id], [$entry->entity_type, $entry->entity_id, $entry->user_id]);
        $this->assertSame(['batch' => $batch->id, 'class' => 'Grade 2-A', 'status' => ['from' => 'Graduated', 'to' => 'Enrolled'], 'reason' => 'Wrong student (invented).'], $entry->details);
        $notice = fn (StaffProfile $who) => $who->user->notifications()->where('data->kind', 'graduation_undone')->sole()->data;
        foreach ([$this->registrar, $this->vp] as $who) {
            $this->assertStringContainsString('Reason: Wrong student (invented).', $notice($who)['body']);
        }
        $this->assertStringNotContainsString('Wrong student', $notice($this->teacher)['body']);
        $this->assertSame([$this->mistake->id], $notice($this->teacher)['student_ids'], 'an erasure finds the notice');
        $this->actingAs($this->principal->user)->get('/principal/approvals')->assertSee('Graduation undone');
    }

    public function test_only_the_principal_undoes_it(): void
    {
        $batch = $this->graduated();
        foreach ([$this->registrar, $this->vp, $this->teacher] as $who) {
            $this->undo($batch, who: $who)->assertForbidden();
        }
        $this->assertSame(['Graduated' => ['Grade 2-A' => 'Completed']], $this->state($this->mistake));
        $this->actingAs($this->registrar->user)->get("/registrar/students/{$this->mistake->id}")->assertOk()->assertSee('data-batch-graduation', false)->assertSee('the Principal can undo it on Approvals');
    }

    public function test_it_ends_when_the_next_school_year_becomes_active(): void
    {
        $batch = $this->graduated();
        $next = AcademicYear::where('year_label', '2027-2028')->sole();
        \App\Models\Term::create(['academic_year_id' => $next->id, 'name' => 'Term 1', 'sequence' => 1, 'start_date' => '2027-06-01', 'end_date' => '2027-08-01']);
        app(YearStartAccounts::class)->activate($this->makeStaff('admin', 'Admin', 'admin@test.local')->user, $next, null, true);
        $this->assertTrue($next->fresh()->is_active);
        $this->actingAs($this->principal->user)->get('/principal/approvals')->assertOk()->assertDontSee('data-graduates', false);
        $this->undo($batch)->assertSessionHas('warning', fn ($w) => str_contains($w, "2026-2027 isn't the active school year any more.") && str_ends_with($w, 'Nothing was changed.'));
        $this->assertSame(['Graduated' => ['Grade 2-A' => 'Completed']], $this->state($this->mistake));
        $this->actingAs($this->registrar->user)->get("/registrar/students/{$this->mistake->id}")->assertOk()->assertDontSee('data-batch-graduation', false);
    }

    public function test_it_refuses_when_something_changed_since(): void
    {
        $batch = $this->graduated();
        $refused = function (string $why) use ($batch) {
            $before = $this->state($this->mistake);
            $this->undo($batch);
            $this->assertStringContainsString($why, (string) session('warning'));
            $this->assertStringEndsWith('Nothing was changed.', session('warning'));
            $this->assertSame($before, $this->state($this->mistake));
            $this->actingAs($this->principal->user)->get('/principal/approvals')->assertOk()->assertSee('data-cannot-undo', false);
        };
        $this->section->update(['archived_at' => now()]);
        $refused('Grade 2-A is archived.');
        $this->section->update(['archived_at' => null]);

        $place = Enrollment::create(['student_id' => $this->mistake->id, 'section_id' => $this->next->id, 'status' => 'Active']);
        $refused('already has a place in Grade 3-A (2027-2028).');
        $place->delete();

        // Back for next year, then marked Graduated on their record: that has its own undo.
        $this->mistake->fresh()->update(['enrollment_status' => 'Enrolled']);
        $refused("isn't marked Graduated any more.");
        $this->actingAs($this->registrar->user)->post("/registrar/students/{$this->mistake->id}/graduate", ['last_day' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame('Graduated', $this->mistake->fresh()->enrollment_status);
        $refused('was marked as left on their record.');

        // Not a student this batch graduated, and a batch that isn't applied.
        $this->undo($batch, $this->others[1])->assertNotFound();
        $batch->update(['status' => 'VP_Approved']);
        $this->undo($batch)->assertNotFound();
    }

    public function test_it_refuses_when_the_place_was_changed_since(): void
    {
        $batch = $this->graduated();
        Enrollment::where('student_id', $this->mistake->id)->update(['status' => 'Withdrawn']);
        $this->undo($batch)->assertSessionHas('warning', "Mistake Pupil's place in Grade 2-A was changed since. Nothing was changed.");
        $this->assertSame(['Graduated' => ['Grade 2-A' => 'Withdrawn']], $this->state($this->mistake));
    }

    /** The order apply() uses, before any plain read, with the year locked too: activating the next one waits. */
    public function test_it_locks_in_the_same_order_as_applying(): void
    {
        $batch = $this->graduated();
        $queries = [];
        DB::listen(function ($q) use (&$queries) {
            $queries[] = $q->sql;
        });
        app(PromotionService::class)->undoGraduation($batch, $this->mistake->id, $this->principal->user, 'Invented.');
        $first = array_slice($queries, 0, 4);
        foreach (['promotion_batches', 'students', 'sections', 'academic_years'] as $i => $table) {
            $this->assertStringContainsString("from `{$table}`", $first[$i]);
            $this->assertMatchesRegularExpression('/(for update|lock in share mode|for share)$/', $first[$i]);
        }
        $this->assertNotEmpty(array_filter($queries, fn ($sql) => str_contains($sql, 'from `enrollments`') && str_ends_with($sql, 'for update')));
        $this->assertNotEmpty(array_filter($queries, fn ($sql) => str_contains($sql, 'from `promotion_batch_items`') && str_ends_with($sql, 'for update')));
    }

    /** A place still active in an earlier year isn't a missing last school day: a leaving there would block the undo. */
    public function test_an_old_active_place_doesnt_get_in_the_way(): void
    {
        $past = AcademicYear::create(['year_label' => '2025-2026', 'is_active' => false]);
        $old = Section::create(['academic_year_id' => $past->id, 'department_id' => $this->section->department_id, 'name' => 'Grade 1-A', 'capacity' => 30]);
        Enrollment::create(['student_id' => $this->mistake->id, 'section_id' => $old->id, 'status' => 'Active']);
        $batch = $this->graduated();
        $this->assertFalse(StudentLeavingService::withoutLastDay()->whereKey($this->mistake->id)->exists());
        $this->actingAs($this->registrar->user)->post("/registrar/students/{$this->mistake->id}/last-day", ['last_day' => today()->toDateString()]);
        $this->assertSame(0, \App\Models\StudentLeaving::count());
        $this->undo($batch)->assertSessionMissing('warning');
        $this->assertSame(['Enrolled' => ['Grade 2-A' => 'Active', 'Grade 1-A' => 'Active']], $this->state($this->mistake));

        // Once the next year is active nothing can be undone, so the old place needs its last day again.
        $this->mistake->fresh()->update(['enrollment_status' => 'Graduated']);
        $batch->items()->where('student_id', $this->mistake->id)->update(['outcome' => 'Applied']);
        Enrollment::where('student_id', $this->mistake->id)->where('section_id', $this->section->id)->update(['status' => 'Completed']);
        $missing = fn () => StudentLeavingService::withoutLastDay()->whereKey($this->mistake->id)->exists();
        $this->assertFalse($missing());
        AcademicYear::query()->update(['is_active' => DB::raw("year_label = '2027-2028'")]);
        $this->assertTrue($missing());
        // The same for one who came back in the next year and was marked Graduated there without a last day.
        Enrollment::where('student_id', $this->mistake->id)->where('section_id', $old->id)->update(['status' => 'Completed']);
        $this->assertFalse($missing());
        Enrollment::create(['student_id' => $this->mistake->id, 'section_id' => $this->next->id, 'status' => 'Active']);
        $this->assertTrue($missing());
        Enrollment::where('student_id', $this->mistake->id)->where('section_id', $this->next->id)->delete();
        Enrollment::where('student_id', $this->mistake->id)->update(['status' => 'Active']);
        AcademicYear::query()->update(['is_active' => DB::raw("year_label = '2026-2027'")]);
        $batch->items()->where('student_id', $this->mistake->id)->update(['outcome' => 'Undone']);

        // Marked Graduated another way, with no batch behind it: the day is still missing.
        $this->mistake->fresh()->update(['enrollment_status' => 'Graduated']);
        $this->assertTrue(StudentLeavingService::withoutLastDay()->whereKey($this->mistake->id)->exists());
    }

    /** Two batches were waiting for the same class: the second one still names the student. */
    public function test_another_waiting_batch_is_named_and_the_reason_stays_the_undoing(): void
    {
        // All three are approved by the VP before the first one is applied.
        [$batch, $second, $third] = array_map(function (string $action) {
            $batch = PromotionBatch::create(['from_section_id' => $this->section->id, 'prepared_by' => $this->registrar->id, 'status' => 'VP_Approved', 'vp_approved_by' => $this->vp->id, 'vp_approved_at' => now()]);
            $batch->items()->create(['student_id' => $this->mistake->id, 'action' => $action]);

            return $batch;
        }, ['Graduate', 'Graduate', 'Promote']);
        $second->items()->create(['student_id' => $this->others[0]->id, 'action' => 'Graduate']);
        app(PromotionService::class)->apply($batch, $this->principal->user);
        app(PromotionService::class)->apply($second, $this->principal->user);
        $this->assertSame('graduated', $second->items()->where('student_id', $this->mistake->id)->sole()->skip_reason);

        $this->undo($batch)->assertSessionHas('warning', 'Another batch that waits for approval also names them (Promote). The VP or the Principal can return it if that is wrong.');
        $this->assertSame('their graduation was undone', array_column($this->waiting(), 1, 0)[$this->mistake->id]);
    }

    public function test_it_says_when_a_new_batch_has_to_wait(): void
    {
        $batch = $this->graduated();
        $reopening = \App\Models\TermReopening::create(['term_id' => $this->terms[3]->id, 'requested_by' => $this->registrar->id, 'reason' => 'Invented.', 'status' => \App\Models\TermReopening::APPROVED]);
        $reopening->sections()->create(['section_id' => $this->section->id]);
        $this->undo($batch)->assertSessionHas('warning', "The Registrar can prepare a new batch once the reopen of {$this->terms[3]->name} is finished.");

        // The year isn't fully locked: the same graduation again, with the last term's lock lifted.
        $reopening->delete();
        $batch->items()->where('student_id', $this->mistake->id)->update(['outcome' => 'Applied']);
        $this->mistake->fresh()->update(['enrollment_status' => 'Graduated']);
        Enrollment::where('student_id', $this->mistake->id)->update(['status' => 'Completed']);
        \App\Models\ResultFreeze::whereNull('term_id')->update(['lifted_at' => now()]);
        $this->undo($batch)->assertSessionHas('warning', 'The Registrar can prepare a new batch once every term of the year is locked.');
        $this->assertSame(['Enrolled' => ['Grade 2-A' => 'Active']], $this->state($this->mistake));
    }

    /** A class emptied by its batch can be archived. While a student comes back to it, the archive waits and counts again. */
    public function test_archiving_counts_with_the_class_locked(): void
    {
        $this->graduated();
        $queries = [];
        DB::listen(function ($q) use (&$queries) {
            $queries[] = $q->sql;
        });
        app(\App\Services\SectionService::class)->archive($this->section, $this->registrar->user);
        $this->assertStringContainsString('from `sections`', $queries[0]);
        $this->assertStringEndsWith('for update', $queries[0]);
        $this->assertStringContainsString('from `enrollments`', $queries[1]);
        $this->assertTrue($this->section->fresh()->isArchived());
    }

    public function test_an_erasure_clears_the_notices(): void
    {
        $this->undo($this->graduated());
        $named = fn () => DatabaseNotification::where('data->kind', 'graduation_undone')->get()->filter(fn ($n) => str_contains(json_encode($n->data), 'Mistake Pupil'))->count();
        $this->assertSame(3, $named());
        app(\App\Services\RetentionService::class)->eraseStudent($this->mistake->fresh(), 'Invented request', $this->registrar->user);
        $this->assertSame(0, $named());
    }

    public function test_it_warns_about_seats_certificates_and_a_closed_window(): void
    {
        $document = fn (string $type, array $more = []) => DocumentRequest::create(['student_id' => $this->mistake->id, 'type' => $type, 'status' => 'Draft', 'prepared_by' => $this->registrar->id] + $more);
        $document('Transcript', ['status' => 'Printed', 'generated_at' => now()]); // before the graduation: not about it
        $this->travel(1)->minutes();
        $batch = $this->graduated();
        $this->travel(1)->minutes();
        $this->actingAs($this->principal->user)->get('/principal/approvals')->assertDontSee('data-certificates', false);
        $document('Completion Certificate', ['status' => 'Printed', 'generated_at' => now()]);
        $document('Transcript');
        $this->assertSame('Completion Certificate and Transcript were already printed. Ask for the printed copies back.',
            PromotionService::certificatesText(collect([new DocumentRequest(['type' => 'Completion Certificate', 'status' => 'Printed']), new DocumentRequest(['type' => 'Transcript', 'status' => 'Printed'])])));
        $this->pupil('Joined Later', $this->section);
        $this->section->update(['capacity' => 1]);
        SystemSetting::set('promotion_window_open', '0');

        $this->actingAs($this->principal->user)->get('/principal/approvals')->assertSee('Completion Certificate was already printed. Ask for the printed copy back. Transcript is still on Documents. It is kept.');
        $this->undo($batch)->assertSessionHas('warning', fn ($w) => str_contains($w, 'Grade 2-A now has 2 students for 1 seat.')
            && str_contains($w, 'Completion Certificate was already printed.') && str_contains($w, 'The promotion window is closed.'));
        $this->assertSame(3, DocumentRequest::where('student_id', $this->mistake->id)->count());
        $this->assertSame(['Enrolled' => ['Grade 2-A' => 'Active']], $this->state($this->mistake));
    }

    /** A batch applied before outcomes were recorded has none. */
    public function test_an_older_batch_without_outcomes_can_be_undone_too(): void
    {
        $batch = $this->graduated();
        PromotionBatchItem::query()->update(['outcome' => null]);
        $this->undo($batch)->assertSessionMissing('warning');
        $this->assertSame(['Enrolled' => ['Grade 2-A' => 'Active']], $this->state($this->mistake));
        $this->assertSame([$this->mistake->id], array_column($this->waiting(), 0));
    }

    public function test_the_same_year_is_still_refused_by_the_import_and_points_to_the_principal(): void
    {
        $this->graduated();
        $problem = app(\App\Services\StudentLeavingService::class)->returnProblem($this->mistake->fresh(), $this->year->id);
        $this->assertStringEndsWith('They can come back in a later one. If that was a mistake, the Principal can undo the graduation on Approvals', $problem);
    }
}
