<x-app-layout title="Promotions" subtitle="Prepare year-end promotion for VP + Principal two-key co-approval." badge="Registrar" role="registrar">
    @if ($promotionWindowOpen)
        <x-card title="Start a new batch">
            <form method="GET" class="flex gap-4 items-end">
                <div class="flex-1">
                    <label for="section-select" class="block text-sm font-semibold mb-1">Section</label>
                    <select id="section-select" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                        @foreach ($sections as $section)
                            <option value="{{ route('registrar.promotions.create', $section) }}">{{ $section->name }} ({{ $section->academicYear?->year_label }}, {{ $section->department->name }})</option>
                        @endforeach
                    </select>
                </div>
                <a id="prepare-link" href="{{ $sections->first() ? route('registrar.promotions.create', $sections->first()) : '#' }}"
                    class="bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm hover:bg-brand-dark transition-colors">Prepare batch</a>
            </form>
            <script>
                document.getElementById('section-select')?.addEventListener('change', function () {
                    document.getElementById('prepare-link').href = this.value;
                });
            </script>
        </x-card>
    @else
        <div class="bg-warning-soft border border-warning-line text-warning text-sm rounded-xl px-5 py-3">
            <span class="font-semibold">The promotion window is closed.</span>
            New promotion batches cannot be prepared until the Principal opens the window (Setup &amp; Controls on the Principal portal).
        </div>
    @endif

    {{-- Stays until each student is decided (PromotionService::waiting), not only in the notice. --}}
    @if ($waiting->isNotEmpty())
        <x-card title="Students waiting for a decision" subtitle="Their class's batch was applied without them, or their graduation was undone. A student leaves this list once they are decided, placed or have left." data-promotion-waiting>
            <ul class="text-sm">
                @foreach ($waiting as $row)
                    <li class="py-2.5 border-b border-neutral-100 last:border-0" data-waiting-student="{{ $row['student']->id }}">
                        <a href="{{ route('registrar.students.show', $row['student']) }}" class="font-semibold text-brand hover:underline">{{ $row['student']->name }}</a>
                        <span class="text-neutral-500">{{ $row['section']->name }} ({{ $row['section']->academicYear?->year_label }})</span>
                        <span class="block text-neutral-700">Why: {{ $row['reason'] }}. {{ $row['todo'] }}</span>
                        @if ($row['class'] && $promotionWindowOpen)
                            <a href="{{ route('registrar.promotions.create', $row['class']) }}" class="tap text-xs font-semibold text-brand hover:underline">Prepare batch for {{ $row['class']->name }}</a>
                        @endif
                    </li>
                @endforeach
            </ul>
        </x-card>
    @endif

    <x-card>
        <table class="w-full text-sm">
            <thead>
                <tr class="text-left text-neutral-500 border-b border-neutral-200">
                    <th class="py-2 font-semibold">From section</th>
                    <th class="py-2 font-semibold">Students</th>
                    <th class="py-2 font-semibold">Prepared by</th>
                    <th class="py-2 font-semibold">Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($batches as $batch)
                    <tr class="border-b border-neutral-100 last:border-0">
                        <td class="py-2.5">{{ $batch->fromSection->name }} ({{ $batch->fromSection->academicYear?->year_label }})</td>
                        <td class="py-2.5">{{ $batch->items->count() }}</td>
                        <td class="py-2.5 text-neutral-500">{{ $batch->preparedBy->user->name ?? '—' }}</td>
                        <td class="py-2.5">
                            <x-badge :color="$batch->status === 'Applied' ? 'green' : ($batch->status === 'Rejected' ? 'pink' : 'yellow')">{{ str($batch->status)->replace('_', ' ') }}</x-badge>
                            @php $skipped = $batch->items->filter->isSkipped(); $kept = $batch->items->where('outcome', \App\Models\PromotionBatchItem::KEPT); $undone = $batch->items->filter->isUndone(); @endphp
                            @if ($skipped->isNotEmpty() || $kept->isNotEmpty() || $undone->isNotEmpty())
                                <span class="block text-xs text-neutral-700 mt-1" data-batch-outcome>
                                    @foreach ($skipped as $item)
                                        <span class="block"><span class="font-semibold">Skipped:</span> {{ $item->student->name }} {{ \App\Models\PromotionBatchItem::skipText($item->skip_reason) }}.</span>
                                    @endforeach
                                    @foreach ($kept as $item)
                                        <span class="block"><span class="font-semibold">Kept their class:</span> {{ $item->student->name }}@if ($item->keptSection), {{ $item->keptSection->name }} ({{ $item->keptSection->academicYear?->year_label }})@endif.</span>
                                    @endforeach
                                    @foreach ($undone as $item)
                                        <span class="block" data-undone><span class="font-semibold">Graduation undone:</span> {{ $item->student->name }}.</span>
                                    @endforeach
                                </span>
                            @endif
                            @if ($batch->status === 'Rejected' && $batch->return_reason)
                                {{-- LEAD-4: the Principal's optional reason. --}}
                                <span class="block text-xs text-neutral-700 mt-1" data-return-reason><span class="font-semibold">Principal's reason:</span> {{ $batch->return_reason }}</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="py-4 text-neutral-400">No promotion batches prepared yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </x-card>

    <x-card title="Two-key co-approval">
        <p class="text-sm text-neutral-500">
            A prepared batch is <strong>Pending</strong> until the VP Academic reviews and the Principal co-approves
            (two-key), mirroring the school's committee-decided promotion. Approval happens on the VP Academic and
            Principal portals; once both keys are given the promotion is applied automatically. The Registrar's role
            ends at preparation.
        </p>
    </x-card>
</x-app-layout>
