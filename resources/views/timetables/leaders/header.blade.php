{{-- Principal / VP timetables: "Timetable on [date]" and the three views. Needs $portal, $date, $sections, $teachers, $view. --}}
@php $d = $date->toDateString(); @endphp
<div class="mb-4 space-y-3">
    <nav class="flex flex-wrap gap-2 text-sm" aria-label="Timetable views">
        <a href="{{ route($portal.'.timetables.index', ['date' => $d]) }}" @class(['rounded-lg border px-3 py-2 font-semibold min-h-[44px] inline-flex items-center', 'bg-brand text-white border-brand' => $view === 'day', 'bg-white border-neutral-200' => $view !== 'day']) @if ($view === 'day') aria-current="page" @endif>Whole school</a>
        <span @class(['rounded-lg border px-3 py-2 font-semibold min-h-[44px] inline-flex items-center', 'bg-brand text-white border-brand' => $view === 'class', 'bg-white border-neutral-200 text-neutral-500' => $view !== 'class'])>By class</span>
        <span @class(['rounded-lg border px-3 py-2 font-semibold min-h-[44px] inline-flex items-center', 'bg-brand text-white border-brand' => $view === 'teacher', 'bg-white border-neutral-200 text-neutral-500' => $view !== 'teacher'])>By teacher</span>
    </nav>
    <div class="flex flex-wrap items-end gap-3">
        <form method="GET" class="flex flex-wrap items-end gap-2">
            <div>
                <label for="tt-date" class="block text-sm font-semibold mb-1">Timetable on</label>
                <input id="tt-date" type="date" name="date" value="{{ $d }}" required class="rounded-lg border border-neutral-200 bg-white px-3 py-2.5 text-sm">
            </div>
            @if ($view === 'class' && request()->boolean('draft'))<input type="hidden" name="draft" value="1">@endif
            <button type="submit" class="rounded-lg border border-neutral-200 bg-white px-4 py-2.5 text-sm font-semibold min-h-[44px]">Show</button>
        </form>
        <form method="GET" action="{{ route($portal.'.timetables.index') }}" class="flex flex-wrap items-end gap-2">
            <input type="hidden" name="date" value="{{ $d }}">
            <div>
                <label for="tt-class" class="block text-sm font-semibold mb-1">Class</label>
                <select id="tt-class" name="section" class="rounded-lg border border-neutral-200 bg-white px-3 py-2.5 text-sm">
                    <option value="">Choose a class</option>
                    @foreach ($sections as $s)
                        <option value="{{ $s->id }}" @selected(isset($section) && $section->id === $s->id)>{{ $s->name }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="rounded-lg border border-neutral-200 bg-white px-4 py-2.5 text-sm font-semibold min-h-[44px]">Open</button>
        </form>
        <form method="GET" action="{{ route($portal.'.timetables.index') }}" class="flex flex-wrap items-end gap-2">
            <input type="hidden" name="date" value="{{ $d }}">
            <div>
                <label for="tt-teacher" class="block text-sm font-semibold mb-1">Teacher</label>
                <select id="tt-teacher" name="teacher" class="rounded-lg border border-neutral-200 bg-white px-3 py-2.5 text-sm">
                    <option value="">Choose a teacher</option>
                    @foreach ($teachers as $t)
                        <option value="{{ $t->id }}" @selected(isset($teacher) && $teacher->id === $t->id)>{{ $t->user?->name }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="rounded-lg border border-neutral-200 bg-white px-4 py-2.5 text-sm font-semibold min-h-[44px]">Open</button>
        </form>
    </div>
</div>
