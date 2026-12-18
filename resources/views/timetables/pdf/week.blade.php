<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 14mm 12mm; }
        body { font-family: DejaVu Sans, sans-serif; color: #1a1a1a; font-size: 9.5px; }
        .head { border-bottom: 2px solid #1F573D; padding-bottom: 6px; margin-bottom: 8px; }
        .head td { border: 0; padding: 0; vertical-align: middle; }
        .school { color: #1F573D; font-size: 15px; font-weight: bold; margin: 0; }
        .title { font-size: 13px; font-weight: bold; margin: 2px 0 0; }
        .meta { text-align: right; color: #444; font-size: 9px; line-height: 1.5; }
        table.week { width: 100%; border-collapse: collapse; table-layout: fixed; }
        table.week th, table.week td { border: 1px solid #bbb; padding: 3px; vertical-align: top; }
        table.week thead th { background: #eee; text-align: left; font-size: 10px; }
        th.time { width: 70px; text-align: left; font-weight: bold; }
        th.time span { display: block; font-weight: normal; color: #555; font-size: 8.5px; }
        .period { padding: 3px 4px; margin-bottom: 2px; }
        .period b { display: block; font-size: 10px; }
        .small { font-size: 8.5px; }
        .double { font-size: 8px; font-weight: bold; text-transform: uppercase; }
        tr.break th, tr.break td { background: #f3f3f3; color: #555; font-style: italic; padding: 2px 3px; }
        .closed { background: #fff6d6; font-weight: bold; text-align: center; vertical-align: middle; }
        .empty { color: #999; }
        .foot { margin-top: 6px; font-size: 8px; color: #666; }
    </style>
</head>
<body>
    <table class="head" style="width: 100%;">
        <tr>
            <td style="width: 52px;"><img src="{{ \App\Services\SchoolLogo::dataUri() }}" alt="" style="height: 44px;"></td>
            <td>
                <p class="school">{{ \App\Support\SchoolProfile::current()->nameEn() }}</p>
                <p class="title">Timetable · {{ $title }}</p>
            </td>
            <td class="meta">
                Week of {{ $monday->format('j M Y') }}<br>
                @if ($effective)In effect from {{ $effective->format('j M Y') }}@else No timetable published for this week @endif<br>
                Printed {{ $printed->format('j M Y, H:i') }}
            </td>
        </tr>
    </table>

    @php $openDays = collect($week['days'])->reject(fn ($d) => $d['closed'])->count(); @endphp
    <table class="week">
        <thead>
            <tr>
                <th class="time">Time</th>
                @foreach ($week['days'] as $d)
                    <th>{{ $d['name'] }} {{ $d['date']->format('j M') }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($week['rows'] as $ri => $r)
                @php
                    // A break row: at least one break in it and nothing else (an empty period row isn't one).
                    $rowItems = collect($week['days'])->reject(fn ($d) => $d['closed'])->flatMap(fn ($d) => $week['cells'][$r['key']][$d['date']->toDateString()] ?? []);
                    $isBreak = $rowItems->isNotEmpty() && $rowItems->every(fn ($i) => $i['kind'] === 'break');
                @endphp
                <tr class="{{ $isBreak ? 'break' : '' }}">
                    <th class="time">{{ $r['label'] }}@if ($r['time'] && $r['time'] !== $r['label'])<span>{{ $r['time'] }}</span>@endif</th>
                    @foreach ($week['days'] as $d)
                        @if ($d['closed'])
                            @if ($ri === 0)<td class="closed" rowspan="{{ count($week['rows']) }}">No school<br>{{ $d['closed'] }}</td>@endif
                        @else
                            @php $cell = $grid[$r['key']][$d['date']->toDateString()] ?? ['items' => [], 'span' => 1, 'none' => true]; @endphp
                            @if ($cell !== 'covered')
                                <td @if ($cell['span'] > 1) rowspan="{{ $cell['span'] }}" @endif>
                                    @if ($cell['none'])
                                        <span class="empty">—</span>
                                    @endif
                                    @foreach ($cell['items'] as $i)
                                        @if ($i['kind'] === 'break')
                                            {{ $i['title'] }}@if ($i['detail']) ({{ $i['detail'] }})@endif @if ($i['time'])<span class="small">{{ $i['time'] }}</span>@endif
                                        @else
                                            <div class="period" style="{{ $i['style'] }}">
                                                @if ($cell['span'] > 1)<span class="double">Double period</span>@elseif ($i['joins'] ?? false)<span class="double">Double, continued</span>@endif
                                                <b>{{ $i['title'] }}</b>
                                                @if ($i['detail'])<span class="small">{{ $i['detail'] }}</span>@endif
                                                @if ($i['time'])<span class="small"> · {{ $i['time'] }}</span>@endif
                                            </div>
                                        @endif
                                    @endforeach
                                </td>
                            @endif
                        @endif
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td></td>
                    @foreach ($week['days'] as $d)
                        <td class="{{ $d['closed'] ? 'closed' : 'empty' }}">{{ $d['closed'] ? 'No school: '.$d['closed'] : '—' }}</td>
                    @endforeach
                </tr>
            @endforelse
        </tbody>
    </table>
    <p class="foot">The published timetable as it stands on each day of the week. Rooms are the class's home room unless a subject has its own.</p>
</body>
</html>
