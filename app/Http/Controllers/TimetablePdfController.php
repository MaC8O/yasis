<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Guardian\Concerns\ResolvesChild;
use App\Http\Controllers\Student\Concerns\ResolvesOwnStudent;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\TimetableRule;
use App\Services\TimetablePdf;
use App\Services\TimetableWeek;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Timetable PR 4: "Download PDF" on every timetable page. Who prints what is set by the routes' role
 * groups and checked again here:
 * - Registrar, Principal, VP Academic: any class of the active year, any teacher;
 * - a teacher: their own week only;
 * - a student: their own class (their own track in Grades 10 to 12);
 * - a guardian: a linked child's class, with teachers' names only while L31 says yes.
 * The week is the one the page shows (?week= or the leaders' ?date=), else this week.
 */
class TimetablePdfController extends Controller
{
    use ResolvesChild, ResolvesOwnStudent;

    public function __construct(private TimetablePdf $pdf) {}

    public function section(Request $request, Section $section)
    {
        abort_unless($request->user()->hasAnyRole(['registrar', 'principal', 'vp_academic']), 403);

        return $this->pdf->forSection($section->loadMissing('gradeLevel'), $this->monday($request));
    }

    public function teacher(Request $request, StaffProfile $staffProfile)
    {
        abort_unless($request->user()->hasAnyRole(['registrar', 'principal', 'vp_academic']), 403);
        abort_unless($staffProfile->user?->hasRole('teacher'), 404);

        return $this->pdf->forTeacher($staffProfile, $this->monday($request));
    }

    public function mine(Request $request)
    {
        $teacher = $request->user()->staffProfile;
        abort_unless($teacher && $request->user()->hasRole('teacher'), 403);

        return $this->pdf->forTeacher($teacher, $this->monday($request));
    }

    public function student(Request $request)
    {
        $student = $this->ownStudent($request);

        return $this->forStudent($request, $student, true);
    }

    public function guardian(Request $request)
    {
        return $this->forStudent($request, $this->selectedChild($request), TimetableRule::allows('families_see_teacher'));
    }

    private function forStudent(Request $request, Student $student, bool $teachers)
    {
        $section = Section::with('gradeLevel')->whereIn('id', $student->currentSectionIds())->first();
        abort_unless($section, 404, 'No class this school year.');

        return $this->pdf->forSection($section, $this->monday($request), TimetableWeek::trackOf($student->id, $section), $teachers);
    }

    private function monday(Request $request): Carbon
    {
        $request->validate(['week' => ['nullable', 'date'], 'date' => ['nullable', 'date']]);

        return TimetableWeek::weekOf($request->query('week') ?: $request->query('date'));
    }
}
