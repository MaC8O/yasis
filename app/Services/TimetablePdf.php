<?php

namespace App\Services;

use App\Models\Section;
use App\Models\StaffProfile;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;

/**
 * Timetable PR 4: one class's or one teacher's week as a landscape A4 PDF. The published timetable
 * only (never a draft), from the same TimetableWeek the pages show: breaks and lunch, a double
 * period as one block, rooms, and subject colours with every name printed, so a black-and-white copy
 * still reads.
 */
class TimetablePdf
{
    public function __construct(private TimetableWeek $weeks) {}

    public function forSection(Section $section, Carbon $monday, ?string $track = null, bool $teachers = true)
    {
        $week = $this->weeks->forSection($section, $monday, $track, null, $teachers);
        $title = $section->name.($track ? ' · '.ucfirst($track).' track' : '');

        return $this->render($week, $title, $monday, 'timetable-'.str($section->name)->slug().'-'.$monday->toDateString().'.pdf');
    }

    public function forTeacher(StaffProfile $teacher, Carbon $monday)
    {
        $name = $teacher->user?->name ?? 'Teacher';

        return $this->render($this->weeks->forTeacher($teacher, $monday), $name, $monday, 'timetable-'.str($name)->slug().'-'.$monday->toDateString().'.pdf');
    }

    private function render(array $week, string $title, Carbon $monday, string $file)
    {
        return Pdf::loadView('timetables.pdf.week', [
            'week' => $week, 'title' => $title, 'monday' => $monday, 'grid' => self::grid($week),
            'effective' => $week['effective'] ? Carbon::parse($week['effective']) : null, 'printed' => now(),
        ])->setPaper('a4', 'landscape')->stream($file);
    }

    /**
     * The printed grid: for each row and open day, either the items with a rowspan, or 'covered' when
     * the cell above runs on into it (the second half of a double period in the next row).
     *
     * @return array<string, array<string, array{items: list<array>, span: int}|string>>
     */
    public static function grid(array $week): array
    {
        $grid = [];
        $rows = $week['rows'];
        foreach ($week['days'] as $day) {
            if ($day['closed']) {
                continue;
            }
            $date = $day['date']->toDateString();
            $open = null;
            foreach ($rows as $r) {
                $items = $week['cells'][$r['key']][$date] ?? null;
                $one = is_array($items) && count($items) === 1 ? $items[0] : null;
                // The second half of a double, straight after its first half: the block grows.
                if ($open !== null && $one && ($one['joins'] ?? false) && ($one['subject_id'] ?? null) === $open['subject_id']) {
                    $grid[$open['key']][$date]['span']++;
                    $grid[$r['key']][$date] = 'covered';

                    continue;
                }
                // Nothing in the cell (no timetable in force that day yet, or a free period): "—", as in a teacher's week.
                $grid[$r['key']][$date] = ['items' => $items ?? [], 'span' => 1, 'none' => ($items ?? []) === []];
                $open = $one && $one['kind'] === 'period' ? ['key' => $r['key'], 'subject_id' => $one['subject_id'] ?? null] : null;
            }
        }

        return $grid;
    }
}
