<?php

namespace Tests\Feature;

use App\Models\BehaviorCase;
use App\Models\BehaviorReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\BuildsBehaviorFixtures;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/** Privacy PR (December 2026): the behaviour, student photo and sign-in code pages read no private student column. */
class StudentColumnsTest extends TestCase
{
    use BuildsBehaviorFixtures, RefreshDatabase, SeedsCoreData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildSchool();
        $this->student->update(['date_of_birth' => '2012-03-04', 'religious_background' => 'Zz-Religion']);
    }

    /** Runs the request and checks that no query on students reads every column or a private one. */
    private function assertReadsOnlyBasics(User $as, string $method, string $url, array $data = [], int $status = 200, bool $birthDate = false)
    {
        $this->app['auth']->forgetGuards();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $response = $this->actingAs($as->fresh())->call($method, $url, $data);
        DB::disableQueryLog();
        $response->assertStatus($status);
        $reads = array_filter(array_column(DB::getQueryLog(), 'query'), fn ($sql) => preg_match('/^select .* from `students`/', $sql) === 1);
        $this->assertNotEmpty($reads, $url);
        foreach ($reads as $sql) {
            $columns = substr($sql, 0, strpos($sql, ' from `students`'));
            $this->assertDoesNotMatchRegularExpression('/^select (\*|`students`\.\*)/', $columns, "{$method} {$url}: {$sql}");
            foreach (['religious_background', 'ethnicity', 'nrc_number', 'blood_type', 'baptism_date', ...($birthDate ? [] : ['date_of_birth'])] as $private) {
                $this->assertStringNotContainsString($private, $columns, "{$method} {$url}");
            }
        }

        return $response;
    }

    public function test_the_behaviour_pages(): void
    {
        $this->assertReadsOnlyBasics($this->teacher, 'GET', route('behavior.reports.create', $this->student))->assertSee($this->student->name);
        $this->assertReadsOnlyBasics($this->teacher, 'POST', route('behavior.reports.store', $this->student), $this->reportFields(), 302);
        $report = BehaviorReport::sole();
        foreach ([$this->vp, $this->principal, $this->admin, $this->teacher] as $user) {
            $this->assertReadsOnlyBasics($user, 'GET', route('behavior.index'))->assertSee($this->student->name);
            $this->assertReadsOnlyBasics($user, 'GET', route('behavior.students.show', $this->student))->assertSee($this->student->student_id_number);
            $this->assertReadsOnlyBasics($user, 'GET', route('behavior.reports.show', $report))->assertSee($this->student->name);
        }
        $this->assertReadsOnlyBasics($this->teacher, 'GET', route('behavior.reports.edit', $report));
        $this->assertReadsOnlyBasics($this->studentUser, 'GET', route('student.behavior.index'));
        $this->assertReadsOnlyBasics($this->guardianUser, 'GET', route('guardian.behavior.index', ['child' => $this->student->id]))->assertSee($this->student->name);

        // Down to the expulsion stage, which opens a case.
        $this->assertReadsOnlyBasics($this->vp, 'POST', route('behavior.reports.vp-store', $this->student), $this->reportFields(['points' => 100, 'reason' => 'Zz reason']), 302);
        $case = BehaviorCase::sole();
        $this->assertReadsOnlyBasics($this->vp, 'GET', route('behavior.cases.index'))->assertSee($this->student->name);
        $this->assertReadsOnlyBasics($this->principal, 'GET', route('behavior.cases.show', $case))->assertSee($this->student->name);
    }

    public function test_the_photo(): void
    {
        foreach ([$this->registrar, $this->vp, $this->guardianUser, $this->studentUser] as $user) {
            $this->assertReadsOnlyBasics($user, 'GET', route('students.photo', $this->student), status: 404); // no photo yet
        }
    }

    public function test_saving_through_these_pages_keeps_the_private_details(): void
    {
        Storage::fake('student_photos');
        $private = $this->student->fresh()->only('religious_background', 'department_id', 'admission_date', 'date_of_birth');
        $this->actingAs($this->registrar)->post(route('registrar.students.photo.update', $this->student), ['photo' => UploadedFile::fake()->image('a.jpg', 50, 50)])->assertSessionHasNoErrors();
        $this->assertNotNull($this->student->fresh()->photo_path);
        $this->assertReadsOnlyBasics($this->guardianUser, 'GET', route('students.photo', $this->student));

        foreach ([[$this->admin, 'admin.users.family.student', 200], [$this->registrar, 'registrar.students.login.store', 302]] as [$actor, $route, $status]) {
            $this->student->update(['user_id' => null]);
            $this->assertReadsOnlyBasics($actor, 'POST', route($route, $this->student), [], $status)->assertSessionHasNoErrors();
            $this->assertNotNull($this->student->fresh()->user_id, $route);
        }
        $this->assertEquals($private, $this->student->fresh()->only(array_keys($private)));
    }

    public function test_the_sign_in_code_pages_keep_only_the_date_of_birth(): void
    {
        foreach ([[$this->admin, 'admin.users'], [$this->registrar, 'registrar.accounts']] as [$actor, $prefix]) {
            foreach ([$this->studentUser, $this->guardianUser] as $account) {
                $this->assertReadsOnlyBasics($actor, 'GET', route("{$prefix}.reset-code.check", $account), birthDate: true)
                    ->assertSee($this->student->student_id_number)->assertSee('2012');
            }
            $this->assertReadsOnlyBasics($actor, 'POST', route("{$prefix}.reset-code", $this->studentUser),
                ['checks' => array_keys(\App\Services\ResetCodeService::checksFor($this->studentUser))], 302);
            $this->assertReadsOnlyBasics($actor, 'GET', route("{$prefix}.reset-code", $this->studentUser));
        }
    }
}
