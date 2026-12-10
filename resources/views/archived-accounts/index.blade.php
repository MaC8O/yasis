<x-app-layout title="Archived accounts" subtitle="Student and guardian accounts deactivated when a school year became the active one. Never deleted; re-enrolling the student brings them back." badge="Read-only">
    @if ($years->isEmpty())
        <x-card title="None yet">
            <p class="text-sm text-neutral-500" data-archive-empty>No school-year switch has deactivated an account.</p>
        </x-card>
    @else
        <form method="GET" class="flex flex-wrap items-end gap-3" data-archive-filter>
            <div>
                <label for="archive-year" class="block text-sm font-semibold mb-1">Year switched to</label>
                <select id="archive-year" name="year" class="min-h-11 rounded-lg border border-neutral-200 bg-white px-3 text-sm">
                    @foreach ($years as $y)
                        <option value="{{ $y->id }}" @selected($y->id === $yearId)>{{ $y->year_label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="archive-show" class="block text-sm font-semibold mb-1">Show</label>
                <select id="archive-show" name="show" class="min-h-11 rounded-lg border border-neutral-200 bg-white px-3 text-sm">
                    @foreach (['all' => 'All', 'archived' => 'Still deactivated', 'reactivated' => 'Reactivated'] as $k => $t)
                        <option value="{{ $k }}" @selected($show === $k)>{{ $t }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="min-h-11 px-4 rounded-lg border border-neutral-200 bg-white text-sm font-semibold">Show</button>
        </form>

        <x-card :title="($counts->total ?? 0).' deactivated, '.(int) ($counts->still ?? 0).' still deactivated'" data-archive-table>
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-neutral-500 border-b border-neutral-200">
                        <th class="py-2 pr-3 font-semibold">Name</th>
                        <th class="py-2 pr-3 font-semibold">Account</th>
                        <th class="py-2 pr-3 font-semibold hidden sm:table-cell">Deactivated</th>
                        <th class="py-2 font-semibold">Now</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr class="border-b border-neutral-100 last:border-0 align-top" data-archived="{{ $row->isOpen() ? 'open' : 'closed' }}">
                            <td class="py-2 pr-3">{{ $row->user->name }}</td>
                            <td class="py-2 pr-3">{{ ucfirst($row->kind) }}</td>
                            <td class="py-2 pr-3 text-neutral-500 hidden sm:table-cell">{{ $row->archived_at->format('j M Y') }}{{ $row->archivedBy ? ', '.$row->archivedBy->name : '' }}</td>
                            <td class="py-2">
                                @if ($row->isOpen())
                                    <x-badge color="pink">Deactivated</x-badge>
                                @else
                                    <x-badge color="green">Reactivated</x-badge>
                                    <span class="block text-xs text-neutral-500 mt-1">{{ $row->reactivated_at->format('j M Y') }}, {{ $row->reactivated_how === 're-enrolment' ? 'by re-enrolment' : 'by hand' }}</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-4 text-neutral-400">None.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <div class="mt-3">{{ $rows->links() }}</div>
        </x-card>
    @endif
</x-app-layout>
