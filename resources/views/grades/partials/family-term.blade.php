{{-- A term on the student and guardian Grades pages. $view is an App\Services\Results\FamilyTermView: only what its stage allows is in it. --}}
@if ($view->released())
    @include('grades.partials.term-report', ['report' => $view->report, 'breakdown' => $view->breakdown])

    @if ($view->comment)
        <x-card title="Homeroom comment">
            <p class="text-sm text-neutral-600">{{ $view->comment }}</p>
        </x-card>
    @endif
@elseif (! $view->hasClass)
    <x-card><p class="text-sm text-neutral-500">No class in {{ $view->term->name }}'s school year, so there are no marks.</p></x-card>
@elseif (! $view->during())
    <div class="rounded-xl border border-neutral-200 bg-neutral-50 px-4 py-3 text-sm text-neutral-600" data-marks-stage="{{ $view->stage }}">{{ $view->note() }}</div>
@else
    <div class="rounded-xl border border-warning-line bg-warning-soft px-4 py-3 text-sm text-warning" data-marks-stage="{{ $view->stage }}">{{ $view->note() }}</div>

    <x-card title="Marks so far" subtitle="The average, position and class of pass come with the released results.">
        <div class="space-y-4">
            @forelse ($view->running as $subject)
                <div class="flex items-start justify-between gap-4 border-b border-neutral-100 last:border-0 pb-4" data-running-subject="{{ $subject['code'] }}">
                    <div class="min-w-0">
                        <p class="font-semibold text-sm">{{ $subject['label'] }}</p>
                        @foreach ($subject['categories'] as $category)
                            <p class="text-xs text-neutral-500">{{ $category['name'] }} · {{ $category['avg'] !== null ? $category['avg'].'%' : 'not graded' }}{{ $category['detail'] ? ' · '.$category['detail'] : '' }}</p>
                            @if ($category['items'])
                                <p class="text-xs text-neutral-500 break-words" data-items>{{ collect($category['items'])->map(fn ($i) => "{$i['name']}: {$i['score']}/{$i['max']}")->implode(', ') }}</p>
                            @endif
                        @endforeach
                    </div>
                    <div class="text-right shrink-0">
                        <p class="text-xl font-bold" data-mark>{{ $subject['mark'] ?? '—' }}</p>
                        <p class="text-xs text-warning">Provisional</p>
                    </div>
                </div>
            @empty
                <p class="text-sm text-neutral-400">No subjects on record for this term.</p>
            @endforelse
        </div>
    </x-card>
@endif
