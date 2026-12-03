{{-- The receipt: the reference number and a printable summary, for the browser that sent it. --}}
@php use App\Support\Admissions\ApplicationForm; @endphp
<x-layouts.public title="Application received — Yangon Adventist Seminary">
    @if (! $application)
        <section class="bg-white rounded-2xl border border-neutral-200 px-5 py-6 sm:px-8" data-receipt-none>
            <h1 class="text-xl font-bold text-ink">Application received</h1>
            <p class="mt-2 text-sm text-neutral-700">The receipt is shown only right after an application is sent from this browser. To see where an application is, use <a href="{{ route('apply.status') }}" class="text-brand font-semibold underline">Check an application</a> with its reference number and the child's date of birth.</p>
        </section>
    @else
        <section class="bg-white rounded-2xl border-2 border-success-line px-5 py-6 sm:px-8" data-receipt>
            <p class="text-sm font-semibold text-success">Thank you. Your application has been sent.</p>
            <h1 class="text-xl font-bold text-ink mt-1">Reference number</h1>
            <p class="text-3xl sm:text-4xl font-extrabold tracking-wide text-ink mt-1 break-all" data-reference>{{ $application->reference }}</p>
            <p class="mt-3 text-sm text-neutral-700">Write this number down or print this page. To check the status later you need the reference number and the child's date of birth.
                @if ($application->contacts->pluck('email')->filter()->isNotEmpty() && \App\Services\LeaveEntitlementService::mailConfigured())
                    A confirmation has been e-mailed to the main contact.
                @endif
            </p>
            <div class="mt-4 flex flex-wrap gap-3 no-print">
                <button type="button" onclick="window.print()" class="bg-brand text-white font-semibold rounded-lg px-5 py-3 text-sm min-h-[44px]">Print this page</button>
                <a href="{{ route('apply.status') }}" class="rounded-lg border border-neutral-300 bg-white px-5 py-3 text-sm font-semibold min-h-[44px] inline-flex items-center">Check the status</a>
            </div>
        </section>

        <section class="bg-white rounded-2xl border border-neutral-200 px-5 py-5 sm:px-8 sm:py-6 text-sm" data-summary>
            <h2 class="text-lg font-bold text-ink">Summary</h2>
            <dl class="mt-3 grid grid-cols-1 sm:grid-cols-[12rem_1fr] gap-x-4 gap-y-1.5">
                <dt class="text-neutral-500">Academic year</dt><dd>{{ $application->period->academicYear->year_label }}</dd>
                <dt class="text-neutral-500">Sent</dt><dd>{{ $application->submitted_at->format('j F Y, g:i A') }}</dd>
                <dt class="text-neutral-500">Student</dt><dd class="font-semibold">{{ $application->student_name }} · {{ $application->student_name_my }}</dd>
                <dt class="text-neutral-500">Date of birth</dt><dd>{{ $application->date_of_birth->format('j F Y') }}</dd>
                <dt class="text-neutral-500">Grade to attend</dt><dd>{{ $application->gradeLevel->name }}</dd>
                <dt class="text-neutral-500">Gender</dt><dd>{{ $application->gender }}</dd>
                <dt class="text-neutral-500">Nationality</dt><dd>{{ $application->nationality }}</dd>
                <dt class="text-neutral-500">{{ $application->applicant_type === 'new' ? 'Last school' : 'Last attended YAS' }}</dt><dd>{{ $application->applicant_type === 'new' ? $application->last_school : $application->last_attended_yas }}</dd>
            </dl>
            <h3 class="font-bold mt-4">Contacts</h3>
            <ul class="mt-1 space-y-1">
                @foreach ($application->contacts as $c)
                    <li>{{ $c->roleLabel() }}: {{ $c->name }}{{ $c->phone ? ' · '.$c->phone : '' }}{{ $c->is_main ? ' · main contact' : '' }}</li>
                @endforeach
            </ul>
            <h3 class="font-bold mt-4">To bring on registration day</h3>
            <ul class="mt-1 list-disc list-inside">
                @foreach ($application->checklist->where('will_bring', true) as $item)
                    <li>{{ $item->item_code }} {{ ApplicationForm::CHECKLIST[$item->item_code]['label'] }}</li>
                @endforeach
            </ul>
            @if ($application->documents->isNotEmpty())
                <h3 class="font-bold mt-4">Files sent</h3>
                <ul class="mt-1 list-disc list-inside">
                    @foreach ($application->documents as $d)<li>{{ $d->item_code }}: {{ $d->original_name }} ({{ $d->sizeText() }})</li>@endforeach
                </ul>
            @endif
            <p class="mt-4 text-neutral-600">Signed by {{ $application->student_signature_name }} (student) and {{ $application->parent_signature_name }} (parent or guardian) on {{ $application->parent_signed_at->format('j F Y, g:i A') }}.</p>
        </section>
    @endif
</x-layouts.public>
