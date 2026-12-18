@if ($f)
    <span class="font-semibold">{{ $f['pct'] !== null ? $f['pct'].'%' : '—' }}</span>
    <span class="block text-xs text-neutral-500 whitespace-nowrap">of {{ $f['recorded'] }}@if ($f['Absent']) · {{ $f['Absent'] }} absent @endif @if ($f['Tardy']) · {{ $f['Tardy'] }} late @endif @if ($f['Excused']) · {{ $f['Excused'] }} excused @endif</span>
@else
    <span class="text-neutral-400">—</span>
@endif
