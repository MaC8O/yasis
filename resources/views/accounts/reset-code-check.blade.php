{{--
    The identity checklist before a reset code (Registrar or Admin). What's on file is shown beside
    the checks so the staff member can compare it with what the caller says; ask the caller first,
    then compare. Every box must be ticked: the browser asks for each one (required), and the
    server refuses a code with any item missing (ResetCodeService::issue). Ticking and pressing
    "Issue reset code" issues it; the next page shows it once.
--}}
<x-app-layout title="Check who is asking" subtitle="Before a reset code is issued, check the person's identity." :badge="ucfirst($layoutRole)" :role="$layoutRole">
    <x-card class="max-w-2xl">
        <div class="flex items-start gap-3">
            <span class="w-10 h-10 rounded-full bg-brand/10 text-brand flex items-center justify-center shrink-0">
                <x-icon name="key" class="w-5 h-5" />
            </span>
            <div class="min-w-0">
                <h2 class="text-lg font-bold text-ink">Reset code for {{ $account->name }}</h2>
                <p class="text-sm text-neutral-500 break-all">Signs in with {{ $account->loginLabel() }}</p>
            </div>
        </div>

        @if ($errors->has('checks'))
            <div class="mt-4 text-sm text-danger bg-danger-soft border border-danger-line rounded-lg px-3 py-2" data-checks-error>{{ $errors->first('checks') }}</div>
        @endif

        <div class="mt-5 rounded-xl border border-neutral-200 bg-neutral-50 p-4 text-sm" data-on-file>
            <p class="text-xs font-bold uppercase tracking-wider text-neutral-500">On file: ask first, then compare</p>
            @if ($kind === 'guardian')
                @php($children = $account->guardian?->students ?? collect())
                @if ($children->isEmpty())
                    <p class="mt-2 text-warning">No child is linked to this account. Don't issue a code until the link is checked.</p>
                @else
                    <ul class="mt-2 space-y-1">
                        @foreach ($children as $child)
                            <li data-on-file-child>{{ $child->name }} · student ID {{ $child->student_id_number ?: 'none' }} · born {{ $child->date_of_birth?->format('j M Y') ?? 'not recorded' }}</li>
                        @endforeach
                    </ul>
                @endif
                <p class="mt-2">Phone on file: {{ collect([$account->login_phone, $account->guardian?->phone, $account->phone])->filter()->unique()->implode(' · ') ?: 'none' }}</p>
            @elseif ($kind === 'student')
                <p class="mt-2">{{ $account->student?->name ?? $account->name }} · student ID {{ $account->student?->student_id_number ?: 'none' }} · born {{ $account->student?->date_of_birth?->format('j M Y') ?? 'not recorded' }}</p>
            @else
                <p class="mt-2 break-all">Email: {{ $account->email ?: 'none' }}</p>
                <p class="mt-1">Phone on file: {{ collect([$account->phone, $account->staffProfile?->phone])->filter()->unique()->implode(' · ') ?: 'none' }}</p>
            @endif
        </div>

        <form method="POST" action="{{ $issueUrl }}" class="mt-5" data-checklist>
            @csrf
            <fieldset>
                <legend class="text-sm font-semibold text-ink">Tick each check you have done</legend>
                <div class="mt-2 space-y-2">
                    @foreach ($checks as $key => $label)
                        <label class="flex items-start gap-3 rounded-lg border border-neutral-200 px-3 py-2.5 text-sm text-neutral-700 min-h-[44px] cursor-pointer">
                            <input type="checkbox" name="checks[]" value="{{ $key }}" required class="mt-0.5 w-4 h-4 accent-brand" data-check="{{ $key }}">
                            <span>{{ $label }}</span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
            <p class="mt-3 text-xs text-neutral-500">If anything doesn't match, don't issue a code. The code is shown once on the next page and cancels any earlier code. Your name is recorded with it.</p>
            <div class="mt-5 flex flex-wrap gap-3">
                <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-4 py-2.5 text-sm min-h-[44px]" data-issue-code>Issue reset code</button>
                <a href="{{ $backUrl }}" class="inline-flex items-center border border-neutral-300 text-neutral-700 font-semibold rounded-lg px-4 py-2.5 text-sm min-h-[44px]">Cancel</a>
            </div>
        </form>
    </x-card>
</x-app-layout>
