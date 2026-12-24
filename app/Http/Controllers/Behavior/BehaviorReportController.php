<?php

namespace App\Http\Controllers\Behavior;

use App\Http\Controllers\Controller;
use App\Http\Requests\Behavior\PointsRequest;
use App\Http\Requests\Behavior\ReasonRequest;
use App\Http\Requests\Behavior\StoreReportRequest;
use App\Http\Requests\Behavior\VpCreateReportRequest;
use App\Models\BehaviorCategory;
use App\Models\BehaviorReport;
use App\Models\Student;
use App\Models\User;
use App\Services\Behavior\BehaviorAccess;
use App\Services\Behavior\BehaviorService;
use App\Services\ClassCheck;
use App\Services\TeacherScope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class BehaviorReportController extends Controller
{
    public function __construct(private BehaviorService $behavior, private BehaviorAccess $access, private ClassCheck $check) {}

    /** One report. Teachers can always open reports they wrote, even for students no longer in their scope. */
    public function show(Request $request, BehaviorReport $report)
    {
        if (! $this->access->canViewReport($request->user(), $report)) {
            throw new AuthorizationException('You do not have access to this report.');
        }

        return view('behavior.reports.show', [
            'report' => $report->load(['student', 'category', 'reporter.user', 'reviewer.user', 'voider.user', 'versions.category', 'deduction.restorations']),
            'canOpenStudent' => $this->access->canViewStudent($request->user(), $report->student),
        ]);
    }

    // ---- Teacher

    public function create(Request $request, string $student)
    {
        $student = Student::findBasic($student);
        $this->access->assertTeacherCanReport($request->user(), $student);

        return view('behavior.reports.form', [
            'student' => $student, 'report' => null,
            'categories' => BehaviorCategory::active()->ordered()->get(),
        ]);
    }

    public function store(StoreReportRequest $request, string $student)
    {
        $student = Student::findBasic($student);
        $data = $request->validatedReport();
        $this->assertCanReport($request->user(), $student, $data);
        $report = $this->behavior->submitReport($request->user(), $student, $data);

        return redirect()->route('behavior.reports.show', $report)
            ->with('status', "Report submitted. {$student->name} and their guardians can see it as “Awaiting review”; it does not change the score until the Vice Principal reviews it.");
    }

    /**
     * A student who left or moved while the teacher was writing: the form can't be opened again for
     * them, so the teacher goes to the Behavior page, where what they typed is shown. Any other
     * student is a 403. Both are recorded.
     */
    private function assertCanReport(User $user, Student $student, array $data): void
    {
        $inClass = $this->access->teacherStudentIds($user->id);
        $sections = app(TeacherScope::class)->sections($user);
        if (! $inClass->contains($student->id) && $this->check->names($sections, collect([$student->id]))->isNotEmpty()) {
            $category = BehaviorCategory::whereKey($data['behavior_category_id'])->value('name');
            $this->check->assertOnList($user, 'Behaviour report', $sections, [$student->id => Carbon::parse($data['incident_date'])->format('j M Y').' · '.$category.' · '.$data['description']
                .(($data['is_office_referral'] ?? false) ? ' · Sent to the office' : '')], $inClass, single: true, to: route('behavior.index'));
        }
        $this->check->guard($user, 'Behaviour report', fn () => $this->access->assertTeacherCanReport($user, $student), null, [$student->id], ClassCheck::NOT_IN_CLASS);
    }

    /** Only the teacher who wrote a report edits or withdraws it, also after the student left their class. */
    private function assertWrote(User $user, BehaviorReport $report, string $verb): void
    {
        $this->check->guard($user, ucfirst($verb).' a behaviour report', function () use ($user, $report, $verb) {
            if ((int) $report->reported_by !== (int) $user->id || $report->source !== 'Teacher') {
                throw new AuthorizationException("You can only {$verb} reports you wrote yourself.");
            }
        }, null, [$report->student_id], ClassCheck::NOT_THEIR_OWN, ['behavior_report' => $report->id]);
    }

    public function edit(Request $request, BehaviorReport $report)
    {
        if ((int) $report->reported_by !== (int) $request->user()->id || $report->source !== 'Teacher') {
            throw new AuthorizationException('You can only edit reports you wrote yourself.');
        }

        $categories = BehaviorCategory::active()->ordered()->get();
        if (! $categories->contains('id', $report->behavior_category_id)) {
            $categories->push($report->category); // keep a since-deactivated category selectable as-is
        }

        return view('behavior.reports.form', ['student' => $report->student, 'report' => $report, 'categories' => $categories]);
    }

    public function update(StoreReportRequest $request, BehaviorReport $report)
    {
        $this->assertWrote($request->user(), $report, 'edit');
        $this->behavior->editReport($request->user(), $report, $request->validatedReport());

        return redirect()->route('behavior.reports.show', $report)->with('status', 'Report updated. The earlier version is kept and shown on the report.');
    }

    public function void(ReasonRequest $request, BehaviorReport $report)
    {
        $this->assertWrote($request->user(), $report, 'withdraw');
        $this->behavior->voidReport($request->user(), $report, $request->reason());

        return redirect()->route('behavior.reports.show', $report)->with('status', 'Report withdrawn. It stays visible as “Withdrawn” with your reason.');
    }

    // ---- VP

    public function vpStore(VpCreateReportRequest $request, string $student)
    {
        $student = Student::findBasic($student);
        $entry = $this->behavior->createAndDeduct($request->user(), $student, $request->validatedReport(), (int) $request->validated('points'), trim($request->validated('reason')));

        return redirect()->route('behavior.students.show', $student)->with('status', $this->deductedMessage($entry));
    }

    public function dismiss(ReasonRequest $request, BehaviorReport $report)
    {
        $this->behavior->dismiss($request->user(), $report, $request->reason());

        return back()->with('status', 'Report dismissed with no deduction.');
    }

    public function deduct(PointsRequest $request, BehaviorReport $report)
    {
        $entry = $this->behavior->deduct($request->user(), $report, (int) $request->validated('points'), trim($request->validated('reason')));

        return back()->with('status', $this->deductedMessage($entry));
    }

    private function deductedMessage($entry): string
    {
        return $entry->points_applied < $entry->points_requested
            ? "{$entry->points_requested} points entered, but the score was {$entry->score_before}, so {$entry->points_applied} were applied. Score is now 0."
            : "{$entry->points_applied} point(s) deducted. Score is now {$entry->score_after}.";
    }
}
