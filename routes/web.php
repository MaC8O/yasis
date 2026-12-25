<?php

use App\Http\Controllers\Admin\AcademicCalendarController;
use App\Http\Controllers\Admin\AcademicYearController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\BackupController;
use App\Http\Controllers\Admin\DataExportController;
use App\Http\Controllers\Admin\GradeLevelController;
use App\Http\Controllers\Admin\RetentionActionController;
use App\Http\Controllers\Admin\SystemSettingsController;
use App\Http\Controllers\Admin\UserImportController;
use App\Http\Controllers\Admin\UserManagementController;
use App\Http\Controllers\Admissions\AdmissionPeriodController;
use App\Http\Controllers\Admissions\AgreementWordingController;
use App\Http\Controllers\Admissions\ApplicationController;
use App\Http\Controllers\Admissions\ApplicationReviewController;
use App\Http\Controllers\Admissions\PublicApplicationController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\ResetCodeController;
use App\Http\Controllers\Auth\SetPasswordController;
use App\Http\Controllers\Behavior\BehaviorAdminController;
use App\Http\Controllers\Behavior\BehaviorReportController;
use App\Http\Controllers\Behavior\BehaviorStudentController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\ClassesController;
use App\Http\Controllers\CurriculumController;
use App\Http\Controllers\DhscResultController;
use App\Http\Controllers\FeeScheduleController;
use App\Http\Controllers\GradebookTemplateController;
use App\Http\Controllers\GradingSchemeController;
use App\Http\Controllers\Guardian\GuardianAbsenceNoticeController;
use App\Http\Controllers\Guardian\GuardianAttendanceController;
use App\Http\Controllers\Guardian\GuardianBehaviorController;
use App\Http\Controllers\Guardian\GuardianDashboardController;
use App\Http\Controllers\Guardian\GuardianFeeController;
use App\Http\Controllers\Guardian\GuardianGradeController;
use App\Http\Controllers\Guardian\GuardianNoticeController;
use App\Http\Controllers\Hr\HrDashboardController;
use App\Http\Controllers\Hr\HrLeaveManagementController;
use App\Http\Controllers\Hr\HrStaffAttendanceController;
use App\Http\Controllers\Hr\LeaveBalanceController;
use App\Http\Controllers\Hr\StaffRecordController;
use App\Http\Controllers\Leadership\AnnouncementComposerController;
use App\Http\Controllers\Leadership\FeeVisibilityController;
use App\Http\Controllers\LeaveSettingsController;
use App\Http\Controllers\LessonPlans\LessonPlanController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Principal\BoardReportController;
use App\Http\Controllers\Principal\GovernanceController;
use App\Http\Controllers\Principal\PrincipalApprovalController;
use App\Http\Controllers\Principal\PrincipalStaffAttendanceController;
use App\Http\Controllers\Principal\PrincipalDashboardController;
use App\Http\Controllers\Principal\PrincipalRegistrationController;
use App\Http\Controllers\Registrar\AccountStatusController as RegistrarAccountStatusController;
use App\Http\Controllers\Registrar\AttendanceCorrectionController;
use App\Http\Controllers\Registrar\CalendarController as RegistrarCalendarController;
use App\Http\Controllers\Registrar\DocumentRequestController;
use App\Http\Controllers\Registrar\GuardianController;
use App\Http\Controllers\Registrar\PromotionBatchController;
use App\Http\Controllers\Registrar\RegistrarAnnouncementController;
use App\Http\Controllers\Registrar\RegistrarDashboardController;
use App\Http\Controllers\Registrar\SectionController;
use App\Http\Controllers\Registrar\StatementOfMarksController;
use App\Http\Controllers\Registrar\StudentController;
use App\Http\Controllers\Registrar\StudentImportController;
use App\Http\Controllers\Registrar\StudentLeavingController;
use App\Http\Controllers\Registrar\TeachingAssignmentController;
use App\Http\Controllers\Registrar\TrackController;
use App\Http\Controllers\ReportCardController;
use App\Http\Controllers\ReportRulesController;
use App\Http\Controllers\ResultsReviewController;
use App\Http\Controllers\Student\StudentAttendanceController;
use App\Http\Controllers\Student\StudentBehaviorController;
use App\Http\Controllers\Student\StudentDashboardController;
use App\Http\Controllers\Student\StudentFeeController;
use App\Http\Controllers\Student\StudentGradeController;
use App\Http\Controllers\Student\StudentNoticeController;
use App\Http\Controllers\Student\StudentScheduleController;
use App\Http\Controllers\Teacher\GradeChangeRequestController;
use App\Http\Controllers\Teacher\TeacherAnnouncementController;
use App\Http\Controllers\Teacher\TeacherAttendanceController;
use App\Http\Controllers\Teacher\TeacherClassesController;
use App\Http\Controllers\Teacher\TeacherDashboardController;
use App\Http\Controllers\Teacher\TeacherGradebookController;
use App\Http\Controllers\Teacher\TeacherLeaveRequestController;
use App\Http\Controllers\Treasurer\FeeReportController;
use App\Http\Controllers\Treasurer\FinanceInfoController;
use App\Http\Controllers\Treasurer\SunLedgerController;
use App\Http\Controllers\Treasurer\TreasurerDashboardController;
use App\Http\Controllers\VpAcademic\SubjectCatalogController;
use App\Http\Controllers\VpAcademic\VpApprovalController;
use App\Http\Controllers\VpAcademic\VpDashboardController;
use App\Http\Middleware\LimitApplicationSize;
use App\Http\Middleware\SetPublicLocale;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('login'));

// Advisor review, point 6: Help, the user manual rendered from docs/user-manual.md, open to all.
Route::get('/help', [\App\Http\Controllers\HelpController::class, 'show'])->name('help');

// Short role addresses (§3.3: Admin → /admin, VP → /vp, HR → /hr, …) forward to the role's dashboard,
// so typing /admin opens the sign-in page (then the dashboard) instead of a 404.
foreach (['admin', 'principal', 'vp_academic', 'registrar', 'teacher', 'treasurer', 'hr_office', 'guardian', 'student'] as $roleHome) {
    Route::redirect("/{$roleHome}", "/{$roleHome}/dashboard");
}
Route::redirect('/vp', '/vp_academic/dashboard');
Route::redirect('/hr', '/hr_office/dashboard');

// --- AUTHENTICATION ---
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->middleware(SetPublicLocale::class)->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware(SetPublicLocale::class);

    // In English or Myanmar like "I have a reset code" (reset codes, 10 December 2026).
    Route::get('/forgot-password', [ForgotPasswordController::class, 'show'])->middleware(SetPublicLocale::class)->name('password.request');
    Route::post('/forgot-password', [ForgotPasswordController::class, 'send'])->middleware(SetPublicLocale::class)->name('password.email');
    Route::get('/reset-password/{token}', [ForgotPasswordController::class, 'showReset'])->name('password.reset');
    Route::post('/reset-password', [ForgotPasswordController::class, 'reset'])->name('password.update');
    // R3: one-time codes from the school office (limits per identifier and IP in ResetCodeService).
    // R4: in English or Myanmar (SetPublicLocale), like the registration pages.
    Route::get('/reset-code', [ResetCodeController::class, 'show'])->middleware(SetPublicLocale::class)->name('password.code');
    Route::post('/reset-code', [ResetCodeController::class, 'redeem'])->middleware([SetPublicLocale::class, 'throttle:30,1'])->name('password.code.redeem');
});
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

// The idle countdown on every signed-in page: how long is left (never extends it), and "Stay signed in" or typing.
Route::middleware(['auth', 'throttle:60,1'])->prefix('session')->name('session.')->group(function () {
    Route::get('/status', [\App\Http\Controllers\Auth\SessionController::class, 'status'])->name('status');
    Route::post('/keep-alive', [\App\Http\Controllers\Auth\SessionController::class, 'keepAlive'])->name('keep-alive');
});

// The school logo and the icons made from it (System Settings), for every page, signed in or not.
Route::get('/branding/{file}', [\App\Http\Controllers\BrandingController::class, 'show'])->where('file', '[a-z0-9-]+\.png')->name('branding.file');
Route::get('/favicon.ico', [\App\Http\Controllers\BrandingController::class, 'favicon'])->name('branding.favicon');

// --- ONLINE REGISTRATION (public, no account) --- the application form, its receipt and the
// status page. Rate-limited per IP; the submit also has a request size limit and a honeypot.
// R4: every page in English or Myanmar (SetPublicLocale, ?lang=my), staff pages stay in English.
// PR C2: while online registration is off, every /apply address shows "not available".
Route::middleware([SetPublicLocale::class, 'online-registration:public'])->group(function () {
    Route::get('/apply', [PublicApplicationController::class, 'create'])->name('apply.create');
    Route::post('/apply', [PublicApplicationController::class, 'store'])->middleware(['throttle:apply-submit', LimitApplicationSize::class])->name('apply.store');
    Route::get('/apply/submitted', [PublicApplicationController::class, 'submitted'])->name('apply.submitted');
    // QA finding 12: the open form pings this every 10 minutes to keep its session (and token) alive.
    Route::get('/apply/keep-alive', [PublicApplicationController::class, 'keepAlive'])->middleware('throttle:30,1')->name('apply.keep-alive');
    Route::get('/apply/status', [PublicApplicationController::class, 'status'])->name('apply.status');
    Route::post('/apply/status', [PublicApplicationController::class, 'lookup'])->middleware('throttle:apply-status')->name('apply.status.lookup');
});

// --- ADMISSIONS (staff) --- registration periods: Registrar and Admin. Applications: the
// Registrar's list, read-only for the Principal and the VP.
// PR C2: while online registration is off, every admission address answers 404 (before sign-in and role checks).
Route::middleware(['online-registration', 'auth', 'role:registrar|admin'])->prefix('admissions/periods')->name('admissions.periods.')->group(function () {
    Route::get('/', [AdmissionPeriodController::class, 'index'])->name('index');
    Route::get('/create', [AdmissionPeriodController::class, 'create'])->name('create');
    Route::post('/', [AdmissionPeriodController::class, 'store'])->name('store');
    Route::get('/{period}/edit', [AdmissionPeriodController::class, 'edit'])->name('edit');
    Route::put('/{period}', [AdmissionPeriodController::class, 'update'])->name('update');
    Route::post('/{period}/close', [AdmissionPeriodController::class, 'close'])->name('close');
    Route::post('/{period}/archive', [AdmissionPeriodController::class, 'archive'])->name('archive');
    // R4b: open, extend and reopen at a glance, and the next school year created ahead.
    Route::post('/{period}/open-now', [AdmissionPeriodController::class, 'openNow'])->name('open-now');
    Route::post('/{period}/extend', [AdmissionPeriodController::class, 'extend'])->name('extend');
    Route::post('/{period}/reopen', [AdmissionPeriodController::class, 'reopen'])->name('reopen');
    Route::post('/school-years', [AdmissionPeriodController::class, 'storeSchoolYear'])->name('school-years.store');
    // R4c: the agreement wording of a period (Parts III and IV).
    Route::get('/{period}/wording', [AgreementWordingController::class, 'edit'])->name('wording.edit');
    Route::put('/{period}/wording', [AgreementWordingController::class, 'update'])->name('wording.update');
});
// The Treasurer reads applications to sign their Part V box (no sensitive fields, no 2.6 documents).
// Each box's signer is checked in AdmissionReviewService; the decision is the Principal's.
Route::middleware(['online-registration', 'auth', 'role:registrar|principal|vp_academic|treasurer'])->prefix('admissions/applications')->name('admissions.applications.')->group(function () {
    Route::get('/', [ApplicationController::class, 'index'])->name('index');
    Route::get('/export/{period}', [ApplicationController::class, 'export'])->middleware('role:registrar|principal|vp_academic')->name('export');
    Route::get('/{application}', [ApplicationController::class, 'show'])->name('show');
    Route::get('/{application}/documents/{document}', [ApplicationController::class, 'document'])->name('document');
    Route::post('/{application}/signoffs', [ApplicationReviewController::class, 'signOff'])->name('signoff');
    Route::post('/{application}/review', [ApplicationReviewController::class, 'start'])->middleware('role:registrar')->name('review');
    Route::post('/{application}/decision', [ApplicationReviewController::class, 'decide'])->middleware('role:principal')->name('decide');
    Route::post('/{application}/return', [ApplicationReviewController::class, 'returnToReview'])->middleware('role:registrar|principal')->name('return');
    Route::get('/{application}/convert', [ApplicationReviewController::class, 'convertForm'])->middleware('role:registrar')->name('convert');
    Route::post('/{application}/convert', [ApplicationReviewController::class, 'convert'])->middleware('role:registrar')->name('convert.store');
});

// Forced set-password (§3.1) — reachable only while authenticated and flagged for reset.
Route::middleware('auth')->group(function () {
    Route::get('/set-password', [SetPasswordController::class, 'show'])->name('password.set');
    Route::post('/set-password', [SetPasswordController::class, 'update'])->name('password.set.update');

    // Read-only academic calendar available to every signed-in user (Published events only).
    Route::get('/calendar', [CalendarController::class, 'index'])->name('calendar.index');

    // Personal in-app notices, every role.
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
    Route::get('/notifications/{id}', [NotificationController::class, 'open'])->name('notifications.open');
});

// --- BEHAVIOR (staff) ---
// Who sees which student is decided by BehaviorAccess on every request; each write group below
// is also limited by role here, and the services check again.
Route::middleware(['auth', 'role:vp_academic|principal|admin|registrar|teacher'])->prefix('behavior')->name('behavior.')->group(function () {
    Route::get('/', [BehaviorStudentController::class, 'index'])->name('index');
    Route::get('/students/{student}', [BehaviorStudentController::class, 'show'])->name('students.show');
    Route::get('/reports/{report}', [BehaviorReportController::class, 'show'])->name('reports.show');

    Route::middleware('role:teacher')->group(function () {
        Route::get('/students/{student}/reports/create', [BehaviorReportController::class, 'create'])->name('reports.create');
        Route::post('/students/{student}/reports', [BehaviorReportController::class, 'store'])->name('reports.store');
        Route::get('/reports/{report}/edit', [BehaviorReportController::class, 'edit'])->name('reports.edit');
        Route::put('/reports/{report}', [BehaviorReportController::class, 'update'])->name('reports.update');
        Route::post('/reports/{report}/void', [BehaviorReportController::class, 'void'])->name('reports.void');
    });

    Route::middleware('role:vp_academic')->group(function () {
        Route::post('/students/{student}/vp-reports', [BehaviorReportController::class, 'vpStore'])->name('reports.vp-store');
        Route::post('/reports/{report}/dismiss', [BehaviorReportController::class, 'dismiss'])->name('reports.dismiss');
        Route::post('/reports/{report}/deduct', [BehaviorReportController::class, 'deduct'])->name('reports.deduct');
        Route::post('/entries/{entry}/restore', [BehaviorAdminController::class, 'restore'])->name('entries.restore');
        Route::get('/categories', [BehaviorAdminController::class, 'categories'])->name('categories.index');
        Route::post('/categories', [BehaviorAdminController::class, 'storeCategory'])->name('categories.store');
        Route::put('/categories/{category}', [BehaviorAdminController::class, 'updateCategory'])->name('categories.update');
    });

    Route::middleware('role:vp_academic|principal|admin|registrar')->group(function () {
        Route::get('/cases', [BehaviorAdminController::class, 'cases'])->name('cases.index');
        Route::get('/cases/{case}', [BehaviorAdminController::class, 'showCase'])->name('cases.show');
    });
    Route::post('/cases/{case}/decide', [BehaviorAdminController::class, 'decide'])->middleware('role:vp_academic|principal')->name('cases.decide');
    Route::post('/exit-requests/{exitRequest}/withdraw', [BehaviorAdminController::class, 'withdrawExit'])->middleware('role:principal')->name('exit-requests.withdraw');

    // Thresholds: a separate permission, not the Admin technical or Principal governance settings.
    Route::get('/policy', [BehaviorAdminController::class, 'policy'])->middleware('permission:behavior.policy.view')->name('policy.show');
    Route::get('/policy/preview', [BehaviorAdminController::class, 'previewPolicy'])->middleware('permission:behavior.policy.manage')->name('policy.preview');
    Route::put('/policy', [BehaviorAdminController::class, 'updatePolicy'])->middleware('permission:behavior.policy.manage')->name('policy.update');
});

// --- LESSON PLANS --- staff documents: Teacher, VP, Principal, Admin only (students and guardians
// are refused by the role check). Each write needs its permission; LessonPlanAccess decides every
// plan and file on every request, and LessonPlanService checks again.
// Report cards (§7.1): homeroom teachers for their own classes (ratings, confirmation), the Registrar,
// VP and Principal for every class. The attendance check (§8) is for the VP and Principal.
// Phase 10c: leave defaults, the leave year and the low-balance number: HR and the Admin.
// PR E: accounts the school-year switch deactivated (Admin and Registrar, read-only).
Route::middleware(['auth', 'role:admin|registrar'])
    ->get('/archived-accounts', [\App\Http\Controllers\ArchivedAccountController::class, 'index'])->name('archived-accounts.index');

// PR D (portal walkthrough): every staff role's own attendance, as HR recorded it, read-only.
Route::middleware(['auth', 'role:admin|principal|vp_academic|registrar|teacher|treasurer|hr_office'])
    ->get('/my-attendance', [\App\Http\Controllers\MyAttendanceController::class, 'index'])->name('my-attendance');

Route::middleware(['auth', 'role:hr_office|admin'])->group(function () {
    Route::get('/leave-settings', [LeaveSettingsController::class, 'edit'])->name('leave-settings.edit');
    Route::put('/leave-settings', [LeaveSettingsController::class, 'update'])->name('leave-settings.update');
});

// Lesson attendance PR 2: the VP and the Principal see lesson attendance for every class, read-only.
Route::middleware(['auth', 'role:vp_academic|principal'])
    ->get('/lesson-attendance/overview', [\App\Http\Controllers\LessonAttendanceOverviewController::class, 'index'])->name('lesson-attendance.overview');

// Phase 10b: the Registrar reviews each class's term results (the VP and the Principal see the same,
// read-only), and the top three of each class.
Route::middleware(['auth', 'role:registrar|vp_academic|principal'])->group(function () {
    Route::get('/results-review', [ResultsReviewController::class, 'index'])->name('results-review.index');
    Route::post('/results-review/{section}/{term}', [ResultsReviewController::class, 'store'])->middleware('role:registrar')->name('results-review.store');
    Route::post('/results-review/{section}/{term}/withdraw', [ResultsReviewController::class, 'withdraw'])->middleware('role:registrar')->name('results-review.withdraw');
    Route::get('/results/top-three', [ResultsReviewController::class, 'topThree'])->name('top-three.index');
});

// L5, L6: Grade 10's DHSC result from MYUM. The Registrar enters it; the VP and the Principal see it.
Route::middleware(['auth', 'role:registrar|vp_academic|principal'])->group(function () {
    Route::get('/dhsc-results', [DhscResultController::class, 'index'])->name('dhsc-results.index');
    // PR B: the results from a file (template, preview, save) and MYUM's official document. Before {section}/{student}.
    Route::middleware('role:registrar')->group(function () {
        Route::get('/dhsc-results/upload', [\App\Http\Controllers\DhscUploadController::class, 'index'])->name('dhsc-results.upload');
        Route::get('/dhsc-results/upload/template', [\App\Http\Controllers\DhscUploadController::class, 'template'])->name('dhsc-results.template');
        Route::post('/dhsc-results/upload', [\App\Http\Controllers\DhscUploadController::class, 'store'])->name('dhsc-results.upload.store');
        Route::post('/dhsc-results/upload/save', [\App\Http\Controllers\DhscUploadController::class, 'save'])->name('dhsc-results.upload.save');
        Route::post('/dhsc-results/upload/cancel', [\App\Http\Controllers\DhscUploadController::class, 'cancel'])->name('dhsc-results.upload.cancel');
        Route::post('/dhsc-results/documents', [\App\Http\Controllers\DhscUploadController::class, 'attach'])->name('dhsc-results.documents.store');
        Route::delete('/dhsc-results/documents/{document}', [\App\Http\Controllers\DhscUploadController::class, 'remove'])->name('dhsc-results.documents.destroy');
    });
    Route::get('/dhsc-results/documents/{document}', [\App\Http\Controllers\DhscUploadController::class, 'download'])->name('dhsc-results.documents.show');
    Route::get('/dhsc-results/{section}/{student}', [DhscResultController::class, 'edit'])->middleware('role:registrar')->name('dhsc-results.edit');
    Route::put('/dhsc-results/{section}/{student}', [DhscResultController::class, 'update'])->middleware('role:registrar')->name('dhsc-results.update');
});

Route::middleware(['auth', 'role:teacher|registrar|vp_academic|principal'])->prefix('report-cards')->name('report-cards.')->group(function () {
    Route::get('/', [ReportCardController::class, 'index'])->name('index');
    Route::get('/attendance', [ReportCardController::class, 'attendance'])->middleware('role:vp_academic|principal')->name('attendance');
    Route::put('/{section}/{term}/personality', [ReportCardController::class, 'savePersonality'])->middleware('role:teacher')->name('personality');
    Route::post('/{section}/{term}/confirm', [ReportCardController::class, 'confirm'])->middleware('role:teacher')->name('confirm');
    Route::get('/{section}/{term}/{student}', [ReportCardController::class, 'show'])->name('show');
    Route::get('/{section}/{term}/{student}/pdf', [ReportCardController::class, 'pdf'])->name('pdf');
});

Route::middleware(['auth', 'role:teacher|vp_academic|principal|admin'])->prefix('lesson-plans')->name('lesson-plans.')->group(function () {
    Route::get('/', [LessonPlanController::class, 'index'])->name('index');
    Route::get('/review-queue', [LessonPlanController::class, 'queue'])->middleware('permission:lesson_plans.view_all')->name('queue');
    Route::post('/', [LessonPlanController::class, 'store'])->middleware('permission:lesson_plans.submit')->name('store');
    Route::get('/{lessonPlan}', [LessonPlanController::class, 'show'])->name('show');
    Route::put('/{lessonPlan}', [LessonPlanController::class, 'update'])->middleware('permission:lesson_plans.submit')->name('update');
    Route::delete('/{lessonPlan}', [LessonPlanController::class, 'destroy'])->middleware('permission:lesson_plans.submit')->name('destroy');
    Route::post('/{lessonPlan}/versions', [LessonPlanController::class, 'storeVersion'])->middleware('permission:lesson_plans.submit')->name('versions.store');
    Route::post('/{lessonPlan}/reviews', [LessonPlanController::class, 'review'])->middleware('permission:lesson_plans.review')->name('reviews.store');
    Route::get('/{lessonPlan}/versions/{version}/download', [LessonPlanController::class, 'download'])->scopeBindings()->name('versions.download');
});

// C9: a student's photo, for anyone who may see the student (checked in the controller).
Route::middleware('auth')->get('/students/{student}/photo', [\App\Http\Controllers\StudentPhotoController::class, 'show'])->name('students.photo');

// --- ADMIN ---
Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');

    Route::get('/users', [UserManagementController::class, 'index'])->name('users.index');
    Route::get('/users/create', [UserManagementController::class, 'create'])->name('users.create');
    Route::post('/users', [UserManagementController::class, 'store'])->name('users.store');
    Route::get('/users/import', [UserImportController::class, 'index'])->name('users.import');
    Route::post('/users/import', [UserImportController::class, 'store'])->name('users.import.store');
    Route::get('/users/import/template', [UserImportController::class, 'template'])->name('users.import.template');
    // Student and guardian sign-ins come from their record (the Registrar's own actions); no free-typed family accounts.
    Route::get('/users/family', [\App\Http\Controllers\Admin\FamilySignInController::class, 'index'])->name('users.family');
    Route::post('/users/family/students/{student}', [\App\Http\Controllers\Admin\FamilySignInController::class, 'storeStudent'])->name('users.family.student');
    Route::post('/users/family/guardians/{guardian}', [\App\Http\Controllers\Admin\FamilySignInController::class, 'storeGuardian'])->name('users.family.guardian');
    Route::post('/users/{user}/link-record', [\App\Http\Controllers\Admin\FamilySignInController::class, 'link'])->name('users.family.link');
    Route::get('/users/{user}', [UserManagementController::class, 'show'])->whereNumber('user')->name('users.show');
    Route::get('/users/{user}/panel', [UserManagementController::class, 'panel'])->name('users.panel');
    // A student's read-only overview. The names sit under "users." so User Management stays lit in the menu.
    Route::get('/students/{student}', [\App\Http\Controllers\Admin\StudentOverviewController::class, 'show'])->where('student', '[0-9]{1,9}')->name('users.student');
    Route::get('/students/{student}/report-cards/{term}', [\App\Http\Controllers\Admin\StudentOverviewController::class, 'reportCard'])->where('student', '[0-9]{1,9}')->name('users.student.report-card');
    Route::get('/students/{student}/report-cards/{term}/pdf', [\App\Http\Controllers\Admin\StudentOverviewController::class, 'reportCardPdf'])->where('student', '[0-9]{1,9}')->name('users.student.report-card.pdf');
    Route::get('/users/{user}/edit', [UserManagementController::class, 'edit'])->name('users.edit');
    Route::put('/users/{user}', [UserManagementController::class, 'update'])->name('users.update');
    Route::post('/users/{user}/deactivate', [UserManagementController::class, 'deactivate'])->name('users.deactivate');
    Route::post('/users/{user}/reactivate', [UserManagementController::class, 'reactivate'])->name('users.reactivate');
    Route::post('/users/{user}/activate', [UserManagementController::class, 'activate'])->name('users.activate');
    Route::post('/users/{user}/reset-password', [UserManagementController::class, 'resetPassword'])->name('users.reset-password');
    Route::post('/users/{user}/set-password', [UserManagementController::class, 'setPassword'])->name('users.set-password');
    Route::post('/users/{user}/reset-code', [ResetCodeController::class, 'issue'])->name('users.reset-code');
    Route::get('/users/{user}/reset-code', [ResetCodeController::class, 'showIssued'])->name('users.reset-code.show');
    Route::get('/users/{user}/reset-code/check', [ResetCodeController::class, 'check'])->name('users.reset-code.check');
    Route::get('/mail-test', [\App\Http\Controllers\Admin\MailTestController::class, 'show'])->name('mail-test');
    Route::post('/mail-test', [\App\Http\Controllers\Admin\MailTestController::class, 'send'])->name('mail-test.send');
    Route::post('/users/{user}/unlock', [UserManagementController::class, 'unlock'])->name('users.unlock');
    Route::post('/users/{user}/photo', [UserManagementController::class, 'uploadPhoto'])->name('users.photo.upload');
    Route::delete('/users/{user}/photo', [UserManagementController::class, 'deletePhoto'])->name('users.photo.delete');
    Route::delete('/users/{user}', [UserManagementController::class, 'destroy'])->name('users.destroy');

    // Classes & Teachers, read-only: only the Registrar manages classes and assignments (phase 11a).
    Route::get('/classes', [ClassesController::class, 'index'])->name('classes.index');
    Route::redirect('/teacher-assignments', '/admin/classes')->name('teacher-assignments.index');

    Route::get('/academic-year', [AcademicYearController::class, 'index'])->name('academic-year.index');
    Route::post('/academic-year', [AcademicYearController::class, 'store'])->name('academic-year.store');
    Route::get('/academic-year/{academicYear}/activate', [AcademicYearController::class, 'activatePreview'])->name('academic-year.activate.preview');
    Route::post('/academic-year/{academicYear}/activate', [AcademicYearController::class, 'activate'])->name('academic-year.activate');
    Route::put('/academic-year/{academicYear}', [AcademicYearController::class, 'update'])->name('academic-year.update');
    Route::post('/academic-year/{academicYear}/terms', [AcademicYearController::class, 'storeTerms'])->name('academic-year.terms.store');
    Route::delete('/academic-year/{academicYear}', [AcademicYearController::class, 'destroy'])->name('academic-year.destroy');

    Route::get('/calendar', [AcademicCalendarController::class, 'index'])->name('calendar.index');
    Route::post('/calendar', [AcademicCalendarController::class, 'store'])->name('calendar.store');
    Route::put('/calendar/{calendarEvent}', [AcademicCalendarController::class, 'update'])->name('calendar.update');
    Route::post('/calendar/{calendarEvent}/publish', [AcademicCalendarController::class, 'publish'])->name('calendar.publish');
    Route::post('/calendar/{calendarEvent}/unpublish', [AcademicCalendarController::class, 'unpublish'])->name('calendar.unpublish');
    Route::delete('/calendar/{calendarEvent}', [AcademicCalendarController::class, 'destroy'])->name('calendar.destroy');

    Route::get('/curriculum', [CurriculumController::class, 'index'])->name('curriculum.index');
    Route::post('/curriculum/levels/{gradeLevel}', [CurriculumController::class, 'store'])->name('curriculum.store');
    Route::put('/curriculum/rows/{subjectOffering}', [CurriculumController::class, 'update'])->name('curriculum.update');
    Route::post('/curriculum/rows/{subjectOffering}/move/{direction}', [CurriculumController::class, 'move'])->whereIn('direction', ['up', 'down'])->name('curriculum.move');
    Route::post('/curriculum/rows/{subjectOffering}/retire', [CurriculumController::class, 'retire'])->name('curriculum.retire');
    Route::post('/curriculum/rows/{subjectOffering}/restore', [CurriculumController::class, 'restore'])->name('curriculum.restore');

    Route::get('/grade-levels', [GradeLevelController::class, 'index'])->name('grade-levels.index');
    Route::post('/grade-levels', [GradeLevelController::class, 'store'])->name('grade-levels.store');
    Route::put('/grade-levels/{gradeLevel}', [GradeLevelController::class, 'update'])->name('grade-levels.update');
    Route::post('/grade-levels/{gradeLevel}/move/{direction}', [GradeLevelController::class, 'move'])->whereIn('direction', ['up', 'down'])->name('grade-levels.move');
    Route::post('/grade-levels/{gradeLevel}/retire', [GradeLevelController::class, 'retire'])->name('grade-levels.retire');
    Route::post('/grade-levels/{gradeLevel}/restore', [GradeLevelController::class, 'restore'])->name('grade-levels.restore');

    Route::get('/grading-schemes', [GradingSchemeController::class, 'index'])->name('grading-schemes.index');
    Route::put('/grading-schemes/levels/{gradeLevel}', [GradingSchemeController::class, 'assign'])->name('grading-schemes.assign');
    Route::put('/grading-schemes/{gradingScheme}', [GradingSchemeController::class, 'update'])->name('grading-schemes.update');
    Route::put('/grading-schemes/{gradingScheme}/bands/{kind}', [GradingSchemeController::class, 'updateBands'])->whereIn('kind', ['mark', 'result'])->name('grading-schemes.bands');

    Route::get('/gradebook-template', [GradebookTemplateController::class, 'index'])->name('gradebook-template.index');
    Route::put('/gradebook-template', [GradebookTemplateController::class, 'update'])->name('gradebook-template.update');

    Route::get('/report-rules', [ReportRulesController::class, 'index'])->name('report-rules.index');
    Route::put('/report-rules', [ReportRulesController::class, 'update'])->name('report-rules.update');

    Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
    Route::get('/audit-logs/export', [AuditLogController::class, 'export'])->name('audit-logs.export');
    Route::get('/audit-logs/verify', [AuditLogController::class, 'verify'])->name('audit-logs.verify');

    Route::get('/settings', [SystemSettingsController::class, 'index'])->name('settings.index');
    Route::post('/settings', [SystemSettingsController::class, 'update'])->name('settings.update');
    Route::post('/settings/logo', [SystemSettingsController::class, 'uploadLogo'])->name('settings.logo');
    Route::delete('/settings/logo', [SystemSettingsController::class, 'removeLogo'])->name('settings.logo.remove');
    Route::post('/settings/verify-chain', [SystemSettingsController::class, 'verifyChain'])->name('settings.verify-chain');

    Route::get('/backup', [BackupController::class, 'index'])->name('backup.index');
    // The stored Sun ledger files (private, Sun file section 0): the Admin may download them too.
    Route::get('/ledger-files/{batch}', [SunLedgerController::class, 'download'])->name('ledger-files.download');
    Route::post('/retention-actions', [RetentionActionController::class, 'store'])->name('retention-actions.store');

    Route::post('/export-snapshot', [DataExportController::class, 'download'])->name('export-snapshot');
});

// --- REGISTRAR ---
Route::middleware(['auth', 'role:registrar'])->prefix('registrar')->name('registrar.')->group(function () {
    Route::get('/dashboard', [RegistrarDashboardController::class, 'index'])->name('dashboard');

    // §2.2 fees.view_readonly: read-only fee visibility, same rules as the Principal/VP.
    Route::get('/fees', [FeeVisibilityController::class, 'index'])->name('fees.index');
    Route::get('/fees/{student}', [FeeVisibilityController::class, 'show'])->name('fees.show');
    Route::get('/fee-schedule', [FeeScheduleController::class, 'index'])->name('fee-schedule.index');

    // Timetable PR 1: the settings behind the timetable.
    Route::get('/timetable-settings', [\App\Http\Controllers\TimetableSettingsController::class, 'index'])->name('timetable-settings.index');
    Route::post('/timetable-settings/years/{academicYear}/defaults', [\App\Http\Controllers\TimetableSettingsController::class, 'startDefaults'])->name('timetable-settings.defaults');
    Route::post('/timetable-settings/years/{academicYear}/grade-schedules', [\App\Http\Controllers\TimetableSettingsController::class, 'storeGradeSchedule'])->name('timetable-settings.grade-schedules.store');
    Route::put('/timetable-settings/schedules/{bellSchedule}', [\App\Http\Controllers\TimetableSettingsController::class, 'updateSchedule'])->name('timetable-settings.schedules.update');
    Route::post('/timetable-settings/schedules/{bellSchedule}/end', [\App\Http\Controllers\TimetableSettingsController::class, 'endSchedule'])->name('timetable-settings.schedules.end');
    Route::put('/timetable-settings/periods/{gradeLevel}', [\App\Http\Controllers\TimetableSettingsController::class, 'updatePeriods'])->name('timetable-settings.periods.update');
    Route::put('/timetable-settings/rules', [\App\Http\Controllers\TimetableSettingsController::class, 'updateRules'])->name('timetable-settings.rules.update');
    Route::post('/timetable-settings/divisions', [\App\Http\Controllers\TimetableSettingsController::class, 'storeDivision'])->name('timetable-settings.divisions.store');
    Route::put('/timetable-settings/divisions/{division}', [\App\Http\Controllers\TimetableSettingsController::class, 'updateDivision'])->name('timetable-settings.divisions.update');
    Route::put('/timetable-settings/divisions/{division}/grades', [\App\Http\Controllers\TimetableSettingsController::class, 'updateDivisionGrades'])->name('timetable-settings.divisions.grades');
    Route::delete('/timetable-settings/divisions/{division}', [\App\Http\Controllers\TimetableSettingsController::class, 'destroyDivision'])->name('timetable-settings.divisions.destroy');
    Route::post('/timetable-settings/years/{academicYear}/division-schedules', [\App\Http\Controllers\TimetableSettingsController::class, 'storeDivisionSchedule'])->name('timetable-settings.division-schedules.store');
    // Timetable PR 2: the timetable builder.
    Route::get('/timetables', [\App\Http\Controllers\Registrar\TimetableController::class, 'index'])->name('timetables.index');
    // Timetable PR 4: a class's or a teacher's week as a PDF.
    Route::get('/timetables/teachers/{staffProfile}/pdf', [\App\Http\Controllers\TimetablePdfController::class, 'teacher'])->name('timetables.teacher.pdf');
    Route::get('/timetables/{section}/pdf', [\App\Http\Controllers\TimetablePdfController::class, 'section'])->name('timetables.pdf');
    Route::get('/timetables/{section}', [\App\Http\Controllers\Registrar\TimetableController::class, 'show'])->name('timetables.show');
    Route::post('/timetables/{section}/draft', [\App\Http\Controllers\Registrar\TimetableController::class, 'startDraft'])->name('timetables.draft');
    Route::post('/timetables/{section}/copy', [\App\Http\Controllers\Registrar\TimetableController::class, 'copy'])->name('timetables.copy');
    Route::delete('/timetables/{section}/draft', [\App\Http\Controllers\Registrar\TimetableController::class, 'discard'])->name('timetables.discard');
    Route::post('/timetables/{section}/publish', [\App\Http\Controllers\Registrar\TimetableController::class, 'publish'])->name('timetables.publish');
    Route::post('/timetables/{section}/entries', [\App\Http\Controllers\Registrar\TimetableController::class, 'place'])->name('timetables.entries.store');
    Route::put('/timetables/entries/{entry}/move', [\App\Http\Controllers\Registrar\TimetableController::class, 'move'])->name('timetables.entries.move');
    Route::post('/timetables/entries/{entry}/double', [\App\Http\Controllers\Registrar\TimetableController::class, 'double'])->name('timetables.entries.double');
    Route::post('/timetables/entries/{entry}/split', [\App\Http\Controllers\Registrar\TimetableController::class, 'split'])->name('timetables.entries.split');
    Route::put('/timetables/entries/{entry}/room', [\App\Http\Controllers\Registrar\TimetableController::class, 'room'])->name('timetables.entries.room');
    Route::delete('/timetables/entries/{entry}', [\App\Http\Controllers\Registrar\TimetableController::class, 'remove'])->name('timetables.entries.destroy');

    Route::get('/students', [StudentController::class, 'index'])->name('students.index');
    Route::get('/students/create', [StudentController::class, 'create'])->name('students.create');
    Route::post('/students', [StudentController::class, 'store'])->name('students.store');
    Route::get('/students/import', [StudentImportController::class, 'index'])->name('students.import');
    Route::post('/students/import', [StudentImportController::class, 'store'])->name('students.import.store');
    Route::get('/students/import/template', [StudentImportController::class, 'template'])->name('students.import.template');
    // C8: the school's student list (.xlsx), with a preview before anything is saved.
    Route::get('/student-list', [\App\Http\Controllers\Registrar\StudentListImportController::class, 'index'])->name('student-list.index');
    Route::post('/student-list/upload', [\App\Http\Controllers\Registrar\StudentListImportController::class, 'upload'])->name('student-list.upload');
    Route::post('/student-list/submit', [\App\Http\Controllers\Registrar\StudentListImportController::class, 'submit'])->name('student-list.submit');
    Route::post('/student-list/cancel', [\App\Http\Controllers\Registrar\StudentListImportController::class, 'cancel'])->name('student-list.cancel');
    Route::get('/students/{student}/panel', [StudentController::class, 'panel'])->name('students.panel');
    Route::get('/students/{student}', [StudentController::class, 'show'])->name('students.show');
    Route::get('/students/{student}/edit', [StudentController::class, 'edit'])->name('students.edit');
    Route::put('/students/{student}', [StudentController::class, 'update'])->name('students.update');
    // Leaving: the page that shows what it does, the two ways to leave, and undo for a mistake.
    Route::get('/students/{student}/leave/{kind}', [StudentLeavingController::class, 'create'])->whereIn('kind', ['transfer', 'graduate'])->name('students.leave');
    Route::post('/students/{student}/transfer', [StudentLeavingController::class, 'transfer'])->name('students.transfer');
    Route::post('/students/{student}/graduate', [StudentLeavingController::class, 'graduate'])->name('students.graduate');
    Route::post('/students/{student}/undo-leaving', [StudentLeavingController::class, 'undo'])->name('students.undo-leaving');
    Route::post('/students/{student}/enrol-again', [StudentLeavingController::class, 'comeBack'])->name('students.enrol-again');
    Route::post('/students/{student}/last-day', [StudentLeavingController::class, 'lastDay'])->name('students.last-day');
    Route::post('/students/{student}/login', [StudentController::class, 'storeLogin'])->name('students.login.store');

    // Guardian and student portal accounts only — the service refuses (403) any other account id.
    Route::post('/accounts/{user}/deactivate', [RegistrarAccountStatusController::class, 'deactivate'])->name('accounts.deactivate');
    Route::post('/accounts/{user}/reactivate', [RegistrarAccountStatusController::class, 'reactivate'])->name('accounts.reactivate');
    Route::post('/accounts/{user}/activate', [RegistrarAccountStatusController::class, 'activate'])->name('accounts.activate');
    Route::post('/accounts/{user}/resend-invite', [RegistrarAccountStatusController::class, 'resendInvite'])->name('accounts.resend-invite');
    Route::post('/accounts/{user}/reset-code', [ResetCodeController::class, 'issue'])->name('accounts.reset-code');
    Route::get('/accounts/{user}/reset-code', [ResetCodeController::class, 'showIssued'])->name('accounts.reset-code.show');
    Route::get('/accounts/{user}/reset-code/check', [ResetCodeController::class, 'check'])->name('accounts.reset-code.check');

    // C9: student photos, one on the profile or many from a zip.
    Route::post('/students/{student}/photo', [\App\Http\Controllers\StudentPhotoController::class, 'update'])->name('students.photo.update');
    Route::delete('/students/{student}/photo', [\App\Http\Controllers\StudentPhotoController::class, 'destroy'])->name('students.photo.destroy');
    Route::get('/student-photos', [\App\Http\Controllers\StudentPhotoController::class, 'bulk'])->name('student-photos.bulk');
    Route::post('/student-photos/upload', [\App\Http\Controllers\StudentPhotoController::class, 'bulkUpload'])->name('student-photos.upload');
    Route::post('/student-photos/save', [\App\Http\Controllers\StudentPhotoController::class, 'bulkSave'])->name('student-photos.save');
    Route::post('/student-photos/cancel', [\App\Http\Controllers\StudentPhotoController::class, 'bulkCancel'])->name('student-photos.cancel');

    // C6: class placement, moves between classes of the same grade and year before any records.
    Route::get('/placement', [\App\Http\Controllers\Registrar\ClassPlacementController::class, 'index'])->name('placement.index');
    Route::post('/placement/move', [\App\Http\Controllers\Registrar\ClassPlacementController::class, 'move'])->name('placement.move');
    // Usability review REG-2: students with no class yet are placed here too (department checked).
    Route::post('/placement/place', [\App\Http\Controllers\Registrar\ClassPlacementController::class, 'place'])->name('placement.place');

    Route::get('/guardians', [GuardianController::class, 'index'])->name('guardians.index');
    Route::post('/guardians', [GuardianController::class, 'store'])->name('guardians.store');
    Route::get('/guardians/{guardian}', [GuardianController::class, 'show'])->name('guardians.show');
    Route::put('/guardians/{guardian}', [GuardianController::class, 'update'])->name('guardians.update');
    Route::post('/guardians/{guardian}/link', [GuardianController::class, 'link'])->name('guardians.link');
    Route::delete('/guardians/{guardian}/links/{student}', [GuardianController::class, 'unlink'])->name('guardians.unlink');
    Route::post('/guardians/{guardian}/links/{student}/primary', [GuardianController::class, 'setPrimary'])->name('guardians.set-primary');
    Route::post('/guardians/{guardian}/resend-invite', [GuardianController::class, 'resendInvite'])->name('guardians.resend-invite');
    Route::post('/guardians/{guardian}/login', [GuardianController::class, 'enableLogin'])->name('guardians.login.enable');
    Route::put('/guardians/{guardian}/login-phone', [GuardianController::class, 'updatePhoneLogin'])->name('guardians.login.phone');

    Route::get('/tracks', [TrackController::class, 'index'])->name('tracks.index');
    Route::get('/tracks/{section}', [TrackController::class, 'show'])->name('tracks.show');
    Route::put('/tracks/{section}', [TrackController::class, 'update'])->name('tracks.update');
    // The per-slot elective choices became one track per student (the school's answer to Q7).
    Route::redirect('/electives', '/registrar/tracks')->name('electives.index');
    Route::get('/electives/{section}', fn ($section) => redirect()->route('registrar.tracks.show', $section))->name('electives.show');

    Route::get('/sections', [SectionController::class, 'index'])->name('sections.index');
    Route::post('/sections', [SectionController::class, 'store'])->name('sections.store');
    Route::post('/sections/copy-previous-year', [SectionController::class, 'copyPreviousYear'])->name('sections.copy-previous-year');
    Route::get('/sections/{section}', [SectionController::class, 'show'])->name('sections.show');
    Route::put('/sections/{section}', [SectionController::class, 'update'])->name('sections.update');
    Route::delete('/sections/{section}', [SectionController::class, 'destroy'])->name('sections.destroy');
    Route::post('/sections/{section}/archive', [SectionController::class, 'archive'])->name('sections.archive');
    Route::post('/sections/{section}/restore', [SectionController::class, 'restore'])->name('sections.restore');
    Route::post('/sections/{section}/enroll', [SectionController::class, 'enroll'])->name('sections.enroll');
    Route::put('/sections/{section}/assignments', [TeachingAssignmentController::class, 'bulk'])->name('sections.assignments.bulk');

    Route::get('/teaching-assignments', [TeachingAssignmentController::class, 'index'])->name('teaching-assignments.index');
    Route::post('/teaching-assignments', [TeachingAssignmentController::class, 'store'])->name('teaching-assignments.store');
    Route::put('/teaching-assignments/{teachingAssignment}', [TeachingAssignmentController::class, 'update'])->name('teaching-assignments.update');
    Route::delete('/teaching-assignments/{teachingAssignment}', [TeachingAssignmentController::class, 'destroy'])->name('teaching-assignments.destroy');

    Route::get('/documents', [DocumentRequestController::class, 'index'])->name('documents.index');
    Route::post('/documents', [DocumentRequestController::class, 'store'])->name('documents.store');
    Route::post('/documents/{documentRequest}/submit-for-approval', [DocumentRequestController::class, 'submitForApproval'])->name('documents.submit-for-approval');
    Route::get('/documents/{documentRequest}/download', [DocumentRequestController::class, 'download'])->name('documents.download');
    // §7.2 Statement of Marks: prepared here, printed while the Principal's issuance control is on.
    Route::post('/statements-of-marks', [StatementOfMarksController::class, 'store'])->name('statements.store');
    Route::put('/statements-of-marks/{statement}', [StatementOfMarksController::class, 'update'])->name('statements.update');
    Route::get('/statements-of-marks/{statement}/preview', [StatementOfMarksController::class, 'preview'])->name('statements.preview');
    Route::post('/statements-of-marks/{statement}/print', [StatementOfMarksController::class, 'print'])->name('statements.print');

    Route::get('/promotions', [PromotionBatchController::class, 'index'])->name('promotions.index');
    Route::get('/promotions/{section}/create', [PromotionBatchController::class, 'create'])->name('promotions.create');
    Route::post('/promotions/{section}', [PromotionBatchController::class, 'store'])->name('promotions.store');

    Route::get('/announcements', [RegistrarAnnouncementController::class, 'index'])->name('announcements.index');
    Route::post('/announcements', [RegistrarAnnouncementController::class, 'store'])->name('announcements.store');

    Route::get('/attendance-corrections', [AttendanceCorrectionController::class, 'index'])->name('attendance-corrections.index');
    // Lesson attendance PR 1: any lesson of the year up to today, also after the teachers' window and in a locked term.
    Route::get('/lesson-attendance', [\App\Http\Controllers\LessonAttendanceController::class, 'index'])->name('lesson-attendance.index');
    Route::post('/lesson-attendance', [\App\Http\Controllers\LessonAttendanceController::class, 'store'])->name('lesson-attendance.store');
    Route::put('/attendance-corrections/{attendanceRecord}', [AttendanceCorrectionController::class, 'update'])->name('attendance-corrections.update');

    // Academic calendar — Registrar creates/edits; Admin approves & publishes.
    Route::get('/calendar', [RegistrarCalendarController::class, 'index'])->name('calendar.index');
    Route::post('/calendar', [RegistrarCalendarController::class, 'store'])->name('calendar.store');
    Route::put('/calendar/{calendarEvent}', [RegistrarCalendarController::class, 'update'])->name('calendar.update');
    Route::delete('/calendar/{calendarEvent}', [RegistrarCalendarController::class, 'destroy'])->name('calendar.destroy');
});

// --- TEACHER ---
Route::middleware(['auth', 'role:teacher'])->prefix('teacher')->name('teacher.')->group(function () {
    Route::get('/timetable', [\App\Http\Controllers\Teacher\TeacherTimetableController::class, 'index'])->name('timetable.index');
    Route::get('/timetable/pdf', [\App\Http\Controllers\TimetablePdfController::class, 'mine'])->name('timetable.pdf');
    Route::get('/dashboard', [TeacherDashboardController::class, 'index'])->name('dashboard');

    Route::get('/classes', [TeacherClassesController::class, 'index'])->name('classes.index');

    Route::get('/attendance', [TeacherAttendanceController::class, 'index'])->name('attendance.index');
    Route::post('/attendance', [TeacherAttendanceController::class, 'store'])->name('attendance.store');
    Route::get('/lesson-attendance', [\App\Http\Controllers\LessonAttendanceController::class, 'index'])->name('lesson-attendance.index');
    Route::post('/lesson-attendance', [\App\Http\Controllers\LessonAttendanceController::class, 'store'])->name('lesson-attendance.store');
    // Lesson attendance PR 2: the homeroom teacher's class by subject.
    Route::get('/lesson-attendance/by-subject', [\App\Http\Controllers\LessonAttendanceController::class, 'subjects'])->name('lesson-attendance.subjects');
    Route::post('/attendance/notices/{absenceNotice}/acknowledge', [TeacherAttendanceController::class, 'acknowledge'])->name('attendance.acknowledge');
    Route::post('/attendance/notices/{absenceNotice}/excuse', [TeacherAttendanceController::class, 'excuse'])->name('attendance.excuse');

    Route::get('/gradebook', [TeacherGradebookController::class, 'index'])->name('gradebook.index');
    Route::post('/gradebook/categories', [TeacherGradebookController::class, 'storeCategory'])->name('gradebook.categories.store');
    Route::delete('/gradebook/categories/{assessmentCategory}', [TeacherGradebookController::class, 'destroyCategory'])->name('gradebook.categories.destroy');
    Route::post('/gradebook/assessments', [TeacherGradebookController::class, 'storeAssessment'])->name('gradebook.assessments.store');
    Route::patch('/gradebook/assessments/{assessment}', [TeacherGradebookController::class, 'updateAssessment'])->name('gradebook.assessments.update');
    Route::delete('/gradebook/assessments/{assessment}', [TeacherGradebookController::class, 'destroyAssessment'])->name('gradebook.assessments.destroy');
    Route::patch('/gradebook/assessments/{assessment}/move', [TeacherGradebookController::class, 'moveAssessment'])->name('gradebook.assessments.move');
    Route::post('/gradebook/assessments/{assessment}/restore', [TeacherGradebookController::class, 'restoreAssessment'])->name('gradebook.assessments.restore');
    Route::post('/gradebook/categories/{assessmentCategory}/restore', [TeacherGradebookController::class, 'restoreCategory'])->name('gradebook.categories.restore');
    Route::get('/gradebook/assessments/{assessment}/scores', [TeacherGradebookController::class, 'itemScores'])->name('gradebook.assessments.scores');
    Route::put('/gradebook/assessments/{assessment}/scores', [TeacherGradebookController::class, 'saveItemScores'])->name('gradebook.assessments.scores.save');
    Route::get('/gradebook/assessments/{assessment}/scores-template', [TeacherGradebookController::class, 'scoresTemplate'])->name('gradebook.assessments.scores-template');
    Route::post('/gradebook/assessments/{assessment}/scores-import', [TeacherGradebookController::class, 'importScores'])->name('gradebook.assessments.scores-import');
    Route::post('/gradebook/scores', [TeacherGradebookController::class, 'saveScores'])->name('gradebook.scores.store');
    Route::post('/gradebook/comments', [TeacherGradebookController::class, 'saveComment'])->name('gradebook.comments.store');
    Route::post('/gradebook/comments/all', [TeacherGradebookController::class, 'saveComments'])->name('gradebook.comments.store-all');
    Route::put('/gradebook/words', [TeacherGradebookController::class, 'saveWords'])->name('gradebook.words.save');
    Route::post('/gradebook/change-requests', [GradeChangeRequestController::class, 'store'])->name('gradebook.change-requests.store');
    Route::post('/gradebook/reopenings/{reopening}/done', [\App\Http\Controllers\TermReopeningController::class, 'done'])->name('gradebook.reopenings.done');
    Route::post('/gradebook/change-requests/{gradeChangeRequest}/cancel', [GradeChangeRequestController::class, 'cancel'])->name('gradebook.change-requests.cancel');

    Route::get('/announcements', [TeacherAnnouncementController::class, 'index'])->name('announcements.index');
    Route::post('/announcements', [TeacherAnnouncementController::class, 'store'])->name('announcements.store');

    Route::get('/leave', [TeacherLeaveRequestController::class, 'index'])->name('leave.index');
    Route::post('/leave', [TeacherLeaveRequestController::class, 'store'])->name('leave.store');
    Route::put('/leave/{leaveRequest}', [TeacherLeaveRequestController::class, 'update'])->name('leave.update');
    Route::post('/leave/{leaveRequest}/cancel', [TeacherLeaveRequestController::class, 'cancel'])->name('leave.cancel');
});

// --- TREASURER ---
Route::middleware(['auth', 'role:treasurer'])->prefix('treasurer')->name('treasurer.')->group(function () {
    Route::get('/dashboard', [TreasurerDashboardController::class, 'index'])->name('dashboard');

    Route::get('/info/source-prep', [FinanceInfoController::class, 'sourcePrep'])->name('info.source-prep');
    Route::get('/info/visibility-rules', [FinanceInfoController::class, 'visibilityRules'])->name('info.visibility-rules');
    Route::put('/info/visibility-rules/policy', [FinanceInfoController::class, 'updatePolicy'])->name('info.visibility-policy');

    // §10 fee schedule: the Treasurer edits and publishes it; reference data only.
    Route::get('/fee-schedule', [FeeScheduleController::class, 'index'])->name('fee-schedule.index');
    Route::put('/fee-schedule/{feeSchedule}', [FeeScheduleController::class, 'update'])->name('fee-schedule.update');
    Route::post('/fee-schedule/start/{academicYear}', [FeeScheduleController::class, 'start'])->name('fee-schedule.start');
    Route::post('/fee-schedule/{feeSchedule}/publish', [FeeScheduleController::class, 'publish'])->name('fee-schedule.publish');
    Route::post('/fee-schedule/{feeSchedule}/unpublish', [FeeScheduleController::class, 'unpublish'])->name('fee-schedule.unpublish');

    // Sun Accounts ledger (sdp_doc/YASIS_Sun_Finance_Import.md): upload, summary, import, review, match, overrides.
    Route::get('/ledger', [SunLedgerController::class, 'index'])->name('ledger.index');
    Route::post('/ledger/upload', [SunLedgerController::class, 'upload'])->name('ledger.upload');
    Route::post('/ledger/import', [SunLedgerController::class, 'import'])->name('ledger.import');
    Route::post('/ledger/cancel', [SunLedgerController::class, 'cancel'])->name('ledger.cancel');
    Route::get('/ledger/review', [SunLedgerController::class, 'review'])->name('ledger.review');
    Route::get('/ledger/accounts', [SunLedgerController::class, 'accounts'])->name('ledger.accounts');
    Route::get('/ledger/accounts/{account}', [SunLedgerController::class, 'account'])->name('ledger.account');
    Route::get('/ledger/accounts/{account}/changes', [SunLedgerController::class, 'changes'])->name('ledger.changes');
    Route::post('/ledger/accounts/{account}/link', [SunLedgerController::class, 'link'])->name('ledger.link');
    Route::post('/ledger/accounts/{account}/unlink', [SunLedgerController::class, 'unlink'])->name('ledger.unlink');
    Route::post('/ledger/accounts/{account}/not-isms', [SunLedgerController::class, 'notIsms'])->name('ledger.not-isms');
    Route::put('/ledger/lines/{line}', [SunLedgerController::class, 'line'])->name('ledger.line');
    Route::post('/ledger/reviews/{review}/same', [SunLedgerController::class, 'reviewSame'])->name('ledger.review.same');
    Route::post('/ledger/reviews/{review}/relink', [SunLedgerController::class, 'reviewRelink'])->name('ledger.review.relink');
    Route::put('/ledger/settings', [SunLedgerController::class, 'saveSettings'])->name('ledger.settings');
    Route::get('/ledger/categories', [SunLedgerController::class, 'categories'])->name('ledger.categories');
    Route::put('/ledger/categories', [SunLedgerController::class, 'saveCategories'])->name('ledger.categories.update');
    Route::post('/ledger/categories/reapply', [SunLedgerController::class, 'reapply'])->name('ledger.categories.reapply');
    Route::post('/ledger/{batch}/publish', [SunLedgerController::class, 'publish'])->name('ledger.publish');
    Route::post('/ledger/{batch}/unpublish', [SunLedgerController::class, 'publish'])->name('ledger.unpublish');
    Route::post('/ledger/{batch}/revert', [SunLedgerController::class, 'revert'])->name('ledger.revert');
    Route::get('/ledger/{batch}/download', [SunLedgerController::class, 'download'])->name('ledger.download');

    // The CSV import is retired (phase 8b-2): its pages redirect to the Sun ledger ones. The old
    // import_batches and imported_fee_records tables are kept untouched until a clean-up PR.
    Route::redirect('/import', '/treasurer/ledger')->name('import.index');
    Route::redirect('/import-template', '/treasurer/info/source-prep')->name('import-template');

    Route::redirect('/validate', '/treasurer/ledger/review')->name('validate.index');

    Route::redirect('/records', '/treasurer/ledger/accounts')->name('records.index');
    Route::get('/records/{student}', fn (App\Models\Student $student) => redirect()->route('treasurer.ledger.accounts', ['search' => $student->student_id_number]))->name('records.show');

    Route::redirect('/history', '/treasurer/ledger')->name('history.index');

    Route::get('/reports', [FeeReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/outstanding', [FeeReportController::class, 'downloadOutstanding'])->name('reports.outstanding');
    Route::redirect('/reports/aging', '/treasurer/reports')->name('reports.aging');
    Route::get('/reports/find-statement', [FeeReportController::class, 'findStatement'])->name('reports.find-statement');
    Route::get('/reports/statement/{student}', [FeeReportController::class, 'downloadStatement'])->name('reports.statement');
});

// --- HR OFFICE ---
Route::middleware(['auth', 'role:hr_office'])->prefix('hr_office')->name('hr_office.')->group(function () {
    Route::get('/dashboard', [HrDashboardController::class, 'index'])->name('dashboard');

    Route::get('/staff', [StaffRecordController::class, 'index'])->name('staff.index');
    Route::get('/staff/create', [StaffRecordController::class, 'create'])->name('staff.create');
    Route::post('/staff', [StaffRecordController::class, 'store'])->name('staff.store');
    Route::get('/staff/{staffProfile}/panel', [StaffRecordController::class, 'panel'])->name('staff.panel');
    Route::get('/staff/{staffProfile}', [StaffRecordController::class, 'show'])->name('staff.show');
    Route::put('/staff/{staffProfile}/status', [StaffRecordController::class, 'updateStatus'])->name('staff.status');

    Route::get('/attendance', [HrStaffAttendanceController::class, 'index'])->name('attendance.index');
    Route::post('/attendance', [HrStaffAttendanceController::class, 'store'])->name('attendance.store');
    Route::get('/attendance/staff/{staffProfile}', [HrStaffAttendanceController::class, 'staff'])->name('attendance.staff');

    Route::get('/leave', [HrLeaveManagementController::class, 'index'])->name('leave.index');
    // Phase 10c: every staff member's leave balances, CSV, adjusting one allocation, reminding by hand.
    Route::get('/leave/balances', [LeaveBalanceController::class, 'index'])->name('leave.balances');
    Route::get('/leave/balances.csv', [LeaveBalanceController::class, 'csv'])->name('leave.balances.csv');
    Route::post('/leave/balances/adjust', [LeaveBalanceController::class, 'adjust'])->name('leave.balances.adjust');
    Route::post('/leave/balances/remind', [LeaveBalanceController::class, 'remind'])->name('leave.balances.remind');
    Route::post('/leave/on-behalf', [HrLeaveManagementController::class, 'submitOnBehalf'])->name('leave.submit-on-behalf');
    Route::post('/leave/{leaveRequest}/approve', [HrLeaveManagementController::class, 'approve'])->name('leave.approve');
    Route::post('/leave/{leaveRequest}/reject', [HrLeaveManagementController::class, 'reject'])->name('leave.reject');
});

// --- PRINCIPAL ---
Route::middleware(['auth', 'role:principal'])->prefix('principal')->name('principal.')->group(function () {
    // Timetable PR 3: read-only timetables (the whole school on a day, a class, a teacher).
    Route::get('/timetables', [\App\Http\Controllers\LeaderTimetableController::class, 'index'])->name('timetables.index');
    Route::get('/timetables/classes/{section}', [\App\Http\Controllers\LeaderTimetableController::class, 'section'])->name('timetables.class');
    Route::get('/timetables/teachers/{staffProfile}', [\App\Http\Controllers\LeaderTimetableController::class, 'teacher'])->name('timetables.teacher');
    Route::get('/timetables/classes/{section}/pdf', [\App\Http\Controllers\TimetablePdfController::class, 'section'])->name('timetables.class.pdf');
    Route::get('/timetables/teachers/{staffProfile}/pdf', [\App\Http\Controllers\TimetablePdfController::class, 'teacher'])->name('timetables.teacher.pdf');
    Route::get('/dashboard', [PrincipalDashboardController::class, 'index'])->name('dashboard');

    Route::get('/approvals', [PrincipalApprovalController::class, 'index'])->name('approvals.index');
    Route::post('/approvals/promotions/{promotionBatch}/approve', [PrincipalApprovalController::class, 'approvePromotion'])->name('approvals.promotions.approve');
    Route::post('/approvals/promotions/{promotionBatch}/reject', [PrincipalApprovalController::class, 'rejectPromotion'])->name('approvals.promotions.reject');
    Route::post('/approvals/promotions/{promotionBatch}/graduates/{student}/undo', [PrincipalApprovalController::class, 'undoGraduation'])->name('approvals.promotions.undo-graduation');
    Route::post('/approvals/transcripts/{documentRequest}/approve', [PrincipalApprovalController::class, 'approveTranscript'])->name('approvals.transcripts.approve');
    Route::post('/approvals/transcripts/{documentRequest}/reject', [PrincipalApprovalController::class, 'rejectTranscript'])->name('approvals.transcripts.reject');
    Route::post('/approvals/grade-changes/{gradeChangeRequest}/approve', [PrincipalApprovalController::class, 'approveGradeChange'])->name('approvals.grade-changes.approve');
    Route::post('/approvals/grade-changes/{gradeChangeRequest}/reject', [PrincipalApprovalController::class, 'rejectGradeChange'])->name('approvals.grade-changes.reject');

    // Usability review: staff attendance, read-only, without HR's remarks.
    Route::get('/staff-attendance', [PrincipalStaffAttendanceController::class, 'index'])->name('staff-attendance.index');
    Route::get('/staff-attendance/{staffProfile}', [PrincipalStaffAttendanceController::class, 'show'])->name('staff-attendance.show');

    Route::get('/board-reports', [BoardReportController::class, 'index'])->name('board-reports.index');
    Route::get('/board-reports/enrollment.pdf', [BoardReportController::class, 'enrollmentPdf'])->name('board-reports.enrollment-pdf');
    Route::get('/board-reports/religious-background.pdf', [BoardReportController::class, 'religiousPdf'])->name('board-reports.religious-pdf');

    Route::get('/announcements', [AnnouncementComposerController::class, 'index'])->name('announcements.index');
    Route::post('/announcements', [AnnouncementComposerController::class, 'store'])->name('announcements.store');

    Route::get('/governance', [GovernanceController::class, 'index'])->name('governance.index');
    Route::get('/curriculum', [CurriculumController::class, 'index'])->name('curriculum.index');
    Route::get('/grading-schemes', [GradingSchemeController::class, 'index'])->name('grading-schemes.index');
    Route::get('/gradebook-template', [GradebookTemplateController::class, 'index'])->name('gradebook-template.index');
    Route::get('/report-rules', [ReportRulesController::class, 'index'])->name('report-rules.index');
    Route::get('/timetable-settings', [\App\Http\Controllers\TimetableSettingsController::class, 'index'])->name('timetable-settings.index');
    Route::put('/governance', [GovernanceController::class, 'update'])->name('governance.update');
    Route::put('/governance/online-registration', [GovernanceController::class, 'onlineRegistration'])->name('governance.online-registration');
    Route::post('/governance/terms/{term}/lock-late', [GovernanceController::class, 'lockLate'])->name('governance.lock-late');
    Route::post('/governance/terms/{term}/lock', [GovernanceController::class, 'lockTerm'])->name('governance.lock-term');
    Route::post('/governance/terms/{term}/unlock', [GovernanceController::class, 'unlockTerm'])->name('governance.unlock-term');
    Route::post('/governance/terms/{term}/release', [GovernanceController::class, 'releaseTerm'])->name('governance.release-term');
    Route::post('/governance/terms/{term}/withdraw-release', [GovernanceController::class, 'withdrawRelease'])->name('governance.withdraw-release');
    // PR B: controlled reopen of a locked term's classes.
    Route::post('/reopenings', [\App\Http\Controllers\TermReopeningController::class, 'store'])->name('reopenings.store');
    Route::get('/reopenings/{reopening}', [\App\Http\Controllers\TermReopeningController::class, 'show'])->name('reopenings.show');
    Route::post('/reopenings/{reopening}/cancel', [\App\Http\Controllers\TermReopeningController::class, 'cancel'])->name('reopenings.cancel');
    Route::post('/reopenings/{reopening}/close', [\App\Http\Controllers\TermReopeningController::class, 'close'])->name('reopenings.close');

    Route::get('/registration/create', [PrincipalRegistrationController::class, 'create'])->name('registration.create');
    Route::post('/registration', [PrincipalRegistrationController::class, 'store'])->name('registration.store');

    Route::get('/fees', [FeeVisibilityController::class, 'index'])->name('fees.index');
    Route::get('/fees/{student}', [FeeVisibilityController::class, 'show'])->name('fees.show');
    Route::get('/classes', [ClassesController::class, 'index'])->name('classes.index');
    Route::get('/fee-schedule', [FeeScheduleController::class, 'index'])->name('fee-schedule.index');
});

// --- VP ACADEMIC ---
Route::middleware(['auth', 'role:vp_academic'])->prefix('vp_academic')->name('vp_academic.')->group(function () {
    // Timetable PR 3: read-only timetables (the whole school on a day, a class, a teacher).
    Route::get('/timetables', [\App\Http\Controllers\LeaderTimetableController::class, 'index'])->name('timetables.index');
    Route::get('/timetables/classes/{section}', [\App\Http\Controllers\LeaderTimetableController::class, 'section'])->name('timetables.class');
    Route::get('/timetables/teachers/{staffProfile}', [\App\Http\Controllers\LeaderTimetableController::class, 'teacher'])->name('timetables.teacher');
    Route::get('/timetables/classes/{section}/pdf', [\App\Http\Controllers\TimetablePdfController::class, 'section'])->name('timetables.class.pdf');
    Route::get('/timetables/teachers/{staffProfile}/pdf', [\App\Http\Controllers\TimetablePdfController::class, 'teacher'])->name('timetables.teacher.pdf');
    Route::get('/timetable-settings', [\App\Http\Controllers\TimetableSettingsController::class, 'index'])->name('timetable-settings.index');
    Route::get('/dashboard', [VpDashboardController::class, 'index'])->name('dashboard');

    Route::get('/approvals', [VpApprovalController::class, 'index'])->name('approvals.index');
    Route::post('/approvals/promotions/{promotionBatch}/approve', [VpApprovalController::class, 'approvePromotion'])->name('approvals.promotions.approve');
    Route::post('/approvals/promotions/{promotionBatch}/reject', [VpApprovalController::class, 'rejectPromotion'])->name('approvals.promotions.reject');
    Route::post('/approvals/transcripts/{documentRequest}/approve', [VpApprovalController::class, 'approveTranscript'])->name('approvals.transcripts.approve');
    Route::post('/approvals/transcripts/{documentRequest}/reject', [VpApprovalController::class, 'rejectTranscript'])->name('approvals.transcripts.reject');
    Route::post('/approvals/grade-changes/{gradeChangeRequest}/approve', [VpApprovalController::class, 'approveGradeChange'])->name('approvals.grade-changes.approve');
    Route::post('/approvals/reopenings/{reopening}/approve', [\App\Http\Controllers\TermReopeningController::class, 'approve'])->name('approvals.reopenings.approve');
    Route::post('/approvals/reopenings/{reopening}/reject', [\App\Http\Controllers\TermReopeningController::class, 'reject'])->name('approvals.reopenings.reject');
    Route::post('/approvals/grade-changes/{gradeChangeRequest}/reject', [VpApprovalController::class, 'rejectGradeChange'])->name('approvals.grade-changes.reject');

    Route::get('/subjects', [SubjectCatalogController::class, 'index'])->name('subjects.index');
    Route::post('/subjects', [SubjectCatalogController::class, 'storeSubject'])->name('subjects.store');
    Route::delete('/subjects/{subject}', [SubjectCatalogController::class, 'destroySubject'])->name('subjects.destroy');
    Route::get('/classes', [ClassesController::class, 'index'])->name('classes.index');

    // Same composer as the Principal's (shared controller and view); this group's role check
    // limits publishing here to the VP.
    Route::get('/announcements', [AnnouncementComposerController::class, 'index'])->name('announcements.index');
    Route::post('/announcements', [AnnouncementComposerController::class, 'store'])->name('announcements.store');

    Route::get('/fees', [FeeVisibilityController::class, 'index'])->name('fees.index');
    Route::get('/fees/{student}', [FeeVisibilityController::class, 'show'])->name('fees.show');
    Route::get('/fee-schedule', [FeeScheduleController::class, 'index'])->name('fee-schedule.index');
});

// --- GUARDIAN ---
Route::middleware(['auth', 'role:guardian'])->prefix('guardian')->name('guardian.')->group(function () {
    Route::get('/dashboard', [GuardianDashboardController::class, 'index'])->name('dashboard');

    Route::get('/attendance', [GuardianAttendanceController::class, 'index'])->name('attendance.index');

    Route::get('/grades', [GuardianGradeController::class, 'index'])->name('grades.index');
    Route::get('/grades/report-card', [GuardianGradeController::class, 'reportCard'])->name('grades.report-card');
    Route::get('/report-cards/{term}', [GuardianGradeController::class, 'showReportCard'])->name('report-cards.show');
    Route::post('/report-cards/{term}/acknowledge', [GuardianGradeController::class, 'acknowledge'])->name('report-cards.acknowledge');

    Route::get('/fees', [GuardianFeeController::class, 'index'])->name('fees.index');
    Route::get('/fees/statement', [GuardianFeeController::class, 'statement'])->name('fees.statement');

    Route::get('/notices', [GuardianNoticeController::class, 'index'])->name('notices.index');
    Route::get('/behavior', [GuardianBehaviorController::class, 'index'])->name('behavior.index');
    Route::get('/schedule', [\App\Http\Controllers\Guardian\GuardianScheduleController::class, 'index'])->name('schedule.index');
    Route::get('/schedule/pdf', [\App\Http\Controllers\TimetablePdfController::class, 'guardian'])->name('schedule.pdf');

    Route::get('/absence-notices', [GuardianAbsenceNoticeController::class, 'index'])->name('absence-notices.index');
    Route::post('/absence-notices', [GuardianAbsenceNoticeController::class, 'store'])->name('absence-notices.store');
    Route::put('/absence-notices/{absenceNotice}', [GuardianAbsenceNoticeController::class, 'update'])->name('absence-notices.update');
    Route::post('/absence-notices/{absenceNotice}/cancel', [GuardianAbsenceNoticeController::class, 'cancel'])->name('absence-notices.cancel');
});

// --- STUDENT ---
Route::middleware(['auth', 'role:student'])->prefix('student')->name('student.')->group(function () {
    Route::get('/dashboard', [StudentDashboardController::class, 'index'])->name('dashboard');

    Route::get('/grades', [StudentGradeController::class, 'index'])->name('grades.index');
    Route::get('/grades/report-card', [StudentGradeController::class, 'reportCard'])->name('grades.report-card');
    Route::get('/report-cards/{term}', [StudentGradeController::class, 'showReportCard'])->name('report-cards.show');

    Route::get('/schedule', [StudentScheduleController::class, 'index'])->name('schedule.index');
    Route::get('/schedule/pdf', [\App\Http\Controllers\TimetablePdfController::class, 'student'])->name('schedule.pdf');
    Route::get('/fees', [StudentFeeController::class, 'index'])->name('fees.index');
    Route::get('/fees/statement', [StudentFeeController::class, 'statement'])->name('fees.statement');
    Route::get('/attendance', [StudentAttendanceController::class, 'index'])->name('attendance.index');
    Route::get('/notices', [StudentNoticeController::class, 'index'])->name('notices.index');
    Route::get('/behavior', [StudentBehaviorController::class, 'index'])->name('behavior.index');
});

// Advisor review, 4 December 2026, point 5: an unknown address shows the school's 404 page inside
// the web middleware, so a signed-in user gets their menu and dashboard link, and the public pages'
// language choice applies (?lang= works there too).
// - An address that exists, asked for with the wrong method, is still 405 (with Allow), as Laravel
//   answers without a fallback.
// - Any method reaches it, and it skips the CSRF check: it only ever refuses, and a POST to an
//   unknown address should say "not found", not "page expired".
Route::any('{fallbackPlaceholder}', function (Illuminate\Http\Request $request) {
    $allowed = collect(Route::getRoutes()->getRoutes())
        ->reject(fn (Illuminate\Routing\Route $route) => $route->isFallback)
        ->filter(fn (Illuminate\Routing\Route $route) => $route->matches($request, false))
        ->flatMap(fn (Illuminate\Routing\Route $route) => $route->methods())
        ->unique()->values()->all();

    if ($allowed !== []) {
        throw new Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException($allowed);
    }

    abort(404);
})->where('fallbackPlaceholder', '.*')->fallback()
    ->middleware(SetPublicLocale::class)
    ->withoutMiddleware(Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
