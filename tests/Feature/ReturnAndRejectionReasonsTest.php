<?php

namespace Tests\Feature;

use App\Mail\LeaveDecisionMail;
use App\Models\AuditLog;
use App\Models\DocumentRequest;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Student;
use App\Support\LeaveYear;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Usability review LEAD-4 and HR-2 (owner's decision, 11 December 2026): an optional reason when
 * the Principal returns a transcript (the promotion batch is in PromotionTwoKeyApprovalTest) and
 * when HR rejects a leave request. The person affected sees it, and it is in the audit entry.
 */
class ReturnAndRejectionReasonsTest extends TestCase
{
    use RefreshDatabase, SeedsCoreData;

    public function test_the_principal_returns_a_transcript_with_or_without_a_reason(): void
    {
        $this->seedRoles();
        $department = $this->seedDepartment();
        $this->seedAcademicCalendar();
        $registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local');
        $principal = $this->makeStaff('principal', 'Principal', 'principal@test.local');
        $student = Student::create(['student_id_number' => 'T-0001', 'name' => 'Invented Transcript Student', 'admission_date' => now()->subYear(), 'department_id' => $department->id, 'enrollment_status' => 'Enrolled']);
        $doc = fn () => DocumentRequest::create(['student_id' => $student->id, 'type' => 'Transcript', 'status' => 'Approved', 'prepared_by' => $registrar->id]);

        $first = $doc();
        $this->actingAs($principal->user)->get('/principal/approvals')->assertOk()
            ->assertSee('data-reason-fold', false)->assertSee('Reason (optional, shown to the Registrar)');

        // Too long is refused and changes nothing.
        $this->post("/principal/approvals/transcripts/{$first->id}/reject", ['reason' => str_repeat('x', 501)])->assertSessionHasErrors('reason');
        $this->assertSame('Approved', $first->fresh()->status);

        $this->post("/principal/approvals/transcripts/{$first->id}/reject", ['reason' => '  The Term 2 marks are not frozen yet (invented).  '])
            ->assertSessionHas('status', 'Transcript returned to Registrar.');
        $this->assertSame(['Returned', 'The Term 2 marks are not frozen yet (invented).'], [$first->fresh()->status, $first->fresh()->return_reason]);
        $this->assertSame('The Term 2 marks are not frozen yet (invented).',
            AuditLog::where('action', 'Principal returned transcript to Registrar')->where('entity_id', $first->id)->sole()->details['reason']);

        // Without a reason: as before.
        $second = $doc();
        $this->post("/principal/approvals/transcripts/{$second->id}/reject", ['reason' => ' '])->assertSessionHasNoErrors();
        $this->assertSame(['Returned', null], [$second->fresh()->status, $second->fresh()->return_reason]);
        $this->assertNull(AuditLog::where('action', 'Principal returned transcript to Registrar')->where('entity_id', $second->id)->sole()->details);

        // The Registrar sees the reason beside the returned transcript.
        $page = $this->actingAs($registrar->user)->get('/registrar/documents')->assertOk()
            ->assertSee("Principal's reason:", false)->assertSee('The Term 2 marks are not frozen yet (invented).')->getContent();
        $this->assertSame(1, substr_count($page, 'data-return-reason'));
    }

    public function test_hr_rejects_leave_with_or_without_a_reason(): void
    {
        $this->travelTo('2026-10-05 09:00:00'); // both requests in one leave year: from 24 December they weren't
        $this->seedRoles();
        $this->seedLeaveTypes();
        $teacher = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local');
        $hr = $this->makeStaff('hr_office', 'HR_Office', 'hr@test.local');
        $personal = LeaveType::where('name', 'Personal')->firstOrFail();
        LeaveBalance::create(['staff_id' => $teacher->id, 'leave_type_id' => $personal->id, 'year' => LeaveYear::of(today()->addDays(5)), 'allocated' => 10, 'pending' => 0, 'used' => 0]);
        $request = function (int $from) use ($teacher, $personal) {
            $this->actingAs($teacher->user)->post('/teacher/leave', ['leave_type_id' => $personal->id,
                'from_date' => today()->addDays($from)->toDateString(), 'to_date' => today()->addDays($from)->toDateString()])->assertSessionHasNoErrors();

            return LeaveRequest::where('staff_id', $teacher->id)->latest('id')->firstOrFail();
        };

        $first = $request(5);
        $this->actingAs($hr->user)->get('/hr_office/leave')->assertOk()
            ->assertSee('data-reason-fold', false)->assertSee('Reason (optional, shown to Teacher Test User)');
        $this->post("/hr_office/leave/{$first->id}/reject", ['reason' => str_repeat('x', 501)])->assertSessionHasErrors('reason');
        $this->assertSame('Pending', $first->fresh()->status);

        $this->post("/hr_office/leave/{$first->id}/reject", ['reason' => 'Two teachers of the department are already away that day (invented).'])
            ->assertSessionHas('status', 'Leave request rejected.');
        $first = $first->fresh();
        $this->assertSame(['Rejected', 'Two teachers of the department are already away that day (invented).'], [$first->status, $first->rejection_reason]);
        $this->assertSame($first->rejection_reason, AuditLog::where('action', 'Rejected leave request')->where('entity_id', $first->id)->sole()->details['reason']);
        $this->assertSame(0, LeaveBalance::where('staff_id', $teacher->id)->sole()->pending, 'the reservation is still released');

        $second = $request(8);
        $this->actingAs($hr->user)->post("/hr_office/leave/{$second->id}/reject")->assertSessionHasNoErrors();
        $this->assertNull($second->fresh()->rejection_reason);
        $this->assertNull(AuditLog::where('action', 'Rejected leave request')->where('entity_id', $second->id)->sole()->details);

        // The teacher sees it on their leave page, HR on the Rejected tab, and it is in the e-mail.
        $page = $this->actingAs($teacher->user)->get('/teacher/leave')->assertOk()
            ->assertSee("HR's reason:", false)->assertSee('Two teachers of the department are already away that day (invented).')->getContent();
        $this->assertSame(1, substr_count($page, 'data-rejection-reason'));
        $this->actingAs($hr->user)->get('/hr_office/leave?tab=Rejected')->assertOk()
            ->assertSee('Why it was rejected:')->assertSee('Two teachers of the department are already away that day (invented).');
        $first->load(['staff.user', 'leaveType', 'decidedBy.user']);
        $this->assertStringContainsString('Reason: Two teachers of the department are already away that day (invented).', (new LeaveDecisionMail($first))->render());
        $second->refresh()->load(['staff.user', 'leaveType', 'decidedBy.user']);
        $this->assertStringNotContainsString('Reason:', (new LeaveDecisionMail($second))->render());

        // Staff without a login can't see it: HR is told to pass it on.
        $driver = $this->makeStaff('teacher', 'Teacher', 'driver@test.local');
        $driver->user->update(['name' => 'Invented Driver']);
        $driver->user->syncRoles([]);
        LeaveRequest::create(['staff_id' => $driver->id, 'leave_type_id' => $personal->id, 'from_date' => today()->addDays(9), 'to_date' => today()->addDays(9),
            'days' => 1, 'status' => 'Pending', 'submitted_by' => $hr->id]);
        $this->actingAs($hr->user)->get('/hr_office/leave')->assertOk()
            ->assertSee('Reason (optional, kept with the request; Invented Driver has no login, so tell them yourself)');
    }
}
