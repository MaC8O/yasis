<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\DocumentRequest;
use App\Models\Enrollment;
use App\Models\PromotionBatch;
use App\Models\Section;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * "Mark Graduated" and the Principal's approval of a promotion batch save everything or nothing:
 * a failure partway leaves every student, enrolment, document and audit entry as it was.
 */
class AllOrNothingTest extends TestCase
{
    use RefreshDatabase, SeedsCoreData;

    /** Every row the two actions can write, to compare before and after. */
    private function rows(): array
    {
        $rows = [];
        foreach (['students', 'enrollments', 'document_requests', 'promotion_batches', 'audit_logs', 'audit_chain_head'] as $table) {
            $rows[$table] = DB::table($table)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
        }

        return $rows;
    }

    public function test_mark_graduated_saves_nothing_when_the_second_draft_fails(): void
    {
        $this->seedRoles();
        $department = $this->seedDepartment();
        $registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local');
        $student = Student::create(['student_id_number' => 'G-0001', 'name' => 'Grad One', 'admission_date' => now()->subYear(), 'department_id' => $department->id, 'enrollment_status' => 'Enrolled']);
        $fail = true;
        DocumentRequest::creating(function (DocumentRequest $d) use (&$fail) {
            if ($fail && $d->type === 'Transcript') {
                throw new \RuntimeException('Failed partway (test).');
            }
        });

        $before = $this->rows();
        $this->actingAs($registrar->user)->post("/registrar/students/{$student->id}/graduate", ['last_day' => today()->toDateString()])->assertStatus(500);
        $this->assertSame($before, $this->rows());

        $fail = false;
        $this->post("/registrar/students/{$student->id}/graduate", ['last_day' => today()->toDateString()])->assertSessionHas('status');
        $this->assertSame('Graduated', $student->fresh()->enrollment_status);
        $this->assertSame(['Completion Certificate', 'Transcript'], DocumentRequest::where('student_id', $student->id)->orderBy('id')->pluck('type')->all());
        $this->assertSame(1, AuditLog::where('action', 'Processed graduation/exit')->count());
    }

    public function test_a_promotion_batch_saves_nothing_when_one_student_fails(): void
    {
        $this->seedRoles();
        $department = $this->seedDepartment();
        $term = $this->seedAcademicCalendar();
        $registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local');
        $principal = $this->makeStaff('principal', 'Principal', 'principal@test.local');
        $from = Section::create(['academic_year_id' => $term->academic_year_id, 'department_id' => $department->id, 'name' => 'Grade 9-A', 'capacity' => 35]);
        $next = \App\Models\AcademicYear::create(['year_label' => (now()->year + 1).'-'.(now()->year + 2), 'is_active' => false]);
        $to = Section::create(['academic_year_id' => $next->id, 'department_id' => $department->id, 'name' => 'Grade 10-A', 'capacity' => 35]);
        $batch = PromotionBatch::create(['from_section_id' => $from->id, 'prepared_by' => $registrar->id, 'status' => 'VP_Approved']);
        $students = [];
        foreach (['Graduate', 'Promote', 'Promote'] as $i => $action) {
            $students[$i] = Student::create(['student_id_number' => "B-000{$i}", 'name' => "Batch {$i}", 'admission_date' => now()->subYear(), 'department_id' => $department->id, 'enrollment_status' => 'Enrolled']);
            Enrollment::create(['student_id' => $students[$i]->id, 'section_id' => $from->id, 'status' => 'Active']);
            $batch->items()->create(['student_id' => $students[$i]->id, 'action' => $action, 'to_section_id' => $action === 'Promote' ? $to->id : null]);
        }
        // The last student fails, after one has graduated and one has been promoted.
        $fail = true;
        Enrollment::creating(function (Enrollment $e) use (&$fail, $students) {
            if ($fail && $e->student_id === $students[2]->id) {
                throw new \RuntimeException('Failed partway (test).');
            }
        });

        $before = $this->rows();
        $this->actingAs($principal->user)->post("/principal/approvals/promotions/{$batch->id}/approve")->assertStatus(500);
        $this->assertSame($before, $this->rows());
        $this->assertSame('VP_Approved', $batch->fresh()->status);

        // Nothing is half done, so the same approval works once the cause is gone, and only once.
        $fail = false;
        $this->post("/principal/approvals/promotions/{$batch->id}/approve")->assertSessionHas('status');
        $this->assertSame('Applied', $batch->fresh()->status);
        $this->assertSame('Graduated', $students[0]->fresh()->enrollment_status);
        $this->assertSame(2, Enrollment::where('section_id', $to->id)->where('status', 'Active')->count());
        $this->assertSame(3, Enrollment::where('section_id', $from->id)->where('status', 'Completed')->count());
        $this->post("/principal/approvals/promotions/{$batch->id}/approve")->assertSessionHas('warning', fn ($w) => str_contains($w, 'already approved and applied'));
        $this->assertSame(1, AuditLog::where('action', 'Principal co-approved and applied promotion batch')->count());
    }
}
