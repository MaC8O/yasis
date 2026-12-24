<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\Enrollment;
use App\Models\PromotionBatch;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use App\Services\ResultFreezeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Exercises §4.4's two-key co-approval rule: a promotion batch is not applied to
 * enrollment/graduation records until BOTH VP Academic (first key) and Principal
 * (second key) have signed off, in that order.
 */
class PromotionTwoKeyApprovalTest extends TestCase
{
    use RefreshDatabase, SeedsCoreData;

    private function makeBatch(): array
    {
        $this->seedRoles();
        $department = $this->seedDepartment();
        $term = $this->seedAcademicCalendar();

        $registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local');
        $vp = $this->makeStaff('vp_academic', 'VP_Academic', 'vp@test.local');
        $principal = $this->makeStaff('principal', 'Principal', 'principal@test.local');

        $fromSection = Section::create(['academic_year_id' => $term->academic_year_id, 'department_id' => $department->id, 'name' => 'Grade 9-A', 'capacity' => 35]);
        $next = AcademicYear::create(['year_label' => (now()->year + 1).'-'.(now()->year + 2), 'is_active' => false]);
        $toSection = Section::create(['academic_year_id' => $next->id, 'department_id' => $department->id, 'name' => 'Grade 10-A', 'capacity' => 35]);

        $promotee = Student::create(['student_id_number' => 'P-0001', 'name' => 'Promote Me', 'admission_date' => now()->subYear(), 'department_id' => $department->id, 'enrollment_status' => 'Enrolled']);
        $graduate = Student::create(['student_id_number' => 'P-0002', 'name' => 'Graduate Me', 'admission_date' => now()->subYears(4), 'department_id' => $department->id, 'enrollment_status' => 'Enrolled']);

        $promoteeEnrollment = Enrollment::create(['student_id' => $promotee->id, 'section_id' => $fromSection->id, 'status' => 'Active']);
        $graduateEnrollment = Enrollment::create(['student_id' => $graduate->id, 'section_id' => $fromSection->id, 'status' => 'Active']);

        // A batch needs the year's results frozen: the Principal locks the (only) term.
        app(ResultFreezeService::class)->lock($term, $principal->user);

        $this->actingAs($registrar->user)->post("/registrar/promotions/{$fromSection->id}", [
            'actions' => [
                ['student_id' => $promotee->id, 'action' => 'Promote', 'to_section_id' => $toSection->id],
                ['student_id' => $graduate->id, 'action' => 'Graduate'],
            ],
        ])->assertSessionHasNoErrors();

        $batch = PromotionBatch::firstOrFail();

        return compact('batch', 'vp', 'principal', 'fromSection', 'toSection', 'promotee', 'graduate', 'promoteeEnrollment', 'graduateEnrollment');
    }

    public function test_promotion_only_takes_effect_after_both_vp_and_principal_approve(): void
    {
        ['batch' => $batch, 'vp' => $vp, 'principal' => $principal, 'toSection' => $toSection, 'promotee' => $promotee, 'graduate' => $graduate, 'promoteeEnrollment' => $promoteeEnrollment, 'graduateEnrollment' => $graduateEnrollment] = $this->makeBatch();

        $this->assertSame('Pending', $batch->fresh()->status);

        // Principal cannot act before the VP's first key.
        $this->actingAs($principal->user)->post("/principal/approvals/promotions/{$batch->id}/approve")
            ->assertForbidden();
        $this->assertSame('Pending', $batch->fresh()->status);
        $this->assertSame('Active', $promoteeEnrollment->fresh()->status);

        // VP applies the first key.
        $this->actingAs($vp->user)->post("/vp_academic/approvals/promotions/{$batch->id}/approve")
            ->assertSessionHasNoErrors();
        $this->assertSame('VP_Approved', $batch->fresh()->status);

        // Nothing applied to enrollment/graduation yet — only the second key does that.
        $this->assertSame('Active', $promoteeEnrollment->fresh()->status);
        $this->assertSame('Enrolled', $promotee->fresh()->enrollment_status);

        // Principal applies the second key.
        $this->actingAs($principal->user)->post("/principal/approvals/promotions/{$batch->id}/approve")
            ->assertSessionHasNoErrors();

        $batch->refresh();
        $this->assertSame('Applied', $batch->status);
        $this->assertNotNull($batch->vp_approved_by);
        $this->assertNotNull($batch->principal_approved_by);

        $this->assertSame('Completed', $promoteeEnrollment->fresh()->status);
        $this->assertDatabaseHas('enrollments', [
            'student_id' => $promotee->id,
            'section_id' => $toSection->id,
            'status' => 'Active',
        ]);

        $this->assertSame('Completed', $graduateEnrollment->fresh()->status);
        $this->assertSame('Graduated', $graduate->fresh()->enrollment_status);
    }

    public function test_vp_rejection_stops_the_batch_without_touching_enrollments(): void
    {
        ['batch' => $batch, 'vp' => $vp, 'promoteeEnrollment' => $promoteeEnrollment] = $this->makeBatch();

        $this->actingAs($vp->user)->post("/vp_academic/approvals/promotions/{$batch->id}/reject")
            ->assertSessionHasNoErrors();

        $this->assertSame('Rejected', $batch->fresh()->status);
        $this->assertSame('Active', $promoteeEnrollment->fresh()->status);
    }

    public function test_principal_rejection_after_vp_approval_stops_the_batch_without_applying_it(): void
    {
        ['batch' => $batch, 'vp' => $vp, 'principal' => $principal, 'promoteeEnrollment' => $promoteeEnrollment] = $this->makeBatch();

        $this->actingAs($vp->user)->post("/vp_academic/approvals/promotions/{$batch->id}/approve")->assertSessionHasNoErrors();
        $this->actingAs($principal->user)->post("/principal/approvals/promotions/{$batch->id}/reject")->assertSessionHasNoErrors();

        $this->assertSame('Rejected', $batch->fresh()->status);
        $this->assertSame('Active', $promoteeEnrollment->fresh()->status);
    }

    public function test_the_principal_can_give_a_reason_when_returning_a_batch(): void
    {
        // Usability review LEAD-4 (owner's decision, 11 December 2026): optional, shown to the
        // Registrar, kept in the audit entry.
        ['batch' => $batch, 'vp' => $vp, 'principal' => $principal] = $this->makeBatch();
        $this->actingAs($vp->user)->post("/vp_academic/approvals/promotions/{$batch->id}/approve")->assertSessionHasNoErrors();

        $this->actingAs($principal->user)->get('/principal/approvals')->assertOk()->assertSee('Reason (optional, shown to the Registrar)');
        $this->post("/principal/approvals/promotions/{$batch->id}/reject", ['reason' => 'Check the two repeaters with the class teacher (invented).'])
            ->assertSessionHasNoErrors();

        $this->assertSame(['Rejected', 'Check the two repeaters with the class teacher (invented).'], [$batch->fresh()->status, $batch->fresh()->return_reason]);
        $this->assertSame('Check the two repeaters with the class teacher (invented).',
            AuditLog::where('action', 'Principal rejected promotion batch')->sole()->details['reason']);

        $registrar = User::where('email', 'registrar@test.local')->firstOrFail();
        $this->actingAs($registrar)->get('/registrar/promotions')->assertOk()
            ->assertSee("Principal's reason:", false)->assertSee('Check the two repeaters with the class teacher (invented).');
    }

    public function test_the_target_list_has_only_later_years_with_the_year_beside_each_class(): void
    {
        ['fromSection' => $from, 'toSection' => $to, 'promotee' => $promotee, 'graduate' => $graduate] = $this->makeBatch();
        $registrar = User::where('email', 'registrar@test.local')->firstOrFail();
        $later = $to->academicYear->year_label;
        $same = Section::create(['academic_year_id' => $from->academic_year_id, 'department_id' => $from->department_id, 'name' => 'Grade 10-S', 'capacity' => 35]);
        $old = Section::create(['academic_year_id' => AcademicYear::create(['year_label' => '2001-2002', 'is_active' => false])->id, 'department_id' => $from->department_id, 'name' => 'Grade 10-O', 'capacity' => 35]);
        $archived = Section::create(['academic_year_id' => $to->academic_year_id, 'department_id' => $from->department_id, 'name' => 'Grade 10-Z', 'capacity' => 35]);
        $archived->forceFill(['archived_at' => now()])->save();

        $this->actingAs($registrar)->get("/registrar/promotions/{$from->id}/create")->assertOk()
            ->assertSee("Grade 9-A ({$from->academicYear->year_label})")->assertSee("Grade 10-A ({$later})")
            ->assertDontSee('Grade 10-S')->assertDontSee('Grade 10-O')->assertDontSee('Grade 10-Z')
            ->assertDontSee('data-no-later-year', false)->assertDontSee('data-no-target-class', false);
        $this->get('/registrar/promotions')->assertOk()->assertSee("Grade 9-A ({$from->academicYear->year_label}, High School)");

        // The server refuses the others too.
        foreach ([$same, $old, $archived] as $wrong) {
            $this->post("/registrar/promotions/{$from->id}", ['actions' => [
                ['student_id' => $promotee->id, 'action' => 'Promote', 'to_section_id' => $wrong->id],
                ['student_id' => $graduate->id, 'action' => 'Graduate'],
            ]])->assertSessionHasErrors(['actions.0.to_section_id' => "Promote Me: choose a class in use in a school year after {$from->academicYear->year_label}."]);
        }
        $this->assertSame(1, PromotionBatch::count());
    }

    public function test_a_batch_prepared_earlier_for_an_old_class_is_not_applied(): void
    {
        ['batch' => $batch, 'vp' => $vp, 'principal' => $principal, 'fromSection' => $from, 'promotee' => $promotee, 'graduate' => $graduate, 'promoteeEnrollment' => $enrollment] = $this->makeBatch();
        $same = Section::create(['academic_year_id' => $from->academic_year_id, 'department_id' => $from->department_id, 'name' => 'Grade 10-S', 'capacity' => 35]);
        $batch->items()->where('student_id', $promotee->id)->update(['to_section_id' => $same->id]);
        $this->actingAs($vp->user)->post("/vp_academic/approvals/promotions/{$batch->id}/approve");

        $this->actingAs($principal->user)->post("/principal/approvals/promotions/{$batch->id}/approve")
            ->assertSessionHas('warning', "Not applied: the class chosen for Promote Me isn't a class in use in a later school year. Reject the batch so the Registrar can prepare it again.");
        $this->assertSame(['VP_Approved', 'Active', 'Enrolled'], [$batch->fresh()->status, $enrollment->fresh()->status, $graduate->fresh()->enrollment_status]);
    }

    public function test_with_no_later_year_the_page_says_to_create_it_first(): void
    {
        ['fromSection' => $from, 'toSection' => $to, 'batch' => $batch] = $this->makeBatch();
        $registrar = User::where('email', 'registrar@test.local')->firstOrFail();
        $batch->items()->delete();
        $batch->delete();
        $page = fn () => $this->actingAs($registrar)->get("/registrar/promotions/{$from->id}/create")->assertOk();
        $year = $to->academicYear;

        // A later year with no classes: add them.
        $to->delete();
        $page()->assertSee('data-no-target-class', false)->assertSee("{$year->year_label} has no classes yet")->assertDontSee('data-no-later-year', false);

        // No later year. Only the Admin can create one while online registration is off.
        $year->delete();
        $page()->assertSee('Create the next school year first')->assertSee('Ask the Admin to create it on Academic Year')
            ->assertDontSee('data-no-target-class', false);
        \App\Models\SystemSetting::set(\App\Support\OnlineRegistration::SETTING, '1');
        $page()->assertSee('Create the next school year first')->assertSee(route('admissions.periods.create'), false)->assertDontSee('Ask the Admin');
    }

    public function test_a_student_held_in_an_earlier_year_can_go_into_the_current_year(): void
    {
        ['batch' => $batch, 'fromSection' => $from, 'toSection' => $to, 'promotee' => $promotee] = $this->makeBatch();
        $registrar = User::where('email', 'registrar@test.local')->firstOrFail();
        $batch->items()->where('student_id', $promotee->id)->update(['action' => 'Hold', 'to_section_id' => null]);
        $batch->update(['status' => 'Applied']);
        $from->academicYear->update(['is_active' => false]);
        $to->academicYear->update(['is_active' => true]);

        // Last year's class is still in the list, for the student it held.
        $this->actingAs($registrar)->get('/registrar/promotions')->assertOk()->assertSee(route('registrar.promotions.create', $from), false);
        $this->get("/registrar/promotions/{$from->id}/create")->assertOk()->assertSee('data-held-only', false)
            ->assertSee("Grade 10-A ({$to->academicYear->year_label})");
        $this->post("/registrar/promotions/{$from->id}", ['actions' => [['student_id' => $promotee->id, 'action' => 'Promote', 'to_section_id' => $to->id, 'override_reason' => 'x']]])
            ->assertSessionHasNoErrors();

        // Once nobody is held there, it leaves the list.
        Enrollment::where('student_id', $promotee->id)->update(['status' => 'Completed']);
        $this->get('/registrar/promotions')->assertOk()->assertDontSee(route('registrar.promotions.create', $from), false);
    }
}
