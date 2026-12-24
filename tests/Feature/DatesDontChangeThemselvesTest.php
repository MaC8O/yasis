<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\ResultFreeze;
use App\Models\Term;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * MariaDB before 10.10 gives the first `$table->timestamp('x')` of a table, when it isn't nullable and
 * has no default, "ON UPDATE current_timestamp()": the date moves whenever its row is updated.
 */
class DatesDontChangeThemselvesTest extends TestCase
{
    use RefreshDatabase, SeedsCoreData;

    private const DATES = ['result_freezes' => 'frozen_at', 'report_acknowledgements' => 'acknowledged_at', 'archived_accounts' => 'archived_at',
        'term_reopenings' => 'requested_at', 'report_card_revisions' => 'revised_at'];

    /** @return list<string> every column of this database that changes by itself */
    private function changingColumns(): array
    {
        return DB::table('information_schema.columns')->whereRaw('table_schema = DATABASE()')->where('extra', 'like', '%on update%')
            ->selectRaw("CONCAT(table_name, '.', column_name) as c")->pluck('c')->sort()->values()->all();
    }

    public function test_no_column_changes_by_itself_when_a_row_is_updated(): void
    {
        $this->assertSame([], $this->changingColumns(),
            'These columns change by themselves on update. In the migration use ->useCurrent() or ->nullable() (for a table that exists: 2027_09_20_090000).');
    }

    public function test_the_migration_keeps_every_value_and_an_update_no_longer_moves_the_date(): void
    {
        $year = AcademicYear::create(['year_label' => '2026-2027', 'is_active' => true]);
        $term = Term::create(['academic_year_id' => $year->id, 'name' => 'First', 'sequence' => 1, 'start_date' => '2026-06-01', 'end_date' => '2026-08-01']);
        $by = $this->staff();
        $migration = require database_path('migrations/2027_09_20_090000_stop_dates_changing_on_update.php');
        $value = fn () => ResultFreeze::toBase()->orderBy('id')->get()->all();

        try {
            foreach (self::DATES as $table => $column) {   // as MariaDB 10.4 made them
                DB::statement("ALTER TABLE {$table} MODIFY {$column} TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");
            }
            $this->assertCount(5, $this->changingColumns());
            foreach (['2026-08-02 09:15:00', '2026-08-03 10:20:30'] as $at) {
                ResultFreeze::create(['academic_year_id' => $year->id, 'term_id' => $term->id, 'rules' => 'current', 'frozen_at' => $at, 'frozen_by' => $by]);
            }
            DB::table('result_freezes')->orderByDesc('id')->limit(1)->update(['reason' => 'moves the date']);
            $before = $value();
            $this->assertSame('2026-08-02 09:15:00', $before[0]->frozen_at);
            $this->assertNotSame('2026-08-03 10:20:30', $before[1]->frozen_at, 'the fault, before the migration');

            $migration->up();

            $this->assertSame([], $this->changingColumns());
            $this->assertEquals($before, $value(), 'the wrong date stays as it is too');
            DB::table('result_freezes')->update(['reason' => 'moves nothing']);
            $this->assertSame(array_column($before, 'frozen_at'), array_column($value(), 'frozen_at'));
            $migration->up();   // nothing left to do
            foreach (self::DATES as $table => $column) {
                $this->assertSame('NO', DB::selectOne('SELECT is_nullable AS n FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?', [$table, $column])->n);
            }
        } finally {
            $migration->up();
            Schema::disableForeignKeyConstraints();   // ALTER TABLE committed the test's rows
            foreach (['result_freezes', 'terms', 'academic_years', 'model_has_roles', 'staff_profiles', 'users'] as $table) {
                DB::table($table)->truncate();
            }
            Schema::enableForeignKeyConstraints();
        }
    }

    private function staff(): int
    {
        $this->seedRoles();

        return $this->makeStaff('principal', 'Principal')->id;
    }
}
