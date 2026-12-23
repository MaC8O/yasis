<x-app-layout title="Audit Logs" subtitle="Every important action, with who did it and when. Entries cannot be changed." badge="Admin" role="admin">
    <x-card>
        <form method="GET" class="flex flex-wrap gap-4 items-end mb-4">
            <div class="flex-1 min-w-48">
                <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Search</label>
                <input id="{{ $__fid }}" type="text" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Search by user, action, or entity"
                    class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
            </div>
            <div>
                <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Category</label>
                <select id="{{ $__fid }}" name="category" class="rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                    <option value="">All categories</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category }}" @selected(($filters['category'] ?? '') === $category)>{{ $category }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">From</label>
                <input id="{{ $__fid }}" type="date" name="from" value="{{ $filters['from'] ?? '' }}"
                    class="rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
            </div>
            <div>
                <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">To</label>
                <input id="{{ $__fid }}" type="date" name="to" value="{{ $filters['to'] ?? '' }}"
                    class="rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
            </div>
            <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm hover:bg-brand-dark transition-colors">Filter</button>
            <a href="{{ route('admin.audit-logs.export', request()->query()) }}"
               class="border border-brand text-brand font-semibold rounded-lg px-5 py-2.5 text-sm hover:bg-brand/5">Export CSV</a>
            <a href="{{ route('admin.audit-logs.verify') }}"
               class="border border-brand text-brand font-semibold rounded-lg px-5 py-2.5 text-sm hover:bg-brand/5">Verify integrity</a>
        </form>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-neutral-500 border-b border-neutral-200">
                        <th class="py-2 font-semibold">Time</th>
                        <th class="py-2 font-semibold">Category</th>
                        <th class="py-2 font-semibold">User</th>
                        <th class="py-2 font-semibold">Role</th>
                        <th class="py-2 font-semibold">IP and device</th>
                        <th class="py-2 font-semibold">Action</th>
                        <th class="py-2 font-semibold">Entity</th>
                    </tr>
                </thead>
                <tbody>
                    @php
                        $categoryColors = [
                            'Authentication' => 'bg-tint-blue text-tint-blue-ink',
                            'User Management' => 'bg-tint-yellow text-tint-yellow-ink',
                            'Academic Records' => 'bg-tint-green text-tint-green-ink',
                            'Grades & Assessment' => 'bg-tint-purple text-tint-purple-ink',
                            'Attendance & Leave' => 'bg-tint-pink text-tint-pink-ink',
                            'Behavior' => 'bg-tint-purple text-tint-purple-ink',
                            'Finance' => 'bg-tint-teal text-tint-teal-ink',
                            'System' => 'bg-neutral-200 text-neutral-700',
                        ];
                    @endphp
                    @forelse ($logs as $log)
                        <tr class="border-b border-neutral-100 last:border-0">
                            <td class="py-2.5 whitespace-nowrap">{{ $log->created_at->format('j M Y, H:i') }}</td>
                            <td class="py-2.5">
                                <span class="inline-block rounded-full px-2.5 py-0.5 text-xs font-medium {{ $categoryColors[$log->category] ?? 'bg-neutral-200 text-neutral-700' }}">{{ $log->category }}</span>
                            </td>
                            <td class="py-2.5">{{ $log->user?->name ?? '—' }}</td>
                            <td class="py-2.5 text-neutral-500">{{ \App\Support\RoleName::label($log->role) }}</td>
                            <td class="py-2.5 text-neutral-500 whitespace-nowrap text-xs">
                                <span class="font-mono">{{ $log->ip_address ?? '—' }}</span>
                                @if ($log->device)
                                    <span class="block text-neutral-400" data-device>{{ $log->device }}</span>
                                @endif
                            </td>
                            <td class="py-2.5">
                                {{ $log->action }}
                                @if (is_string($log->details['report_card'] ?? null))
                                    <p class="mt-1 text-xs text-neutral-500" data-report-card>{{ $log->details['report_card'] }}</p>
                                @endif
                                @php $changeLines = $log->changeLines(); @endphp
                                @if ($changeLines)
                                    <details class="mt-1" data-change-lines="{{ $log->id }}">
                                        <summary class="text-xs text-brand cursor-pointer select-none">{{ count($changeLines) }} value change(s)</summary>
                                        <ul class="mt-1 space-y-0.5 text-xs text-neutral-500">
                                            @foreach ($changeLines as $line)
                                                <li>
                                                    {{ $line['label'] }}:
                                                    @if ($line['value'] !== null)
                                                        <span class="font-mono">{{ $line['value'] }}</span>
                                                    @else
                                                        <span class="font-mono">{{ $line['from'] }} → {{ $line['to'] }}</span>
                                                    @endif
                                                </li>
                                            @endforeach
                                        </ul>
                                    </details>
                                @elseif ($log->changeCount() > 0)
                                    <p class="mt-1 text-xs text-neutral-500" data-change-count="{{ $log->id }}">{{ $log->changeCount() }} value change(s)</p>
                                @endif
                            </td>
                            <td class="py-2.5 text-neutral-500">{{ $log->entity_type }}{{ $log->entity_id ? " #{$log->entity_id}" : '' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-4 text-neutral-400">No activity recorded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-4 flex items-center justify-between gap-4 flex-wrap">
            <x-per-page :default="20" />
            <div>{{ $logs->links() }}</div>
        </div>
    </x-card>
</x-app-layout>
