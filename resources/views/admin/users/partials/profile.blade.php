{{-- Profile details, in the User Management panel and on the user's profile page. Needs panelData(). --}}
@php
    $u = $profileUser;
    $staff = $u->staffProfile;
    $dl = 'divide-y divide-neutral-100 text-sm';
    $dt = 'text-neutral-500 shrink-0';
    $dd = 'text-right text-ink font-medium min-w-0 break-words';
    $group = 'px-4 pt-3 pb-1 text-[11px] font-bold uppercase tracking-wider text-neutral-400 bg-neutral-50 border-y border-neutral-100';
    // Drops rows whose value is false (fields that don't apply to this user).
    $rows = fn (array $pairs) => collect($pairs)->filter(fn ($v) => $v !== false);
@endphp
<p class="{{ $group }} border-t-0">Personal</p>
<dl class="{{ $dl }}">
    @foreach ($rows([
        'Phone' => $u->phone ?? $staff?->phone ?? '—',
        'Gender' => $u->gender ?? '—',
        'Date of birth' => $u->date_of_birth ? $u->date_of_birth->format('j M Y').' · '.$u->date_of_birth->age.' yrs' : '—',
        'Address' => $u->address ?? '—',
    ]) as $label => $value)
        <div class="flex justify-between gap-4 px-4 py-2"><dt class="{{ $dt }}">{{ $label }}</dt><dd class="{{ $dd }}">{{ $value }}</dd></div>
    @endforeach
</dl>

@if ($staff)
    <p class="{{ $group }}">Employment</p>
    <dl class="{{ $dl }}">
        @foreach ($rows([
            'Staff ID' => $staff->staff_id_number,
            'Job title' => $staff->job_title ?? $staff->role_type ?? '—',
            'Department' => $staff->department?->name ?? '—',
            'Joined' => $staff->joined_date ? $staff->joined_date->format('j M Y').' · '.$staff->joined_date->diffForHumans(null, true) : '—',
            'Employment status' => $staff->status ?? '—',
            'Homeroom' => $staff->homeroomSections->isNotEmpty() ? $staff->homeroomSections->pluck('name')->implode(', ') : false,
            'Teaching load' => $staff->teaching_assignments_count ? Str::plural('class', $staff->teaching_assignments_count, true).' assigned' : false,
        ]) as $label => $value)
            <div class="flex justify-between gap-4 px-4 py-2"><dt class="{{ $dt }}">{{ $label }}</dt><dd class="{{ $dd }}">{{ $value }}</dd></div>
        @endforeach
    </dl>
@endif

@if ($u->student)
    <p class="{{ $group }}">Student record</p>
    <dl class="{{ $dl }}">
        @foreach ([
            'Student ID' => $u->student->student_id_number,
            'Department' => $u->student->department?->name ?? '—',
            'Admitted' => $u->student->admission_date?->format('j M Y') ?? '—',
            'Enrollment' => $u->student->enrollment_status ?? '—',
        ] as $label => $value)
            <div class="flex justify-between gap-4 px-4 py-2"><dt class="{{ $dt }}">{{ $label }}</dt><dd class="{{ $dd }}">{{ $value }}</dd></div>
        @endforeach
    </dl>
    <p class="px-4 py-2 text-sm"><a href="{{ route('admin.users.student', $u->student->id) }}" class="tap font-semibold text-brand hover:underline" data-student-overview>Open student overview →</a></p>
@endif

@if ($u->guardian)
    <p class="{{ $group }}">Guardian of</p>
    <ul class="divide-y divide-neutral-100 text-sm">
        @forelse ($u->guardian->students as $child)
            <li class="flex justify-between gap-4 px-4 py-2 items-center">
                <a href="{{ route('admin.users.student', $child->id) }}" class="tap font-semibold text-brand hover:underline" data-child-link>{{ $child->name }}</a>
                <span class="text-neutral-500 tabular-nums">
                    {{ $child->student_id_number }}
                    @if ($child->pivot->is_primary) <x-badge color="teal" class="ml-1 !px-2 !py-0.5 !text-[11px]">Primary</x-badge> @endif
                </span>
            </li>
        @empty
            <li class="px-4 py-2 text-neutral-400">No students linked.</li>
        @endforelse
    </ul>
@endif

<p class="{{ $group }}">Account</p>
<dl class="{{ $dl }}">
    <div class="flex justify-between gap-4 px-4 py-2"><dt class="{{ $dt }}">Created</dt><dd class="{{ $dd }}">{{ $u->created_at?->format('j M Y') ?? '—' }}</dd></div>
    <div class="flex justify-between gap-4 px-4 py-2"><dt class="{{ $dt }}">Last updated</dt><dd class="{{ $dd }}">{{ $u->updated_at?->diffForHumans() ?? '—' }}</dd></div>
</dl>
