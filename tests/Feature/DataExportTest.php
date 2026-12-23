<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\PromotionBatch;
use App\Models\ReportCardComment;
use App\Models\Section;
use App\Models\Student;
use App\Models\SystemSetting;
use App\Models\Term;
use App\Models\TermReopening;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;
use ZipArchive;

class DataExportTest extends TestCase
{
    use BuildsResults, RefreshDatabase, SeedsCoreData;

    private User $admin;

    private Section $section;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedYearWithTerms();
        $this->admin = $this->makeStaff('admin', 'Admin', 'admin@test.local')->user;
        $this->section = $this->levelSection('Grade 2-A', '2');
        $this->student = $this->pupil('Export Pupil', $this->section);
    }

    /** @return array<string, string> file name => contents */
    private function export(): array
    {
        $response = $this->actingAs($this->admin)->post('/admin/export-snapshot', ['current_password' => 'password'])->assertOk()->assertDownload();
        $this->assertStringContainsString('isms-snapshot-', $response->headers->get('content-disposition'));
        $zip = new ZipArchive;
        $zip->open($response->baseResponse->getFile()->getPathname());
        $files = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $files[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
        }
        $zip->close();

        return $files;
    }

    public function test_the_admin_downloads_it_with_their_password_and_the_audit_says_what_was_in_it(): void
    {
        $files = $this->export();
        $this->assertArrayHasKey('students.csv', $files);
        $this->assertStringContainsString('Left out', $files['README.txt']);
        $log = AuditLog::where('action', 'Generated data export snapshot')->sole();
        $this->assertSame($this->admin->id, $log->user_id);
        $this->assertSame(1, $log->details['rows']['students']);
        $this->assertSame(count($files) - 1, count($log->details['rows']));
        $this->assertNotEmpty($log->details['left_out']);
        $this->actingAs($this->admin)->get('/admin/audit-logs')->assertOk()->assertSee('Generated data export snapshot');
    }

    public function test_it_needs_the_admins_own_password_and_the_error_shows_on_its_own_form(): void
    {
        $this->actingAs($this->admin)->from('/admin/backup');
        $this->post('/admin/export-snapshot')->assertSessionHasErrors('current_password');
        $this->post('/admin/export-snapshot', ['_form' => 'export', 'current_password' => 'Wrong-guess-1'])->assertRedirect('/admin/backup')->assertSessionHasErrors('current_password');
        $html = $this->get('/admin/backup')->assertOk()->assertSee('Left out')->getContent();
        $under = fn (string $id) => substr($html, strpos($html, "<div id=\"{$id}-errors\">"), 300);
        $this->assertStringContainsString('That is not your password.', $under('export-password'));
        $this->assertStringNotContainsString('That is not your password.', $under('erasure-password'));
        $this->assertSame(0, AuditLog::where('action', 'Generated data export snapshot')->count());
        $this->assertNull(SystemSetting::get('last_export_at'));
        $this->get('/admin/export-snapshot')->assertStatus(405);
    }

    public function test_non_admins_cannot_download_it(): void
    {
        $teacher = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local');
        $this->actingAs($teacher->user)->post('/admin/export-snapshot', ['current_password' => 'password'])->assertForbidden();
    }

    public function test_religion_fees_reasons_and_remarks_are_left_out(): void
    {
        $this->student->update(['religious_background' => 'Zz-Religion', 'ethnicity' => 'Zz-Ethnicity', 'nrc_number' => '12/ZZZ(N)987654', 'blood_type' => 'AB-', 'baptism_date' => '2011-11-11']);
        $files = $this->export();

        $this->assertArrayNotHasKey('import_batches.csv', $files);
        $this->assertArrayNotHasKey('imported_fee_records.csv', $files);
        $header = fn (string $table) => str_getcsv(strtok($files["{$table}.csv"], "\n"));
        foreach (['students' => ['religious_background', 'ethnicity', 'nrc_number', 'blood_type', 'baptism_date'], 'absence_notices' => ['reason'], 'leave_requests' => ['reason'],
            'attendance_records' => ['remark'], 'staff_attendance' => ['remark'], 'report_card_comments' => ['pending_comment']] as $table => $columns) {
            $this->assertSame([], array_values(array_intersect($columns, $header($table))), $table);
        }
        foreach (['Zz-Religion', 'Zz-Ethnicity', '987654', '2011-11-11'] as $private) {
            $this->assertStringNotContainsString($private, implode("\n", $files));
        }
    }

    public function test_only_released_scores_and_comments_are_in_it(): void
    {
        foreach ([61.25, 73.25] as $i => $mark) {
            $this->setMark($this->student, $this->section, 'MATH', $this->terms[$i], $mark);
            ReportCardComment::create(['student_id' => $this->student->id, 'term_id' => $this->terms[$i]->id, 'staff_id' => $this->markTeacherId,
                'comment' => "Zz comment {$i}", 'pending_comment' => "Zz pending {$i}"]);
        }
        $this->terms[0]->update(['results_released' => true]);
        $this->terms[1]->update(['is_locked' => true]);

        $files = $this->export();
        $this->assertStringContainsString('61.25', $files['grades.csv']);
        $this->assertStringNotContainsString('73.25', $files['grades.csv']);
        $this->assertStringContainsString('Zz comment 0', $files['report_card_comments.csv']);
        foreach (['Zz comment 1', 'Zz pending'] as $text) {
            $this->assertStringNotContainsString($text, implode("\n", $files));
        }
        $this->assertSame(1, AuditLog::where('action', 'Generated data export snapshot')->sole()->details['rows']['grades']);

        // A released class reopened for corrections: its marks wait until they are published again.
        $reopening = TermReopening::create(['term_id' => $this->terms[0]->id, 'reason' => 'x', 'status' => TermReopening::APPROVED, 'requested_by' => $this->admin->id, 'requested_at' => now()]);
        $reopening->sections()->create(['section_id' => $this->section->id]);
        $this->assertStringNotContainsString('61.25', $this->export()['grades.csv']);
        DB::table('term_reopenings')->update(['status' => TermReopening::CLOSED]);
        $this->assertStringContainsString('61.25', $this->export()['grades.csv']);
    }

    /** @return list<array<string, string>> a CSV file's rows */
    private function rows(array $files, string $table): array
    {
        $lines = array_map(fn ($l) => str_getcsv($l), explode("\n", trim($files["{$table}.csv"])));
        $header = array_shift($lines);

        return array_map(fn ($l) => array_combine($header, $l), $lines);
    }

    public function test_a_years_outcome_is_left_out_until_every_term_of_it_is_released(): void
    {
        $promoted = $this->student;
        $retained = $this->pupil('Retained Pupil', $this->section);
        $withdrawn = $this->pupil('Withdrawn Pupil', $this->section, 'Withdrawn');
        $twelve = $this->levelSection('Grade 12-A', '12');
        [$graduate, $classmate] = [$this->pupil('Graduate Pupil', $twelve), $this->pupil('Twelve Classmate', $twelve)];
        $undecided = $this->pupil('Undecided Pupil', $this->levelSection('Grade 5-A', '5'));

        // Next year, with a class for the promoted student and a new student, attendance and a released term.
        $next = AcademicYear::create(['year_label' => '2027-2028', 'is_active' => false]);
        $term = Term::create(['academic_year_id' => $next->id, 'name' => 'First', 'sequence' => 1, 'start_date' => '2027-06-01', 'end_date' => '2027-08-01', 'results_released' => true]);
        $three = Section::create(['academic_year_id' => $next->id, 'department_id' => $this->resultsDepartment->id, 'name' => 'Grade 3-A', 'capacity' => 30]);
        $new = $this->pupil('New Pupil', $three);

        $principal = $this->makeStaff('principal', 'Principal', 'principal@test.local');
        foreach ([[$this->section, [[$promoted, 'Promote', $three->id], [$retained, 'Retain', null]]], [$twelve, [[$graduate, 'Graduate', null], [$classmate, 'Retain', null]]]] as [$from, $items]) {
            $batch = PromotionBatch::create(['from_section_id' => $from->id, 'prepared_by' => $principal->id, 'status' => 'VP_Approved']);
            foreach ($items as [$student, $action, $to]) {
                $batch->items()->create(['student_id' => $student->id, 'action' => $action, 'to_section_id' => $to]);
            }
            $this->actingAs($principal->user)->post(route('principal.approvals.promotions.approve', $batch))->assertSessionHas('status', 'Promotion batch approved and applied.');
        }
        $this->actingAs($this->makeStaff('registrar', 'Registrar', 'registrar@test.local')->user)->post(route('registrar.students.graduate', $graduate))->assertSessionHas('status');
        $this->setMark($promoted, $three, 'MATH', $term, 88.25);
        $this->setMark($new, $three, 'MATH', $term, 77.25);
        foreach ([$promoted, $new] as $student) {
            AttendanceRecord::create(['student_id' => $student->id, 'section_id' => $three->id, 'term_id' => $term->id, 'attendance_date' => '2027-06-02', 'status' => 'Present', 'recorded_by' => $this->markTeacherId]);
        }

        // Every term but one is released.
        foreach ([0, 1, 3] as $i) {
            $this->terms[$i]->update(['results_released' => true]);
        }
        $files = $this->export();
        $this->assertSame([], $this->rows($files, 'promotion_batches'));
        $this->assertSame([], $this->rows($files, 'promotion_batch_items'));
        $enrollments = collect($this->rows($files, 'enrollments'));
        $this->assertSame([(string) $new->id], $enrollments->where('section_id', $three->id)->pluck('student_id')->all());
        // The same for promoted, retained, graduated and their classmates; Withdrawn and undecided classes stay.
        $status = $enrollments->pluck('status', 'student_id');
        foreach ([$promoted, $retained, $graduate, $classmate] as $student) {
            $this->assertSame('', $status[$student->id], $student->name);
        }
        $this->assertSame(['Withdrawn', 'Active'], [$status[$withdrawn->id], $status[$undecided->id]]);
        $status = collect($this->rows($files, 'students'))->pluck('enrollment_status', 'id');
        $this->assertSame(['', '', 'Enrolled', 'Enrolled'], [$status[$graduate->id], $status[$classmate->id], $status[$undecided->id], $status[$new->id]]);
        $this->assertSame([], $this->rows($files, 'document_requests'));
        $this->assertStringNotContainsString('Processed graduation/exit', $files['audit_logs.csv']);
        $this->assertStringNotContainsString('Graduated', implode("\n", $files));
        $this->assertStringNotContainsString('88.25', $files['grades.csv']);
        $this->assertStringContainsString('77.25', $files['grades.csv']);
        $sections = collect($this->rows($files, 'attendance_records'))->pluck('section_id', 'student_id');
        $this->assertSame(['', (string) $three->id], [$sections[$promoted->id], $sections[$new->id]]);
        $log = AuditLog::where('action', 'Generated data export snapshot')->sole();
        $this->assertSame([0, 0], [$log->details['rows']['promotion_batches'], $log->details['rows']['promotion_batch_items']]);

        // With the last term released, everything is there.
        $this->terms[2]->update(['results_released' => true]);
        $files = $this->export();
        $this->assertCount(2, $this->rows($files, 'promotion_batches'));
        $this->assertSame(['Promote', 'Retain', 'Graduate', 'Retain'], array_column($this->rows($files, 'promotion_batch_items'), 'action'));
        $this->assertSame(['Completed', 'Active'], collect($this->rows($files, 'enrollments'))->where('student_id', $promoted->id)->pluck('status')->values()->all());
        $this->assertSame('Graduated', collect($this->rows($files, 'students'))->firstWhere('id', $graduate->id)['enrollment_status']);
        $this->assertCount(2, $this->rows($files, 'document_requests'));
        $this->assertStringContainsString('Processed graduation/exit', $files['audit_logs.csv']);
        $this->assertStringContainsString('88.25', $files['grades.csv']);
        $this->assertSame((string) $three->id, collect($this->rows($files, 'attendance_records'))->firstWhere('student_id', $promoted->id)['section_id']);
    }
}
