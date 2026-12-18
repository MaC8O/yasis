<?php

namespace App\Services;

use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\Student;
use Illuminate\Support\Carbon;

/**
 * Timetable PR 4: today's card on the student, guardian and teacher dashboards. Built from the same
 * week TimetableWeek gives the timetable pages, so the card and My Schedule never disagree.
 *
 *   ['date' => Carbon, 'closed' => ?string, 'items' => [ ['kind', 'title', 'detail', 'start', 'end', 'style'] ... ],
 *    'state' => 'closed' | 'none' | 'before' | 'during' | 'after', 'first' => ?string, 'current' => ?int]
 *
 * closed: the calendar closes the day (its event's name) or the school doesn't meet that weekday.
 * none: a school day with no periods for this class or teacher; 'empty' says why (a teacher with no
 * periods today, a class with a timetable but nothing today, or nothing published). Times are the
 * app's (Asia/Yangon).
 */
class TimetableToday
{
    public function __construct(private TimetableWeek $weeks) {}

    public function forStudent(Student $student, bool $teachers = true): ?array
    {
        $section = Section::with('gradeLevel')->whereIn('id', $student->currentSectionIds())->first();
        if (! $section) {
            return null;
        }
        $now = now();

        return $this->build($now, fn ($monday) => $this->weeks->forSection($section, $monday, TimetableWeek::trackOf($student->id, $section), null, $teachers), false);
    }

    public function forTeacher(StaffProfile $teacher): array
    {
        return $this->build(now(), fn ($monday) => $this->weeks->forTeacher($teacher, $monday), true);
    }

    /** @param  callable(Carbon): array  $week */
    private function build(Carbon $now, callable $week, bool $teacher): array
    {
        $date = $now->copy()->startOfDay();
        $card = ['date' => $date, 'closed' => null, 'items' => [], 'state' => 'none', 'first' => null, 'current' => null, 'empty' => null];
        if (! in_array($date->dayOfWeekIso, SchoolDays::weekDays(), true)) {
            return ['closed' => $date->format('l'), 'state' => 'closed'] + $card;
        }
        $data = $week(TimetableWeek::weekOf($date));
        $day = collect($data['days'])->first(fn ($d) => $d['date']->isSameDay($date));
        if ($day['closed'] ?? null) {
            return ['closed' => $day['closed'], 'state' => 'closed'] + $card;
        }
        $card['items'] = self::itemsOn($data, $date);
        $periods = array_values(array_filter($card['items'], fn ($i) => $i['kind'] === 'period'));
        if ($periods === []) {
            $card['empty'] = match (true) {
                $teacher => 'You have no periods today.',
                $data['effective'] !== null => 'No periods today.',
                default => 'No timetable has been published for today.',
            };
            $card['items'] = [];

            return $card;
        }
        $card['first'] = $periods[0]['start'];
        $card['state'] = self::state($card['items'], $now->format('H:i'));
        $card['current'] = self::current($card['items'], $now->format('H:i'));

        return $card;
    }

    /** One day of a week, in time order: each period or break with its own start and end. */
    public static function itemsOn(array $week, Carbon $date): array
    {
        $items = [];
        foreach ($week['rows'] as $row) {
            foreach ($week['cells'][$row['key']][$date->toDateString()] ?? [] as $i) {
                [$start, $end] = array_pad(explode('-', $i['time'] ?? $row['time'] ?? ($i['start'].'-'.$i['end'])), 2, null);
                $items[] = ['kind' => $i['kind'], 'title' => $i['title'], 'detail' => $i['detail'], 'start' => $i['start'] ?? $start, 'end' => $i['end'] ?? $end,
                    'style' => $i['style'], 'label' => $i['kind'] === 'period' && ($row['label'] ?? null) !== ($row['key'] ?? null) ? $row['label'] : null,
                    // A teacher's period: where its lesson attendance is taken (lesson attendance PR 1).
                    'section_id' => $i['section_id'] ?? null, 'period' => $i['period'] ?? null, 'subject_id' => $i['subject_id'] ?? null];
            }
        }
        usort($items, fn ($a, $b) => [$a['start'], $a['end']] <=> [$b['start'], $b['end']]);

        return $items;
    }

    /** before / during / after, at HH:MM. */
    public static function state(array $items, string $time): string
    {
        $periods = array_values(array_filter($items, fn ($i) => $i['kind'] === 'period'));
        if ($periods === []) {
            return 'none';
        }
        if ($time < $periods[0]['start']) {
            return 'before';
        }

        return $time >= max(array_column($items, 'end')) ? 'after' : 'during';
    }

    /** The index of the item running at HH:MM (a period or a break), or null. */
    public static function current(array $items, string $time): ?int
    {
        foreach ($items as $n => $i) {
            if ($i['start'] <= $time && $time < $i['end']) {
                return $n;
            }
        }

        return null;
    }

    /** 09:00 → 9:00, as the card says it. */
    public static function clock(?string $time): string
    {
        return $time === null ? '' : ltrim(substr($time, 0, 2), '0').substr($time, 2, 3);
    }
}
