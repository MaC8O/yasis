{{-- This school year's graduates by promotion batch, each with "Undo graduation" (PromotionService::graduates). --}}
<x-card title="Graduated this school year" subtitle="By promotion batches you approved. If a student was graduated by mistake, undo it here until the next school year becomes active." data-graduates>
    <div class="space-y-3">
        @foreach ($graduates as ['batch' => $batch, 'rows' => $rows])
            @php $failed = $errors->has('undo_reason') && (int) old('undo_batch') === $batch->id; @endphp
            <details class="border-b border-neutral-100 last:border-0 pb-3" data-graduates-batch="{{ $batch->id }}" @if ($failed) open @endif>
                <summary class="tap inline-flex items-center cursor-pointer text-sm font-semibold min-h-[44px]">{{ $batch->fromSection->name }} ({{ $batch->fromSection->academicYear?->year_label }}): {{ $rows->count() }} {{ Str::plural('student', $rows->count()) }}, applied {{ $batch->applied_at?->format('j M Y') }}</summary>
                <ul class="text-sm">
                    @foreach ($rows as ['item' => $item, 'problem' => $problem, 'documents' => $documents])
                        @php $open = $failed && (int) old('undo_student') === $item->student_id; @endphp
                        <li class="py-2.5 border-b border-neutral-100 last:border-0" data-graduate="{{ $item->student_id }}">
                            <span class="font-semibold">{{ $item->student->name }}</span>
                            <span class="text-neutral-500">{{ $item->student->student_id_number }}</span>
                            @if ($item->isUndone())
                                <x-badge>Graduation undone</x-badge>
                            @elseif ($problem)
                                <span class="block text-xs text-neutral-600" data-cannot-undo>Can't be undone: {{ $problem }}</span>
                            @else
                                <details class="mt-1" @if ($open) open @endif>
                                    <summary class="tap inline-flex items-center cursor-pointer min-h-[44px] text-sm font-semibold text-brand">Undo graduation<span class="sr-only"> of {{ $item->student->name }}</span></summary>
                                    <form method="POST" action="{{ route('principal.approvals.promotions.undo-graduation', [$batch, $item->student_id]) }}" class="mt-2 space-y-2 max-w-xl">
                                        @csrf
                                        <input type="hidden" name="undo_batch" value="{{ $batch->id }}">
                                        <input type="hidden" name="undo_student" value="{{ $item->student_id }}">
                                        <p class="text-neutral-600">Only for a mistake. {{ $item->student->name }} is Enrolled again in {{ $batch->fromSection->name }}. Nobody else in the batch changes, and marks and report cards stay as they are. The Registrar then prepares a new batch for them. The Registrar, the VP and the class teacher get a notice.</p>
                                        @if ($text = \App\Services\PromotionService::certificatesText($documents))
                                            <p class="text-warning font-semibold" data-certificates>{{ $text }}</p>
                                        @endif
                                        <label for="undo-reason-{{ $item->id }}" class="block text-xs font-semibold text-neutral-700">Reason (shown to the Registrar and the VP, and kept in the audit log)</label>
                                        <input id="undo-reason-{{ $item->id }}" type="text" name="undo_reason" required maxlength="255" value="{{ $open ? old('undo_reason') : '' }}" @if ($open) aria-invalid="true" aria-describedby="undo-error-{{ $item->id }}" @endif class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm min-h-[44px]">
                                        @if ($open) @error('undo_reason')<p id="undo-error-{{ $item->id }}" class="text-sm text-danger">{{ $message }}</p>@enderror @endif
                                        <button type="submit" class="bg-neutral-900 text-white font-semibold rounded-lg px-4 py-2.5 text-sm min-h-[44px] hover:bg-neutral-700">Undo graduation<span class="sr-only"> of {{ $item->student->name }}</span></button>
                                    </form>
                                </details>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </details>
        @endforeach
    </div>
</x-card>
