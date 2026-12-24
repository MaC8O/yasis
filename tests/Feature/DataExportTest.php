<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\BehaviorLedgerEntry;
use App\Models\BehaviorReport;
use App\Models\DocumentRequest;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\PromotionBatch;
use App\Models\ReportCardComment;
use App\Models\Section;
use App\Models\Student;
use App\Models\SystemSetting;
use App\Models\Term;
use App\Models\TermReopening;
use App\Models\User;
use App\Services\AuditService;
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
        foreach (['Until every term of a school year is released', 'Promotion and graduation decisions', 'Blank for the whole class', "accounts' status and last sign-in",
            'Which student or account an audit entry is about', 'Why: these would show who passed before the Principal releases the results.'] as $text) {
            $this->assertStringContainsString($text, $files['README.txt']);
        }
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

    /** Two decided classes and an undecided one in a year with one unreleased term, and a next year. */
    private function decidedYear(): array
    {
        $twelve = $this->levelSection('Grade 12-A', '12');
        $s = ['promoted' => $this->student, 'retained' => $this->pupil('Retained Pupil', $this->section), 'withdrawn' => $this->pupil('Withdrawn Pupil', $this->section, 'Withdrawn'),
            'graduate' => $this->pupil('Graduate Pupil', $twelve), 'classmate' => $this->pupil('Twelve Classmate', $twelve),
            'undecided' => $this->pupil('Undecided Pupil', $this->levelSection('Grade 5-A', '5'))];
        $next = AcademicYear::create(['year_label' => '2027-2028', 'is_active' => false]);
        $term = Term::create(['academic_year_id' => $next->id, 'name' => 'First', 'sequence' => 1, 'start_date' => '2027-08-01', 'end_date' => '2027-10-01', 'results_released' => true]);
        $three = Section::create(['academic_year_id' => $next->id, 'department_id' => $this->resultsDepartment->id, 'name' => 'Grade 3-A', 'capacity' => 30]);
        $s['new'] = $this->pupil('New Pupil', $three);
        foreach ($s as $key => $student) {
            $user = User::create(['name' => $key, 'email' => "{$key}@test.local", 'password' => 'x', 'status' => 'Active']);
            $student->update(['user_id' => $user->id]);
        }

        $principal = $this->makeStaff('principal', 'Principal', 'principal@test.local');
        $registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local')->user;
        foreach ([[$this->section, [['promoted', 'Promote', $three->id], ['retained', 'Retain', null]]], [$twelve, [['graduate', 'Graduate', null], ['classmate', 'Retain', null]]]] as [$from, $items]) {
            $batch = PromotionBatch::create(['from_section_id' => $from->id, 'prepared_by' => $principal->id, 'status' => 'VP_Approved']);
            foreach ($items as [$key, $action, $to]) {
                $batch->items()->create(['student_id' => $s[$key]->id, 'action' => $action, 'to_section_id' => $to]);
            }
            $this->actingAs($principal->user)->post(route('principal.approvals.promotions.approve', $batch))->assertSessionHas('status', 'Promotion batch approved and applied.');
        }
        // The Registrar's own graduation too, for its drafts and audit entry (it takes only an Enrolled student).
        $s['graduate']->fresh()->update(['enrollment_status' => 'Enrolled']);
        $this->actingAs($registrar)->post(route('registrar.students.graduate', $s['graduate']), ['last_day' => today()->toDateString()])->assertSessionHas('status');
        $this->get(route('registrar.students.show', $s['graduate']))->assertOk();

        // The promoted student and a new one in next year's class.
        foreach (['promoted' => 88.25, 'new' => 77.25] as $key => $mark) {
            $id = $s[$key]->id;
            $this->setMark($s[$key], $three, 'MATH', $term, $mark);
            AttendanceRecord::create(['student_id' => $id, 'section_id' => $three->id, 'term_id' => $term->id, 'attendance_date' => '2027-08-02', 'status' => 'Present', 'recorded_by' => $this->markTeacherId]);
            ReportCardComment::create(['student_id' => $id, 'term_id' => $term->id, 'staff_id' => $this->markTeacherId, 'comment' => "Zz {$key} comment"]);
            $guardian = Guardian::create(['relationship' => 'Mother']);
            DB::table('absence_notices')->insert(['student_id' => $id, 'guardian_id' => $guardian->id, 'from_date' => '2027-09-20', 'to_date' => '2027-09-20', 'reason' => 'x', 'status' => 'Submitted']);
            $report = BehaviorReport::create(['student_id' => $id, 'academic_year_id' => $next->id, 'reported_by' => $this->makeStaff('teacher', 'Teacher', "{$key}.teacher@test.local")->id, 'source' => 'Teacher',
                'incident_date' => '2027-08-03', 'behavior_category_id' => DB::table('behavior_categories')->min('id'), 'description' => "Zz {$key} report", 'status' => 'Submitted']);
            $entry = DB::table('behavior_ledger_entries')->insertGetId(['student_id' => $id, 'academic_year_id' => $next->id, 'type' => BehaviorLedgerEntry::DEDUCTION, 'points_requested' => 1, 'points_applied' => 1,
                'reason' => "Zz {$key} entry", 'behavior_report_id' => $report->id, 'score_before' => 2, 'score_after' => 1, 'actor_id' => $principal->id, 'created_at' => now()]);
            $flag = DB::table('behavior_flags')->insertGetId(['student_id' => $id, 'academic_year_id' => $next->id, 'stage' => 'Warning', 'threshold_at_open' => 1, 'score_at_open' => 1, 'opened_by_entry_id' => $entry, 'opened_at' => now()]);
            $case = DB::table('behavior_cases')->insertGetId(['student_id' => $id, 'academic_year_id' => $next->id, 'opened_by_flag_id' => $flag, 'status' => 'Open', 'round' => 1, 'created_at' => now()]);
            DB::table('behavior_case_decisions')->insert(['behavior_case_id' => $case, 'round' => 1, 'role' => 'VP', 'decision' => 'Monitor', 'reason' => "Zz {$key} decision", 'decided_by' => $principal->id, 'decided_at' => now()]);
            DB::table('student_exit_requests')->insert(['student_id' => $id, 'source_type' => 'BehaviorCase', 'source_id' => $case, 'reason' => "Zz {$key} exit", 'status' => 'Pending', 'created_at' => now()]);
            DB::table('behavior_report_versions')->insert(['behavior_report_id' => $report->id, 'version' => 1, 'incident_date' => '2027-08-03', 'behavior_category_id' => $report->behavior_category_id,
                'description' => "Zz {$key} version", 'is_office_referral' => 0, 'recorded_by' => $report->reported_by, 'recorded_at' => now()]);
        }
        foreach ([0, 1, 3] as $i) {
            $this->terms[$i]->update(['results_released' => true]);
        }

        return [$s, $three, $next];
    }

    public function test_a_years_outcome_is_left_out_until_every_term_of_it_is_released(): void
    {
        [$s, $three] = $this->decidedYear();
        $files = $this->export();
        $all = implode("\n", $files);
        $new = (string) $s['new']->id;

        $this->assertSame([], $this->rows($files, 'promotion_batches'));
        $this->assertSame([], $this->rows($files, 'promotion_batch_items'));
        $this->assertSame([], $this->rows($files, 'document_requests'));
        // Nothing of next year but the new student's.
        $this->assertSame([$new], collect($this->rows($files, 'enrollments'))->where('section_id', $three->id)->pluck('student_id')->all());
        foreach (['attendance_records', 'report_card_comments', 'absence_notices', 'behavior_reports', 'behavior_ledger_entries', 'behavior_flags', 'behavior_cases', 'student_exit_requests'] as $table) {
            $this->assertSame([$new], array_column($this->rows($files, $table), 'student_id'), $table);
        }
        foreach (['88.25', 'Zz promoted', 'Graduated', 'Completed'] as $text) {
            $this->assertStringNotContainsString($text, $all);
        }
        $this->assertStringContainsString('77.25', $files['grades.csv']);
        $this->assertStringContainsString('Zz new version', $files['behavior_report_versions.csv']);
        $this->assertStringContainsString('Zz new decision', $files['behavior_case_decisions.csv']);

        // The statuses are blank for the whole class; Withdrawn and an undecided class stay.
        $enrolled = collect($this->rows($files, 'enrollments'))->pluck('status', 'student_id');
        $students = collect($this->rows($files, 'students'))->keyBy('id');
        $users = collect($this->rows($files, 'users'))->pluck('status', 'id');
        foreach (['promoted', 'retained', 'graduate', 'classmate'] as $key) {
            $this->assertSame(['', '', '', ''], [$enrolled[$s[$key]->id], $students[$s[$key]->id]['enrollment_status'], $students[$s[$key]->id]['department_id'], $users[$s[$key]->user_id]], $key);
        }
        foreach (['undecided', 'new'] as $key) {
            $this->assertSame(['Active', 'Enrolled', 'Active'], [$enrolled[$s[$key]->id], $students[$s[$key]->id]['enrollment_status'], $users[$s[$key]->user_id]], $key);
        }
        $this->assertSame('Withdrawn', $enrolled[$s['withdrawn']->id]);

        // The audit entries stay, without saying which student; no id is missing.
        $audit = collect($this->rows($files, 'audit_logs'));
        $this->assertSame([''], $audit->where('action', 'Processed graduation/exit')->pluck('entity_id')->all());
        $this->assertSame([''], $audit->where('action', 'Viewed student record')->pluck('entity_id')->unique()->all());
        $this->assertSame(range(1, $audit->count()), $audit->pluck('id')->map(fn ($id) => $id - $audit->first()['id'] + 1)->all());

        // With the last term released, everything is there.
        $this->terms[2]->update(['results_released' => true]);
        $files = $this->export();
        $this->assertCount(2, $this->rows($files, 'promotion_batches'));
        $this->assertSame(['Promote', 'Retain', 'Graduate', 'Retain'], array_column($this->rows($files, 'promotion_batch_items'), 'action'));
        $this->assertSame(['Completed', 'Active'], collect($this->rows($files, 'enrollments'))->where('student_id', $s['promoted']->id)->pluck('status')->values()->all());
        $this->assertSame('Graduated', collect($this->rows($files, 'students'))->firstWhere('id', $s['graduate']->id)['enrollment_status']);
        $this->assertSame((string) $s['graduate']->id, collect($this->rows($files, 'audit_logs'))->firstWhere('action', 'Processed graduation/exit')['entity_id']);
        $this->assertCount(2, $this->rows($files, 'document_requests'));
        foreach (['attendance_records', 'report_card_comments', 'absence_notices', 'behavior_reports', 'behavior_report_versions', 'behavior_cases', 'behavior_case_decisions', 'student_exit_requests'] as $table) {
            $this->assertCount(2, $this->rows($files, $table), $table);
        }
        $this->assertStringContainsString('88.25', $files['grades.csv']);
    }

    public function test_after_the_year_switch_account_statuses_do_not_show_who_has_a_new_class(): void
    {
        [$s, , $next] = $this->decidedYear();
        $this->year->update(['is_active' => false]);
        $next->update(['is_active' => true]);
        $s['undecided']->user->update(['status' => 'Inactive']);
        // The promoted student's parents: one is only a guardian, one is also a teacher.
        $parent = User::create(['name' => 'Parent', 'email' => 'parent@test.local', 'password' => 'x', 'status' => 'Active']);
        $teacher = $this->makeStaff('teacher', 'Teacher', 'parent.teacher@test.local')->user;
        foreach ([$parent, $teacher] as $user) {
            Guardian::create(['relationship' => 'Mother', 'user_id' => $user->id])->students()->attach($s['promoted']->id, ['is_primary' => false]);
        }
        $blank = [$s['undecided']->user, $s['promoted']->user, $parent];
        $kept = [$s['new']->user, $teacher];
        foreach ([...$blank, ...$kept] as $user) {
            $user->forceFill(['last_login_at' => now()])->save();
            app(AuditService::class)->log($user, 'Logged in', 'User', $user->id);
        }

        $files = $this->export();
        $users = collect($this->rows($files, 'users'))->keyBy('id');
        $signIns = collect($this->rows($files, 'audit_logs'))->where('action', 'Logged in');
        foreach ($blank as $user) {
            $this->assertSame(['', ''], [$users[$user->id]['status'], $users[$user->id]['last_login_at']], $user->name);
        }
        foreach ($kept as $user) {
            $this->assertSame('Active', $users[$user->id]['status'], $user->name);
            $this->assertNotSame('', $users[$user->id]['last_login_at'], $user->name);
        }
        $this->assertCount(5, $signIns);
        $ids = array_map(fn ($u) => (string) $u->id, $kept);
        foreach (['user_id', 'entity_id'] as $column) {
            $this->assertEqualsCanonicalizing(['', '', '', ...$ids], $signIns->pluck($column)->all(), $column);
        }
    }

    public function test_a_promotion_into_a_class_of_the_same_year_is_left_out_too(): void
    {
        $target = $this->levelSection('Grade 3-B', '3');
        $batch = PromotionBatch::create(['from_section_id' => $this->section->id, 'prepared_by' => $this->makeStaff('registrar', 'Registrar')->id, 'status' => 'Applied']);
        $batch->items()->create(['student_id' => $this->student->id, 'action' => 'Promote', 'to_section_id' => $target->id]);
        Enrollment::create(['student_id' => $this->student->id, 'section_id' => $target->id, 'status' => 'Active']);
        $this->assertSame([(string) $this->section->id], collect($this->rows($this->export(), 'enrollments'))->where('student_id', $this->student->id)->pluck('section_id')->all());
    }

    public function test_documents_made_before_the_unreleased_year_stay(): void
    {
        $old = AcademicYear::create(['year_label' => '2025-2026', 'is_active' => false]);
        Term::create(['academic_year_id' => $old->id, 'name' => 'First', 'sequence' => 1, 'start_date' => '2025-06-01', 'end_date' => '2025-08-01', 'results_released' => true]);
        $section = Section::create(['academic_year_id' => $old->id, 'department_id' => $this->resultsDepartment->id, 'name' => 'Grade 1-A', 'capacity' => 30]);
        $staff = $this->makeStaff('registrar', 'Registrar')->id;
        $document = function (string $type, $made) use ($staff) {
            $doc = DocumentRequest::create(['student_id' => $this->student->id, 'type' => $type, 'status' => 'Draft', 'prepared_by' => $staff]);
            $doc->forceFill(['created_at' => $made])->save();

            return $doc->id;
        };
        $before = $document('Transcript', $this->terms[0]->start_date->copy()->subDay());
        $document('Transcript', now());
        $statements = [];
        foreach ([[$old, $section], [$this->year, $this->section]] as [$year, $class]) {
            $statements[] = $id = $document(DocumentRequest::STATEMENT_OF_MARKS, now());
            DB::table('statements_of_marks')->insert(['document_request_id' => $id, 'academic_year_id' => $year->id, 'section_id' => $class->id, 'grade_level_id' => $this->section->grade_level_id,
                'layout' => 'x', 'examination_date' => 'x', 'issue_date' => '2026-08-01']);
        }
        $this->assertSame([(string) $before, (string) $statements[0]], array_column($this->rows($this->export(), 'document_requests'), 'id'));
    }
}
