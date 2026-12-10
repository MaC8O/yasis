<?php

namespace App\Services\Dhsc;

/**
 * Reads a file of DHSC results into plain rows, and nothing else: it doesn't look anything up and
 * writes nothing. The ISMS template ({@see IsmsTemplateReader}) is the first format; MYUM's own
 * result file can be added later as another reader, with DhscResultUpload unchanged.
 *
 * Problems with the whole file refuse it; anything about one row is left to the upload's checks.
 */
interface DhscResultReader
{
    /** A short name for the audit entry and the preview ("ISMS template"). */
    public function name(): string;

    /** Whether this reader recognises the file. */
    public function recognises(string $path): bool;

    /**
     * @return array{problems: list<string>, year_id: ?int, rows: list<array{row: int, id: ?string, name: ?string, marks: array<int, ?string>, class_label: ?string, reason: ?string}>}
     *                                                                                                                                                                                  marks are keyed by subject id; a blank cell is null
     */
    public function read(string $path): array;
}
