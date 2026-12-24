{{-- Student and guardian behavior page. Read only; everything is shown, including withdrawn reports. --}}
<x-app-layout title="Behavior" :subtitle="$role === 'guardian' ? $student->name.'’s behavior record' : 'Your behavior record'" :role="$role">
    @if ($children && $children->count() > 1)
        <x-child-switcher :children="$children" :child="$student" route="guardian.behavior.index" />
    @else
        <x-left-school :student="$student" :own="$role === 'student'" />
    @endif

    @php
        // This school year's record first (advisor review, 4 December 2026); earlier years apart, labelled by year.
        $yearId = $summary['year']?->id;
        $yearLabels = \App\Models\AcademicYear::pluck('year_label', 'id');
        $thisYearReports = $reports->where('academic_year_id', $yearId);
        $thisYearEntries = $entries->where('academic_year_id', $yearId);
        $earlierReports = $reports->where('academic_year_id', '!=', $yearId)->groupBy('academic_year_id');
        $earlierEntries = $entries->where('academic_year_id', '!=', $yearId)->groupBy('academic_year_id');
        $earlierYears = $earlierReports->keys()->merge($earlierEntries->keys())->unique()->sortByDesc(fn ($id) => $yearLabels[$id] ?? '');
    @endphp

    @include('behavior.partials.summary', ['summary' => $summary])

    <x-card title="How the score works">
        <p class="text-sm text-neutral-600">Every student starts each school year at 100. A teacher’s report alone does not change the score: the Vice Principal reviews each report and either makes no deduction or deducts points, always with a written reason. Points can be restored if a deduction was a mistake. Office visits count the times a teacher sent {{ $role === 'guardian' ? 'your child' : 'you' }} to the office this year.</p>
    </x-card>

    <x-card :title="'Reports, '.($summary['year']?->year_label ?? 'this school year')" :subtitle="$thisYearReports->isEmpty() ? null : 'Newest first. Nothing is removed: withdrawn reports and earlier versions of edited ones stay visible.'" data-behavior-this-year>
        <div class="space-y-3">
            @forelse ($thisYearReports as $report)
                @include('behavior.partials.report-card', ['report' => $report])
            @empty
                <p class="text-sm text-neutral-400">No behavior reports this school year.</p>
            @endforelse
        </div>
    </x-card>

    @if ($thisYearEntries->isNotEmpty())
        <x-card :title="'Score history, '.($summary['year']?->year_label ?? 'this school year')">
            @include('family.partials.score-entries', ['entries' => $thisYearEntries])
        </x-card>
    @endif

    @foreach ($earlierYears as $earlierId)
        <x-card :title="'Earlier school year: '.($yearLabels[$earlierId] ?? 'unknown')" subtitle="Kept for the record. This year’s score starts again at 100." data-behavior-earlier-year="{{ $yearLabels[$earlierId] ?? '' }}">
            <div class="space-y-3">
                @foreach ($earlierReports->get($earlierId, collect()) as $report)
                    @include('behavior.partials.report-card', ['report' => $report])
                @endforeach
            </div>
            @if ($earlierEntries->has($earlierId))
                <p class="mt-4 mb-1 text-sm font-semibold">Score history</p>
                @include('family.partials.score-entries', ['entries' => $earlierEntries->get($earlierId)])
            @endif
        </x-card>
    @endforeach
</x-app-layout>
