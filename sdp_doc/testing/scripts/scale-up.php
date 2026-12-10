<?php

/*
 * Scale the local demo database up to a school-sized data set for the load and performance tests.
 * INVENTED RECORDS ONLY: every name, phone and e-mail is generated here; nothing comes from the
 * school's files. Never run against staging.
 *
 *   php sdp_doc/testing/scripts/scale-up.php D:/SDP/yasis-load
 *
 * After `migrate:fresh --seed` it brings the active year (2026-2027) to about:
 *   40 classes, 60 teachers, 1,100 students, 900 new guardian accounts (Active),
 *   a student sign-in for the new Grade 6-12 students,
 *   attendance for every school day so far, full Term 3 marks for every class,
 *   empty Term 4 gradebook items (for teachers to enter marks during the load test),
 *   and a published Sun fee ledger for every new student.
 * All new accounts use the password "password". Writes load-fixture.json (logins and the IDs the
 * k6 scenarios need) beside the raw results.
 */

$base = rtrim($argv[1] ?? '', '/\\');
if ($base === '' || ! is_file("$base/artisan")) {
    fwrite(STDERR, "usage: php scale-up.php <app folder>\n");
    exit(1);
}
require "$base/vendor/autoload.php";
$app = require "$base/bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\AcademicYear;
use App\Models\Assessment;
use App\Models\AssessmentCategory;
use App\Models\AttendanceRecord;
use App\Models\Enrollment;
use App\Models\GradebookTemplateCategory;
use App\Models\GradeLevel;
use App\Models\Guardian;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\SubjectOffering;
use App\Models\SunAccount;
use App\Models\TeachingAssignment;
use App\Models\Term;
use App\Models\User;
use App\Services\SchoolDays;
use App\Services\SectionService;
use App\Services\Sun\SunAccountService;
use App\Services\Sun\SunLedgerImporter;
use App\Services\TeachingAssignmentService;
use App\Support\Sun\ListingWriter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

if (! in_array(DB::connection()->getDatabaseName(), ['yasis_load'], true)) {
    fwrite(STDERR, 'Refusing: this script only runs against the yasis_load database ('.DB::connection()->getDatabaseName().").\n");
    exit(1);
}
if (User::where('email', 'like', '%@load.invalid')->exists()) {
    fwrite(STDERR, "Already scaled up (accounts @load.invalid exist). Run migrate:fresh --seed first.\n");
    exit(1);
}

const TARGET_STUDENTS = 1100;
const TARGET_TEACHERS = 60;
const NEW_GUARDIANS = 900;
const TWO_CHILD_FAMILIES = 126; // 126 x 2 + 774 x 1 = the 1,026 new students, 900 families
$t0 = microtime(true);
$say = fn (string $m) => print(sprintf("[%6.1fs] %s\n", microtime(true) - $t0, $m));

$year = AcademicYear::where('is_active', true)->firstOrFail();
$registrar = User::where('email', 'registrar@yasis.edu')->firstOrFail();
$treasurer = User::where('email', 'treasurer@yasis.edu')->firstOrFail();
$hash = Hash::make('password');
$now = now();
$roleId = fn (string $r) => Role::findByName($r, 'web')->id;

// Invented name parts (common Myanmar name syllables; no real person is intended).
$given = ['Aung', 'Min', 'Thu', 'Zaw', 'Kyaw', 'Htet', 'Naing', 'Lin', 'Myo', 'Win', 'Hla', 'Su', 'Ei', 'Nandar', 'Thiri', 'Phyu', 'Khin', 'May', 'Wai', 'Yamin', 'Eh', 'Paw', 'Htoo', 'Say', 'Moo', 'Hsa', 'Kler', 'Wah', 'Mu', 'Gay'];
$prefixM = ['Maung', 'Saw', 'Ko', 'U'];
$prefixF = ['Ma', 'Naw', 'Daw'];
$pick = fn (array $a, int $i) => $a[$i % count($a)];
$personName = fn (int $i, bool $female, bool $adult) => ($female ? $pick($adult ? ['Daw', 'Naw'] : ['Ma', 'Naw'], $i) : $pick($adult ? ['U', 'Saw'] : ['Maung', 'Saw'], $i)).' '
    .$pick($given, $i * 7 + 3).' '.$pick($given, $i * 13 + 5).($i % 3 === 0 ? ' '.$pick($given, $i * 17 + 11) : '');

// ---------------------------------------------------------------- teachers
$existingTeachers = StaffProfile::whereHas('user', fn ($q) => $q->role('teacher'))->count();
$personal = LeaveType::where('name', 'Personal')->first();
$sick = LeaveType::where('name', 'Sick')->first();
for ($i = 1; $i <= TARGET_TEACHERS - $existingTeachers; $i++) {
    $email = sprintf('teacher%02d@load.invalid', $i);
    $user = User::forceCreate(['name' => $personName($i + 500, $i % 2 === 0, true), 'email' => $email, 'password' => $hash, 'status' => 'Active', 'password_set_at' => $now]);
    $user->assignRole('teacher');
    StaffProfile::forceCreate(['id' => $user->id, 'staff_id_number' => sprintf('LT-%03d', $i), 'role_type' => 'Teacher', 'job_title' => 'Teacher', 'status' => 'Active', 'joined_date' => '2024-06-01', 'phone' => sprintf('+95 9000%05d', $i)]);
    LeaveBalance::forceCreate(['staff_id' => $user->id, 'leave_type_id' => $personal->id, 'year' => $now->year, 'allocated' => 5, 'pending' => 0, 'used' => 0]);
    LeaveBalance::forceCreate(['staff_id' => $user->id, 'leave_type_id' => $sick->id, 'year' => $now->year, 'allocated' => 5, 'pending' => 0, 'used' => 0]);
}
$teachers = StaffProfile::whereHas('user', fn ($q) => $q->role('teacher')->where('status', 'Active'))->orderBy('id')->pluck('id')->all();
$say('teachers: '.count($teachers));

// ---------------------------------------------------------------- classes: A, B, C per grade (KG1, KG2: A, B) = 40
$levels = GradeLevel::orderBy('sort_order')->get();
$deptFor = fn (GradeLevel $l) => \App\Models\Department::where('name', match (true) {
    in_array($l->code, ['KG1', 'KG2'], true) => 'Pre-School',
    (int) $l->code <= 5 => 'Elementary',
    (int) $l->code <= 8 => 'Middle School',
    default => 'High School',
})->value('id');
$homeroomTaken = Section::where('academic_year_id', $year->id)->whereNotNull('homeroom_teacher_id')->pluck('homeroom_teacher_id')->all();
$free = array_values(array_diff($teachers, $homeroomTaken));
foreach ($levels as $level) {
    foreach (in_array($level->code, ['KG1', 'KG2'], true) ? ['A', 'B'] : ['A', 'B', 'C'] as $letter) {
        if (Section::where('academic_year_id', $year->id)->where('grade_level_id', $level->id)->where('letter', $letter)->exists()) {
            continue;
        }
        app(SectionService::class)->create(['academic_year_id' => $year->id, 'grade_level_id' => $level->id, 'letter' => $letter,
            'department_id' => $deptFor($level), 'capacity' => 35, 'homeroom_teacher_id' => array_shift($free)], $registrar);
    }
}
$sections = Section::where('academic_year_id', $year->id)->with('gradeLevel.gradingScheme')->orderBy('grade_level_id')->orderBy('letter')->get();
$say('classes this year: '.$sections->count());

// Teaching assignments: every class's curriculum, spread over all teachers.
$k = 0;
foreach ($sections as $section) {
    foreach (SubjectOffering::active()->where('grade_level_id', $section->grade_level_id)->ordered()->pluck('subject_id') as $subjectId) {
        if (! TeachingAssignment::current()->where('section_id', $section->id)->where('subject_id', $subjectId)->exists()) {
            app(TeachingAssignmentService::class)->assign($section->id, $subjectId, $teachers[$k++ % count($teachers)], $registrar);
        }
    }
}
$say('teaching assignments: '.TeachingAssignment::current()->whereIn('section_id', $sections->pluck('id'))->count());

// ---------------------------------------------------------------- students
$enrolled = fn () => Enrollment::whereIn('section_id', $sections->pluck('id'))->where('status', 'Active')->count();
$toAdd = TARGET_STUDENTS - Student::count();
$perSection = [];
$perClass = intdiv(TARGET_STUDENTS, $sections->count());
foreach ($sections as $s) {
    $perSection[$s->id] = max(0, $perClass + ($s->id % 3 === 0 ? 1 : 0) - Enrollment::where('section_id', $s->id)->where('status', 'Active')->count());
}
// Adjust to exactly $toAdd.
$diff = $toAdd - array_sum($perSection);
foreach (array_keys($perSection) as $i => $sid) {
    if ($diff === 0) {
        break;
    }
    $perSection[$sid] += $diff > 0 ? 1 : -1;
    $diff += $diff > 0 ? -1 : 1;
}
$studentRole = $roleId('student');
$newStudents = [];
$n = 0;
foreach ($sections as $section) {
    $age = in_array($section->gradeLevel->code, ['KG1', 'KG2'], true) ? ($section->gradeLevel->code === 'KG1' ? 4 : 5) : 5 + (int) $section->gradeLevel->code;
    for ($j = 0; $j < $perSection[$section->id]; $j++, $n++) {
        $female = $n % 2 === 1;
        $student = Student::create([
            'student_id_number' => sprintf('L%04d', $n + 1),
            'name' => $personName($n, $female, false),
            'date_of_birth' => $now->copy()->subYears($age)->subDays(($n * 37) % 360)->toDateString(),
            'gender' => $female ? 'Female' : 'Male',
            'religious_background' => $pick(['Seventh-day Adventist', 'Baptist', 'Buddhist', 'Other Christian'], $n),
            'admission_date' => '2024-06-01',
            'department_id' => $section->department_id,
            'enrollment_status' => 'Enrolled',
        ]);
        Enrollment::forceCreate(['student_id' => $student->id, 'section_id' => $section->id, 'status' => 'Active']);
        $grade = (int) $section->gradeLevel->code;
        if ($grade >= 6) { // a student sign-in for Grades 6-12
            $user = User::forceCreate(['name' => $student->name, 'email' => null, 'password' => $hash, 'status' => 'Active', 'password_set_at' => $now]);
            DB::table('model_has_roles')->insert(['role_id' => $studentRole, 'model_type' => User::class, 'model_id' => $user->id]);
            $student->forceFill(['user_id' => $user->id])->save();
        }
        $newStudents[] = $student;
    }
}
app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
$say('students: '.Student::count().' (new '.count($newStudents).'), enrolled this year: '.$enrolled());

// ---------------------------------------------------------------- guardians (900 new accounts)
$guardianRole = $roleId('guardian');
$queue = $newStudents;
$families = [];
for ($g = 0; $g < NEW_GUARDIANS && $queue; $g++) {
    $female = $g % 3 !== 0;
    $user = User::forceCreate(['name' => $personName($g + 2000, $female, true), 'email' => sprintf('parent%04d@load.invalid', $g + 1),
        'login_phone' => sprintf('0940%07d', 9000000 + $g), 'password' => $hash, 'status' => 'Active', 'password_set_at' => $now]);
    DB::table('model_has_roles')->insert(['role_id' => $guardianRole, 'model_type' => User::class, 'model_id' => $user->id]);
    $guardian = Guardian::forceCreate(['user_id' => $user->id, 'relationship' => $female ? 'Mother' : 'Father', 'phone' => sprintf('09 40 %07d', 9000000 + $g)]);
    $kids = array_splice($queue, 0, $g < TWO_CHILD_FAMILIES ? 2 : 1);
    $guardian->students()->syncWithoutDetaching(collect($kids)->mapWithKeys(fn ($s) => [$s->id => ['is_primary' => true]])->all());
    $families[] = ['login' => $user->email, 'children' => collect($kids)->pluck('id')->all()];
}
app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
$say('new guardian accounts: '.count($families).', students left without a new guardian: '.count($queue));

// ---------------------------------------------------------------- attendance: every school day so far, new students
$days = app(SchoolDays::class);
$terms = Term::where('academic_year_id', $year->id)->where('start_date', '<=', today())->orderBy('sequence')->get();
$rows = [];
$flush = function (bool $all = false) use (&$rows) {
    if (count($rows) >= 2000 || ($all && $rows)) {
        AttendanceRecord::insertOrIgnore($rows);
        $rows = [];
    }
};
$bySection = collect($newStudents)->groupBy(fn ($s) => Enrollment::where('student_id', $s->id)->value('section_id'));
foreach ($bySection as $sectionId => $students) {
    $recorder = $sections->firstWhere('id', $sectionId)->homeroom_teacher_id ?? $teachers[0];
    foreach ($terms as $term) {
        $list = $days->between($term->start_date, $term->end_date->min(today()->subDay()));
        foreach ($students as $s) {
            foreach ($list as $i => $date) {
                $roll = ($s->id * 7 + $i) % 29;
                $rows[] = ['student_id' => $s->id, 'section_id' => $sectionId, 'term_id' => $term->id, 'attendance_date' => $date,
                    'status' => match ($roll) { 3 => 'Absent', 9 => 'Tardy', 15 => 'Excused', default => 'Present' },
                    'recorded_by' => $recorder, 'created_at' => $now, 'updated_at' => $now];
                $flush();
            }
        }
    }
}
$flush(true);
$say('attendance records: '.AttendanceRecord::count());

// ---------------------------------------------------------------- Term 3 marks (all classes) and empty Term 4 items
$template = GradebookTemplateCategory::ordered()->get();
$items = [
    'quizzes' => [['Quiz 1', 10, 'quiz'], ['Quiz 2', 20, 'quiz']],
    'assignments' => [['Homework 1', 20, 'assignment'], ['Project', 30, 'assignment']],
    'participation' => [['Class participation', 10, 'classwork']],
    'examinations' => [['Mid-term exam', 50, 'test'], ['Final exam', 100, 'test']],
];
$own = [['Coursework', 40, [['Assignment 1', 20, 'assignment'], ['Lab report', 30, 'assignment']]], ['Examinations', 60, [['Mid-term exam', 50, 'test'], ['Final exam', 100, 'test']]]];
$term3 = $terms->firstWhere('sequence', 3);
$term4 = $terms->firstWhere('sequence', 4);
$gradeRows = [];
$markItems = []; // k6: per teacher, a Term 4 item to enter marks into
foreach ($sections as $section) {
    $roster = Enrollment::where('section_id', $section->id)->where('status', 'Active')->orderBy('student_id')->pluck('student_id')->all();
    $usesTemplate = (bool) $section->gradeLevel?->gradingScheme?->uses_gradebook_template;
    foreach (SubjectOffering::where('grade_level_id', $section->grade_level_id)->active()->get() as $offering) {
        if ($offering->usesCompletion()) {
            continue;
        }
        $teacher = TeachingAssignment::current()->where('section_id', $section->id)->where('subject_id', $offering->subject_id)->value('teacher_id') ?? $teachers[0];
        $plan = $usesTemplate ? $template->map(fn ($t) => [$t->name, $t->weight_pct, $items[$t->key] ?? [], $t->key])->all() : array_map(fn ($o) => [$o[0], $o[1], $o[2], null], $own);
        foreach ([$term3, $term4] as $term) {
            if (! $term) {
                continue;
            }
            foreach ($plan as [$catName, $weight, $catItems, $key]) {
                $category = AssessmentCategory::firstOrCreate(['section_id' => $section->id, 'subject_id' => $offering->subject_id, 'term_id' => $term->id] + ($key ? ['template_key' => $key] : ['name' => $catName]), ['name' => $catName, 'weight_pct' => $weight]);
                foreach ($catItems as [$itemName, $max, $type]) {
                    $item = Assessment::firstOrCreate(['category_id' => $category->id, 'name' => $itemName], ['type' => $type, 'max_score' => $max]);
                    if ($term->is($term3)) {
                        foreach ($roster as $studentId) {
                            $roll = crc32("{$studentId}-{$offering->subject_id}-{$itemName}-t3");
                            $gradeRows[] = ['assessment_id' => $item->id, 'student_id' => $studentId, 'score' => round($max * ($roll % 25 === 0 ? 30 : 55 + ($roll % 44)) / 100, 1), 'entered_by' => $teacher, 'created_at' => $now, 'updated_at' => $now];
                        }
                        if (count($gradeRows) >= 3000) {
                            DB::table('grades')->insertOrIgnore($gradeRows);
                            $gradeRows = [];
                        }
                    } elseif ($itemName === 'Quiz 1' || $itemName === 'Assignment 1') {
                        $markItems[$teacher][] = ['section_id' => $section->id, 'subject_id' => $offering->subject_id, 'term_id' => $term->id, 'assessment_id' => $item->id, 'max' => $max, 'roster' => $roster];
                    }
                }
            }
        }
    }
}
if ($gradeRows) {
    DB::table('grades')->insertOrIgnore($gradeRows);
}
$say('grades: '.DB::table('grades')->count().', assessments: '.Assessment::count());

// ---------------------------------------------------------------- fees: a published Sun ledger for the new students
$writer = new ListingWriter(2027, 50, $now->format('d/m/Y'));
$codes = [];
foreach ($newStudents as $i => $student) {
    $code = (string) (2000000000 + ($i + 1) * 10);
    $codes[$code] = $student;
    $m = 0;
    $line = function (int $p, string $amt, string $memo) use (&$m) { return [$p, $amt, $memo, 'JV', null, true, ++$m]; };
    $lines = [$line(3, '300000.00', 'Charging 2026-2027 yearly fee'), $line(3, '260000.00', 'Charging tuition fee 1st instalment for Jun 2026'),
        $line(5, '780000.00', 'Charging tuition fee 2nd instalment for Aug 2026'), $line(7, '780000.00', 'Charging tuition fee 3rd instalment for Oct 2026'),
        $line(4, '-560000.00', 'Received payment'), $line(6, '-780000.00', 'Received payment')];
    $writer->account($code, mb_substr($student->name, 0, 30), '0.00', $lines);
}
$path = tempnam(sys_get_temp_dir(), 'sun');
file_put_contents($path, $writer->render());
$importer = app(SunLedgerImporter::class);
$staged = $importer->stage(new UploadedFile($path, 'Load test GL 2026-2027.PRN', 'text/plain', null, true), $treasurer);
@unlink($path);
if ($staged['token']) {
    $batch = $importer->import($staged['token'], 'Load test GL 2026-2027.PRN', $treasurer);
    $accounts = app(SunAccountService::class);
    foreach ($codes as $code => $student) {
        $accounts->link(SunAccount::where('code', $code)->firstOrFail(), $student, $treasurer);
    }
    $importer->publish($batch, true, $treasurer);
    $say('fee ledger: '.count($codes).' accounts imported, linked and published');
} else {
    $say('fee ledger: staging refused ('.json_encode(array_keys($staged)).')');
}

// ---------------------------------------------------------------- k6 fixture
$teacherLogins = User::whereIn('id', array_keys($markItems))->pluck('email', 'id');
$fixture = [
    'password' => 'password',
    'teachers' => collect($markItems)->map(fn ($list, $tid) => ['login' => $teacherLogins[$tid], 'items' => array_slice($list, 0, 3)])->filter(fn ($t) => $t['login'])->values()->all(),
    'attendance' => $sections->map(fn ($s) => ['login' => User::find($s->homeroom_teacher_id)?->email, 'section_id' => $s->id, 'term_id' => $term4?->id,
        'roster' => Enrollment::where('section_id', $s->id)->where('status', 'Active')->pluck('student_id')->all()])->filter(fn ($a) => $a['login'])->values()->all(),
    'guardians' => array_values(array_filter(array_map(fn ($f) => ['login' => $f['login'], 'children' => $f['children']], $families))),
    'students' => Student::whereNotNull('user_id')->where('student_id_number', 'like', 'L%')->pluck('student_id_number')->all(),
    'student_ids' => Student::where('student_id_number', 'like', 'L%')->pluck('id')->all(),
    'terms' => ['term3' => $term3?->id, 'term4' => $term4?->id],
    'staff' => ['registrar' => 'registrar@yasis.edu', 'admin' => 'admin@yasis.edu', 'principal' => 'principal@yasis.edu', 'vp' => 'vp.academic@yasis.edu'],
    'lockout_account' => 'lockout.test@load.invalid',
];
// A separate account for the lockout check, so no load-test account is ever locked.
$lock = User::forceCreate(['name' => 'Lockout Test', 'email' => 'lockout.test@load.invalid', 'password' => $hash, 'status' => 'Active', 'password_set_at' => $now]);
$lock->assignRole('teacher');
StaffProfile::forceCreate(['id' => $lock->id, 'staff_id_number' => 'LT-999', 'role_type' => 'Teacher', 'job_title' => 'Teacher', 'status' => 'Active', 'joined_date' => '2024-06-01']);

$out = $argv[2] ?? (__DIR__.'/../raw/load-fixture.json');
file_put_contents($out, json_encode($fixture, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
$say('fixture written: '.realpath($out));
$say(sprintf('totals: %d students, %d classes this year, %d teachers, %d guardian accounts, %d student accounts, %d users',
    Student::count(), $sections->count(), count($teachers), User::role('guardian')->count(), User::role('student')->count(), User::count()));
