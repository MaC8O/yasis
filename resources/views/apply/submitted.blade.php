{{-- The receipt: the reference number and a printable summary, for the browser that sent it. --}}
@php use App\Support\Admissions\PublicDate; @endphp
<x-layouts.public :title="__('apply.receipt.page_title')">
    @if (! $application)
        <section class="bg-white rounded-2xl border border-neutral-200 px-5 py-6 sm:px-8" data-receipt-none>
            <h1 class="text-xl font-bold text-ink">{{ __('apply.receipt.none_title') }}</h1>
            <p class="mt-2 text-sm text-neutral-700">{!! __('apply.receipt.none', ['link' => '<a href="'.e(route('apply.status')).'" class="text-brand font-semibold underline">'.e(__('apply.footer.status')).'</a>']) !!}</p>
        </section>
    @else
        <section class="bg-white rounded-2xl border-2 border-success-line px-5 py-6 sm:px-8" data-receipt>
            <p class="text-sm font-semibold text-success">{{ __('apply.receipt.thanks') }}</p>
            <h1 class="text-xl font-bold text-ink mt-1">{{ __('apply.receipt.reference') }}</h1>
            <p class="text-3xl sm:text-4xl font-extrabold tracking-wide text-ink mt-1 break-all" data-reference>{{ $application->reference }}</p>
            <p class="mt-3 text-sm text-neutral-700">{{ __('apply.receipt.keep') }}
                @if ($application->contacts->pluck('email')->filter()->isNotEmpty() && \App\Services\LeaveEntitlementService::mailConfigured())
                    {{ __('apply.receipt.emailed') }}
                @endif
            </p>
            <div class="mt-4 flex flex-wrap gap-3 no-print">
                <button type="button" onclick="window.print()" class="bg-brand text-white font-semibold rounded-lg px-5 py-3 text-sm min-h-[44px]">{{ __('apply.receipt.print') }}</button>
                <a href="{{ route('apply.status') }}" class="rounded-lg border border-neutral-300 bg-white px-5 py-3 text-sm font-semibold min-h-[44px] inline-flex items-center">{{ __('apply.receipt.check') }}</a>
            </div>
        </section>

        <section class="bg-white rounded-2xl border border-neutral-200 px-5 py-5 sm:px-8 sm:py-6 text-sm" data-summary>
            <h2 class="text-lg font-bold text-ink">{{ __('apply.receipt.summary') }}</h2>
            <dl class="mt-3 grid grid-cols-1 sm:grid-cols-[12rem_1fr] gap-x-4 gap-y-1.5">
                <dt class="text-neutral-500">{{ __('apply.receipt.academic_year') }}</dt><dd>{{ $application->period->academicYear->year_label }}</dd>
                <dt class="text-neutral-500">{{ __('apply.receipt.sent') }}</dt><dd>{{ PublicDate::dateTime($application->submitted_at) }}</dd>
                <dt class="text-neutral-500">{{ __('apply.receipt.student') }}</dt><dd class="font-semibold">{{ $application->student_name }} · {{ $application->student_name_my }}</dd>
                <dt class="text-neutral-500">{{ __('apply.receipt.date_of_birth') }}</dt><dd>{{ PublicDate::date($application->date_of_birth) }}</dd>
                <dt class="text-neutral-500">{{ __('apply.receipt.grade') }}</dt><dd>{{ $application->gradeLevel->name }}</dd>
                <dt class="text-neutral-500">{{ __('apply.receipt.gender') }}</dt><dd>{{ __('apply.choices.gender.'.$application->gender) }}</dd>
                <dt class="text-neutral-500">{{ __('apply.receipt.nationality') }}</dt><dd>{{ $application->nationality }}</dd>
                <dt class="text-neutral-500">{{ $application->applicant_type === 'new' ? __('apply.receipt.last_school') : __('apply.receipt.last_attended_yas') }}</dt><dd>{{ $application->applicant_type === 'new' ? $application->last_school : $application->last_attended_yas }}</dd>
            </dl>
            <h3 class="font-bold mt-4">{{ __('apply.receipt.contacts') }}</h3>
            <ul class="mt-1 space-y-1">
                @foreach ($application->contacts as $c)
                    <li>{{ __('apply.choices.contact.'.$c->role) }}: {{ $c->name }}{{ $c->phone ? ' · '.$c->phone : '' }}{{ $c->is_main ? ' · '.__('apply.receipt.main_contact') : '' }}</li>
                @endforeach
            </ul>
            <h3 class="font-bold mt-4">{{ __('apply.receipt.to_bring') }}</h3>
            <ul class="mt-1 list-disc list-inside">
                @foreach ($application->checklist->where('will_bring', true) as $item)
                    <li>{{ $item->item_code }} {{ \App\Support\Admissions\ApplicationForm::itemText($item->item_code) }}</li>
                @endforeach
            </ul>
            @if ($application->documents->isNotEmpty())
                <h3 class="font-bold mt-4">{{ __('apply.receipt.files_sent') }}</h3>
                <ul class="mt-1 list-disc list-inside">
                    @foreach ($application->documents as $d)<li>{{ $d->item_code }}: {{ $d->original_name }} ({{ $d->sizeText() }})</li>@endforeach
                </ul>
            @endif
            <p class="mt-4 text-neutral-600">{{ __('apply.receipt.signed', ['student' => $application->student_signature_name, 'parent' => $application->parent_signature_name, 'date' => PublicDate::dateTime($application->parent_signed_at)]) }}</p>
        </section>
        {{-- The application is sent: the draft kept in this browser is no longer needed (section 11.2). --}}
        <script>
            try { Object.keys(localStorage).filter((k) => k.startsWith('yasis-apply-draft')).forEach((k) => localStorage.removeItem(k)); } catch (e) { /* storage blocked */ }
        </script>
    @endif
</x-layouts.public>
