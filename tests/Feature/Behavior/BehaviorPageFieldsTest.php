<?php

namespace Tests\Feature\Behavior;

use App\Models\BehaviorCase;
use App\Models\BehaviorReport;
use App\Models\User;
use App\Services\Behavior\BehaviorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\BuildsBehaviorFixtures;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\Feature\Concerns\WatchesStudentFields;
use Tests\TestCase;

/**
 * The staff behaviour pages load only the student fields in Student::BASIC, like the family pages
 * (FamilyPageFieldsTest). Each role opens every page it can, with a report waiting for the VP, a
 * teacher's own reports, a flag, points taken and an open expulsion review to show. A new page has
 * to be added to the list, or the first test fails.
 */
class BehaviorPageFieldsTest extends TestCase
{
    use BuildsBehaviorFixtures, RefreshDatabase, SeedsCoreData, WatchesStudentFields;

    /** Page => a text that must show on it. */
    private const EVERYONE = ['behavior' => 'S-AYE', 'behavior/students/{student}' => 'S-AYE', 'behavior/reports/{report}' => 'S-AYE'];

    private const CASES = ['behavior/cases' => 'Aye Student', 'behavior/cases/{case}' => 'S-AYE'];

    private const POLICY = ['behavior/policy' => 'name="', 'behavior/policy/preview' => ''];

    private const PAGES = [
        'vp_academic' => self::EVERYONE + self::CASES + ['behavior/categories' => 'Classroom disruption'] + self::POLICY,
        'principal' => self::EVERYONE + self::CASES + self::POLICY,
        'admin' => self::EVERYONE + self::CASES + self::POLICY,
        'registrar' => self::EVERYONE + self::CASES + self::POLICY,
        'teacher' => self::EVERYONE + ['behavior/students/{student}/reports/create' => 'S-AYE', 'behavior/reports/{report}/edit' => 'S-AYE'] + self::POLICY,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildSchool();
        foreach ([$this->student, $this->otherStudent] as $i => $student) {
            $student->update(['religious_background' => 'Invented', 'ethnicity' => 'Invented', 'nrc_number' => "INVENTED {$i}", 'date_of_birth' => '2010-01-01']);
        }
        app(BehaviorService::class)->submitReport($this->teacher, $this->student, $this->reportFields());
        app(BehaviorService::class)->createAndDeduct($this->vp, $this->student, $this->reportFields(), 65, 'Invented reason');
        $this->assertSame('Open', BehaviorCase::sole()->status);
        $this->watchStudentFields();
    }

    public function test_every_behavior_page_is_on_the_list(): void
    {
        foreach (self::PAGES as $role => $pages) {
            $routes = array_values(array_filter($this->pagesFor($role), fn ($uri) => str_starts_with($uri, 'behavior')));
            $this->assertEqualsCanonicalizing($routes, array_keys($pages), "a new behaviour page for {$role}: add it to the list, so what it loads is checked");
        }
    }

    public static function roles(): array
    {
        return array_combine(array_keys(self::PAGES), array_map(fn ($role) => [$role], array_keys(self::PAGES)));
    }

    #[DataProvider('roles')]
    public function test_a_behavior_page_loads_no_private_student_field(string $role): void
    {
        $user = ['vp_academic' => $this->vp, 'principal' => $this->principal, 'admin' => $this->admin, 'registrar' => $this->registrar, 'teacher' => $this->teacher][$role];
        $report = BehaviorReport::where('reported_by', $this->teacher->id)->sole();
        $found = [];
        foreach (self::PAGES[$role] as $page => $text) {
            $url = str_replace(['{student}', '{report}', '{case}'], [$this->student->id, $report->id, BehaviorCase::value('id')], $page);
            $this->loaded = [];
            $response = $this->actingAs(User::findOrFail($user->id))->get('/'.$url);
            if (in_array($page, array_keys(self::POLICY), true)) {
                $this->assertContains($response->getStatusCode(), [200, 302, 403], $page); // by permission, not by role
            } else {
                $this->assertSame(200, $response->getStatusCode(), $page);
                $response->assertSee($text, false);
            }
            if ($this->loaded !== []) {
                $found[$page] = implode(', ', array_keys($this->loaded));
            }
        }
        $this->assertSame([], $found);
    }
}
