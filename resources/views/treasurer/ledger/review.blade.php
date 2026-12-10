@use('App\Support\LedgerFormat')
<x-app-layout title="Ledger Review" subtitle="Match ledger accounts to students and check what the import flagged. Nothing here changes Sun." badge="Treasurer" role="treasurer">
    {{-- L15 and T7: the Treasurer's two ledger settings. --}}
    @php $controlSetting = \App\Services\Sun\SunLedgerImporter::controlCode(); $nameCheck = \App\Services\Sun\SunLinks::nameCheck(); @endphp
    @if ($controlSetting === '')
        <div class="rounded-xl border border-warning-line bg-warning-soft px-5 py-3 text-sm text-warning" data-control-not-set>
            <p class="font-semibold">The Student Control account isn't set.</p>
            <p>No account is treated as Student Control until you enter its code in Ledger settings at the end of this page. 1000285005 was Student Control in the 2019-2021 ledgers, but in 2026-2027 it is a Grade 1 student.</p>
        </div>
    @endif
    {{-- Usability review TRE-1: publish from here, where the import lands, after checking the lines the listing no longer has. --}}
    @if (isset($latest) && $latest && ! $latest->isReverted())
        <x-card :title="$latest->isPublished() ? 'Published' : 'Publish this import'" data-review-publish>
            <p class="text-sm text-neutral-600">
                Import #{{ $latest->id }}, {{ $latest->source_file }}, {{ $latest->yearLabel() }}.
                @if ($latest->isPublished())
                    Families see it since {{ $latest->published_at->format('j M Y') }}.
                @else
                    Families don't see it yet. Match the accounts and check the lists below, then publish.
                @endif
            </p>
            @unless ($latest->isPublished())
                <form method="POST" action="{{ route('treasurer.ledger.publish', $latest) }}" class="mt-4 space-y-3" data-publish-form>
                    @csrf
                    @if (($latestMissing?->n ?? 0) > 0)
                        <div class="rounded-lg border border-warning-line bg-warning-soft px-4 py-3 text-sm text-warning" data-missing-summary>
                            <p class="font-semibold">{{ $latestMissing->n }} {{ Str::plural('line', $latestMissing->n) }} on {{ $latestMissing->accounts }} {{ Str::plural('account', $latestMissing->accounts) }} {{ $latestMissing->n == 1 ? 'is' : 'are' }} no longer in Sun's listing (total {{ LedgerFormat::ks($latestMissing->total) }}).</p>
                            <p class="mt-1">They are listed under "Lines missing from the latest file" below and stay in the ISMS. A family statement shows exactly what Sun's latest listing shows, so these lines would not be on it. Missing lines usually mean the printout is incomplete: print the full listing again from Sun and import it before publishing.</p>
                            <label class="mt-2 flex items-start gap-2 min-h-[44px] cursor-pointer text-ink">
                                <input type="checkbox" name="checked_missing" value="1" required class="mt-1 w-4 h-4 accent-brand" data-checked-missing>
                                <span>I've checked these lines: Sun's listing is right without them.</span>
                            </label>
                        </div>
                    @endif
                    <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm min-h-[44px] hover:bg-brand-dark">Publish to families</button>
                </form>
            @endunless
        </x-card>
    @endif


    @if ($years->isEmpty())
        <x-card><p class="text-sm text-neutral-400">Nothing imported yet. Start on <a href="{{ route('treasurer.ledger.index') }}" class="text-brand font-semibold hover:underline">Ledger Import</a>.</p></x-card>
    @else
        <x-card>
            <form method="GET" class="flex flex-wrap items-end gap-4">
                <div>
                    <label for="lr-year" class="block text-sm font-semibold mb-1">Financial year</label>
                    <select id="lr-year" name="year" onchange="this.form.submit()" class="rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm min-h-[44px]">
                        @foreach ($years as $y)<option value="{{ $y }}" @selected($y === $fy)>{{ LedgerFormat::year($y) }}</option>@endforeach
                    </select>
                </div>
                @if ($control)
                    <p class="text-sm">Student Control balance: <span class="font-semibold tabular-nums">{{ LedgerFormat::ks($control->closing_balance) }}</span></p>
                @endif
            </form>
        </x-card>

        {{-- T3 and L15: linked codes printed under another name --}}
        @php $openReviews = $reviews->filter->isOpen(); $heldReviews = $reviews->where('status', \App\Models\SunAccountReview::PENDING); @endphp
        <x-card :title="'Name changes ('.$openReviews->count().')'" subtitle="A linked code printed under a different name. Codes aren't reused, so this is usually a corrected name: confirm it, or link the code to the right student. A warning leaves the lines with the linked student; a held account's lines for the year match nobody until you answer. Case, spacing and a trailing grade tag don't count as a different name.">
            @if ($heldReviews->isNotEmpty())<p class="mb-2 text-sm text-warning" data-held-count>{{ $heldReviews->count() }} held: their lines match nobody until you answer.</p>@endif
            @if ($reviews->isEmpty())
                <p class="text-sm text-success" data-no-reviews>None this year.</p>
            @else
                <div class="divide-y divide-neutral-100" data-reviews>
                    @foreach ($reviews as $review)
                        @php $link = $reviewLinks[$review->sun_account_id] ?? null; @endphp
                        <div class="py-3 grid gap-3 lg:grid-cols-[1fr_1.3fr] lg:items-start text-sm" data-review="{{ $review->account->code }}">
                            <div>
                                <a href="{{ route('treasurer.ledger.account', [$review->account, 'year' => $fy]) }}" class="font-semibold text-brand hover:underline tabular-nums">{{ $review->account->code }}</a>
                                <span class="block">{{ $review->previous_name }} → <span class="font-semibold">{{ $review->printed_name }}</span></span>
                                <span class="block text-xs text-neutral-500">Closing {{ LedgerFormat::ks($reviewClosing[$review->sun_account_id] ?? 0) }}{{ $link?->student ? ' · linked to '.$link->student->name.' ('.$link->student->student_id_number.')' : '' }}</span>
                            </div>
                            @if ($review->isOpen())
                                <div class="space-y-2">
                                    <p class="text-xs font-semibold {{ $review->status === \App\Models\SunAccountReview::PENDING ? 'text-danger' : 'text-warning' }}" data-review-status="{{ $review->status }}">{{ $review->status === \App\Models\SunAccountReview::PENDING ? 'Held: the lines match nobody' : 'Warning: the lines stay with the linked student' }}</p>
                                    <form method="POST" action="{{ route('treasurer.ledger.review.same', $review) }}">
                                        @csrf
                                        <button type="submit" class="w-full sm:w-auto rounded-lg border border-brand px-3 py-2 text-xs font-semibold text-brand min-h-[40px]">Same student (the name was corrected)</button>
                                    </form>
                                    @foreach ($reviewSuggestions[$review->id] ?? [] as $s)
                                        <form method="POST" action="{{ route('treasurer.ledger.review.relink', $review) }}">
                                            @csrf
                                            <input type="hidden" name="student_id_number" value="{{ $s['student']->student_id_number }}">
                                            <button type="submit" class="rounded-lg border border-neutral-300 px-3 py-1.5 text-xs font-semibold text-neutral-700 min-h-[36px]">Different student: {{ $s['student']->name }} ({{ $s['student']->student_id_number }}, {{ $s['score'] }}% alike)</button>
                                        </form>
                                    @endforeach
                                    <form method="POST" action="{{ route('treasurer.ledger.review.relink', $review) }}" class="flex gap-2">
                                        @csrf
                                        <label class="sr-only" for="relink-{{ $review->id }}">New student's ID for {{ $review->account->code }}</label>
                                        <input id="relink-{{ $review->id }}" type="text" name="student_id_number" required placeholder="Different student: their ID" class="flex-1 min-w-0 rounded-lg border border-neutral-200 bg-white px-3 py-2 text-sm min-h-[40px]">
                                        <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-4 py-2 text-xs min-h-[40px]">Link</button>
                                    </form>
                                    <p class="text-xs text-neutral-500">"Different student" ends the old link at {{ LedgerFormat::year($fy - 1) }} and links the new student from {{ LedgerFormat::year($fy) }}.</p>
                                </div>
                            @else
                                <p class="text-xs text-neutral-500 self-center">{{ $review->status === \App\Models\SunAccountReview::SAME ? 'Same student' : 'Linked to another student' }}, {{ $review->resolved_at?->format('j M Y') }}.</p>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </x-card>

        {{-- Unmatched accounts --}}
        <x-card :title="'Accounts to match ('.$unmatched->total().')'" subtitle="Link each account code to its student. Names only suggest candidates; nothing is linked by name. Old accounts of students who left before the ISMS can be marked as not ISMS students.">
            @if ($unmatched->isEmpty())
                <p class="text-sm text-success" data-none-unmatched>Every account in this year is matched.</p>
            @else
                <div class="divide-y divide-neutral-100" data-unmatched>
                    @foreach ($unmatched as $account)
                        <div class="py-3 grid gap-3 lg:grid-cols-[1fr_1.3fr] lg:items-start" data-account="{{ $account->code }}">
                            <div class="text-sm">
                                <a href="{{ route('treasurer.ledger.account', [$account, 'year' => $fy]) }}" class="font-semibold text-brand hover:underline tabular-nums">{{ $account->code }}</a>
                                <span class="block">{{ $account->name_as_printed }}</span>
                                <span class="block text-xs text-neutral-500">Closing {{ LedgerFormat::ks($unmatchedClosing[$account->id] ?? 0) }} · first seen {{ LedgerFormat::year($account->first_seen_year) }}</span>
                            </div>
                            <div class="space-y-2">
                                @if ($suggestions[$account->id])
                                    <div class="flex flex-wrap gap-2">
                                        @foreach ($suggestions[$account->id] as $s)
                                            <form method="POST" action="{{ route('treasurer.ledger.link', $account) }}">
                                                @csrf
                                                <input type="hidden" name="student_id_number" value="{{ $s['student']->student_id_number }}">
                                                <button type="submit" class="rounded-lg border border-brand px-3 py-1.5 text-xs font-semibold text-brand hover:bg-brand-soft min-h-[36px]">Link to {{ $s['student']->name }} ({{ $s['student']->student_id_number }}, {{ $s['score'] }}% alike)</button>
                                            </form>
                                        @endforeach
                                    </div>
                                @endif
                                <div class="flex flex-col sm:flex-row gap-2">
                                    <form method="POST" action="{{ route('treasurer.ledger.link', $account) }}" class="flex gap-2 flex-1">
                                        @csrf
                                        <label class="sr-only" for="link-{{ $account->id }}">Student ID for {{ $account->code }}</label>
                                        <input id="link-{{ $account->id }}" type="text" name="student_id_number" required placeholder="Student ID, e.g. YAS-2026-0001" class="flex-1 min-w-0 rounded-lg border border-neutral-200 bg-white px-3 py-2 text-sm min-h-[40px]">
                                        <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-4 py-2 text-xs min-h-[40px]">Link</button>
                                    </form>
                                    <form method="POST" action="{{ route('treasurer.ledger.not-isms', $account) }}">
                                        @csrf
                                        <input type="hidden" name="not_isms" value="1">
                                        <button type="submit" class="w-full sm:w-auto border border-neutral-300 text-neutral-700 font-semibold rounded-lg px-3 py-2 text-xs min-h-[40px]">Not an ISMS student</button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
                <div class="mt-3">{{ $unmatched->links() }}</div>
            @endif
        </x-card>

        {{-- Fee schedule check --}}
        <x-card title="Charges against the fee schedule" subtitle="Flagged for review, never refused. Totals for the year only: tuition may be the year's amount or a whole number of instalments.">
            @if (! $schedule['has_schedule'])
                <p class="text-sm text-neutral-600" data-no-schedule>No fee schedule for {{ $schedule['label'] }}, so this year's charges aren't checked against one.</p>
            @elseif ($schedule['rows'] === [])
                <p class="text-sm text-success">Every matched student's charges agree with the {{ $schedule['label'] }} fee schedule.</p>
            @else
                <ul class="divide-y divide-neutral-100 text-sm" data-schedule-differences>
                    @foreach ($schedule['rows'] as $row)
                        <li class="py-2">
                            <a href="{{ route('treasurer.ledger.account', [$row['account'], 'year' => $fy]) }}" class="font-semibold text-brand hover:underline">{{ $row['account']->student?->name }}</a>
                            <span class="text-neutral-500">· {{ $row['account']->code }}{{ $row['grade'] ? ' · '.$row['grade'] : '' }}{{ $row['reversals'] ? ' · '.$row['reversals'].' reversal '.Str::plural('line', $row['reversals']) : '' }}</span>
                            <ul class="mt-0.5 text-xs text-neutral-600">
                                @foreach ($row['issues'] as $issue)
                                    <li>{{ is_string($issue) ? $issue : $issue['fee'].': charged '.number_format($issue['charged']).' Ks, schedule '.number_format($issue['expected']).' Ks' }}</li>
                                @endforeach
                            </ul>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-card>

        <x-card :title="'Unclassified lines ('.$unclassifiedCount.')'" subtitle="No category rule matched the memo. Set a category on the account page, or add a keyword on Fee Categories.">
            @include('treasurer.ledger.partials.lines', ['lines' => $unclassified, 'total' => $unclassifiedCount, 'fy' => $fy, 'empty' => 'Every line has a category.'])
        </x-card>

        <x-card :title="'Suspect dates ('.$suspectCount.')'" subtitle="The typed date is more than a month from the accounting period. The period is what counts; the typed date is kept as entered.">
            @include('treasurer.ledger.partials.lines', ['lines' => $suspect, 'total' => $suspectCount, 'fy' => $fy, 'empty' => 'No suspect dates.'])
        </x-card>

        <x-card :title="'Lines missing from the latest file ('.$missingCount.')'" subtitle="In the ISMS but not in the latest listing for this year. Kept, not deleted, and left out of families' statements: check each one against Sun before publishing." data-missing-lines>
            @include('treasurer.ledger.partials.lines', ['lines' => $missing, 'total' => $missingCount, 'fy' => $fy, 'empty' => 'None.'])
        </x-card>

        <x-card :title="'Amounts changed by the latest import ('.$changed->count().')'">
            @include('treasurer.ledger.partials.lines', ['lines' => $changed, 'total' => $changed->count(), 'fy' => $fy, 'empty' => 'None.'])
        </x-card>

        <div>
            <x-card :title="'Opening balance differs from last year ('.$openingDiffers->count().')'" :subtitle="'Opening '.LedgerFormat::year($fy).' against closing '.LedgerFormat::year($fy - 1).', for example year-end adjustments.'">
                @forelse ($openingDiffers as $r)
                    <p class="text-sm py-1"><a href="{{ route('treasurer.ledger.account', [$r['balance']->account, 'year' => $fy]) }}" class="tabular-nums font-semibold text-brand hover:underline">{{ $r['balance']->account->code }}</a> {{ $r['balance']->account->name_as_printed }}:
                        opening {{ LedgerFormat::ks($r['balance']->opening_balance) }}, closed {{ LedgerFormat::ks($r['previous_closing']) }}</p>
                @empty
                    <p class="text-sm text-neutral-400">None.</p>
                @endforelse
            </x-card>
        </div>
    @endif
    {{-- TRE-2: the work comes first; settings are at the end, folded unless something needs them. --}}
    <details class="group" data-ledger-settings-fold @if ($controlSetting === '' || $errors->has('control_account') || $errors->has('name_change')) open @endif>
        <summary class="cursor-pointer inline-flex items-center min-h-[44px] px-1 text-sm font-semibold text-brand">Ledger settings (Student Control code, name changes)</summary>
    <x-card id="ledger-settings" title="Ledger settings" subtitle="How the import treats the Student Control account and accounts printed under a new name. Changes apply from the next import.">
        <form method="POST" action="{{ route('treasurer.ledger.settings') }}" class="grid gap-4 md:grid-cols-2 text-sm" data-ledger-settings>
            @csrf
            @method('PUT')
            <div>
                <label for="ls-control" class="block font-semibold mb-1">Student Control account code</label>
                <input id="ls-control" name="control_account" type="text" inputmode="numeric" value="{{ old('control_account', $controlSetting) }}" placeholder="Not set" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 min-h-[44px] tabular-nums">
                <p class="mt-1 text-xs text-neutral-500">An account counts as Student Control only if it has this code and its printed name contains "Control". Leave empty if you don't know it yet.</p>
                @error('control_account')<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
            </div>
            <fieldset>
                <legend class="font-semibold mb-1">A linked account printed under another name</legend>
                <label class="flex items-start gap-2 py-1"><input type="radio" name="name_change" value="warn" @checked(old('name_change', $nameCheck) === 'warn') class="mt-1"> <span>Warn on Ledger Review; the lines stay with the student (codes aren't reused)</span></label>
                <label class="flex items-start gap-2 py-1"><input type="radio" name="name_change" value="hold" @checked(old('name_change', $nameCheck) === 'hold') class="mt-1"> <span>Hold the lines for the year until I confirm</span></label>
                <p class="mt-1 text-xs text-neutral-500">A grade tag at the end of the name, such as "(G-1)", "(G1)" or "(Grade 1)", is ignored.</p>
            </fieldset>
            <div class="md:col-span-2"><button type="submit" class="bg-brand text-white font-semibold rounded-lg px-4 py-2.5 text-sm min-h-[44px]">Save settings</button></div>
        </form>
    </x-card>
    </details>
</x-app-layout>
