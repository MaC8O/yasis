<?php

namespace Database\Seeders;

use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\GradeLevel;
use App\Models\Guardian;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\StudentTrack;
use App\Models\SubjectOffering;
use App\Models\TeachingAssignment;
use App\Models\Term;
use App\Models\User;
use App\Services\SectionService;
use App\Services\TeachingAssignmentService;
use Database\Seeders\Concerns\DemoPasswords;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Full K-12 structure for Yangon Adventist Seminary (YASIS): the school is a
 * Seventh-day Adventist institution (est. 1975, Bahan Township, Yangon)
 * offering kindergarten through grade 12, accredited by the Adventist
 * Accrediting Association (AAA). This seeder builds the complete class
 * ladder — KG1 through Grade 12 — homeroom teachers, teaching
 * assignments for each class's grade-level curriculum (the school's subjects,
 * seeded by migration), Grade 11-12 elective choices, student rosters with
 * guardians, attendance history, and fee records, so every portal opens with
 * real data.
 */
class K12StructureSeeder extends Seeder
{
    public function run(): void
    {
        $year = AcademicYear::where('is_active', true)->firstOrFail();
        $departments = Department::pluck('id', 'name');

        // Grades come from the grading schemes per grade level, seeded by migration; the old
        // department grade scale is retired (its table is kept for past records).

        // ------------------------------------------------------------------
        // Academic calendar: a few representative events for the active year.
        // ------------------------------------------------------------------
        foreach ([
            ['title' => 'First Day of School', 'event_type' => 'Activity', 'start_date' => $year->terms()->orderBy('sequence')->value('start_date')],
            ['title' => 'Term 1 Examinations', 'event_type' => 'Exam', 'start_date' => now()->addWeeks(2)->toDateString(), 'end_date' => now()->addWeeks(2)->addDays(4)->toDateString()],
            ['title' => 'Parent–Teacher Conference', 'event_type' => 'Meeting', 'start_date' => now()->addWeeks(3)->toDateString()],
            ['title' => 'Founders\' Day (YASIS Event)', 'event_type' => 'Activity', 'start_date' => now()->addWeeks(4)->toDateString()],
            ['title' => 'Term Break', 'event_type' => 'Term Break', 'start_date' => now()->addWeeks(9)->toDateString(), 'end_date' => now()->addWeeks(10)->toDateString()],
            ['title' => 'Christmas Holiday', 'event_type' => 'Holiday', 'start_date' => now()->startOfYear()->addMonths(11)->addDays(24)->toDateString()],
        ] as $event) {
            \App\Models\CalendarEvent::firstOrCreate(
                ['title' => $event['title'], 'academic_year_id' => $year->id],
                array_merge($event, ['academic_year_id' => $year->id])
            );
        }

        // ------------------------------------------------------------------
        // Homeroom teachers — one per class, K-12.
        // ------------------------------------------------------------------
        $teacherNames = [
            'Naw Eh Say Paw', 'Saw Kler Htoo', 'Daw Khin Mar Lar', 'U Aung Kyaw Moe',
            'Naw Mu Mu Phaw', 'Saw David Htoo', 'Ma Phyu Phyu Win', 'U Tun Tun Oo',
            'Naw Paw Wah', 'Daw Aye Mya Thanda', 'Saw Eh Doh Soe', 'Ma Thiri Aung',
            'U Myo Min Thant', 'Naw Hser Gay Moo',
        ];

        $teachers = [];
        foreach ($teacherNames as $i => $name) {
            $teacherEmail = Str::slug($name, '.').'@yasis.edu';
            $user = User::firstOrCreate(
                ['email' => $teacherEmail],
                ['name' => $name, 'password' => DemoPasswords::hashFor($teacherEmail, 'password'), 'status' => 'Active']
            );
            $user->assignRole('teacher');

            $teachers[] = StaffProfile::firstOrCreate(
                ['id' => $user->id],
                [
                    'staff_id_number' => 'USR-01'.str_pad($i + 1, 2, '0', STR_PAD_LEFT),
                    'role_type' => 'Teacher',
                    'job_title' => 'Teacher',
                    'department_id' => null,
                    'status' => 'Active',
                    'joined_date' => now()->subYears(2 + ($i % 6))->toDateString(),
                    'phone' => '+95 9'.str_pad(770000100 + $i, 9, '0', STR_PAD_LEFT),
                ]
            );
        }

        $personal = LeaveType::where('name', 'Personal')->first();
        $sick = LeaveType::where('name', 'Sick')->first();
        foreach ($teachers as $teacher) {
            LeaveBalance::firstOrCreate(['staff_id' => $teacher->id, 'leave_type_id' => $personal->id, 'year' => now()->year], ['allocated' => 5, 'pending' => 0, 'used' => 0]);
            LeaveBalance::firstOrCreate(['staff_id' => $teacher->id, 'leave_type_id' => $sick->id, 'year' => now()->year], ['allocated' => 5, 'pending' => 0, 'used' => 0]);
        }

        // ------------------------------------------------------------------
        // Classes: the full K-12 ladder, one class per grade level (KG1 to Grade 12; Nursery and
        // Pre KG are open questions with the school). Built through the Registrar's services, so
        // the demo follows the same rules and audit trail as the Sections page (phase 11a).
        // ------------------------------------------------------------------
        $gradeLadder = [
            'Pre-School' => ['KG1', 'KG2'],
            'Elementary' => ['1', '2', '3', '4', '5'],
            'Middle School' => ['6', '7', '8'],
            'High School' => ['9', '10', '11', '12'],
        ];
        $levels = GradeLevel::all()->keyBy('code');
        $registrar = User::where('email', 'registrar@yasis.edu')->firstOrFail();
        $sectionService = app(SectionService::class);
        $assignmentService = app(TeachingAssignmentService::class);

        $sections = [];
        $teacherIdx = 0;
        foreach ($gradeLadder as $deptName => $codes) {
            foreach ($codes as $code) {
                $level = $levels[$code];
                $section = Section::where('academic_year_id', $year->id)->where('grade_level_id', $level->id)->where('letter', 'A')->first()
                    ?? $sectionService->create([
                        'academic_year_id' => $year->id, 'grade_level_id' => $level->id, 'letter' => 'A',
                        'department_id' => $departments[$deptName], 'capacity' => 30,
                        'homeroom_teacher_id' => $teachers[$teacherIdx % count($teachers)]->id,
                    ], $registrar);
                if (! $section->homeroom_teacher_id) {
                    $sectionService->update($section, ['homeroom_teacher_id' => $teachers[$teacherIdx % count($teachers)]->id], $registrar);
                }
                // Homeroom teachers belong to the department they teach in.
                StaffProfile::where('id', $section->homeroom_teacher_id)
                    ->whereNull('department_id')
                    ->update(['department_id' => $departments[$deptName]]);
                $sections[$section->name] = $section;
                $teacherIdx++;
            }
        }

        // ------------------------------------------------------------------
        // Teaching assignments — each class gets its grade level's curriculum
        // (the school's subjects, seeded by the 2026_11_26_090300 migration).
        // ------------------------------------------------------------------
        $assignIdx = 0;
        foreach ($sections as $section) {
            $curriculum = SubjectOffering::active()->where('grade_level_id', $section->grade_level_id)->ordered()->pluck('subject_id');
            foreach ($curriculum as $subjectId) {
                $teacher = $teachers[$assignIdx++ % count($teachers)];
                if (! TeachingAssignment::current()->where('section_id', $section->id)->where('subject_id', $subjectId)->exists()) {
                    $assignmentService->assign($section->id, $subjectId, $teacher->id, $registrar);
                }
            }
        }

        // ------------------------------------------------------------------
        // Student rosters: five per class with guardians (two children share
        // one family guardian), ages matched to grade level.
        // ------------------------------------------------------------------
        $firstNames = [
            'Saw Eh Kaw', 'Naw Paw Ku', 'Aung Khant', 'Su Myat', 'Kaung Htet',
            'Ei Thandar', 'Saw Doh Say', 'Naw Wah Paw', 'Min Khant', 'Hnin Yati',
            'Thura', 'May Thet', 'Saw Hsa Moo', 'Naw Say Blut', 'Zwe Pyae',
        ];
        $lastNames = ['Aung', 'Htoo', 'Lin', 'Win', 'Moe', 'Paw', 'Oo', 'Thant', 'Say', 'Myint'];
        $religions = ['Seventh-day Adventist', 'Baptist', 'Buddhist', 'Other Christian', 'Seventh-day Adventist', 'Hindu', 'Buddhist', 'Seventh-day Adventist', 'Muslim', 'Baptist'];

        // Approximate age at admission per class (KG1 4 … Grade 12 → 17).
        $gradeAges = [
            'Kindergarten 1-A' => 4, 'Kindergarten 2-A' => 5,
            'Grade 1-A' => 6, 'Grade 2-A' => 7, 'Grade 3-A' => 8, 'Grade 4-A' => 9, 'Grade 5-A' => 10,
            'Grade 6-A' => 11, 'Grade 7-A' => 12, 'Grade 8-A' => 13,
            'Grade 9-A' => 14, 'Grade 10-A' => 15, 'Grade 11-A' => 16, 'Grade 12-A' => 17,
        ];

        // Nursery held the first five students: start after them so every other demo student keeps
        // their ID and name.
        $seq = 105;
        $counter = 5;
        $pendingGuardian = null;

        foreach ($gradeLadder as $deptName => $codes) {
            foreach ($codes as $code) {
                $grade = Section::buildName($levels[$code]->name, 'A');
                $section = $sections[$grade];
                for ($i = 0; $i < 5; $i++) {
                    $idNumber = 'YAS-2026-'.str_pad($seq, 4, '0', STR_PAD_LEFT);
                    $seq++;

                    $first = $firstNames[$counter % count($firstNames)];
                    $last = $lastNames[($counter + $i) % count($lastNames)];

                    $student = Student::firstOrCreate(
                        ['student_id_number' => $idNumber],
                        [
                            'name' => $first.' '.$last,
                            'date_of_birth' => now()->subYears($gradeAges[$grade])->subMonths(($counter % 10) + 1)->toDateString(),
                            'gender' => $counter % 2 === 0 ? 'Male' : 'Female',
                            'religious_background' => $religions[$counter % count($religions)],
                            'admission_date' => now()->subYears(min($gradeAges[$grade] - 3, 3))->startOfYear()->addMonths(5)->toDateString(),
                            'department_id' => $departments[$deptName],
                            'enrollment_status' => 'Enrolled',
                        ]
                    );

                    Enrollment::firstOrCreate(
                        ['student_id' => $student->id, 'section_id' => $section->id],
                        ['status' => 'Active']
                    );

                    // Every two students share a family guardian (non-portal: Pending login).
                    if ($pendingGuardian === null) {
                        $guardianName = 'Daw '.Str::of($first)->explode(' ')->first().' '.$last;
                        $familyEmail = 'family.'.Str::lower($last).'.'.$seq.'@family.yasis.edu';
                        $guardianUser = User::firstOrCreate(
                            ['email' => $familyEmail],
                            ['name' => $guardianName, 'password' => DemoPasswords::hashFor($familyEmail), 'status' => 'Pending']
                        );
                        $guardianUser->assignRole('guardian');
                        $pendingGuardian = Guardian::firstOrCreate(
                            ['user_id' => $guardianUser->id],
                            ['relationship' => $counter % 3 === 0 ? 'Father' : 'Mother', 'phone' => '+95 9'.str_pad(660000100 + $counter, 9, '0', STR_PAD_LEFT)]
                        );
                        $pendingGuardian->students()->syncWithoutDetaching([$student->id => ['is_primary' => true]]);
                    } else {
                        $pendingGuardian->students()->syncWithoutDetaching([$student->id => ['is_primary' => true]]);
                        $pendingGuardian = null;
                    }

                    $counter++;
                }
            }
        }

        // ------------------------------------------------------------------
        // Attendance: a record for every school day of the active year so far
        // (every term from its start, up to today; school days as SchoolDays
        // counts them: Monday to Friday, without the calendar's holidays and
        // term breaks). Ordinary students have a few absences, late arrivals
        // and excused days in each term, always under both limits; a few
        // named students go over them, so the attendance flags show real
        // cases. Inserted in bulk.
        // ------------------------------------------------------------------
        $this->seedAttendance($year, $sections, $teachers[0]->id);

        // ------------------------------------------------------------------
        // Grade 10 and Grades 11-12 tracks: the first four students of each class
        // with tracks alternate science and arts; the fifth is left for the
        // Registrar to set.
        // ------------------------------------------------------------------
        $registrar = User::where('email', 'registrar@yasis.edu')->value('id');
        foreach ($sections as $section) {
            if (! $section->grade_level_id) {
                continue;
            }
            $tracks = SubjectOffering::active()->where('grade_level_id', $section->grade_level_id)
                ->whereNotNull('track')->distinct()->orderByDesc('track')->pluck('track')->values(); // science, arts
            if ($tracks->isEmpty()) {
                continue;
            }
            $studentIds = Enrollment::where('section_id', $section->id)->where('status', 'Active')->orderBy('student_id')->pluck('student_id');
            foreach ($studentIds->take(4)->values() as $i => $studentId) {
                StudentTrack::firstOrCreate(
                    ['student_id' => $studentId, 'academic_year_id' => $section->academic_year_id],
                    ['track' => $tracks[$i % $tracks->count()], 'set_by' => $registrar]
                );
            }
        }
    }

    /**
     * Section name => [roster position (1-based), absence share in the current term, absence share
     * every term]. The first two go over the term limit (more than 10% of the term's school days);
     * the third over the year limit (more than 20% of the year's), and so the term limit too.
     */
    private const OVER_THE_LIMIT = [
        'Grade 7-A' => [2, 20, 0],
        'Grade 3-A' => [3, 25, 0],
        'Grade 4-A' => [2, 35, 35],
    ];

    /** @param  array<int, Section>|\Illuminate\Support\Collection  $sections */
    private function seedAttendance(AcademicYear $year, $sections, int $fallbackRecorder): void
    {
        $schoolDays = app(\App\Services\SchoolDays::class);
        $terms = Term::where('academic_year_id', $year->id)->where('start_date', '<=', today())->orderBy('sequence')->get();
        $current = $terms->last();
        $now = now();
        $rows = [];
        $flush = function (bool $all = false) use (&$rows) {
            if (count($rows) >= 1000 || ($all && $rows)) {
                AttendanceRecord::insertOrIgnore($rows);
                $rows = [];
            }
        };

        foreach ($sections as $section) {
            $recorder = $section->homeroom_teacher_id ?? $fallbackRecorder;
            $studentIds = Enrollment::where('section_id', $section->id)->where('status', 'Active')->orderBy('student_id')->pluck('student_id')->values();
            foreach ($terms as $term) {
                $days = $schoolDays->between($term->start_date, $term->end_date->min(today()));
                $n = count($days);
                if ($n === 0) {
                    continue;
                }
                foreach ($studentIds as $position => $studentId) {
                    [$at, $currentShare, $everyShare] = self::OVER_THE_LIMIT[$section->name] ?? [0, 0, 0];
                    $share = $position + 1 === $at ? ($term->is($current) ? max($currentShare, $everyShare) : $everyShare) : 0;
                    $status = array_fill(0, $n, 'Present');
                    // An ordinary term: 0-2 absences, 0-2 late arrivals and at most one excused day.
                    $plan = ['Absent' => $studentId % 3, 'Tardy' => ($studentId + $term->sequence) % 3, 'Excused' => (int) (($studentId + $term->sequence) % 4 === 0)];
                    if ($share > 0) {
                        $plan['Absent'] = intdiv($n * $share, 100);
                    }
                    $step = 0;
                    foreach ($plan as $mark => $count) {
                        for ($k = 0; $k < $count; $k++) {
                            // Spread the days through the term, skipping days already marked.
                            $i = ($studentId * 7 + $k * 11 + $step * 5) % $n;
                            for ($tries = 0; $status[$i] !== 'Present' && $tries < $n; $tries++) {
                                $i = ($i + 1) % $n;
                            }
                            $status[$i] = $mark;
                        }
                        $step++;
                    }
                    foreach ($days as $i => $date) {
                        $rows[] = ['student_id' => $studentId, 'section_id' => $section->id, 'term_id' => $term->id, 'attendance_date' => $date,
                            'status' => $status[$i], 'recorded_by' => $recorder, 'created_at' => $now, 'updated_at' => $now];
                        $flush();
                    }
                }
            }
        }
        $flush(true);
    }
}
