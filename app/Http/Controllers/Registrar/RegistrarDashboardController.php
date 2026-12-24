<?php

namespace App\Http\Controllers\Registrar;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\AdmissionApplication;
use App\Models\AdmissionPeriod;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\DocumentRequest;
use App\Models\Guardian;
use App\Models\PromotionBatch;
use App\Models\Section;
use App\Models\Student;
use App\Services\Admissions\AdmissionPeriodService;
use App\Support\TimeAway;

class RegistrarDashboardController extends Controller
{
    public function index(AdmissionPeriodService $periods)
    {
        // R4b: the registration period at a glance: the open one, else the next planned one.
        // PR C2: none of it while online registration is off (the panel is hidden).
        $online = \App\Support\OnlineRegistration::enabled();
        $period = ! $online ? null : $periods->open() ?? AdmissionPeriod::notArchived()->with('academicYear')->where('opens_at', '>', now())->orderBy('opens_at')->first();
        $waiting = [AdmissionApplication::SUBMITTED, AdmissionApplication::UNDER_REVIEW];

        // Absent records covered by an active guardian absence notice — likely misclassifications (§3.6).
        $needsCorrection = TimeAway::excludeAll(AttendanceRecord::query(), 'attendance_records.attendance_date', 'attendance_records.student_id')->where('status', 'Absent')
            ->whereExists(fn ($q) => $q->selectRaw('1')
                ->from('absence_notices')
                ->whereColumn('absence_notices.student_id', 'attendance_records.student_id')
                ->whereColumn('absence_notices.from_date', '<=', 'attendance_records.attendance_date')
                ->whereColumn('absence_notices.to_date', '>=', 'attendance_records.attendance_date')
                ->whereIn('absence_notices.status', ['Submitted', 'Acknowledged']))
            ->count();

        // Lesson attendance PR 1: students in a class with track subjects and no track yet sit both tracks' lessons.
        $tracks = app(\App\Services\TrackService::class);
        $missingByClass = \App\Models\Section::active()->whereHas('academicYear', fn ($q) => $q->where('is_active', true))
            ->whereHas('gradeLevel.offerings', fn ($q) => $q->active()->whereNotNull('track'))->get()
            ->mapWithKeys(fn ($section) => [$section->id => ($ids = $tracks->roster($section)->pluck('id'))->count() - $tracks->current($section, $ids)->count()])
            ->filter();
        $withoutTrack = $missingByClass->sum();
        // Lesson attendance PR 2: one class to fix goes straight to its track page; more go to the list.
        $withoutTrackLink = $missingByClass->count() === 1 ? route('registrar.tracks.show', $missingByClass->keys()->first()) : route('registrar.tracks.index');

        return view('registrar.dashboard', [
            'withoutTrack' => $withoutTrack,
            'withoutTrackLink' => $withoutTrackLink,
            'needsCorrection' => $needsCorrection,
            'onlineRegistration' => $online,
            'registrationPeriod' => $period,
            // QA finding 5: the count is the shown period's; other periods' waiting ones are named apart.
            'applicationsWaiting' => $period ? $period->applications()->whereIn('status', $waiting)->count() : 0,
            'applicationsWaitingElsewhere' => ! $online ? 0 : AdmissionApplication::whereIn('status', $waiting)
                ->when($period, fn ($q) => $q->where('admission_period_id', '!=', $period->id))->count(),
            'activeStudents' => Student::currentlyEnrolled()->count(),
            'missingGuardian' => Student::doesntHave('guardians')->count(),
            'guardianLinkRate' => Student::count() > 0
                ? round(Student::has('guardians')->count() / Student::count() * 100)
                : 0,
            'documentsQueue' => DocumentRequest::where('status', 'Draft')->count(),
            'totalGuardians' => Guardian::count(),
            'waitingPromotions' => app(\App\Services\PromotionService::class)->waiting()->count(),
            'pendingPromotions' => PromotionBatch::where('status', 'Pending')->count(),
            'recentActivity' => AuditLog::with('user')->whereIn('entity_type', ['Student', 'Guardian', 'DocumentRequest', 'PromotionBatch'])
                ->latest('created_at')->take(8)->get(),
            // REG-8: by grade (the Admin's grade order), then by class name; not by id.
            'enrollmentByClass' => Section::whereHas('academicYear', fn ($q) => $q->where('is_active', true))
                ->withCount(['enrollments' => fn ($q) => $q->where('status', 'Active')])
                ->with('gradeLevel')->get()
                ->sortBy(fn ($s) => [$s->gradeLevel?->sort_order ?? PHP_INT_MAX, $s->name])->values()
                ->map(fn ($s) => ['label' => $s->name, 'value' => $s->enrollments_count]),
            // REG-8: the two jobs the quick actions now lead to.
            'unplacedCount' => ($year = AcademicYear::where('is_active', true)->first()) ? Student::currentlyEnrolled()
                ->whereDoesntHave('enrollments', fn ($q) => $q->where('status', 'Active')
                    ->whereHas('section', fn ($s) => $s->where('academic_year_id', $year->id)))->count() : 0,
            'guardiansWithoutSignIn' => Guardian::whereNull('user_id')->count(),
        ]);
    }
}
