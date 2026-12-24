<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use App\Models\TermReopening;
use App\Services\AuditService;
use App\Services\OwnPasswordCheck;
use App\Services\UnreleasedOutcomes;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use ZipArchive;

/**
 * §3.6 Administration: infrastructure backups are automated; the Admin portal exposes
 * backup status plus this on-demand data export/snapshot — a ZIP of CSVs of the core
 * tables, suitable for an offline review. It is not a backup: no restore reads it (docs/operations-manual.md).
 *
 * It asks for the Admin's own password, and the audit entry lists each file with its rows. LEFT_OUT is
 * never in it (privacy PR, December 2026).
 */
class DataExportController extends Controller
{
    /** What the export leaves out, as the page, the README and the audit entry say it. */
    public const LEFT_OUT = [
        'Passwords and tokens',
        "Students' religion, ethnicity, NRC, blood type and baptism date",
        'Fees',
        'Scores and report card comments of terms not released, and corrections not published yet',
        "Promotion decisions, graduation and later school years of a student, until every term of their year is released (their class's statuses are blank meanwhile)",
        'Reasons in absence notices and leave requests, and remarks in attendance records',
    ];

    /** For the README: what waits for a year's results (UnreleasedOutcomes), and why. */
    public const UNTIL_RELEASED = <<<'TXT'
        Until every term of a school year is released

        Left out:
        - Promotion and graduation decisions
        - Final documents (Completion Certificates, Transcripts and Statements of Marks) made since that year began
        - Those students' records from later years

        Blank for the whole class, once anyone in it has a decision or a later school year is active:
        - Student status and division
        - The family accounts' status and last sign-in
        - Which student or account an audit entry is about, and which family account made it

        Why: these would show who passed before the Principal releases the results. They come back in the next export after the last term is released.

        TXT;

    /** Tables included in the snapshot. */
    protected array $tables = [
        'users' => ['id', 'name', 'email', 'status', 'last_login_at', 'created_at'],
        'staff_profiles' => ['id', 'staff_id_number', 'role_type', 'job_title', 'department_id', 'status', 'joined_date', 'phone'],
        'students' => ['id', 'user_id', 'student_id_number', 'name', 'date_of_birth', 'gender', 'admission_date', 'department_id', 'enrollment_status'],
        'guardians' => ['id', 'user_id', 'relationship', 'phone'],
        'student_guardian' => ['id', 'student_id', 'guardian_id', 'is_primary'],
        'departments' => ['id', 'name', 'level'],
        'academic_years' => ['id', 'year_label', 'is_active'],
        'terms' => ['id', 'academic_year_id', 'name', 'sequence', 'start_date', 'end_date', 'is_locked', 'results_released'],
        'sections' => ['id', 'academic_year_id', 'department_id', 'name', 'homeroom_teacher_id', 'capacity'],
        'subjects' => ['id', 'code', 'name', 'department_id'],
        'teaching_assignments' => ['id', 'section_id', 'subject_id', 'teacher_id'],
        'enrollments' => ['id', 'student_id', 'section_id', 'status'],
        'attendance_records' => ['id', 'student_id', 'section_id', 'term_id', 'attendance_date', 'status', 'absence_notice_id', 'recorded_by'],
        'assessment_categories' => ['id', 'section_id', 'subject_id', 'term_id', 'name', 'weight_pct'],
        'assessments' => ['id', 'category_id', 'name', 'max_score'],
        'grades' => ['id', 'assessment_id', 'student_id', 'score', 'entered_by'],
        'leave_types' => ['id', 'name', 'is_paid', 'limited', 'enabled', 'default_days', 'carry_over_days'],
        'leave_requests' => ['id', 'staff_id', 'leave_type_id', 'split_of_id', 'from_date', 'to_date', 'days', 'status', 'submitted_by', 'decided_by', 'decided_at'],
        'leave_balances' => ['id', 'staff_id', 'leave_type_id', 'year', 'allocated', 'carried', 'pending', 'used'],
        'staff_attendance' => ['id', 'staff_id', 'attendance_date', 'status', 'leave_request_id', 'recorded_by'],
        'absence_notices' => ['id', 'student_id', 'guardian_id', 'from_date', 'to_date', 'status', 'acknowledged_by', 'acknowledged_at'],
        'report_card_comments' => ['id', 'student_id', 'term_id', 'staff_id', 'comment'],
        'promotion_batches' => ['id', 'from_section_id', 'prepared_by', 'status', 'vp_approved_by', 'vp_approved_at', 'principal_approved_by', 'principal_approved_at', 'applied_at'],
        'promotion_batch_items' => ['id', 'promotion_batch_id', 'student_id', 'action', 'to_section_id', 'outcome', 'skip_reason', 'kept_section_id'],
        'document_requests' => ['id', 'student_id', 'type', 'status', 'prepared_by', 'approved_by', 'approved_at', 'principal_approved_by', 'principal_approved_at', 'generated_at', 'created_at'],
        'announcements' => ['id', 'author_id', 'title', 'audience_type', 'published_at'],
        'behavior_categories' => ['id', 'name', 'description', 'is_active', 'sort_order'],
        'behavior_reports' => ['id', 'student_id', 'academic_year_id', 'reported_by', 'source', 'incident_date', 'behavior_category_id', 'description', 'is_office_referral', 'status', 'reviewed_by', 'reviewed_at', 'dismiss_reason', 'voided_by', 'voided_at', 'void_reason', 'version', 'edited_at', 'created_at'],
        'behavior_report_versions' => ['id', 'behavior_report_id', 'version', 'incident_date', 'behavior_category_id', 'description', 'is_office_referral', 'recorded_by', 'recorded_at'],
        'behavior_ledger_entries' => ['id', 'student_id', 'academic_year_id', 'type', 'points_requested', 'points_applied', 'reason', 'behavior_report_id', 'restores_entry_id', 'score_before', 'score_after', 'actor_id', 'created_at'],
        'behavior_flags' => ['id', 'student_id', 'academic_year_id', 'stage', 'threshold_at_open', 'score_at_open', 'opened_by_entry_id', 'opened_at', 'closed_at', 'closed_by_entry_id', 'close_reason'],
        'behavior_cases' => ['id', 'student_id', 'academic_year_id', 'opened_by_flag_id', 'status', 'round', 'awaiting', 'outcome', 'resolution', 'decided_at', 'created_at'],
        'behavior_case_decisions' => ['id', 'behavior_case_id', 'round', 'role', 'decision', 'reason', 'decided_by', 'decided_at'],
        'student_exit_requests' => ['id', 'student_id', 'source_type', 'source_id', 'reason', 'status', 'processed_by', 'processed_at', 'withdrawn_by', 'withdrawn_at', 'withdraw_reason', 'created_at'],
        'audit_logs' => ['id', 'user_id', 'role', 'action', 'entity_type', 'entity_id', 'created_at'],
    ];

    /** Table names included in the snapshot — used by the Data & Backup page. */
    public function tableNames(): array
    {
        return array_keys($this->tables);
    }

    /** Released terms only, and not the marks of a class reopened for corrections until they are published. */
    private function query(string $table): Builder
    {
        $query = DB::table($table);

        return match ($table) {
            'grades' => $query->whereExists(fn (Builder $q) => $q->selectRaw('1')->from('assessments')
                ->join('assessment_categories', 'assessment_categories.id', '=', 'assessments.category_id')
                ->join('terms', 'terms.id', '=', 'assessment_categories.term_id')
                ->whereColumn('assessments.id', 'grades.assessment_id')->where('terms.results_released', true)
                ->whereNotExists(fn (Builder $r) => $r->selectRaw('1')->from('term_reopenings')
                    ->join('term_reopening_sections', 'term_reopening_sections.term_reopening_id', '=', 'term_reopenings.id')
                    ->where('term_reopenings.status', TermReopening::APPROVED)
                    ->whereColumn('term_reopenings.term_id', 'terms.id')
                    ->whereColumn('term_reopening_sections.section_id', 'assessment_categories.section_id'))),
            'report_card_comments' => $query->whereNotNull('comment')
                ->whereIn('term_id', DB::table('terms')->select('id')->where('results_released', true)),
            default => $query,
        };
    }

    public function download(Request $request, AuditService $audit, OwnPasswordCheck $password)
    {
        $password->confirm($request, 'download the data export', 'SystemSetting', null);

        $rows = [];
        $zipPath = tempnam(sys_get_temp_dir(), 'isms_snapshot_');
        $zip = new ZipArchive;
        $zip->open($zipPath, ZipArchive::OVERWRITE);

        // One consistent read, so a promotion applied meanwhile can't slip past the filter.
        DB::transaction(function () use ($zip, &$rows) {
            $outcomes = new UnreleasedOutcomes;
            foreach ($this->tables as $table => $columns) {
                $handle = fopen('php://temp', 'r+');
                fputcsv($handle, $columns);

                $rows[$table] = 0;
                $this->query($table)->select($columns)->orderBy('id')->chunk(500, function ($chunk) use ($handle, $columns, $table, $outcomes, &$rows) {
                    foreach ($chunk as $row) {
                        if (! $row = $outcomes->clean($table, $row)) {
                            continue;
                        }
                        $rows[$table]++;
                        fputcsv($handle, array_map(fn ($col) => $row->{$col}, $columns));
                    }
                });

                rewind($handle);
                $zip->addFromString("{$table}.csv", stream_get_contents($handle));
                fclose($handle);
            }
        });

        $zip->addFromString('README.txt',
            "YASIS ISMS data snapshot\nGenerated: ".now()->toDateTimeString()." by {$request->user()->email}\n"
            ."Contains CSV exports of the core tables. It is not a backup.\n\nLeft out:\n- ".implode("\n- ", self::LEFT_OUT)."\n\n".self::UNTIL_RELEASED);
        $zip->close();

        SystemSetting::set('last_export_at', now()->toDateTimeString());
        $audit->log($request->user(), 'Generated data export snapshot', 'SystemSetting', null, ['rows' => $rows, 'left_out' => self::LEFT_OUT]);

        return response()->download($zipPath, 'isms-snapshot-'.now()->format('Y-m-d-Hi').'.zip')->deleteFileAfterSend();
    }
}
