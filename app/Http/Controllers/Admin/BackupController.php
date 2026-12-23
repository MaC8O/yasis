<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\SunImportBatch;
use App\Models\SystemSetting;
use App\Support\BackupStatus;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * §3.6 / §6.6 Data & Backup: infrastructure backups are automated; this page
 * surfaces backup status, the on-demand data snapshot (ZIP of CSVs), and the
 * data-retention/erasure controls in one place.
 */
class BackupController extends Controller
{
    public function index(DataExportController $export)
    {
        $lastExport = SystemSetting::get('last_export_at');

        return view('admin.backup.index', [
            'backup' => BackupStatus::latest(),
            'lastExport' => $lastExport,
            'lastExportAt' => $lastExport ? Carbon::parse($lastExport) : null,
            'snapshotTables' => $export->tableNames(),
            'leftOut' => DataExportController::LEFT_OUT,
            'recordCounts' => $this->recordCounts(),
            // Stored Sun ledger files: private, downloadable by the Admin and the Treasurer only.
            'ledgerFiles' => SunImportBatch::whereNotNull('stored_path')->orderByDesc('id')->get(),
            'lastExportEvents' => AuditLog::with('user')
                ->whereIn('action', ['Generated data export snapshot'])
                ->latest('created_at')->limit(5)->get(),
        ]);
    }

    /** Headline row counts so the admin can eyeball what a snapshot would contain. */
    protected function recordCounts(): array
    {
        return [
            'Users' => DB::table('users')->count(),
            'Students' => DB::table('students')->count(),
            'Guardians' => DB::table('guardians')->count(),
            'Grades' => DB::table('grades')->count(),
            'Attendance records' => DB::table('attendance_records')->count(),
            'Fee ledger lines' => DB::table('sun_ledger_lines')->whereNull('removed_at')->count(),
            'Audit log entries' => DB::table('audit_logs')->count(),
        ];
    }
}
