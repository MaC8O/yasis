<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Term;
use App\Services\AuditService;
use App\Services\LeaveYearSwitch;
use App\Services\YearStartAccounts;
use App\Support\TermDates;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class AcademicYearController extends Controller
{
    public function index()
    {
        return view('admin.academic-year.index', [
            'academicYears' => AcademicYear::with(['terms', 'sections'])->orderByDesc('year_label')->get(),
        ]);
    }

    public function store(Request $request, AuditService $audit, LeaveYearSwitch $leaveYear)
    {
        $data = $request->validate([
            'year_label' => ['required', 'string', 'max:20', self::labelRule(), 'unique:academic_years,year_label'],
            'start_date' => ['required', 'date'],
        ], self::LABEL_MESSAGES);

        // Usability review ADM-1: the name and the start date agree, and no other year starts in the
        // same calendar year (say so plainly, before the leave-year guard's wording).
        $firstYear = (int) substr($data['year_label'], 0, 4);
        if (Carbon::parse($data['start_date'])->year !== $firstYear) {
            throw ValidationException::withMessages(['start_date' => "{$data['year_label']} must start in {$firstYear}."]);
        }
        $sameStart = AcademicYear::with('terms')->get()->first(fn (AcademicYear $y) => str_starts_with($y->year_label, (string) $firstYear)
            || ($y->starts_on?->year ?? Carbon::parse($y->terms->min('start_date') ?? '1900-01-01')->year) === $firstYear);
        if ($sameStart) {
            throw ValidationException::withMessages(['year_label' => "A school year starting in {$firstYear} already exists: {$sameStart->year_label}. Edit or delete it instead of adding another."]);
        }

        // C3: a new year's first term can start a new leave year, so it goes through the leave guard.
        $year = $leaveYear->guard(function () use ($data) {
            $year = AcademicYear::create([
                'year_label' => $data['year_label'],
                'is_active' => false,
            ]);

            foreach (TermDates::suggest(Carbon::parse($data['start_date'])) as $term) {
                Term::create(['academic_year_id' => $year->id] + $term);
            }
            // The generated terms follow each other; the shared check keeps every path to terms the same.
            TermDates::check($year);

            return $year;
        });

        $audit->log($request->user(), 'Created academic year', 'AcademicYear', $year->id);

        return redirect()->route('admin.academic-year.index')->with('status', "Academic year {$year->year_label} created with 4 terms.");
    }

    /**
     * PR E: before a year becomes the active one, a preview of the accounts it deactivates (student
     * accounts with no enrolment in it, guardian accounts with no child enrolled in it), the
     * accounts left alone, and the enrolment check against the year before.
     */
    public function activatePreview(AcademicYear $academicYear, YearStartAccounts $accounts)
    {
        if ($academicYear->is_active) {
            return redirect()->route('admin.academic-year.index')->with('status', "{$academicYear->year_label} is already the active academic year.");
        }

        return view('admin.academic-year.activate', ['plan' => $accounts->plan($academicYear)]);
    }

    public function activate(Request $request, AcademicYear $academicYear, YearStartAccounts $accounts)
    {
        $data = $request->validate(['expected' => ['required', 'integer', 'min:0'], 'confirm_low_enrolment' => ['nullable', 'boolean']]);
        \App\Services\TermReopeningService::refuseIfOpen(\App\Models\TermReopening::open()->latest('id')->first(), "Making {$academicYear->year_label} the active year");
        $result = $accounts->activate($request->user(), $academicYear, (int) $data['expected'], $request->boolean('confirm_low_enrolment'));

        $message = "{$academicYear->year_label} is now the active academic year.";
        if ($result['archived'] > 0) {
            $message .= " {$result['archived']} student and guardian account(s) with nothing in this year were deactivated and listed under Archived accounts; re-enrolling a student brings them back.";
        }

        return redirect()->route('admin.academic-year.index')->with('status', $message);
    }

    /**
     * The label, the terms' dates, and (C3) the school year's own start and end dates. A school year
     * starts on its start date, or its first term's start when that is empty; the leave year follows
     * it, so the change goes through the leave guard (LeaveYearSwitch::guard).
     */
    public function update(Request $request, AcademicYear $academicYear, AuditService $audit, LeaveYearSwitch $leaveYear)
    {
        $data = $request->validate([
            'year_label' => ['required', 'string', 'max:20', self::labelRule(), "unique:academic_years,year_label,{$academicYear->id}"],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date'],
            'terms' => ['array'],
            'terms.*.id' => ['required', 'exists:terms,id'],
            'terms.*.start_date' => ['required', 'date'],
            'terms.*.end_date' => ['required', 'date', 'after:terms.*.start_date'],
        ], [
            'terms.*.start_date.required' => 'Give every term a start date.',
            'terms.*.end_date.required' => 'Give every term an end date.',
            'terms.*.end_date.after' => 'The end date must be after the start date.',
        ], ['starts_on' => 'start date', 'ends_on' => 'end date']);

        $before = ['starts_on' => $academicYear->starts_on?->toDateString(), 'ends_on' => $academicYear->ends_on?->toDateString()];
        $leaveYear->guard(function () use ($academicYear, $data) {
            $academicYear->update(['year_label' => $data['year_label'], 'starts_on' => $data['starts_on'] ?? null, 'ends_on' => $data['ends_on'] ?? null]);
            foreach ($data['terms'] ?? [] as $termData) {
                $term = $academicYear->terms()->findOrFail($termData['id']);
                $term->update(['start_date' => $termData['start_date'], 'end_date' => $termData['end_date']]);
            }
            // Terms in order, not overlapping, within the year's dates: every problem at once.
            TermDates::check($academicYear->fresh());
            $this->checkDates($academicYear->fresh());
        });

        $after = ['starts_on' => $data['starts_on'] ?? null, 'ends_on' => $data['ends_on'] ?? null];
        $changes = collect($after)->filter(fn ($v, $k) => $v !== $before[$k])->map(fn ($v, $k) => ['from' => $before[$k], 'to' => $v])->all();
        $audit->log($request->user(), 'Edited academic year', 'AcademicYear', $academicYear->id, $changes ? ['dates' => $changes] : null);

        return redirect()->route('admin.academic-year.index')->with('status', "{$academicYear->year_label} updated.");
    }

    /**
     * A year with no terms (a planned year from "Create the next school year") gets its four terms
     * here, in one save, with the same checks as editing them: in order, no overlaps, within the
     * year's dates, the year not overlapping another, and no leave request moved.
     */
    public function storeTerms(Request $request, AcademicYear $academicYear, AuditService $audit, LeaveYearSwitch $leaveYear)
    {
        if ($academicYear->terms()->exists()) {
            throw new \App\Exceptions\ActionRefused("{$academicYear->year_label} already has its terms. Change their dates with Edit.");
        }
        $data = $request->validate([
            'terms' => ['required', 'array', 'size:4'],
            'terms.*.start_date' => ['required', 'date'],
            'terms.*.end_date' => ['required', 'date'],
        ], [
            'terms.*.start_date.required' => 'Give every term a start date.',
            'terms.*.end_date.required' => 'Give every term an end date.',
        ]);

        $leaveYear->guard(function () use ($academicYear, $data) {
            foreach (array_values($data['terms']) as $i => $term) {
                Term::create([
                    'academic_year_id' => $academicYear->id,
                    'name' => 'Term '.($i + 1),
                    'sequence' => $i + 1,
                    'start_date' => $term['start_date'],
                    'end_date' => $term['end_date'],
                ]);
            }
            TermDates::check($academicYear->fresh());
            $this->checkDates($academicYear->fresh());
        });

        $terms = $academicYear->terms()->orderBy('sequence')->get()
            ->map(fn (Term $t) => ['term' => $t->name, 'start' => $t->start_date->toDateString(), 'end' => $t->end_date->toDateString()])->all();
        $audit->log($request->user(), 'Added terms to academic year', 'AcademicYear', $academicYear->id, ['terms' => $terms]);

        return redirect()->route('admin.academic-year.index')->with('status', "{$academicYear->year_label} now has 4 terms.");
    }

    private const LABEL_MESSAGES = ['year_label.regex' => 'Write the school year as two years with a hyphen, the second one after the first, for example 2027-2028.'];

    /** ADM-1: "2027-2028": four digits, a hyphen, the next year. */
    private static function labelRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) {
            if (! is_string($value) || ! preg_match('/^(\d{4})-(\d{4})$/', $value, $m) || (int) $m[2] !== (int) $m[1] + 1) {
                $fail(self::LABEL_MESSAGES['year_label.regex']);
            }
        };
    }

    /**
     * C3: the school year's own dates must match its name, end after they start and not overlap
     * another year. That they hold every term is TermDates' check, which runs first.
     */
    private function checkDates(AcademicYear $year): void
    {
        $first = $year->terms()->min('start_date');
        $starts = $year->starts_on;
        $ends = $year->ends_on;
        $fail = fn (string $field, string $message) => throw ValidationException::withMessages([$field => $message]);

        if ($starts && preg_match('/^(\d{4})-(\d{4})$/', $year->year_label, $m) && $starts->year !== (int) $m[1]) {
            $fail('starts_on', "{$year->year_label} must start in {$m[1]}.");
        }
        $effectiveStart = $starts ?? ($first ? Carbon::parse($first) : null);
        if ($ends && $effectiveStart && $ends->lte($effectiveStart)) {
            $fail('ends_on', 'The school year must end after it starts.');
        }
        if (! $starts && ! $ends) {
            return;
        }
        // Each year's own date where set, else its terms' (one date can be set without the other).
        $span = function (AcademicYear $y): array {
            $terms = $y->terms()->selectRaw('MIN(start_date) as f, MAX(end_date) as t')->first();

            return [$y->starts_on ?? ($terms?->f ? Carbon::parse($terms->f) : null), $y->ends_on ?? ($terms?->t ? Carbon::parse($terms->t) : null)];
        };
        [$from, $to] = $span($year);
        foreach (AcademicYear::whereKeyNot($year->id)->get() as $other) {
            [$oFrom, $oTo] = $span($other);
            if ($from && $to && $oFrom && $oTo && $from->lte($oTo) && $to->gte($oFrom)) {
                $fail($starts ? 'starts_on' : 'ends_on', "These dates overlap {$other->year_label} ({$oFrom->format('j M Y')} to {$oTo->format('j M Y')}).");
            }
        }
    }

    public function destroy(Request $request, AcademicYear $academicYear, AuditService $audit, LeaveYearSwitch $leaveYear)
    {
        if ($academicYear->is_active) {
            return back()->withErrors(['year' => "{$academicYear->year_label} is the active year and cannot be deleted. Activate another year first."]);
        }

        // A year with sections has (or can have) enrollments, attendance, and grades
        // hanging off it — deleting it would orphan academic history.
        if ($academicYear->sections()->exists()) {
            return back()->withErrors(['year' => "{$academicYear->year_label} has sections (and possibly enrollment/academic records) and cannot be deleted."]);
        }

        $label = $academicYear->year_label;
        $id = $academicYear->id;

        $leaveYear->guard(function () use ($academicYear) {
            $academicYear->terms()->delete();
            $academicYear->delete();
        });

        $audit->log($request->user(), 'Deleted academic year', 'AcademicYear', $id);

        return back()->with('status', "Academic year {$label} deleted.");
    }
}
