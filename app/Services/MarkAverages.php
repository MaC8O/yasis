<?php

namespace App\Services;

use App\Models\AcademicYear;
use Illuminate\Support\Facades\DB;

/**
 * The average mark on the Principal's and VP's dashboards: each mark as a percentage of its item's
 * maximum (an item without a maximum counts as 0, as before), averaged over one school year's marks.
 * Worked out by the database: loading every mark as a record took about 2 s on 1,100 students
 * (load test, 10 December). The owner's decision, 10 December: the current school year only, and
 * the dashboards say which year.
 */
class MarkAverages
{
    /** The whole school, or null when the year has no marks yet (the dashboard shows a dash). */
    public function forYear(AcademicYear $year): ?float
    {
        $row = $this->marks($year)->selectRaw('COUNT(*) AS marks, '.$this->average().' AS average')->first();

        return (int) $row->marks > 0 ? round((float) $row->average, 1) : null;
    }

    /**
     * Per department of the students the marks belong to.
     *
     * @return array<int, array{average: float, marks: int}> department id => average and number of marks (departments with marks only)
     */
    public function byDepartment(AcademicYear $year): array
    {
        // Each student's marks are added up first, then the students by department: the same
        // average as over all the marks, without the database reading every student's older marks.
        $perStudent = $this->marks($year)->groupBy('grades.student_id')
            ->selectRaw('grades.student_id AS student_id, COUNT(*) AS marks, SUM('.$this->percentage().') AS total');

        return DB::query()->fromSub($perStudent, 'per_student')
            ->join('students', 'students.id', '=', 'per_student.student_id')
            ->groupBy('students.department_id')
            ->selectRaw('students.department_id AS department_id, SUM(per_student.marks) AS marks, SUM(per_student.total) / SUM(per_student.marks) AS average')
            ->get()
            ->mapWithKeys(fn ($row) => [(int) $row->department_id => ['average' => round((float) $row->average, 1), 'marks' => (int) $row->marks]])
            ->all();
    }

    private function marks(AcademicYear $year)
    {
        return DB::table('grades')
            ->join('assessments', 'assessments.id', '=', 'grades.assessment_id')
            ->join('assessment_categories', 'assessment_categories.id', '=', 'assessments.category_id')
            ->join('terms', 'terms.id', '=', 'assessment_categories.term_id')
            ->where('terms.academic_year_id', $year->id);
    }

    private function average(): string
    {
        return 'AVG('.$this->percentage().')';
    }

    /** A mark as a percentage of its item's maximum; an item without a maximum counts as 0. */
    private function percentage(): string
    {
        return 'CASE WHEN assessments.max_score > 0 THEN CAST(grades.score AS DOUBLE) / assessments.max_score * 100 ELSE 0 END';
    }
}
