<?php

namespace App\Services\Sun;

use App\Models\AuditLog;
use App\Models\SunAccount;
use App\Models\SunImportBatch;
use App\Models\SunLedgerVersion;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Every change to one Sun ledger account, newest first, for the Treasurer (read-only). Built from
 * what is already kept, nothing new is recorded:
 *
 * - imports: sun_ledger_versions. A version's `previous` holds the values before the import (null:
 *   the import added the line); the values after it are the next version's `previous`, or the
 *   record as it is now. A reverted import's own new values aren't kept (the revert put the old
 *   ones back), so those changes show the old values only.
 * - lines missing from an import: a version where missing_from_latest went from false to true.
 * - reverts: the reverted import and what its versions did to this account.
 * - category and visibility changes by hand, "not an ISMS student", review resolutions and
 *   publishing: the audit log.
 * - links (linked, ended, voided) and possible-reused-code flags: their own rows.
 *
 * Each event: at, kind, who (a name or null), title, and items (a list of ['label', 'from', 'to']
 * or ['label', 'value']).
 */
class SunAccountHistory
{
    /** The fields of a line the change log compares, with their labels. */
    private const LINE_FIELDS = [
        'period_month' => 'Month', 'txn_date' => 'Date typed', 'reference' => 'Reference', 'amount' => 'Amount',
        'running_balance' => 'Sun balance', 'memo' => 'Memo', 'category' => 'Category', 'is_restricted' => 'Hidden from families',
        'allocated' => 'Allocated', 'missing_from_latest' => 'Missing from the latest file', 'removed_at' => 'Removed',
    ];

    private const BALANCE_FIELDS = ['opening_balance' => 'Opening balance', 'closing_balance' => 'Closing balance', 'account_name_as_printed' => 'Name as printed'];

    /** @var array<int, string> user id => name */
    private array $names = [];

    public function for(SunAccount $account): Collection
    {
        $lines = DB::table('sun_ledger_lines')->where('sun_account_id', $account->id)->get()->keyBy('id');
        $balances = DB::table('sun_account_balances')->where('sun_account_id', $account->id)->get()->keyBy('id');

        $versions = SunLedgerVersion::query()
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('record_type', 'line')->whereIn('record_id', $lines->keys()))
                ->orWhere(fn ($w) => $w->where('record_type', 'balance')->whereIn('record_id', $balances->keys())))
            ->orderBy('id')->get();
        $batchIds = $versions->pluck('batch_id')->unique();
        $years = $balances->pluck('fiscal_year')->unique();
        $batches = SunImportBatch::query()
            ->whereIn('id', $batchIds)
            ->orWhere(fn ($q) => $q->whereIn('fiscal_year', $years)->where('account_code_from', '<=', $account->code)->where('account_code_to', '>=', $account->code))
            ->get()->keyBy('id');

        $audit = AuditLog::query()
            ->where(fn ($q) => $q
                ->where(fn ($w) => $w->where('entity_type', 'SunLedgerLine')->whereIn('entity_id', $lines->keys())
                    ->whereIn('action', ['Changed ledger line category', 'Hid ledger line from families', 'Showed ledger line to families']))
                ->orWhere(fn ($w) => $w->where('entity_type', 'SunAccount')->where('entity_id', $account->id)
                    ->whereIn('action', ['Marked ledger account not an ISMS student', 'Unmarked ledger account not an ISMS student',
                        'Confirmed ledger account is the same student', 'Linked reused ledger account to another student']))
                ->orWhere(fn ($w) => $w->where('entity_type', 'SunImportBatch')->whereIn('entity_id', $batches->keys())
                    ->whereIn('action', ['Published Sun ledger import', 'Unpublished Sun ledger import'])))
            ->orderBy('id')->get();

        $this->names = User::whereIn('id', collect([
            ...$batches->pluck('uploaded_by'), ...$batches->pluck('reverted_by'), ...$audit->pluck('user_id'),
            ...$account->links()->get(['linked_by', 'ended_by', 'voided_by'])->flatMap(fn ($l) => [$l->linked_by, $l->ended_by, $l->voided_by]),
        ])->filter()->unique())->pluck('name', 'id')->all();

        return collect([
            ...$this->importEvents($versions, $batches, $lines, $balances),
            ...$this->revertEvents($versions, $batches),
            ...$this->auditEvents($audit, $lines, $batches),
            ...$this->linkEvents($account),
            ...$this->reviewEvents($account),
        ])->map(fn ($e) => $e + ['rank' => self::RANK[$e['kind']]])
            ->sortBy([['at', 'desc'], ['rank', 'desc'], ['seq', 'desc']])->values();
    }

    /**
     * Within the same second (an import and its publish, a relink and its new link), the order things
     * happen in: an import (and the review it flags) comes before hand changes, links, a revert and
     * publishing. Newest first, so a higher rank is listed first.
     */
    private const RANK = [
        'import-added' => 1, 'import-changed' => 1, 'import-missing' => 1, 'import-balance' => 1, 'review-flagged' => 2,
        'category' => 3, 'visibility' => 3, 'not-isms' => 3, 'link-ended' => 4, 'unlink' => 4, 'link' => 5,
        'review-resolved' => 6, 'revert' => 7, 'publish' => 8, 'unpublish' => 8,
    ];

    // --- Imports --------------------------------------------------------------------------------------

    private function importEvents(Collection $versions, Collection $batches, Collection $lines, Collection $balances): array
    {
        $byRecord = $versions->groupBy(fn ($v) => $v->record_type.':'.$v->record_id);
        $events = [];
        foreach ($versions->groupBy('batch_id') as $batchId => $batchVersions) {
            $batch = $batches[$batchId];
            $added = $changed = $missing = $balanceItems = [];
            foreach ($batchVersions as $v) {
                $record = $v->record_type === 'line' ? (array) $lines[$v->record_id] : (array) $balances[$v->record_id];
                $after = $this->after($v, $byRecord[$v->record_type.':'.$v->record_id], $record);
                if ($v->record_type === 'balance') {
                    $balanceItems = [...$balanceItems, ...($after === null
                        ? [['label' => 'Values before this import', 'value' => 'opening '.$this->money($v->previous['opening_balance']).', closing '.$this->money($v->previous['closing_balance'])]]
                        : $this->diff($v->previous, $after, self::BALANCE_FIELDS, $v->previous === null ? 'Year added' : null))];

                    continue;
                }
                $label = $this->lineLabel($v->previous ?? $after ?? $record);
                if ($v->previous === null) {
                    $added[] = ['label' => $label, 'value' => $this->money(($after ?? $record)['amount'])];
                } elseif ($after !== null && ! $v->previous['missing_from_latest'] && $after['missing_from_latest']) {
                    $missing[] = ['label' => $label, 'value' => $this->money($v->previous['amount'])];
                } else {
                    $changes = $after === null
                        ? [['label' => 'Values before this import', 'value' => $this->summary($v->previous)]]
                        : $this->diff($v->previous, $after, self::LINE_FIELDS);
                    $changed[] = ['label' => $label, 'changes' => $changes ?: [['label' => 'Only its place in the file changed', 'value' => '']]];
                }
            }
            $who = $this->name($batch->uploaded_by);
            $name = "Import #{$batch->id} ({$batch->source_file}, {$batch->yearLabel()})";
            $reverted = $batch->reverted_at ? ' (this import was reverted later)' : '';
            $base = ['at' => $batch->created_at, 'seq' => $batch->id * 10, 'who' => $who];
            if ($added) {
                $events[] = $base + ['kind' => 'import-added', 'title' => $name.': '.count($added).' '.str('line')->plural(count($added)).' added'.$reverted, 'items' => $added];
            }
            if ($changed) {
                $events[] = $base + ['kind' => 'import-changed', 'title' => $name.': '.count($changed).' '.str('line')->plural(count($changed)).' changed'.$reverted, 'items' => $changed];
            }
            if ($missing) {
                $events[] = $base + ['kind' => 'import-missing', 'title' => $name.': '.count($missing).' '.str('line')->plural(count($missing)).' missing from the file', 'items' => $missing];
            }
            if ($balanceItems) {
                $events[] = $base + ['kind' => 'import-balance', 'title' => $name.': balance'.$reverted, 'items' => $balanceItems];
            }
        }

        return $events;
    }

    /**
     * The record's values right after version $v's import: the next version's "previous", or the
     * record as it is now. Null when $v's import was reverted and it had changed the record (the
     * revert put the old values back, so its own new values aren't kept).
     */
    private function after(SunLedgerVersion $v, Collection $recordVersions, array $record): ?array
    {
        if ($v->reverted_at && $v->previous !== null) {
            return null;
        }
        // An added line whose import was reverted keeps the values it was added with (only removed_at is set).
        $next = $recordVersions->first(fn ($o) => $o->id > $v->id);

        return $next ? $next->previous : $record;
    }

    private function revertEvents(Collection $versions, Collection $batches): array
    {
        $events = [];
        foreach ($versions->whereNotNull('reverted_at')->groupBy('batch_id') as $batchId => $rows) {
            $batch = $batches[$batchId];
            $removed = $rows->where('record_type', 'line')->whereNull('previous')->count();
            $restored = $rows->where('record_type', 'line')->whereNotNull('previous')->count();
            $balances = $rows->where('record_type', 'balance')->count();
            $items = array_values(array_filter([
                $removed ? ['label' => 'Lines removed (the import had added them)', 'value' => (string) $removed] : null,
                $restored ? ['label' => 'Lines put back to their values before the import', 'value' => (string) $restored] : null,
                $balances ? ['label' => 'Balance put back', 'value' => (string) $balances] : null,
            ]));
            $events[] = ['at' => $batch->reverted_at, 'seq' => $batch->id * 10 + 5, 'who' => $this->name($batch->reverted_by), 'kind' => 'revert',
                'title' => "Import #{$batch->id} ({$batch->source_file}, {$batch->yearLabel()}) reverted", 'items' => $items];
        }

        return $events;
    }

    // --- Audit log: overrides, "not an ISMS student", review resolutions, publishing -----------------------

    private function auditEvents(Collection $audit, Collection $lines, Collection $batches): array
    {
        $events = [];
        foreach ($audit as $log) {
            $base = ['at' => $log->created_at, 'seq' => $log->id, 'who' => $this->name($log->user_id)];
            $d = $log->details ?? [];
            $event = match ($log->action) {
                'Changed ledger line category' => ['kind' => 'category', 'title' => 'Category changed by hand',
                    'items' => [['label' => $this->lineLabel((array) $lines[$log->entity_id]), 'from' => $d['from'] ?? '—', 'to' => $d['to'] ?? '—']]],
                'Hid ledger line from families' => ['kind' => 'visibility', 'title' => 'Line hidden from families by hand',
                    'items' => [['label' => $this->lineLabel((array) $lines[$log->entity_id]), 'value' => 'Shown as part of "Adjustments"']]],
                'Showed ledger line to families' => ['kind' => 'visibility', 'title' => 'Line shown to families by hand',
                    'items' => [['label' => $this->lineLabel((array) $lines[$log->entity_id]), 'value' => 'Shown on its own']]],
                'Marked ledger account not an ISMS student' => ['kind' => 'not-isms', 'title' => 'Marked as not an ISMS student', 'items' => []],
                'Unmarked ledger account not an ISMS student' => ['kind' => 'not-isms', 'title' => 'Put back in the unmatched list', 'items' => []],
                'Confirmed ledger account is the same student' => ['kind' => 'review-resolved', 'title' => 'Possible reused code: same student ('.($d['year'] ?? '').')', 'items' => []],
                'Linked reused ledger account to another student' => ['kind' => 'review-resolved', 'title' => 'Possible reused code: another student from '.($d['year'] ?? ''),
                    'items' => [['label' => 'Student', 'from' => $d['previous_student'] ?? '—', 'to' => $d['student'] ?? '—']]],
                'Published Sun ledger import', 'Unpublished Sun ledger import' => [
                    'kind' => $log->action === 'Published Sun ledger import' ? 'publish' : 'unpublish',
                    'title' => ($log->action === 'Published Sun ledger import' ? 'Published' : 'Unpublished')
                        .' import #'.$log->entity_id.($batches->has($log->entity_id) ? " ({$batches[$log->entity_id]->source_file}, {$batches[$log->entity_id]->yearLabel()})" : '')
                        .($log->action === 'Published Sun ledger import' ? ': families see it' : ': families see the previous published import'),
                    'items' => []],
            };
            $events[] = $base + $event;
        }

        return $events;
    }

    // --- Links and reviews ----------------------------------------------------------------------------

    private function linkEvents(SunAccount $account): array
    {
        $events = [];
        foreach ($account->links()->with('student')->get() as $link) {
            $student = $link->student ? "{$link->student->name} ({$link->student->student_id_number})" : '—';
            $years = SunPeriods::label($link->from_fiscal_year).' onwards';
            if ($link->linked_at) {
                $events[] = ['at' => $link->linked_at, 'seq' => $link->id, 'who' => $this->name($link->linked_by), 'kind' => 'link',
                    'title' => "Linked to {$student}", 'items' => [['label' => 'Covers', 'value' => $years]]];
            }
            if ($link->ended_at) {
                $events[] = ['at' => $link->ended_at, 'seq' => $link->id, 'who' => $this->name($link->ended_by), 'kind' => 'link-ended',
                    'title' => "Link to {$student} ended", 'items' => [['label' => 'Last year', 'value' => SunPeriods::label((int) $link->to_fiscal_year)]]];
            }
            if ($link->voided_at) {
                $events[] = ['at' => $link->voided_at, 'seq' => $link->id, 'who' => $this->name($link->voided_by), 'kind' => 'unlink',
                    'title' => "Unlinked from {$student} (a mistake: the link covers nothing)", 'items' => []];
            }
        }

        return $events;
    }

    private function reviewEvents(SunAccount $account): array
    {
        return $account->reviews()->get()->map(fn ($r) => [
            'at' => $r->created_at, 'seq' => $r->id, 'who' => null, 'kind' => 'review-flagged',
            'title' => 'Possible reused code flagged by an import ('.SunPeriods::label($r->fiscal_year).')',
            'items' => [['label' => 'Name', 'from' => $r->previous_name, 'to' => $r->printed_name]],
        ])->all();
    }

    // --- Formatting -----------------------------------------------------------------------------------

    /** The fields that differ between two snapshots, as label / from / to. */
    private function diff(?array $before, ?array $after, array $fields, ?string $whenNew = null): array
    {
        if ($before === null) {
            return [['label' => $whenNew ?? 'Added', 'value' => collect($fields)->map(fn ($label, $f) => $label.' '.$this->format($f, $after[$f] ?? null))->implode(', ')]];
        }
        $items = [];
        foreach ($fields as $field => $label) {
            $from = $this->format($field, $before[$field] ?? null);
            $to = $this->format($field, $after[$field] ?? null);
            if ($from !== $to) {
                $items[] = ['label' => $label, 'from' => $from, 'to' => $to];
            }
        }

        return $items;
    }

    private function format(string $field, mixed $value): string
    {
        return match (true) {
            in_array($field, ['amount', 'running_balance', 'opening_balance', 'closing_balance'], true) => $value === null ? '—' : $this->money($value),
            in_array($field, ['is_restricted', 'allocated', 'missing_from_latest'], true) => $value ? 'yes' : 'no',
            $field === 'removed_at' => $value ? 'yes' : 'no',
            $field === 'period_month' => $value ? Carbon::parse($value)->format('M Y') : '—',
            $field === 'txn_date' => $value ? Carbon::parse($value)->format('j M Y') : '—',
            default => ($value === null || $value === '') ? '—' : (string) $value,
        };
    }

    private function lineLabel(array $line): string
    {
        $month = isset($line['period_month']) ? Carbon::parse($line['period_month'])->format('M Y') : '';
        $memo = ($line['memo'] ?? '') !== '' ? $line['memo'] : '(no memo)';

        return trim("{$month} · {$memo}", ' ·');
    }

    private function summary(array $values): string
    {
        return collect(['period_month', 'amount', 'memo'])->map(fn ($f) => $this->format($f, $values[$f] ?? null))->implode(' · ');
    }

    private function money(mixed $value): string
    {
        return \App\Support\LedgerFormat::money((string) $value);
    }

    private function name(?int $userId): ?string
    {
        return $userId ? ($this->names[$userId] ?? 'User #'.$userId) : null;
    }
}
