<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\Enrollment;
use App\Models\Section;
use App\Models\Student;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

class TeacherDashboardTest extends TestCase
{
    use RefreshDatabase, SeedsCoreData;

    public function test_dashboard_flags_students_with_three_consecutive_absences(): void
    {
        $this->seedRoles();
        $department = $this->seedDepartment();
        $term = $this->seedAcademicCalendar();
        $teacher = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local');

        $section = Section::create(['academic_year_id' => $term->academic_year_id, 'department_id' => $department->id, 'name' => 'Grade 9-A', 'capacity' => 35]);
        $subject = Subject::create(['code' => 'MATH9', 'name' => 'Mathematics', 'department_id' => $department->id]);
        TeachingAssignment::create(['section_id' => $section->id, 'subject_id' => $subject->id, 'teacher_id' => $teacher->id]);

        $chronic = Student::create(['student_id_number' => 'C-0001', 'name' => 'Chronic Absentee', 'admission_date' => now()->subYear(), 'department_id' => $department->id, 'enrollment_status' => 'Enrolled']);
        $regular = Student::create(['student_id_number' => 'C-0002', 'name' => 'Regular Attender', 'admission_date' => now()->subYear(), 'department_id' => $department->id, 'enrollment_status' => 'Enrolled']);
        Enrollment::create(['student_id' => $chronic->id, 'section_id' => $section->id, 'status' => 'Active']);
        Enrollment::create(['student_id' => $regular->id, 'section_id' => $section->id, 'status' => 'Active']);

        foreach ([2, 1, 0] as $daysAgo) {
            AttendanceRecord::create([
                'student_id' => $chronic->id, 'section_id' => $section->id, 'term_id' => $term->id,
                'attendance_date' => today()->subDays($daysAgo)->toDateString(), 'status' => 'Absent', 'recorded_by' => $teacher->id,
            ]);
            AttendanceRecord::create([
                'student_id' => $regular->id, 'section_id' => $section->id, 'term_id' => $term->id,
                'attendance_date' => today()->subDays($daysAgo)->toDateString(), 'status' => 'Present', 'recorded_by' => $teacher->id,
            ]);
        }

        $response = $this->actingAs($teacher->user)->get('/teacher/dashboard');

        $response->assertOk()
            ->assertSee('Consecutive absences')
            ->assertSee('Chronic Absentee')
            ->assertDontSee('Regular Attender');
    }

    public function test_consecutive_absences_count_each_students_three_newest_records_only(): void
    {
        $this->seedRoles();
        $department = $this->seedDepartment();
        $term = $this->seedAcademicCalendar();
        $teacher = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local');
        $subject = Subject::create(['code' => 'MATH9', 'name' => 'Mathematics', 'department_id' => $department->id]);
        $classes = [];
        foreach (['Grade 9-A', 'Grade 9-B'] as $name) {
            $classes[] = $section = Section::create(['academic_year_id' => $term->academic_year_id, 'department_id' => $department->id, 'name' => $name, 'capacity' => 35]);
            TeachingAssignment::create(['section_id' => $section->id, 'subject_id' => $subject->id, 'teacher_id' => $teacher->id]);
        }

        // Five school days, oldest first; the last three are the newest.
        $pupils = [
            'Invented Three' => ['Present', 'Present', 'Absent', 'Absent', 'Absent'],
            'Invented Four' => ['Present', 'Absent', 'Absent', 'Absent', 'Absent'],
            'Invented Two' => ['Absent', 'Present', 'Present', 'Absent', 'Absent'],
            'Invented Gap' => ['Absent', 'Absent', 'Absent', 'Present', 'Absent'],
            'Invented Older' => ['Absent', 'Absent', 'Absent', 'Present', 'Present'],
            'Invented Short' => [null, null, null, 'Absent', 'Absent'],
            'Invented Two Classes' => ['Present', 'Present', 'Absent', 'Absent', 'Absent'],
        ];
        foreach ($pupils as $name => $days) {
            $student = Student::create(['student_id_number' => 'C-'.fake()->unique()->numberBetween(1000, 9999), 'name' => $name, 'admission_date' => now()->subYear(), 'department_id' => $department->id, 'enrollment_status' => 'Enrolled']);
            Enrollment::create(['student_id' => $student->id, 'section_id' => $classes[0]->id, 'status' => 'Active']);
            foreach ($days as $i => $status) {
                if ($status !== null) {
                    AttendanceRecord::create(['student_id' => $student->id, 'section_id' => $classes[0]->id, 'term_id' => $term->id,
                        'attendance_date' => today()->subDays(4 - $i)->toDateString(), 'status' => $status, 'recorded_by' => $teacher->id]);
                }
            }
            if ($name === 'Invented Two Classes') {
                // Present in the teacher's other class today: the newest three are no longer all absences.
                Enrollment::create(['student_id' => $student->id, 'section_id' => $classes[1]->id, 'status' => 'Active']);
                AttendanceRecord::create(['student_id' => $student->id, 'section_id' => $classes[1]->id, 'term_id' => $term->id,
                    'attendance_date' => today()->toDateString(), 'status' => 'Present', 'recorded_by' => $teacher->id]);
            }
        }

        $page = $this->actingAs($teacher->user)->get('/teacher/dashboard')->assertOk()->assertSee('Consecutive absences');
        $page->assertSee('Invented Three')->assertSee('Invented Four');
        foreach (['Invented Two', 'Invented Gap', 'Invented Older', 'Invented Short', 'Invented Two Classes'] as $name) {
            $page->assertDontSee($name);
        }
    }
}
