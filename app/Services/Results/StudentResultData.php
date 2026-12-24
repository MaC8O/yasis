<?php

namespace App\Services\Results;

/**
 * A student's result for a term or a year, calculated live or read from a freeze.
 *
 * status: `complete`, `incomplete` (a counted subject has no mark, or an elective is missing) or
 * `blocked` (no grade level or scheme, or the result waits on an unanswered blocking question).
 * Only a complete result has a value, class of pass, pass/fail and position.
 *
 * The outcome is Pass, Fail, or Incomplete: the year passed on marks with SUPW still Incomplete,
 * which holds promotion (L3). Grade 10 has none: MYUM's DHSC result decides (L5).
 */
final class StudentResultData
{
    public const PASS = 'pass';

    public const FAIL = 'fail';

    public const INCOMPLETE = 'incomplete';

    /**
     * @param  list<string>  $reasons
     * @param  list<SubjectResult>  $subjects
     */
    public function __construct(
        public readonly int $studentId,
        public readonly int $sectionId,
        public readonly ?int $gradeLevelId,
        public readonly ?int $schemeId,
        public readonly ?string $basis,
        public readonly ?string $resultLabel,
        public readonly string $status,
        public readonly array $reasons,
        public readonly ?string $value,
        public readonly ?string $unrounded,
        public readonly ?string $classLabel,
        public readonly ?bool $passed,
        public ?int $position,
        public ?int $rankedCount,
        public readonly ?string $recommendation,
        public readonly array $subjects,
        public readonly bool $frozen = false,
        /** The average of the counted subjects where the result is a point total (Grade 10's G.P.A row and position). */
        public readonly ?string $average = null,
        /** Results frozen before L5 only: the question Grade 10's class of pass waited on (Q19). */
        public readonly ?string $classPending = null,
        /** pass, fail or incomplete (L3); null for results frozen before it (read from $passed) and for Grade 10. */
        private readonly ?string $outcome = null,
        /** Grade 10's year: whether every counted subject reaches the DHSC eligibility mark (L6). */
        public readonly ?bool $dhscEligible = null,
        /** The last school day of a student who left before the term's (or year's) last day: no position, not in the class total. */
        public ?string $leftOn = null,
    ) {}

    /** pass, fail or incomplete; null without a complete result or for Grade 10. */
    public function outcome(): ?string
    {
        if (! $this->isComplete()) {
            return null;
        }

        return $this->outcome ?? match ($this->passed) {
            true => self::PASS,
            false => self::FAIL,
            null => null,
        };
    }

    /** Promotion held by SUPW Incomplete (L3). */
    public function isHeld(): bool
    {
        return $this->outcome() === self::INCOMPLETE;
    }

    /** The Position row: the place, "Fail" for a student who failed and isn't ranked (L7), or nothing for one who left. */
    public function positionText(): ?string
    {
        if ($this->leftOn !== null) {
            return null;
        }
        if ($this->position !== null) {
            return (string) $this->position;
        }

        return $this->isComplete() && $this->passed === false ? 'Fail' : null;
    }

    public function subject(string $code): ?SubjectResult
    {
        foreach ($this->subjects as $subject) {
            if ($subject->code === $code) {
                return $subject;
            }
        }

        return null;
    }

    public function isComplete(): bool
    {
        return $this->status === 'complete';
    }

    /** The result as printed: "90%" for an average, "56" for a point total, "3.04" for a GPA; null without one. */
    public function display(): ?string
    {
        if (! $this->isComplete()) {
            return null;
        }

        return $this->basis === 'average' ? "{$this->value}%" : $this->value;
    }

    /** "Average 90 · First", "GPA 3.04 · Second", "Average 78" (Grade 10), or the reasons there is no result. */
    public function summary(): string
    {
        if (! $this->isComplete()) {
            return implode(' ', $this->reasons);
        }
        $class = $this->classText();

        return "{$this->resultLabel} {$this->value}".($class === '' ? '' : " · {$class}");
    }

    /** The class of pass as shown: "First"; "class pending school answer (Q19)" in Grade 10 results frozen before L5. */
    public function classText(): string
    {
        return $this->classPending ? "class pending school answer ({$this->classPending})" : (string) $this->classLabel;
    }

    /** SUPW's word ("PASS", "INCOMPLETE", "COMPLETE") when the student takes it and has one. */
    public function completionWord(): ?string
    {
        foreach ($this->subjects as $subject) {
            if ($subject->usesCompletion() && $subject->taken) {
                return $subject->bandLabel;
            }
        }

        return null;
    }
}
