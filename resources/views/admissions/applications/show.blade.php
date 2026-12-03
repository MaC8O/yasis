{{-- One application, everything the applicant sent. Sensitive fields and item 2.6's documents only for the Registrar and the Principal. --}}
@php
    use App\Support\Admissions\ApplicationForm;
    $a = $application;
    $row = fn ($label, $value) => ['label' => $label, 'value' => $value];
    $part1 = [
        $row('1.1 Name (English)', $a->student_name),
        $row('1.2 Name (Myanmar)', $a->student_name_my),
        $row('1.3 Date of birth', $a->date_of_birth->format('j F Y')),
        $row('1.4 Nationality', $a->nationality),
        $row('1.5 Gender', $a->gender),
        $row('1.6 New or returning', ApplicationForm::APPLICANT_TYPES[$a->applicant_type] ?? $a->applicant_type),
        $row('1.6 Last school attended', $a->last_school ?: '—'),
        $row('Last attended YAS', $a->last_attended_yas ?: '—'),
        $row('1.8 Grade to attend', $a->gradeLevel->name),
    ];
    $private = [
        $row('1.4 Ethnicity', $a->ethnicity ?: '—'),
        $row('1.7 Blood type', $a->blood_type ?: '—'),
        $row('1.9 Religion/Church', $a->religion ?: '—'),
        $row('Denomination', $a->denomination ?: '—'),
        $row('1.10 Date of baptism', $a->baptism_date?->format('j F Y') ?? '—'),
        $row('NRC number', $a->nrc_number ?: '—'),
    ];
@endphp
<x-app-layout :title="$a->reference.' · '.$a->student_name" :subtitle="$a->period->academicYear->year_label.' · sent '.$a->submitted_at->format('j F Y, g:i A').' · '.$a->status" :badge="ucfirst(str_replace('_', ' ', $role))" :role="$role">
    <a href="{{ route('admissions.applications.index', ['period' => $a->admission_period_id]) }}" class="text-sm font-semibold text-brand">← Applications</a>

    @if ($duplicates->isNotEmpty())
        <div class="rounded-xl bg-warning-soft border border-warning-line text-warning text-sm px-4 py-3" data-duplicate>
            Possible duplicate: {{ $duplicates->map(fn ($d) => $d->reference)->implode(', ') }} {{ $duplicates->count() === 1 ? 'has' : 'have' }} the same child's name and date of birth in this period.
        </div>
    @endif

    <x-card title="Part I. Student information">
        <dl class="grid grid-cols-1 sm:grid-cols-[14rem_1fr] gap-x-4 gap-y-1.5 text-sm">
            @foreach ($part1 as $r)<dt class="text-neutral-500">{{ $r['label'] }}</dt><dd>{{ $r['value'] }}</dd>@endforeach
        </dl>
        @if ($sensitive)
            <div class="mt-4 rounded-xl bg-neutral-50 border border-neutral-200 p-4" data-sensitive>
                <p class="text-xs text-neutral-500 mb-2">Seen only by the Registrar and the Principal; not in the CSV.</p>
                <dl class="grid grid-cols-1 sm:grid-cols-[14rem_1fr] gap-x-4 gap-y-1.5 text-sm">
                    @foreach ($private as $r)<dt class="text-neutral-500">{{ $r['label'] }}</dt><dd>{{ $r['value'] }}</dd>@endforeach
                </dl>
            </div>
        @else
            <p class="mt-3 text-xs text-neutral-500" data-sensitive-hidden>Ethnicity, blood type, religion, denomination, baptism date and NRC are seen only by the Registrar and the Principal.</p>
        @endif
    </x-card>

    <x-card title="Part II. Checklist and documents">
        <ul class="divide-y divide-neutral-100 text-sm">
            @foreach ($a->checklist as $item)
                <li class="py-2 flex gap-3">
                    <span class="w-5 shrink-0 font-bold {{ $item->will_bring ? 'text-success' : 'text-neutral-300' }}">{{ $item->will_bring ? '✓' : '–' }}</span>
                    <span><span class="font-semibold">{{ $item->item_code }}</span> {{ $item->label() }}</span>
                </li>
            @endforeach
        </ul>
        <h3 class="font-bold text-sm mt-4">Files</h3>
        @if ($documents->isEmpty())
            <p class="text-sm text-neutral-500 mt-1">No files attached.</p>
        @else
            <ul class="mt-1 space-y-1 text-sm" data-documents>
                @foreach ($documents as $d)
                    <li><a href="{{ route('admissions.applications.document', [$a, $d]) }}" class="text-brand font-semibold hover:underline">{{ $d->original_name }}</a>
                        <span class="text-neutral-500">· item {{ $d->item_code }} · {{ $d->sizeText() }}</span></li>
                @endforeach
            </ul>
        @endif
        @if ($hiddenDocuments)
            <p class="text-xs text-neutral-500 mt-2">{{ $hiddenDocuments }} {{ Str::plural('file', $hiddenDocuments) }} for item 2.6 (church) {{ $hiddenDocuments === 1 ? 'is' : 'are' }} seen only by the Registrar and the Principal.</p>
        @endif
    </x-card>

    <x-card title="Parents and guardian">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
            @foreach ($a->contacts as $c)
                <div class="rounded-xl border border-neutral-200 p-4" data-contact="{{ $c->role }}">
                    <p class="font-bold">{{ $c->roleLabel() }}: {{ $c->name }} @if ($c->is_main)<x-badge color="green" class="ml-1 !py-0.5 !text-xs">Main contact</x-badge>@endif</p>
                    @if ($c->role === 'other')<p class="text-neutral-600">Relationship: {{ $c->relationship }}</p>@endif
                    <p class="text-neutral-600">Occupation: {{ $c->occupation ?: '—' }}</p>
                    <p class="text-neutral-600">Phone: {{ $c->phone ?: '—' }}{{ $c->viber ? ' · Viber '.$c->viber : '' }}</p>
                    <p class="text-neutral-600">E-mail: {{ $c->email ?: '—' }}</p>
                    <p class="text-neutral-600 whitespace-pre-line">Address: {{ $c->same_address_as_father ? 'Same as the father\'s' : ($c->address ?: '—') }}</p>
                </div>
            @endforeach
        </div>
    </x-card>

    <x-card title="Parts III and IV. Agreements" subtitle="The wording shown to the applicant when they sent the form.">
        <ul class="list-disc list-inside text-sm space-y-1">
            @foreach ($a->agreement_texts['student'] as $s)<li><span class="font-semibold">{{ $s['code'] }}</span> {{ $s['en'] }}</li>@endforeach
        </ul>
        <p class="text-sm mt-2">Signed by the student: <span class="font-semibold">{{ $a->student_signature_name }}</span>, {{ $a->student_signed_at->format('j F Y, g:i A') }}.</p>
        <p class="text-sm mt-3">{{ $a->agreement_texts['parent']['en'] }}</p>
        <p class="text-sm mt-2">Signed by the parent or guardian: <span class="font-semibold">{{ $a->parent_signature_name }}</span>, {{ $a->parent_signed_at->format('j F Y, g:i A') }}.</p>
    </x-card>

    <x-card title="History">
        <ul class="text-sm space-y-1" data-events>
            @foreach ($a->events as $e)
                <li>{{ $e->created_at->format('j M Y, g:i A') }} · {{ $e->from_status ? $e->from_status.' → ' : '' }}{{ $e->to_status }} · {{ $e->actor ? $e->actor->name.' ('.str_replace('_', ' ', $e->actor_role).')' : 'the applicant' }}{{ $e->note ? ' · '.$e->note : '' }}</li>
            @endforeach
        </ul>
        <p class="text-xs text-neutral-500 mt-2">The office review (Part V) comes in a later update.</p>
    </x-card>
</x-app-layout>
