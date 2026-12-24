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
use App\Services\ClassPlacementService;
use App\Services\PromotionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * A promotion batch when things changed since it was prepared: students who left or are already
 * placed next year, two people deciding at once, and the list of students still to decide.
 */
class PromotionSafetyTest extends TestCase
{
    use RefreshDatabase, SeedsCoreData;

    private StaffProfile $registrar;

    private StaffProfile $vp;

    private StaffProfile $principal;

    private Section $from;

    private Section $to;

    private Section $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $department = $this->seedDepartment();
        $term = $this->seedAcademicCalendar();
        $this->registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local');
        $this->vp = $this->makeStaff('vp_academic', 'VP_Academic', 'vp@test.local');
        $this->principal = $this->makeStaff('principal', 'Principal', 'principal@test.local');
        $this->vp->user->update(['name' => 'Invented VP']);
        $this->principal->user->update(['name' => 'Invented Principal']);
        $next = AcademicYear::create(['year_label' => '2090-2091', 'is_active' => false]);
        $section = fn ($name, $year) => Section::create(['academic_year_id' => $year, 'department_id' => $department->id, 'name' => $name, 'capacity' => 35]);
        $this->from = $section('Grade 9-A', $term->academic_year_id);
        $this->to = $section('Grade 10-A', $next->id);
        $this->other = $section('Grade 10-B', $next->id);
    }

    private function student(string $name, ?Section $in = null, string $status = 'Active'): Student
    {
        static $n = 0;
        $student = Student::create(['student_id_number' => 'S-'.(++$n), 'name' => $name, 'admission_date' => now()->subYear(), 'department_id' => $this->from->department_id, 'enrollment_status' => 'Enrolled']);
        $this->enrol($student, $in ?? $this->from, $status);

        return $student;
    }

    private function enrol(Student $student, Section $in, string $status = 'Active'): Enrollment
    {
        return Enrollment::create(['student_id' => $student->id, 'section_id' => $in->id, 'status' => $status]);
    }

    /** @param  array<int, array{0: Student, 1: string}>  $decisions */
    private function batch(array $decisions, string $status = 'VP_Approved', ?Section $from = null): PromotionBatch
    {
        $batch = PromotionBatch::create(['from_section_id' => ($from ?? $this->from)->id, 'prepared_by' => $this->registrar->id, 'status' => $status,
            'vp_approved_by' => $status === 'Pending' ? null : $this->vp->id, 'vp_approved_at' => $status === 'Pending' ? null : now()]);
        foreach ($decisions as [$student, $action]) {
            $batch->items()->create(['student_id' => $student->id, 'action' => $action, 'to_section_id' => $action === 'Promote' ? $this->to->id : null]);
        }

        return $batch;
    }

    private function decide(StaffProfile $who, PromotionBatch $batch, string $what, array $data = [])
    {
        $role = $who->is($this->vp) ? 'vp_academic' : 'principal';

        return $this->actingAs($who->user)->from("/{$role}/approvals")->post("/{$role}/approvals/promotions/{$batch->id}/{$what}", $data);
    }

    private function place(Student $student, Section $in): ?string
    {
        return Enrollment::where('student_id', $student->id)->where('section_id', $in->id)->value('status');
    }

    private function outcome(Student $student): array
    {
        $item = PromotionBatchItem::where('student_id', $student->id)->latest('id')->first();

        return [$item->outcome, $item->skip_reason, $item->kept_section_id];
    }

    public function test_students_who_left_or_changed_class_are_skipped_and_the_rest_are_promoted(): void
    {
        $stays = $this->student('Stays Here');
        $left = $this->student('Left School');
        $graduated = $this->student('Graduated Early');
        $dropped = $this->student('Dropped Out');
        $moved = $this->student('Moved Class');
        $batch = $this->batch([[$stays, 'Promote'], [$left, 'Promote'], [$graduated, 'Graduate'], [$dropped, 'Retain'], [$moved, 'Promote']]);
        $left->update(['enrollment_status' => 'Transferred']);
        $graduated->update(['enrollment_status' => 'Graduated']);
        $dropped->update(['enrollment_status' => 'Dropped']);
        $b = Section::create(['academic_year_id' => $this->from->academic_year_id, 'department_id' => $this->from->department_id, 'name' => 'Grade 9-B', 'capacity' => 35]);
        Enrollment::where('student_id', $moved->id)->update(['section_id' => $b->id]);

        // Both keys see it before they confirm.
        $this->actingAs($this->principal->user)->get('/principal/approvals')->assertOk()->assertSee('Will be skipped: 4')->assertSee('Left School has transferred.');

        $this->decide($this->principal, $batch, 'approve')->assertSessionHas('status')
            ->assertSessionHas('warning', fn ($w) => str_contains($w, 'Left School has transferred.') && str_contains($w, 'Moved Class is no longer in this class.') && ! str_contains($w, 'Stays Here'));

        $this->assertSame(['Applied', 'Completed', 'Active'], [$batch->fresh()->status, $this->place($stays, $this->from), $this->place($stays, $this->to)]);
        $this->assertSame(['Applied', null, null], $this->outcome($stays));
        foreach ([[$left, 'transferred'], [$graduated, 'graduated'], [$dropped, 'dropped'], [$moved, 'not_in_class']] as [$student, $reason]) {
            $this->assertSame(['Skipped', $reason, null], $this->outcome($student));
            $this->assertNull($this->place($student, $this->to));
        }
        $this->assertSame(['Transferred', 'Dropped'], [$left->fresh()->enrollment_status, $dropped->fresh()->enrollment_status]);

        foreach ([$this->registrar, $this->vp, $this->principal] as $staff) {
            $notice = $staff->user->notifications()->sole()->data;
            $this->assertStringContainsString('Dropped Out has left the school.', $notice['body']);
        }
        $details = AuditLog::where('action', 'Principal co-approved and applied promotion batch')->sole()->details;
        $this->assertEqualsCanonicalizing([$left->id, $graduated->id, $dropped->id, $moved->id], array_column($details['skipped'], 'student_id'));
        $this->assertStringNotContainsString('Left School', json_encode($details));
    }

    public function test_a_batch_with_nobody_left_to_decide_is_refused(): void
    {
        $left = $this->student('Left School');
        $batch = $this->batch([[$left, 'Promote']]);
        $left->update(['enrollment_status' => 'Transferred']);
        $this->decide($this->principal, $batch, 'approve')->assertSessionHas('warning', fn ($w) => str_contains($w, 'every student in this batch would be skipped'));
        $this->assertSame('VP_Approved', $batch->fresh()->status);
        $this->assertSame([null, null, null], $this->outcome($left));
    }

    public function test_an_ordinary_batch_sends_no_notice(): void
    {
        $batch = $this->batch([[$this->student('Stays Here'), 'Promote']]);
        $this->decide($this->principal, $batch, 'approve')->assertSessionHas('status')->assertSessionMissing('warning');
        $this->assertSame(0, DB::table('notifications')->count());
        $this->assertNull(AuditLog::where('action', 'Principal co-approved and applied promotion batch')->sole()->details);
    }

    public function test_a_student_already_placed_next_year_keeps_that_class(): void
    {
        $placed = $this->student('Already Placed');
        $same = $this->student('Same Class');
        $this->enrol($placed, $this->other);
        $this->enrol($same, $this->to);
        $batch = $this->batch([[$placed, 'Promote'], [$same, 'Promote']]);
        $this->actingAs($this->vp->user)->get('/vp_academic/approvals')->assertOk();
        $this->actingAs($this->principal->user)->get('/principal/approvals')->assertSee('Already Placed is already in Grade 10-B (2090-2091) and stays there, not Grade 10-A.')->assertDontSee('Same Class is already');

        $this->decide($this->principal, $batch, 'approve')->assertSessionHas('status');
        $this->assertSame(['Completed', 'Active', null], [$this->place($placed, $this->from), $this->place($placed, $this->other), $this->place($placed, $this->to)]);
        $this->assertSame(['Kept', null, $this->other->id], $this->outcome($placed));
        $this->assertSame(['Applied', null, null], $this->outcome($same));
        foreach ([$placed, $same] as $student) {
            $this->assertSame(1, Enrollment::where('student_id', $student->id)->where('status', 'Active')->count());
        }
        $this->actingAs($this->registrar->user)->get('/registrar/promotions')->assertSee('Kept their class:')->assertDontSee('data-promotion-waiting', false);
    }

    public function test_graduate_for_a_placed_student_and_a_closed_record_in_the_target_wait_for_the_registrar(): void
    {
        $placed = $this->student('Placed Graduate');
        $closed = $this->student('Closed Record');
        $fine = $this->student('Fine One');
        $this->enrol($placed, $this->other);
        $this->enrol($closed, $this->to, 'Completed');
        $this->decide($this->principal, $this->batch([[$placed, 'Graduate'], [$closed, 'Promote'], [$fine, 'Promote']]), 'approve')->assertSessionHas('status');

        $this->assertSame(['Enrolled', 'Active'], [$placed->fresh()->enrollment_status, $this->place($placed, $this->from)]);
        $this->assertSame(['Skipped', 'earlier_record', null], $this->outcome($closed));
        $this->assertSame('Active', $this->place($closed, $this->from));

        $page = fn () => $this->actingAs($this->registrar->user)->get('/registrar/promotions')->assertOk();
        $page()->assertSee("data-waiting-student=\"{$placed->id}\"", false)->assertSee("data-waiting-student=\"{$closed->id}\"", false)->assertDontSee("data-waiting-student=\"{$fine->id}\"", false);
        $this->get('/registrar/dashboard')->assertSee('data-waiting-promotions', false);

        // A new batch can decide both, and then they leave the list.
        $this->assertEqualsCanonicalizing([$placed->id, $closed->id], PromotionBatch::undecidedStudentIds($this->from->id)->all());
        $batch = $this->batch([[$placed, 'Promote'], [$closed, 'Retain']]);
        $this->decide($this->principal, $batch, 'approve')->assertSessionHas('status');
        $this->assertSame(['Kept', null, $this->other->id], $this->outcome($placed));
        $page()->assertDontSee('data-promotion-waiting', false);
        $this->get('/registrar/dashboard')->assertDontSee('data-waiting-promotions', false);
    }

    public function test_the_waiting_list_follows_the_student_until_they_are_handled(): void
    {
        $moved = $this->student('Moved Class');
        $left = $this->student('Left School');
        $fine = $this->student('Fine One');
        $batch = $this->batch([[$moved, 'Promote'], [$left, 'Promote'], [$fine, 'Promote']]);
        $left->update(['enrollment_status' => 'Transferred']);
        $b = Section::create(['academic_year_id' => $this->from->academic_year_id, 'department_id' => $this->from->department_id, 'name' => 'Grade 9-B', 'capacity' => 35]);
        Enrollment::where('student_id', $moved->id)->update(['section_id' => $b->id]);
        $this->decide($this->principal, $batch, 'approve')->assertSessionHas('status');
        // Added to the class after its batch.
        $added = $this->student('Joined Late');

        $waiting = fn () => app(PromotionService::class)->waiting()->map(fn ($r) => $r['student']->name.' > '.$r['class']?->name)->all();
        $this->assertSame(['Joined Late > Grade 9-A', 'Moved Class > Grade 9-B'], $waiting());
        $this->assertSame([$added->id], PromotionBatch::undecidedStudentIds($this->from->id)->all());

        // The other class's batch decides one; the other leaves the school.
        $this->decide($this->principal, $this->batch([[$moved, 'Promote']], from: $b), 'approve')->assertSessionHas('status');
        $this->assertSame(['Joined Late > Grade 9-A'], $waiting());
        $added->update(['enrollment_status' => 'Transferred']);
        $this->assertSame([], $waiting());
    }

    public function test_an_old_skip_does_not_hide_a_student_undecided_in_a_later_year(): void
    {
        $back = $this->student('Came Back');
        $batch = $this->batch([[$back, 'Promote'], [$fine = $this->student('Fine One'), 'Promote']]);
        $back->update(['enrollment_status' => 'Transferred']);
        $this->decide($this->principal, $batch, 'approve')->assertSessionHas('status');

        // Back in the next year's class, after that class's batch was applied. The old class place was never ended.
        $back->update(['enrollment_status' => 'Enrolled']);
        $this->batch([[$fine, 'Retain']], from: $this->to)->update(['status' => 'Applied']);
        $this->enrol($back, $this->to);
        $this->assertSame([['Came Back', 'Grade 10-A']], app(PromotionService::class)->waiting()->map(fn ($r) => [$r['student']->name, $r['section']->name])->all());
        $this->assertSame([$back->id], PromotionBatch::undecidedStudentIds($this->to->id)->all());
        // Settled for the old class: it doesn't stay in the list for this student.
        $this->assertSame([], PromotionBatch::undecidedStudentIds($this->from->id)->all());
    }

    public function test_a_batch_applied_before_outcomes_were_recorded_still_reads_as_decided(): void
    {
        $student = $this->student('Old Batch');
        $this->batch([[$student, 'Retain']])->update(['status' => 'Applied']);
        $this->assertSame([null, null, null], $this->outcome($student));
        $this->assertCount(0, app(PromotionService::class)->waiting());
        $this->assertSame([], PromotionBatch::undecidedStudentIds($this->from->id)->all());
    }

    public function test_erasing_a_student_erases_the_staff_notices_that_name_them(): void
    {
        $left = $this->student('Left School');
        $batch = $this->batch([[$left, 'Promote'], [$this->student('Fine One'), 'Promote']]);
        $left->update(['enrollment_status' => 'Transferred']);
        $this->decide($this->principal, $batch, 'approve')->assertSessionHas('status');
        $this->assertSame(3, DB::table('notifications')->where('data', 'like', '%Left School%')->count());
        app(\App\Services\RetentionService::class)->eraseStudent($left, 'Invented request', $this->registrar->user);
        $this->assertSame([3, 0], [DB::table('notifications')->count(), DB::table('notifications')->where('data', 'like', '%Left School%')->count()]);
    }

    public function test_a_hold_before_a_skip_does_not_hide_the_student(): void
    {
        $student = $this->student('Held Then Skipped');
        $this->decide($this->principal, $this->batch([[$student, 'Hold']]), 'approve')->assertSessionHas('status');
        $this->assertCount(0, app(PromotionService::class)->waiting());
        $this->enrol($student, $this->to, 'Completed');
        $batch = $this->batch([[$student, 'Promote'], [$this->student('Fine One'), 'Promote']]);
        $this->decide($this->principal, $batch, 'approve')->assertSessionHas('status');
        $this->assertSame(['Held Then Skipped'], app(PromotionService::class)->waiting()->pluck('student.name')->all());
    }

    public function test_only_the_first_decision_counts_and_the_second_person_sees_it(): void
    {
        $student = $this->student('Stays Here');
        $rows = fn () => [DB::table('promotion_batches')->get()->toJson(), DB::table('enrollments')->get()->toJson(), DB::table('audit_logs')->count()];

        // VP: returned, then approved or returned again.
        $batch = $this->batch([[$student, 'Promote']], 'Pending');
        $this->travelTo(now()->setTime(10, 32));
        $this->decide($this->vp, $batch, 'reject')->assertSessionHas('status');
        $before = $rows();
        foreach (['approve', 'reject'] as $what) {
            $this->decide($this->vp, $batch, $what)->assertRedirect('/vp_academic/approvals')
                ->assertSessionHas('warning', 'This batch was already returned by the VP (Invented VP) on '.now()->format('j M Y').' at 10:32. Nothing was changed.');
        }
        $this->assertSame($before, $rows());

        // The Principal can't act before the VP.
        $this->decide($this->principal, $this->batch([[$student, 'Promote']], 'Pending'), 'reject')->assertForbidden();

        // Principal: applied, then returned.
        $batch = $this->batch([[$student, 'Promote']]);
        $this->decide($this->principal, $batch, 'approve')->assertSessionHas('status');
        $before = $rows();
        foreach (['approve', 'reject'] as $what) {
            $this->decide($this->principal, $batch, $what)->assertSessionHas('warning', fn ($w) => str_starts_with($w, 'This batch was already approved and applied by the Principal (Invented Principal)'));
        }
        $this->assertSame($before, $rows());
    }

    /** The page was opened, or the request had started, before the other person's decision was saved. */
    public function test_a_decision_saved_between_loading_and_locking_wins(): void
    {
        $student = $this->student('Stays Here');
        $batch = $this->batch([[$student, 'Promote']]);
        $once = true;
        PromotionBatch::retrieved(function (PromotionBatch $loaded) use (&$once, $batch) {
            if ($once && $loaded->id === $batch->id) {
                $once = false;
                DB::table('promotion_batches')->where('id', $batch->id)->update(['status' => 'Applied', 'principal_approved_by' => $this->principal->id, 'principal_approved_at' => now(), 'applied_at' => now()]);
            }
        });
        $this->decide($this->principal, $batch, 'reject')->assertSessionHas('warning', fn ($w) => str_contains($w, 'already approved and applied'));
        $this->assertSame('Applied', $batch->fresh()->status);
    }

    public function test_preparing_a_batch_takes_only_students_in_the_class(): void
    {
        $in = $this->student('In Class');
        $left = $this->student('Left School');
        $outside = $this->student('Other Class', $this->other);
        app(\App\Services\ResultFreezeService::class)->lock(\App\Models\Term::first(), $this->principal->user);
        $left->update(['enrollment_status' => 'Transferred']);
        $this->actingAs($this->registrar->user)->get("/registrar/promotions/{$this->from->id}/create")->assertOk()->assertSee('In Class')->assertDontSee('Left School');
        $row = fn ($s) => ['student_id' => $s->id, 'action' => 'Retain'];
        $this->post("/registrar/promotions/{$this->from->id}", ['actions' => [$row($in), $row($left), $row($outside)]])
            ->assertSessionHasErrors(['actions.1.action', 'actions.2.action'])->assertSessionDoesntHaveErrors('actions.0.action');
        $this->post("/registrar/promotions/{$this->from->id}", ['actions' => [$row($in), $row($in)]])->assertSessionHasErrors('actions.0.student_id');
        $this->assertSame(0, PromotionBatch::count());
        $this->post("/registrar/promotions/{$this->from->id}", ['actions' => [$row($in)]])->assertSessionHasNoErrors();
        $this->assertSame(1, PromotionBatch::count());
    }

    public function test_transfer_and_graduation_run_once_and_the_first_wins(): void
    {
        $student = $this->student('Leaving Soon');
        $this->actingAs($this->registrar->user)->post("/registrar/students/{$student->id}/transfer", ['last_day' => today()->toDateString()])->assertSessionHas('status');
        $audits = AuditLog::count();
        foreach (['transfer', 'graduate'] as $what) {
            $this->from("/registrar/students/{$student->id}")->post("/registrar/students/{$student->id}/{$what}", ['last_day' => today()->toDateString()])
                ->assertSessionHas('warning', 'Leaving Soon is already marked Transferred. Nothing was changed.');
        }
        $this->assertSame([1, $audits, 'Transferred'], [DocumentRequest::count(), AuditLog::count(), $student->fresh()->enrollment_status]);

        $other = $this->student('Graduating Twice');
        $this->post("/registrar/students/{$other->id}/graduate", ['last_day' => today()->toDateString()])->assertSessionHas('status');
        $this->post("/registrar/students/{$other->id}/graduate", ['last_day' => today()->toDateString()])->assertSessionHas('warning');
        $this->assertSame(2, DocumentRequest::where('student_id', $other->id)->count());
    }

    public function test_class_placement_reads_the_student_again_under_the_lock(): void
    {
        $student = Student::create(['student_id_number' => 'P-1', 'name' => 'Placed Twice', 'admission_date' => now(), 'department_id' => $this->from->department_id, 'enrollment_status' => 'Enrolled']);
        $placement = app(ClassPlacementService::class);
        $placement->place($this->registrar->user, [$student->id], $this->to);
        try {
            $placement->place($this->registrar->user, [$student->id], $this->other);
            $this->fail('Placed in two classes.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertStringContainsString('already placed in a class this school year', $e->getMessage());
        }
        $student->update(['enrollment_status' => 'Transferred']);
        foreach ([$this->to, $this->other] as $section) {
            $section->update(['grade_level_id' => \App\Models\GradeLevel::firstOrCreate(['code' => 'T10'], ['name' => 'Test 10', 'sort_order' => 90])->id]);
        }
        $this->expectExceptionMessage('is not an active student and cannot be moved');
        $placement->move($this->registrar->user, [$student->id], $this->other);
    }

    public function test_approval_and_placement_lock_the_students_before_reading_places(): void
    {
        $student = $this->student('Lock Order');
        $batch = $this->batch([[$student, 'Promote']]);
        $queries = [];
        DB::listen(function ($q) use (&$queries) {
            $queries[] = $q->sql;
        });
        $this->decide($this->principal, $batch, 'approve')->assertSessionHas('status');
        $at = fn (string $table) => collect($queries)->search(fn ($sql) => str_starts_with($sql, "select * from `{$table}`") && str_ends_with($sql, 'for update'));
        $this->assertIsInt($at('students'));
        $this->assertTrue($at('promotion_batches') < $at('students') && $at('students') < $at('enrollments'));

        $new = Student::create(['student_id_number' => 'P-2', 'name' => 'Not Placed', 'admission_date' => now(), 'department_id' => $this->from->department_id, 'enrollment_status' => 'Enrolled']);
        $actor = $this->registrar->user;
        $queries = [];
        app(ClassPlacementService::class)->place($actor, [$new->id], $this->to);
        $this->assertStringStartsWith('select * from `students`', $queries[0]);
        $this->assertStringEndsWith('for update', $queries[0]);
    }

    public function test_the_seats_numbers_count_each_student_once(): void
    {
        $this->to->update(['capacity' => 3]);
        $this->student('Already There', $this->to);
        $b = Section::create(['academic_year_id' => $this->from->academic_year_id, 'department_id' => $this->from->department_id, 'name' => 'Grade 9-B', 'capacity' => 35]);
        $elsewhere = $this->student('Other Batch', $b);
        $gone = $this->student('Gone Since', $b);
        $this->batch([[$elsewhere, 'Promote'], [$gone, 'Promote']], 'Pending', $b);
        $gone->update(['enrollment_status' => 'Transferred']);
        $this->batch([[$elsewhere, 'Promote']], 'VP_Approved', $b); // the same student again
        $this->batch([[$this->student('Sent Back', $b), 'Promote']], 'Pending', $b)->update(['status' => 'Rejected']);

        $kept = $this->student('Keeps Class');
        $this->enrol($kept, $this->other);
        $placed = $this->student('Placed Already');
        $this->enrol($placed, $this->to);
        $one = [$this->student('New One'), 'Promote'];
        $rest = [[$kept, 'Promote'], [$placed, 'Promote'], [$this->student('Stays Back'), 'Retain']];

        // 2 in the class, 1 in other waiting batches, 1 new: over by one.
        $this->assertSame(['Grade 10-A (2090-2091) would have 4 students for 3 seats: 2 already in it, 1 in other batches waiting for approval and 1 from this batch.'],
            app(PromotionService::class)->overSeats($this->batch([$one, ...$rest], 'Pending')));
        $this->to->update(['capacity' => 4]); // exactly full is fine
        $this->assertSame([], app(PromotionService::class)->overSeats(PromotionBatch::latest('id')->first()));
    }

    public function test_preparing_a_batch_over_the_seats_warns_with_the_numbers_and_is_allowed(): void
    {
        \App\Models\Term::where('academic_year_id', $this->from->academic_year_id)->update(['is_locked' => true]);
        $this->mock(\App\Services\ResultService::class, function ($m) {
            $m->shouldReceive('promotionBlocker')->andReturn(null);
            $m->shouldReceive('promotionRecommendations')->andReturn([]);
        });
        $this->to->update(['capacity' => 1]);
        $students = [$this->student('First One'), $this->student('Second One')];
        $keeps = $this->student('Keeps Class');
        $this->enrol($keeps, $this->other);
        $this->enrol($students[0], $this->other, 'Withdrawn'); // a closed record there: a batch would skip them

        $page = $this->actingAs($this->registrar->user)->get("/registrar/promotions/{$this->from->id}/create")->assertOk()->assertSee('data-over-seats', false);
        $this->assertSame([1, 0], [$page->viewData('seats')[$this->to->id]['seats'], $page->viewData('seats')[$this->to->id]['before']]);
        $this->assertSame(1, substr_count($page->getContent(), 'data-placed-later ')); // the student who keeps a class
        $page->assertSee('data-closed-in="'.$this->other->id.'"', false);

        $post = fn (array $to) => $this->post("/registrar/promotions/{$this->from->id}", ['actions' => array_map(fn ($s, $t) => ['student_id' => $s->id, 'action' => 'Promote', 'to_section_id' => $t->id], $students, $to)]);
        $post([$this->to, $this->to])->assertSessionHas('status')
            ->assertSessionHas('warning', fn ($w) => str_contains($w, 'Grade 10-A (2090-2091) would have 2 students for 1 seat: 0 already in it and 2 from this batch.') && str_contains($w, 'The batch was still prepared.'));
        $this->assertSame([1, 2], [PromotionBatch::count(), PromotionBatchItem::where('to_section_id', $this->to->id)->count()]);

        PromotionBatch::query()->delete();
        $post([$this->to, $this->other])->assertSessionHas('status')->assertSessionMissing('warning');
    }
}
