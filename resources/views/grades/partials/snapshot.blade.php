{{-- The dashboards' Grade snapshot. $view: FamilyTermView or null; $limit: how many subjects; $url and $link: the Grades page. --}}
@php($rows = array_slice($view?->rows() ?? [], 0, $limit))
<x-card :title="'Grade snapshot'.($view ? ' · '.$view->term->name : '')" :subtitle="$view ? $view->note() : 'No results for this school year yet.'">
    @if ($view && ($view->released() || $view->during()))
        <table class="rt w-full text-sm">
            <thead>
                <tr class="text-left text-neutral-500 border-b border-neutral-200">
                    <th class="py-2 font-semibold">Subject</th>
                    <th class="py-2 font-semibold">{{ $view->during() ? 'Provisional mark' : 'Mark' }}</th>
                    @if ($view->released())<th class="py-2 font-semibold">Letter</th>@endif
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr class="border-b border-neutral-100 last:border-0">
                        <td data-label="Subject" class="py-2.5">{{ $row['label'] }}</td>
                        <td data-label="{{ $view->during() ? 'Provisional mark' : 'Mark' }}" class="py-2.5">{{ $row['mark'] }}</td>
                        @if ($view->released())<td data-label="Letter" class="py-2.5">{{ $row['letter'] ?? '—' }}</td>@endif
                    </tr>
                @empty
                    <tr><td colspan="3" class="py-4 text-neutral-400">No grades recorded yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    @endif
    <a href="{{ $url }}" class="inline-block mt-4 bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm hover:bg-brand-dark transition-colors">{{ $link }}</a>
</x-card>
