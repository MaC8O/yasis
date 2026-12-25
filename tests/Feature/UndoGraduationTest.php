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
        $card = fn () => collect(app(ReportCardService::class)->build($this->mistake->fresh(), $this->terms[0]))->except('student', 'section')->toJson();
        [$others, $before] = [$this->everyoneElse(), $card()];

        $this->actingAs($this->principal->user)->get('/principal/approvals')->assertOk()->assertSee('data-graduate="'.$this->mistake->id.'"', false)
            ->assertSee('data-graduate="'.$this->others[0]->id.'"', false)->assertDontSee('data-graduate="'.$this->others[1]->id.'"', false);
        $this->undo($batch)->assertRedirect('/principal/approvals')->assertSessionHas('status', fn ($s) => str_starts_with($s, "Mistake Pupil's graduation is undone."))->assertSessionMissing('warning');

        $this->assertSame(['Enrolled' => ['Grade 2-A' => 'Active']], $this->state($this->mistake));
        $this->assertSame($others, $this->everyoneElse(), 'nobody else in the batch changes, and no result does');
        $this->assertSame($before, $card());
        $this->assertSame([[$this->mistake->id, 'their graduation was undone', 'Prepare a batch for Grade 2-A.']], $this->waiting());
        $this->assertSame([$this->mistake->id], PromotionBatch::undecidedStudentIds($this->section->id)->all());
        $this->actingAs($this->registrar->user)->get('/registrar/promotions')->assertOk()->assertSee('Graduation undone:')->assertSee('Why: their graduation was undone. Prepare a batch for Grade 2-A.');
        $this->actingAs($this->registrar->user)->get("/registrar/promotions/{$this->section->id}/create")->assertOk()->assertSee('Mistake Pupil')->assertDontSee('Graduate Pupil');

        // The history stays: the first batch still names the decision.
        $this->assertSame(['Graduate', 'Undone'], array_values($batch->items()->where('student_id', $this->mistake->id)->sole()->only(['action', 'outcome'])));

        $second = $this->applyBatch([$this->mistake->id => 'Promote']);
        $this->assertSame(['Enrolled' => ['Grade 2-A' => 'Completed', 'Grade 3-A' => 'Active']], $this->state($this->mistake));
        $this->assertSame(1, Enrollment::where('student_id', $this->mistake->id)->where('status', 'Active')->count());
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
        AcademicYear::query()->update(['is_active' => DB::raw("year_label = '2027-2028'")]);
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

        // Not a student this batch graduated.
        $this->undo($batch, $this->others[1])->assertNotFound();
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
