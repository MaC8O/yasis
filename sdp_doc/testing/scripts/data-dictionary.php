<?php

/*
 * Data dictionary from the live schema (after every migration), grouped by module.
 *
 *   php data-dictionary.php <app folder> <output .md>
 *
 * Reads information_schema only: no row is read from any table. Run against a database built by
 * the migrations (the local copy); staging runs the same migrations.
 */

$base = rtrim($argv[1] ?? '', '/\\');
$outFile = $argv[2] ?? 'data-dictionary.md';
require "$base/vendor/autoload.php";
$app = require "$base/bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$db = DB::connection()->getDatabaseName();
$migrations = DB::table('migrations')->count();

$modules = [
    'People and accounts' => ['users', 'staff_profiles', 'students', 'guardians', 'student_guardian', 'issued_student_ids', 'roles', 'permissions', 'model_has_roles', 'model_has_permissions', 'role_has_permissions', 'password_reset_tokens', 'password_reset_codes', 'sessions', 'archived_accounts'],
    'School structure' => ['academic_years', 'terms', 'departments', 'grade_levels', 'sections', 'subjects', 'subject_offerings', 'student_tracks', 'student_electives', 'teaching_assignments', 'enrollments', 'calendar_events'],
    'Admissions and online registration' => ['admission_periods', 'admission_period_grade_levels', 'admission_applications', 'admission_application_contacts', 'admission_application_documents', 'admission_application_checklist', 'admission_application_events', 'admission_application_signoffs'],
    'Attendance' => ['attendance_records', 'absence_notices', 'staff_attendance'],
    'Gradebook and results' => ['assessment_categories', 'assessments', 'grades', 'gradebook_template_categories', 'grade_change_requests', 'grading_schemes', 'grading_scheme_bands', 'grade_scale_bands', 'report_rules', 'result_freezes', 'result_freeze_schemes', 'student_results', 'student_subject_results', 'subject_statuses', 'dhsc_results', 'dhsc_result_subjects', 'dhsc_result_documents'],
    'Report cards, promotion and documents' => ['report_card_comments', 'personality_ratings', 'report_acknowledgements', 'promotion_batches', 'promotion_batch_items', 'document_requests', 'statements_of_marks', 'student_exit_requests'],
    'Behaviour' => ['behavior_categories', 'behavior_reports', 'behavior_report_versions', 'behavior_ledger_entries', 'behavior_flags', 'behavior_cases', 'behavior_case_decisions'],
    'Lesson plans' => ['lesson_plans', 'lesson_plan_versions', 'lesson_plan_reviews'],
    'Fees (school schedule)' => ['fee_categories', 'fee_category_rules', 'fee_schedules', 'fee_schedule_items', 'fee_schedule_instalments', 'imported_fee_records', 'import_batches'],
    'Fees (Sun ledger)' => ['sun_import_batches', 'sun_accounts', 'sun_account_balances', 'sun_account_links', 'sun_account_reviews', 'sun_ledger_lines', 'sun_ledger_versions', 'sun_family_statements'],
    'Staff leave' => ['leave_types', 'leave_balances', 'leave_requests'],
    'Communication' => ['announcements', 'notifications'],
    'Audit and settings' => ['audit_logs', 'audit_chain_head', 'system_settings'],
    'Framework (Laravel)' => ['cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'migrations'],
];

$tables = collect(DB::select('SELECT table_name AS t, table_comment AS c FROM information_schema.tables WHERE table_schema = ? ORDER BY table_name', [$db]))->keyBy('t');
$columns = collect(DB::select('SELECT table_name AS t, column_name AS name, column_type AS type, is_nullable AS nullable, column_default AS def, column_key AS k, extra, column_comment AS c
    FROM information_schema.columns WHERE table_schema = ? ORDER BY table_name, ordinal_position', [$db]))->groupBy('t');
$fks = collect(DB::select('SELECT k.table_name AS t, k.column_name AS col, k.referenced_table_name AS rt, k.referenced_column_name AS rc, r.delete_rule AS del
    FROM information_schema.key_column_usage k JOIN information_schema.referential_constraints r ON r.constraint_schema = k.constraint_schema AND r.constraint_name = k.constraint_name
    WHERE k.table_schema = ? AND k.referenced_table_name IS NOT NULL', [$db]))->groupBy('t');
$indexes = collect(DB::select('SELECT table_name AS t, index_name AS i, non_unique AS nu, GROUP_CONCAT(column_name ORDER BY seq_in_index) AS cols
    FROM information_schema.statistics WHERE table_schema = ? GROUP BY table_name, index_name, non_unique', [$db]))->groupBy('t');

$listed = collect($modules)->flatten()->all();
$unlisted = $tables->keys()->diff($listed)->values()->all();
if ($unlisted) {
    $modules['Other'] = $unlisted;
}

$md = "# Data dictionary\n\nGenerated from the schema after all {$migrations} migrations (`scripts/data-dictionary.php`, information_schema only: no data is read). "
    .$tables->count()." tables in ".count($modules)." groups. Keys: **PK** primary key, **UQ** part of a unique index, **FK** foreign key (with what happens on delete), **IX** part of another index.\n\n";
$md .= "## Contents\n\n| Module | Tables |\n|---|---|\n";
foreach ($modules as $module => $names) {
    $md .= "| [{$module}](#".strtolower(preg_replace('/[^a-z0-9]+/i', '-', trim($module))).") | ".implode(', ', array_map(fn ($n) => "`{$n}`", array_values(array_filter($names, fn ($n) => $tables->has($n)))))." |\n";
}
foreach ($modules as $module => $names) {
    $md .= "\n## {$module}\n";
    foreach ($names as $table) {
        if (! $tables->has($table)) {
            continue;
        }
        $fk = collect($fks->get($table, []))->keyBy('col');
        $idx = collect($indexes->get($table, []));
        $md .= "\n### `{$table}`\n\n".($tables[$table]->c ? $tables[$table]->c."\n\n" : '');
        $md .= "| Column | Type | Null | Default | Keys |\n|---|---|---|---|---|\n";
        foreach ($columns->get($table, []) as $c) {
            $keys = [];
            foreach ($idx as $i) {
                if (in_array($c->name, explode(',', $i->cols), true)) {
                    $keys[] = $i->i === 'PRIMARY' ? 'PK' : ((int) $i->nu === 0 ? 'UQ' : null);
                }
            }
            if ($fk->has($c->name)) {
                $f = $fk[$c->name];
                $keys[] = "FK → `{$f->rt}.{$f->rc}` (".strtolower($f->del).')';
            } elseif (! array_filter($keys) && $idx->contains(fn ($i) => in_array($c->name, explode(',', $i->cols), true))) {
                $keys[] = 'IX';
            }
            $keys = array_values(array_unique(array_filter($keys)));
            $def = $c->def === null || $c->def === 'NULL' ? '' : '`'.trim($c->def, "'").'`';
            $type = str_replace('|', '\\|', $c->type).($c->extra ? ' '.$c->extra : '');
            $md .= "| `{$c->name}` | {$type} | ".($c->nullable === 'YES' ? 'yes' : '')." | {$def} | ".implode(', ', $keys)." |\n";
        }
    }
}
file_put_contents($outFile, $md);
echo $tables->count()." tables, ".$columns->flatten()->count()." columns, ".$fks->flatten()->count()." foreign keys; ".count($unlisted)." not in a module".($unlisted ? ': '.implode(', ', $unlisted) : '')."\n";
