<?php

namespace App\Http\Controllers\VpAcademic;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Department;
use App\Models\DocumentRequest;
use App\Models\PromotionBatch;
use App\Services\MarkAverages;
use App\Services\ReportCardActionsService;

class VpDashboardController extends Controller
{
    public function index(MarkAverages $averages)
    {
        // This school year's marks only (owner's decision, 10 December), averaged by the database.
        $activeYear = AcademicYear::where('is_active', true)->first();
        $byDepartment = $activeYear ? $averages->byDepartment($activeYear) : [];
        $departmentPerformance = Department::whereIn('level', ['Secondary', 'Primary', 'Early Years'])
            ->get()
            ->map(fn ($department) => (object) [
                'department' => $department->name,
                'average' => $byDepartment[$department->id]['average'] ?? null,
                'gradedCount' => $byDepartment[$department->id]['marks'] ?? 0,
            ]);

        return view('vp_academic.dashboard', [
            'activeYear' => $activeYear,
            'attendanceFlags' => app(ReportCardActionsService::class)->flagSummary(),
            'departmentPerformance' => $departmentPerformance,
            'pendingPromotions' => PromotionBatch::where('status', 'Pending')->count(),
            'pendingTranscripts' => DocumentRequest::where('type', 'Transcript')->where('status', 'Pending Approval')->count(),
        ]);
    }
}
