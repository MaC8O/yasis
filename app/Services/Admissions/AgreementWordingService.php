<?php

namespace App\Services\Admissions;

use App\Exceptions\ActionRefused;
use App\Models\AdmissionPeriod;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A period's agreement wording (R4c, section 11.3): the student statements of Part III and the
 * parent paragraph of Part IV, each in English and Myanmar. This checks the agreement_texts JSON,
 * numbers the statements 3.1, 3.2 … in the order given, and saves it with an audit entry.
 *
 * Two stars around words (**like this**) are the only formatting. A tag such as <b> is refused,
 * so nobody expects it to work; ApplicationForm::emphasis() escapes everything anyway.
 * Each application keeps its own copy of the wording it agreed to, so a change here never
 * changes a submitted application.
 */
class AgreementWordingService
{
    public const MIN_STATEMENTS = 1;

    public const MAX_STATEMENTS = 30;

    public const MAX_STATEMENT = ['en' => 1000, 'my' => 2000];

    public const MAX_PARENT = ['en' => 3000, 'my' => 5000];

    public function __construct(private AuditService $audit) {}

    /**
     * The wording as sent, checked and tidied: trimmed, numbered in order, every English text
     * present, bold marks in pairs, no tags. Field errors name the statement and the language.
     *
     * @return array{student: list<array{code: string, en: string, my: string}>, parent: array{en: string, my: string}}
     *
     * @throws ValidationException
     */
    public function normalise(array $input): array
    {
        $student = array_values(array_filter((array) ($input['student'] ?? []), 'is_array'));
        $texts = [
            'student' => array_map(fn ($s, $i) => [
                'code' => '3.'.($i + 1),
                'en' => $this->tidy($s['en'] ?? ''),
                'my' => $this->tidy($s['my'] ?? ''),
            ], $student, array_keys($student)),
            'parent' => [
                'en' => $this->tidy($input['parent']['en'] ?? ''),
                'my' => $this->tidy($input['parent']['my'] ?? ''),
            ],
        ];

        $errors = [];
        $count = count($texts['student']);
        if ($count < self::MIN_STATEMENTS || $count > self::MAX_STATEMENTS) {
            $errors['student'] = 'Part III needs between '.self::MIN_STATEMENTS.' and '.self::MAX_STATEMENTS." statements; there are {$count}.";
        }
        foreach ($texts['student'] as $i => $s) {
            foreach (['en' => 'English', 'my' => 'Myanmar'] as $lang => $name) {
                $problem = $this->problem($s[$lang], $lang === 'en', self::MAX_STATEMENT[$lang]);
                if ($problem) {
                    $errors["student.{$i}.{$lang}"] = "Statement {$s['code']} ({$name}): {$problem}";
                }
            }
        }
        foreach (['en' => 'English', 'my' => 'Myanmar'] as $lang => $name) {
            $problem = $this->problem($texts['parent'][$lang], $lang === 'en', self::MAX_PARENT[$lang]);
            if ($problem) {
                $errors["parent.{$lang}"] = "Part IV ({$name}): {$problem}";
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $texts;
    }

    /** Save a period's wording from the Agreement wording page. Audited with what changed. */
    public function save(AdmissionPeriod $period, array $input, User $actor): AdmissionPeriod
    {
        if ($period->archived_at) {
            throw new ActionRefused('This period is archived and can no longer be changed.');
        }
        $texts = $this->normalise($input);

        return DB::transaction(function () use ($period, $texts, $actor) {
            $period = AdmissionPeriod::lockForUpdate()->findOrFail($period->id);
            $before = $period->agreement_texts;
            if ($before === $texts) {
                throw new ActionRefused('Nothing was changed.');
            }
            $period->update(['agreement_texts' => $texts, 'updated_by' => $actor->id]);
            $this->audit->log($actor, 'Changed agreement wording', 'AdmissionPeriod', $period->id, $this->changes($before, $texts));

            return $period;
        });
    }

    /**
     * What changed, for the audit entry: the statement count, the statements whose wording
     * differs at the same number, whether Part IV changed, and both versions in full.
     */
    public function changes(?array $before, array $after): array
    {
        $old = collect($before['student'] ?? [])->keyBy('code');
        $changed = collect($after['student'])->filter(fn ($s) => ! $old->has($s['code'])
            || $old[$s['code']]['en'] !== $s['en'] || ($old[$s['code']]['my'] ?? '') !== $s['my'])->pluck('code');
        $removed = $old->keys()->diff(collect($after['student'])->pluck('code'));

        return [
            'statements' => ['from' => $old->count(), 'to' => count($after['student'])],
            'changed' => $changed->values()->all(),
            'removed' => $removed->values()->all(),
            'parent_changed' => ($before['parent'] ?? null) !== $after['parent'],
            'from' => $before,
            'to' => $after,
        ];
    }

    private function tidy(mixed $text): string
    {
        return trim(str_replace("\r\n", "\n", (string) $text));
    }

    private function problem(string $text, bool $required, int $max): ?string
    {
        return match (true) {
            $required && $text === '' => 'the English wording is needed.',
            mb_strlen($text) > $max => "at most {$max} characters.",
            substr_count($text, '**') % 2 === 1 => 'a ** has no partner. Put two stars before and after the words to show in bold.',
            (bool) preg_match('/<\/?[a-z!][^>]*>/i', $text) => 'only **bold** is allowed. Remove the tag '.$this->firstTag($text).'.',
            default => null,
        };
    }

    private function firstTag(string $text): string
    {
        preg_match('/<\/?[a-z!][^>]*>/i', $text, $m);

        return mb_strimwidth($m[0] ?? '', 0, 30, '…');
    }
}
