<?php

namespace Tests\Feature\Concerns;

use App\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * For tests that open pages: notes every student field loaded beyond Student::BASIC, and makes reading
 * a field that wasn't loaded an error instead of a blank. Only in the tests that use it: in the whole
 * suite that breaks tests that sign in a user they have just made.
 */
trait WatchesStudentFields
{
    private const PRIVATE_FIELDS = ['religious_background', 'denomination', 'church', 'baptism_date', 'ethnicity', 'nationality', 'nrc_number', 'blood_type',
        'date_of_birth', 'gender', 'last_school', 'admission_date', 'admission_number', 'name_my'];

    /** @var array<string, true> what was loaded beyond the basic fields since this was last emptied */
    private array $loaded = [];

    /** Call it after the test's own data is made. */
    private function watchStudentFields(): void
    {
        Model::preventAccessingMissingAttributes();
        $columns = array_diff(Schema::getColumnListing('students'), Student::BASIC);
        Student::retrieved(function (Student $student) use ($columns) {
            $this->loaded += array_fill_keys(array_intersect(array_keys($student->getAttributes()), $columns), true);
        });
        DB::listen(function ($query) { // reads that don't go through the model
            [$columns, $rest] = explode(' from ', $query->sql, 2) + [1 => ''];
            if (str_contains($columns, '`students`.*') || ($columns === 'select *' && preg_match('/^`students`|join `students`/', $rest))) {
                $this->loaded['every column (query)'] = true;
            }
            foreach (self::PRIVATE_FIELDS as $field) {
                if (str_starts_with($query->sql, 'select') && str_contains($query->sql, "`{$field}`") && str_contains($query->sql, '`students`')) {
                    $this->loaded["{$field} (query)"] = true;
                }
            }
        });
    }

    /** Called by Laravel after each test. */
    protected function tearDownWatchesStudentFields(): void
    {
        Model::preventAccessingMissingAttributes(false);
    }

    /** The GET pages a signed-in person of this role can open because of it, or without a role the pages open to everyone. @return list<string> */
    private function pagesFor(?string $role): array
    {
        return collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($r) => in_array('GET', $r->methods(), true) && in_array('auth', $r->gatherMiddleware(), true))
            ->filter(function ($route) use ($role) {
                $roles = collect($route->gatherMiddleware())->filter(fn ($m) => is_string($m) && str_starts_with($m, 'role:'))->map(fn ($m) => explode('|', substr($m, 5)));

                return $role === null ? $roles->isEmpty() : $roles->isNotEmpty() && $roles->every(fn ($allowed) => in_array($role, $allowed, true));
            })->map->uri()->unique()->values()->all();
    }
}
