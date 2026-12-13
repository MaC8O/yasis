<?php

namespace App\Support;

/**
 * Plain validation messages for an attendance sheet (acceptance test, 13 December 2026): instead
 * of "The statuses.0.status field is required.", each message names the person on that row.
 *
 *   AttendanceRowMessages::for($request->input('statuses'), 'staff_id', $names, 'Present, Absent, Late or On leave', 'staff member')
 *
 * $names maps the row's id to the person's name; a row whose id isn't known gets a general wording.
 */
final class AttendanceRowMessages
{
    /**
     * @param  mixed  $rows  the submitted statuses[] rows
     * @param  array<int, string>  $names  id → name
     * @return array<string, string>
     */
    public static function for(mixed $rows, string $idKey, array $names, string $choices, string $who): array
    {
        $messages = [
            'statuses.required' => 'There is nobody on the sheet to save. Reload the page and try again.',
            'statuses.array' => 'There is nobody on the sheet to save. Reload the page and try again.',
            "statuses.*.{$idKey}.required" => "A row on the sheet isn't a {$who} any more. Reload the page and try again.",
            "statuses.*.{$idKey}.exists" => "A row on the sheet isn't a {$who} any more. Reload the page and try again.",
        ];
        foreach (is_array($rows) ? $rows : [] as $i => $row) {
            $id = is_array($row) ? (int) ($row[$idKey] ?? 0) : 0;
            $name = $names[$id] ?? "one {$who}";
            $messages["statuses.{$i}.status.required"] = "Choose {$choices} for {$name}.";
            $messages["statuses.{$i}.status.in"] = "Choose {$choices} for {$name}.";
            $messages["statuses.{$i}.remark.string"] = "The remark for {$name} must be text.";
            $messages["statuses.{$i}.remark.max"] = "The remark for {$name} can be at most 150 characters.";
        }

        return $messages;
    }

    /**
     * The ids posted on the sheet, for looking up the names.
     *
     * @return list<int>
     */
    public static function ids(mixed $rows, string $idKey): array
    {
        return collect(is_array($rows) ? $rows : [])
            ->map(fn ($row) => is_array($row) ? (int) ($row[$idKey] ?? 0) : 0)
            ->filter()->unique()->values()->all();
    }
}
