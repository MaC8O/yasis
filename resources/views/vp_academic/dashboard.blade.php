<x-app-layout title="VP Academic Dashboard" subtitle="Department-level academic performance and two-key approvals (first key)." badge="VP Academic" role="vp_academic">
    @include('report-cards.partials.attendance-flags', ['flags' => $attendanceFlags])
    <div class="grid grid-cols-2 lg:grid-cols-3 gap-4" data-vp-queues>
        <x-stat-tile label="Promotion batches awaiting review" :href="route('vp_academic.approvals.index')" color="yellow">{{ $pendingPromotions }}</x-stat-tile>
        <x-stat-tile label="Transcripts awaiting review" :href="route('vp_academic.approvals.index')" color="yellow">{{ $pendingTranscripts }}</x-stat-tile>
        <x-stat-tile label="Grade changes awaiting review" :href="route('vp_academic.approvals.index')" color="yellow">{{ $pendingGradeChanges }}</x-stat-tile>
        <x-stat-tile label="Reopen requests awaiting review" :href="route('vp_academic.approvals.index')" color="yellow">{{ $pendingReopenings }}</x-stat-tile>
        <x-stat-tile label="Lesson plans awaiting review" :href="route('lesson-plans.queue')" color="blue">{{ $pendingLessonPlans }}</x-stat-tile>
        <x-stat-tile label="Behavior reports awaiting review" :href="route('behavior.index')" color="pink">{{ $pendingBehavior }}</x-stat-tile>
    </div>

    <x-card title="Department performance" :subtitle="$activeYear ? 'Average, '.$activeYear->year_label.': the assessed score across this school year\'s marks.' : 'No school year is open.'">
        <x-chart.bar-list :max="100"
            :items="collect($departmentPerformance)->filter(fn ($row) => $row->average !== null)
                ->map(fn ($row) => ['label' => $row->department, 'value' => $row->average, 'display' => $row->average.'%'])" />
        @php $ungraded = collect($departmentPerformance)->filter(fn ($row) => $row->average === null); @endphp
        @if ($ungraded->isNotEmpty())
            <p class="text-xs text-neutral-400 mt-3">No marks recorded{{ $activeYear ? ' in '.$activeYear->year_label : '' }} yet (—): {{ $ungraded->pluck('department')->implode(', ') }}.</p>
        @endif
    </x-card>

    <div class="flex gap-3">
        <a href="{{ route('vp_academic.approvals.index') }}" class="bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm hover:bg-brand-dark transition-colors">Review approvals</a>
        <a href="{{ route('vp_academic.fees.index') }}" class="bg-neutral-900 text-white font-semibold rounded-lg px-5 py-2.5 text-sm hover:bg-neutral-700 transition-colors">View imported fee records (read-only)</a>
    </div>
</x-app-layout>
