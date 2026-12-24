<?php

namespace App\Services\Results;

use App\Models\Term;
use App\Services\FamilyResults;

/** One term as a family page may show it: only what its stage allows is in here ({@see FamilyResults}). */
final class FamilyTermView
{
    /**
     * @param  ?StudentTermReport  $report  the official results: released terms only
     * @param  array  $breakdown  released terms: subject id => gradebook categories
     * @param  list<array{code: string, label: string, mark: ?string, categories: list<array>}>  $running  during the term only
     */
    public function __construct(
        public readonly Term $term,
        public readonly string $stage,
        public readonly bool $hasClass,
        public readonly ?StudentTermReport $report = null,
        public readonly array $breakdown = [],
        public readonly ?string $comment = null,
        public readonly array $running = [],
    ) {}

    public function released(): bool
    {
        return $this->stage === FamilyResults::RELEASED;
    }

    public function during(): bool
    {
        return $this->stage === FamilyResults::DURING;
    }

    /** The line that says what the marks are, or why there are none. */
    public function note(): string
    {
        return match ($this->stage) {
            FamilyResults::RELEASED => $this->report->statusNote(),
            FamilyResults::DURING => "Provisional: {$this->term->name} isn't finished, so these marks can still change.",
            FamilyResults::CHECKING => 'Results are being checked. They will appear here when the Principal releases them.',
            FamilyResults::LEFT => 'Marks from before the last school day will appear here when the Principal releases the results.',
            default => 'Marks will appear here when the Principal releases them.',
        };
    }

    /** "GPA", "average" or "result": the word for the overall figure, known only once released. */
    public function resultWord(): string
    {
        $label = $this->report?->resultLabel() ?? 'result';

        return $label === 'GPA' ? 'GPA' : mb_strtolower($label);
    }

    /**
     * The dashboards' rows: subjects with a mark. The letter only once released.
     *
     * @return list<array{label: string, mark: string, letter: ?string}>
     */
    public function rows(): array
    {
        if ($this->released()) {
            return collect($this->report->subjects())->filter(fn ($s) => $s->mark !== null)
                ->map(fn ($s) => ['label' => $s->label, 'mark' => (string) $s->roundedMark, 'letter' => $this->report->bandText($s)])->values()->all();
        }

        return collect($this->running)->filter(fn ($s) => $s['mark'] !== null)
            ->map(fn ($s) => ['label' => $s['label'], 'mark' => $s['mark'], 'letter' => null])->values()->all();
    }
}
