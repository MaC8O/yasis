<?php

namespace Tests\Feature;

use App\Models\AbsenceNotice;
use App\Models\Announcement;
use App\Models\BehaviorCategory;
use App\Models\BehaviorReport;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\StudentLeaving;
use App\Models\Subject;
use App\Models\TimetableEntry;
use App\Models\TimetableVersion;
use App\Models\User;
use App\Notifications\ResultsNotice;
use App\Services\ResultFreezeService;
use App\Services\StudentPhotos\StudentPhotoService;
use App\Services\TimetableSettingsService;
use Illuminate\Database\Eloquent\MissingAttributeException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\BuildsSunLedger;
use Tests\Feature\Concerns\MakesPortalAccounts;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\Feature\Concerns\WatchesStudentFields;
use Tests\TestCase;

/**
 * Family pages load only the student fields in Student::BASIC: never religion, ethnicity, NRC, blood
 * type, baptism date, birth date or another field the page doesn't use. Every page a guardian or a
 * student can open is opened, with a statement, a timetable, a report card, a behaviour report, a
 * photo and a notification to show. A new page has to be added to the list, or the first test fails.
 */
class FamilyPageFieldsTest extends TestCase
{
    use BuildsResults, BuildsSunLedger, MakesPortalAccounts, RefreshDatabase, SeedsCoreData, WatchesStudentFields;

    /** Route => the query it is opened with. The guardian's pages also get ?child=. {term} and {student} are filled in. */
    private const PAGES = [
        'guardian' => [
            'guardian/dashboard' => [], 'guardian/attendance' => [], 'guardian/grades' => [], 'guardian/fees' => [], 'guardian/fees/statement' => [],
            'guardian/notices' => [], 'guardian/absence-notices' => [], 'guardian/behavior' => [], 'guardian/schedule' => [], 'guardian/schedule/pdf' => [],
            'guardian/grades/report-card' => ['term' => 'TERM'], 'guardian/report-cards/{term}' => [],
        ],
        'student' => [
            'student/dashboard' => [], 'student/attendance' => [], 'student/grades' => [], 'student/fees' => [], 'student/fees/statement' => [],
            'student/notices' => [], 'student/behavior' => [], 'student/schedule' => [], 'student/schedule/pdf' => [],
            'student/grades/report-card' => ['term' => 'TERM'], 'student/report-cards/{term}' => [],
        ],
    ];

    /** What was set up for a page (guardian or student) shows on it. */
    private const SHOWS = ['/fees' => 'Charging tuition fee', '/behavior' => 'Invented category', '/schedule' => 'data-week-nav', '/notices' => 'Invented notice', '/report-cards/{term}' => 'Invented Child'];

    /** Pages any signed-in person can open. */
    private const SHARED = ['notifications', 'notifications/{id}', 'calendar', 'session/status', 'set-password', 'students/{student}/photo'];

    private Section $section;

    private Student $child;

    /** @var array<string, User> */
    private array $users;

    private StaffProfile $treasurer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedYearWithTerms();
        $principal = $this->makeStaff('principal', 'Principal');
        $homeroom = $this->makeStaff('teacher', 'Teacher', 'homeroom@test.local');
        $this->section = $this->levelSection('Grade 2-A', '2');
        $this->section->update(['homeroom_teacher_id' => $homeroom->id]);
        $this->child = $this->pupil('Invented Child', $this->section);
        $sibling = $this->pupil('Invented Sibling', $this->section);
        $classmate = $this->pupil('Invented Classmate', $this->section);
        foreach ([$this->child, $sibling, $classmate] as $i => $student) {
            $student->update(['religious_background' => 'Invented', 'ethnicity' => 'Invented', 'nrc_number' => "INVENTED {$i}", 'date_of_birth' => '2018-01-01']);
            $this->setMarks($student, $this->section, $this->terms[0], array_fill_keys(self::KG_CODES, 90 - $i));
        }
        $guardian = $this->makeGuardian();
        $guardian->students()->attach([$this->child->id => ['is_primary' => true], $sibling->id => ['is_primary' => true]]);
        $own = $this->makeAccount('student', 'child@test.local');
        $this->child->update(['user_id' => $own->id]);
        $this->users = ['guardian' => $guardian->user, 'student' => $own];
        app(ResultFreezeService::class)->lock($this->terms[0], $principal->user);
        $this->terms[0]->refresh()->update(['results_released' => true]);
        Announcement::create(['title' => 'Invented notice', 'body' => 'x', 'audience_type' => 'School', 'author_id' => $homeroom->id, 'published_at' => now()]);
        AbsenceNotice::create(['student_id' => $this->child->id, 'guardian_id' => $guardian->id, 'from_date' => today(), 'to_date' => today(), 'reason' => 'Sick']);

        $this->showSomethingOnEveryPage($principal, $homeroom);

        $this->watchStudentFields();
    }

    private function showSomethingOnEveryPage(StaffProfile $principal, StaffProfile $homeroom): void
    {
        $this->treasurer = $this->makeStaff('treasurer', 'Treasurer', 'treasurer@test.local');
        $batch = $this->importListing($this->ledger()->render());
        $this->linkCode('1000286000', $this->child);
        $this->publish($batch);
        app(TimetableSettingsService::class)->startDefaults($this->year, $principal->user);
        $version = TimetableVersion::create(['section_id' => $this->section->id, 'status' => 'published', 'effective_from' => today()->subWeek(), 'published_at' => now()]);
        $math = Subject::where('code', 'MATH')->whereNull('department_id')->value('id');
        foreach (range(1, 5) as $day) {
            TimetableEntry::create(['timetable_version_id' => $version->id, 'day' => $day, 'period_number' => 1, 'subject_id' => $math]);
        }
        BehaviorReport::create(['student_id' => $this->child->id, 'academic_year_id' => $this->year->id, 'reported_by' => $homeroom->id, 'source' => 'Teacher',
            'incident_date' => today(), 'behavior_category_id' => BehaviorCategory::create(['name' => 'Invented category', 'is_active' => true, 'sort_order' => 99])->id, 'description' => 'Invented.', 'status' => 'Deducted']);
        Storage::fake(StudentPhotoService::DISK)->put('invented.jpg', 'x');
        $this->child->update(['photo_path' => 'invented.jpg']);
        foreach ($this->users as $user) {
            $user->notify(new ResultsNotice('invented', 'Invented title', 'Invented text', '/', [$this->child->id]));
        }
    }

    public function test_the_check_notices_a_page_that_loads_too_much(): void
    {
        foreach ([
            fn () => Student::first(), fn () => Student::select([...Student::BASIC, 'religious_background'])->first(), fn () => $this->users['student']->fresh()->student,
            fn () => DB::table('students')->get(), fn () => DB::table('students')->get(['id', 'nrc_number']),
            fn () => DB::table('enrollments')->join('students', 'students.id', '=', 'enrollments.student_id')->get(),
            fn () => DB::table('enrollments')->join('students', 'students.id', '=', 'enrollments.student_id')->get(['students.*']),
        ] as $i => $read) {
            $this->loaded = [];
            $read();
            $this->assertNotSame([], $this->loaded, "read {$i}");
        }
        $this->loaded = [];
        Student::select(Student::BASIC)->get();
        $this->assertSame([], $this->loaded);
        foreach (['religious_background', 'date_of_birth', 'nrc_number'] as $field) {
            try {
                Student::select(Student::BASIC)->first()->{$field};
                $this->fail("{$field} was read as empty");
            } catch (MissingAttributeException) {
            }
        }
    }

    public function test_every_family_page_is_on_the_list(): void
    {
        $this->assertEqualsCanonicalizing($this->pagesFor(null), self::SHARED, 'a new page for everyone: add it to the list, so what it loads is checked');
        foreach (self::PAGES as $role => $pages) {
            $this->assertEqualsCanonicalizing($this->pagesFor($role), array_keys($pages), "a new {$role} page: add it to the list, so what it loads is checked");
        }
    }

    public static function families(): array
    {
        return ['guardian' => ['guardian', false], 'student' => ['student', false], 'guardian of a child who left' => ['guardian', true], 'student who left' => ['student', true]];
    }

    #[DataProvider('families')]
    public function test_a_family_page_loads_no_private_student_field(string $role, bool $left): void
    {
        if ($left) {
            $this->child->update(['enrollment_status' => 'Transferred']);
            $place = $this->child->enrollments()->sole();
            $place->update(['status' => 'Left']);
            StudentLeaving::create(['student_id' => $this->child->id, 'kind' => 'Transferred', 'last_day' => today(), 'places' => [$place->id], 'documents' => [], 'recorded_by' => $this->users['guardian']->id]);
        }
        $found = [];
        foreach (self::PAGES[$role] + array_fill_keys(self::SHARED, []) as $page => $query) {
            $query += $role === 'guardian' ? ['child' => 'CHILD'] : [];
            $fill = fn (string $text) => str_replace(['{term}', '{student}', '{id}', 'TERM', 'CHILD'],
                [$this->terms[0]->id, $this->child->id, $this->users[$role]->notifications()->value('id'), $this->terms[0]->id, $this->child->id], $text);
            $this->loaded = [];
            $response = $this->actingAs(User::findOrFail($this->users[$role]->id))->get('/'.$fill($page).'?'.http_build_query(array_map($fill, $query)));
            $expected = match (true) {
                $left && str_contains($page, 'schedule/pdf') => 404, // no timetable after leaving
                in_array($page, ['notifications/{id}', 'set-password'], true) => 302,
                default => 200,
            };
            $this->assertSame($expected, $response->getStatusCode(), $page);
            if ($text = $left ? null : self::SHOWS[strstr($page, '/')] ?? null) {
                $response->assertSee($text, false); // the page has something to show, so what it needs is loaded
            }
            if ($this->loaded !== []) {
                $found[$page] = implode(', ', array_keys($this->loaded));
            }
        }
        $this->assertSame([], $found);
    }
}
