<?php

namespace Tests\Feature;

use App\Models\AssessmentCategory;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Services\GradebookTemplateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Gradebooks opened at the same moment by separate processes all open, and each gradebook that is
 * off the template is converted exactly once, now that an open checks without a lock first.
 *
 * This small data set doesn't reproduce the old deadlock (the load test on 10 December: 17 failed
 * opens among 1,870 categories, where one open's lock reached other gradebooks' rows). That the usual
 * open takes no lock is checked in GradebookOpenLockTest, and the load test is rerun on the fix.
 *
 * The openers are real processes, so they only see committed data: this test runs without the usual
 * wrapping transaction, and the database is rebuilt empty at the end.
 */
class ConcurrentGradebookOpensTest extends TestCase
{
    use BuildsResults, RefreshDatabase, SeedsCoreData;

    /** No wrapping transaction: the child processes must see the classes and categories. */
    protected $connectionsToTransact = [];

    private const OPENERS = 4;

    private const ROUNDS = 15;

    public function test_gradebooks_opened_at_the_same_time_all_open_without_a_deadlock(): void
    {
        try {
            $this->seedRoles();
            $this->seedYearWithTerms();
            $teacher = $this->makeStaff('teacher', 'Teacher', 'concurrent.gradebook@test.local');
            $math = Subject::where('code', 'MATH')->whereNull('department_id')->value('id');
            $sections = collect(['A', 'B', 'C', 'D', 'E', 'F'])->map(fn ($s) => $this->levelSection("Grade 5-{$s}", '5'));
            $term = $this->terms[0];
            $templates = app(GradebookTemplateService::class);
            foreach ($sections as $section) {
                TeachingAssignment::create(['section_id' => $section->id, 'subject_id' => $math, 'teacher_id' => $teacher->id]);
                // Half already on the template (the usual open), half still to convert (the first open).
                if (in_array(substr($section->name, -1), ['A', 'C', 'E'], true)) {
                    $templates->adopt($section, $math, $term, $teacher->user);
                } else {
                    AssessmentCategory::create(['section_id' => $section->id, 'subject_id' => $math, 'term_id' => $term->id, 'name' => 'Quiz', 'weight_pct' => 100]);
                }
            }
            $expected = AssessmentCategory::where('term_id', $term->id)->count() + 3 * 4; // B, D and F each gain 4 template categories

            $ids = $sections->pluck('id')->all();
            $startAt = (int) (microtime(true) * 1000) + 1500;
            $procs = [];
            for ($w = 0; $w < self::OPENERS; $w++) {
                // Each opener goes round the classes from a different starting point.
                $order = implode(',', array_merge(array_slice($ids, $w), array_slice($ids, 0, $w)));
                $cmd = [PHP_BINARY, base_path('tests/fixtures/concurrent-gradebook-opener.php'), (string) $teacher->user->id, $order, (string) $math, (string) $term->id, (string) self::ROUNDS, (string) $startAt, "o{$w}"];
                $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path());
                $this->assertIsResource($proc);
                $procs[] = [$proc, $pipes];
            }
            $results = [];
            foreach ($procs as [$proc, $pipes]) {
                $out = stream_get_contents($pipes[1]);
                $err = stream_get_contents($pipes[2]);
                fclose($pipes[1]);
                fclose($pipes[2]);
                $this->assertSame(0, proc_close($proc), "opener failed: {$err}");
                $results[] = json_decode($out, true) ?? ['raw' => $out, 'stderr' => $err];
            }

            foreach ($results as $r) {
                $this->assertSame([], $r['errors'] ?? ['no result: '.json_encode($r)], 'opener '.($r['label'] ?? '?').' had errors');
                $this->assertSame(self::ROUNDS * count($ids), $r['opened']);
            }
            // Each class's gradebook is on the template once: no category created twice.
            foreach ($sections as $section) {
                $keys = AssessmentCategory::where('section_id', $section->id)->where('term_id', $term->id)->active()->pluck('template_key');
                $this->assertFalse($keys->contains(null), "{$section->name} still has a category off the template");
                $this->assertSame($keys->unique()->count(), $keys->count(), "{$section->name} has a template category twice");
            }
            $this->assertSame($expected, AssessmentCategory::where('term_id', $term->id)->count());
        } finally {
            // Leave the empty, migrated database the other tests expect.
            Artisan::call('migrate:fresh');
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }
}
