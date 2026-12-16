<?php

namespace App\Services;

use App\Exceptions\ActionRefused;
use App\Models\SystemSetting;
use App\Support\LeaveYear;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * C3 (L18, answered 9 December 2026): the leave year becomes the school year. Balances reset each
 * school year (Personal 5, Sick 5).
 *
 * plan() is the dry run: it changes nothing and says which leave requests move to another leave
 * year, which balances change and which are created, and what stops the switch. apply() makes
 * exactly that change. A request moves its days (used when Approved, pending when Pending) from its
 * old balance to the balance of its school year. Everything else in a balance stays where it is:
 * its allocation (so HR's adjustments are kept) and any days not explained by a request (seeded
 * or older figures). A balance created for a school year starts from its type's default, or from
 * what is already taken if that is more.
 *
 * The switch stops, changing nothing, when a request starts before every school year, when two
 * school years start in the same calendar year (they would share a key), or when a balance would
 * go below zero.
 */
class LeaveYearSwitch
{
    public const COUNTED = ['Approved' => 'used', 'Pending' => 'pending'];

    /**
     * @return array{from_mode: string, years: list<array{label: string, key: int, start: string, end: ?string, source: string}>,
     *   requests: int, moves: list<array>, changed: list<array>, created: list<array>, unchanged: int, stops: list<string>}
     */
    public function plan(): array
    {
        $fromMode = LeaveYear::mode();
        $starts = LeaveYear::schoolYearStarts();
        $stops = [];

        $years = [];
        foreach ($starts->values() as $i => $y) {
            $next = $starts->values()->get($i + 1);
            $end = $next ? $next['start']->copy()->subDay() : $y['ends_on'];
            $years[] = ['label' => $y['label'], 'key' => $y['start']->year, 'start' => $y['start']->toDateString(), 'end' => $end?->toDateString(), 'source' => $y['source']];
        }
        foreach (collect($years)->groupBy('key')->filter(fn ($g) => $g->count() > 1) as $key => $group) {
            $stops[] = 'School years '.$group->pluck('label')->implode(' and ')." both start in {$key}, so they would share a leave year. Correct their start dates first.";
        }
        // No school year at all (a fresh install) is not a stop: any request would be "before every
        // school year" below, and with none the switch only turns the setting on.

        $types = self::limitedTypes(DB::table('leave_types'))->pluck('default_days', 'id');
        $requests = DB::table('leave_requests as r')->join('staff_profiles as s', 's.id', '=', 'r.staff_id')
            ->whereIn('r.status', array_keys(self::COUNTED))->whereIn('r.leave_type_id', $types->keys())
            ->orderBy('r.from_date')->get(['r.id', 'r.staff_id', 'r.leave_type_id', 'r.from_date', 'r.days', 'r.status', 's.staff_id_number']);

        $balances = DB::table('leave_balances')->get()->keyBy(fn ($b) => $b->staff_id.'|'.$b->leave_type_id.'|'.$b->year);
        $after = $balances->map(fn ($b) => ['allocated' => (int) $b->allocated, 'used' => (int) $b->used, 'pending' => (int) $b->pending]);
        $moves = [];
        foreach ($requests as $r) {
            $date = Carbon::parse($r->from_date)->startOfDay();
            $to = LeaveYear::schoolYearOf($date);
            if ($to === null) {
                $stops[] = "Leave request #{$r->id} (staff {$r->staff_id_number}, {$r->status}, from {$date->toDateString()}) starts before every school year.";

                continue;
            }
            $from = $this->oldKey($date, $fromMode, $starts);
            if ($from === $to) {
                continue;
            }
            $column = self::COUNTED[$r->status];
            $moves[] = ['request' => $r->id, 'staff' => $r->staff_id_number, 'status' => $r->status, 'from_date' => $date->toDateString(), 'days' => (int) $r->days, 'from' => $from, 'to' => $to];
            foreach ([[$from, -1], [$to, 1]] as [$key, $sign]) {
                $id = $r->staff_id.'|'.$r->leave_type_id.'|'.$key;
                $row = $after->get($id) ?? ['allocated' => (int) ($types[$r->leave_type_id] ?? 0), 'used' => 0, 'pending' => 0, 'new' => true];
                $row[$column] += $sign * (int) $r->days;
                $after->put($id, $row);
            }
        }

        $changed = [];
        $created = [];
        $unchanged = 0;
        foreach ($after as $id => $row) {
            [$staffId, $typeId, $year] = array_map('intval', explode('|', $id));
            if ($row['used'] < 0 || $row['pending'] < 0) {
                $stops[] = "The balance of staff #{$staffId}, leave type #{$typeId}, {$year} would go below zero: its requests don't match its figures.";
            }
            $line = ['staff_id' => $staffId, 'leave_type_id' => $typeId, 'year' => $year] + $row;
            if (! empty($row['new'])) {
                $line['allocated'] = max($row['allocated'], $row['used'] + $row['pending']);
                unset($line['new']);
                $created[] = $line;
            } elseif ($balances[$id]->used != $row['used'] || $balances[$id]->pending != $row['pending']) {
                $line['before'] = ['allocated' => (int) $balances[$id]->allocated, 'used' => (int) $balances[$id]->used, 'pending' => (int) $balances[$id]->pending];
                $changed[] = $line;
            } else {
                $unchanged++;
            }
        }

        return ['from_mode' => $fromMode, 'years' => $years, 'requests' => $requests->count(), 'moves' => $moves,
            'changed' => $changed, 'created' => $created, 'unchanged' => $unchanged, 'stops' => array_values(array_unique($stops)),
            'balance_years' => $balances->pluck('year')->map(fn ($y) => (int) $y)->unique()->sort()->values()->all()];
    }

    /**
     * Make the change the plan describes and turn the school-year setting on (L18 confirmed).
     * Refused, changing nothing, while the plan has a stop.
     *
     * @return array the plan applied, with `undo` for a rollback
     */
    public function apply(): array
    {
        return DB::transaction(function () {
            DB::table('leave_balances')->lockForUpdate()->get(['id']);
            $plan = $this->plan();
            if ($plan['stops']) {
                throw new \RuntimeException("Stopped, nothing was changed:\n- ".implode("\n- ", $plan['stops']));
            }
            $now = now();
            $undo = ['settings' => [LeaveYear::SETTING => SystemSetting::get(LeaveYear::SETTING), LeaveEntitlementService::LEAVE_YEAR_CONFIRMED => SystemSetting::get(LeaveEntitlementService::LEAVE_YEAR_CONFIRMED)], 'changed' => [], 'created' => []];
            foreach ($plan['changed'] as $c) {
                $id = DB::table('leave_balances')->where(['staff_id' => $c['staff_id'], 'leave_type_id' => $c['leave_type_id'], 'year' => $c['year']])->value('id');
                $undo['changed'][$id] = $c['before'];
                DB::table('leave_balances')->where('id', $id)->update(['used' => $c['used'], 'pending' => $c['pending'], 'updated_at' => $now]);
            }
            foreach ($plan['created'] as $c) {
                $undo['created'][] = DB::table('leave_balances')->insertGetId(['staff_id' => $c['staff_id'], 'leave_type_id' => $c['leave_type_id'], 'year' => $c['year'],
                    'allocated' => $c['allocated'], 'used' => $c['used'], 'pending' => $c['pending'], 'created_at' => $now, 'updated_at' => $now]);
            }
            SystemSetting::set(LeaveYear::SETTING, 'school');
            SystemSetting::set(LeaveEntitlementService::LEAVE_YEAR_CONFIRMED, '1');

            return $plan + ['undo' => $undo];
        });
    }

    /**
     * Run a change to the school years' dates, their terms or the leave-year setting, and refuse it,
     * changing nothing, when it would put a counted leave request (Approved or Pending, a type with
     * a balance) in another leave year than the one its days are kept in, or before every school
     * year, or would give two school years the same leave year. Balances are stored per leave year,
     * so a request that changed leave year would no longer be found when it is approved or cancelled.
     * In the calendar leave year, date changes move nothing and always pass. Only what the change
     * itself causes is refused: a request already before every school year, or two years already
     * sharing a start year, doesn't block unrelated saves.
     */
    public function guard(callable $change): mixed
    {
        return DB::transaction(function () use ($change) {
            $before = $this->keys();
            $sharedBefore = $this->sharedStarts()->keys()->all();
            $result = $change();
            $after = $this->keys();

            $moved = collect($after)->filter(fn ($k, $id) => $k['key'] !== $before[$id]['key'] && ! ($k['outside'] && ! $before[$id]['outside']));
            $outside = collect($after)->filter(fn ($k, $id) => $k['outside'] && ! $before[$id]['outside']);
            $shared = $this->sharedStarts()->except($sharedBefore);
            if ($moved->isNotEmpty() || $outside->isNotEmpty() || $shared->isNotEmpty()) {
                throw new ActionRefused($this->refusal($moved, $outside, $shared));
            }

            return $result;
        });
    }

    /**
     * The refusal, with what to do next (owner, 10 December 2026). Requests are named by number,
     * staff number, status and first day (no names: the message can reach the Admin, who isn't HR).
     * A Pending request can be cancelled by its teacher or rejected by HR and entered again after
     * the change; an Approved one can't be undone in the app, so the dates have to keep it in place.
     */
    private function refusal(\Illuminate\Support\Collection $moved, \Illuminate\Support\Collection $outside, \Illuminate\Support\Collection $shared): string
    {
        $list = function (\Illuminate\Support\Collection $c) {
            $items = $c->take(5)->map(fn ($k, $id) => "#{$id} (staff {$k['staff']}, {$k['status']}, from ".Carbon::parse($k['from'])->format('j M Y').')')->implode(', ');

            return $items.($c->count() > 5 ? ' and '.($c->count() - 5).' more' : '');
        };
        $n = fn (\Illuminate\Support\Collection $c) => $c->count().' leave '.($c->count() === 1 ? 'request' : 'requests');
        $lines = ['Not saved.'];
        if ($moved->isNotEmpty()) {
            $lines[] = "This change would move {$n($moved)} into another leave year: {$list($moved)}. Their days are counted in their present leave year's balance.";
        }
        if ($outside->isNotEmpty()) {
            $lines[] = "{$n($outside)} would then start before every school year: {$list($outside)}.";
        }
        foreach ($shared as $year => $group) {
            $lines[] = 'School years '.$group->pluck('label')->implode(' and ')." would both start in {$year}, so they would share one leave year.";
        }

        $next = [];
        $affected = $moved->merge($outside);
        if ($affected->contains(fn ($k) => $k['status'] === 'Pending')) {
            $next[] = 'a Pending request: the teacher cancels it (or HR rejects it), you save this change, then the leave is requested again, so it counts in its new leave year';
        }
        if ($affected->contains(fn ($k) => $k['status'] === 'Approved')) {
            $next[] = "an Approved request can't be undone in the app: keep the dates so it stays in its leave year (HR can still adjust that year's allocation on Leave Balances)";
        }
        if ($outside->isNotEmpty()) {
            $next[] = 'a request before every school year: keep or add the earlier school year that holds it';
        }
        if ($shared->isNotEmpty()) {
            $next[] = 'give each school year a start date in a different calendar year';
        }
        $lines[] = 'What to do next: '.implode('; ', $next).'.';

        return implode(' ', $lines);
    }

    /**
     * Each counted request's leave year as LeaveYear::of() gives it, and whether it starts before
     * every school year (school leave year only).
     *
     * @return array<int, array{key: int, outside: bool, status: string, staff: ?string, from: string}>
     */
    private function keys(): array
    {
        $school = LeaveYear::mode() === 'school';

        return DB::table('leave_requests as r')->join('leave_types as t', 't.id', '=', 'r.leave_type_id')
            ->leftJoin('staff_profiles as s', 's.id', '=', 'r.staff_id')
            ->whereIn('r.status', array_keys(self::COUNTED))->tap(fn ($q) => self::limitedTypes($q, 't.'))->orderBy('r.id')
            ->get(['r.id', 'r.from_date', 'r.status', 's.staff_id_number'])->keyBy('id')
            ->map(function ($r) use ($school) {
                $date = Carbon::parse($r->from_date)->startOfDay();
                $schoolYear = $school ? LeaveYear::schoolYearOf($date) : null;

                return ['key' => $schoolYear ?? $date->year, 'outside' => $school && $schoolYear === null,
                    'status' => $r->status, 'staff' => $r->staff_id_number, 'from' => $date->toDateString()];
            })->all();
    }

    /**
     * Leave types that keep a balance: `limited` (leave beyond the rules). Before that column
     * exists (the 2027_03_30 migration runs this service), every type but Unpaid.
     */
    private static function limitedTypes($query, string $prefix = '')
    {
        return \Illuminate\Support\Facades\Schema::hasColumn('leave_types', 'limited')
            ? $query->where($prefix.'limited', true)
            : $query->where($prefix.'name', '!=', 'Unpaid');
    }

    /** In the school leave year: start years shared by two or more school years, with those years. */
    private function sharedStarts(): \Illuminate\Support\Collection
    {
        if (LeaveYear::mode() !== 'school') {
            return collect();
        }

        return LeaveYear::schoolYearStarts()->groupBy(fn ($y) => $y['start']->year)->filter(fn ($g) => $g->count() > 1);
    }

    /** The plan as lines to print: the dry run. */
    public function describe(array $plan): array
    {
        $label = fn (int $key) => $key.'-'.($key + 1);
        $oldLabel = fn (int $key) => $plan['from_mode'] === 'school' ? $label($key) : (string) $key;
        $lines = ['Leave year: '.($plan['from_mode'] === 'school' ? 'school year (from its first term)' : 'calendar year').' -> school year (from its start date, or its first term, to the day before the next school year).'];
        foreach ($plan['years'] as $y) {
            $lines[] = "  {$y['label']}: leave year {$label($y['key'])}, ".Carbon::parse($y['start'])->format('j M Y')." ({$y['source']}) to ".($y['end'] ? Carbon::parse($y['end'])->format('j M Y') : 'open');
        }
        $lines[] = "Leave requests counted (Approved or Pending, leave types with a balance; Unpaid has none): {$plan['requests']}; moving to another leave year: ".count($plan['moves']).'.';
        foreach ($plan['moves'] as $m) {
            $lines[] = "  #{$m['request']} staff {$m['staff']}, {$m['status']}, from {$m['from_date']}, {$m['days']} day(s): {$oldLabel($m['from'])} -> {$label($m['to'])}";
        }
        $lines[] = "Balances: {$plan['unchanged']} keep their figures, ".count($plan['changed']).' change, '.count($plan['created']).' new.';
        foreach ($plan['changed'] as $c) {
            $lines[] = "  staff #{$c['staff_id']} type #{$c['leave_type_id']} {$oldLabel($c['year'])} -> {$label($c['year'])}: used {$c['before']['used']} -> {$c['used']}, pending {$c['before']['pending']} -> {$c['pending']}, allocated {$c['allocated']} (kept)";
        }
        foreach ($plan['created'] as $c) {
            $lines[] = "  new: staff #{$c['staff_id']} type #{$c['leave_type_id']} {$label($c['year'])}: allocated {$c['allocated']}, used {$c['used']}, pending {$c['pending']}";
        }
        if ($plan['from_mode'] === 'calendar' && $plan['balance_years']) {
            $lines[] = 'Labels: balances of '.implode(', ', $plan['balance_years']).' were shown as calendar years and are now shown as '.implode(', ', array_map($label, $plan['balance_years'])).'.';
        }
        $lines[] = $plan['stops'] ? 'STOPS ('.count($plan['stops']).'): nothing will be changed until these are fixed:' : 'Stops: none.';
        foreach ($plan['stops'] as $s) {
            $lines[] = "  - {$s}";
        }

        return $lines;
    }

    /** The leave year a date had before the switch: its calendar year, or the old school-year rule (first term only). */
    private function oldKey(CarbonInterface $date, string $mode, $starts): int
    {
        if ($mode === 'calendar') {
            return $date->year;
        }
        $firstTerm = DB::table('terms')->selectRaw('MIN(start_date) as first_day')->groupBy('academic_year_id')
            ->havingRaw('MIN(start_date) <= ?', [$date->toDateString()])->orderByDesc('first_day')->value('first_day');

        return $firstTerm ? Carbon::parse($firstTerm)->year : $date->year;
    }
}
