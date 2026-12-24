<?php

namespace Tests\Feature;

use App\Models\AbsenceNotice;
use App\Models\Announcement;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentLeaving;
use App\Models\User;
use App\Services\ResultFreezeService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\MakesPortalAccounts;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Family pages load only the student fields in Student::BASIC: never religion, ethnicity, NRC, blood
 * type, baptism date, birth date or another field the page doesn't use. Every page of the guardian's
 * and the student's portal is opened, and the pages both share with the staff. A new page has to be
 * added to the list, or the first test fails.
 */
class FamilyPageFieldsTest extends TestCase
{
    use BuildsResults, MakesPortalAccounts, RefreshDatabase, SeedsCoreData;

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

    private const SHARED = ['notifications', 'calendar', 'students/{student}/photo'];

    private const PRIVATE = ['religious_background', 'denomination', 'church', 'baptism_date', 'ethnicity', 'nationality', 'nrc_number', 'blood_type',
        'date_of_birth', 'gender', 'last_school', 'admission_date', 'admission_number', 'name_my'];

    /** @var array<string, true> */
    private array $loaded = [];

    private Section $section;

    private Student $child;

    /** @var array<string, User> */
    private array $users;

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

        Model::preventAccessingMissingAttributes(); // a page that needs a field it didn't load fails, instead of showing a blank
        $columns = array_diff(Schema::getColumnListing('students'), Student::BASIC);
        Student::retrieved(fn (Student $s) => $this->loaded += array_fill_keys(array_intersect(array_keys($s->getAttributes()), $columns), true));
        DB::listen(function ($query) { // reads that don't go through the model
            if (preg_match('/^select (`students`\.)?\* from `students`/', $query->sql)) {
                $this->loaded['every column (query)'] = true;
            }
            foreach (self::PRIVATE as $field) {
                if (str_starts_with($query->sql, 'select') && str_contains($query->sql, "`{$field}`") && str_contains($query->sql, '`students`')) {
                    $this->loaded["{$field} (query)"] = true;
                }
            }
        });
    }

    protected function tearDown(): void
    {
        Model::preventAccessingMissingAttributes(false);
        parent::tearDown();
    }

    public function test_every_family_page_is_on_the_list(): void
    {
        foreach (self::PAGES as $role => $pages) {
            $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => in_array('GET', $r->methods(), true) && in_array("role:{$role}", $r->gatherMiddleware(), true))
                ->map->uri()->values()->all();
            $this->assertEqualsCanonicalizing($routes, array_keys($pages), "a new {$role} page: add it to the list, so what it loads is checked");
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
            $fill = fn (string $text) => str_replace(['{term}', '{student}', 'TERM', 'CHILD'], [$this->terms[0]->id, $this->child->id, $this->terms[0]->id, $this->child->id], $text);
            $this->loaded = [];
            $status = $this->actingAs(User::findOrFail($this->users[$role]->id))->get('/'.$fill($page).'?'.http_build_query(array_map($fill, $query)))->status();
            $expected = str_contains($page, 'photo') || ($left && str_contains($page, 'schedule/pdf')) ? 404 : 200;
            $this->assertSame($expected, $status, $page);
            if ($this->loaded !== []) {
                $found[$page] = implode(', ', array_keys($this->loaded));
            }
        }
        $this->assertSame([], $found);
    }
}
