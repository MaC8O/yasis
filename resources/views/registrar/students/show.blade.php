<x-app-layout :title="$student->name" :subtitle="$student->student_id_number" badge="Registrar" role="registrar">
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <x-card title="Profile">
            <div class="flex items-center gap-4 mb-4">
                <x-student-photo :student="$student" class="w-20 h-20" rounded="rounded-xl" text="text-xl" :alt="$student->name" />
                <div class="min-w-0">
                    <p class="font-bold text-lg">{{ $student->name }}</p>
                    <p class="text-sm text-neutral-500">{{ $student->student_id_number }}</p>
                </div>
            </div>
            {{-- C9: one photo, upload or replace (JPEG or PNG, checked by content), or remove. --}}
            <div class="flex flex-wrap items-center gap-3 mb-4" data-photo-actions>
                <form method="POST" action="{{ route('registrar.students.photo.update', $student) }}" enctype="multipart/form-data" class="flex flex-wrap items-center gap-2">
                    @csrf
                    <label for="photo-file" class="sr-only">Photo file</label>
                    <input id="photo-file" type="file" name="photo" accept=".jpg,.jpeg,.png,image/jpeg,image/png" required
                           class="text-sm file:mr-2 file:rounded-lg file:border-0 file:bg-neutral-900 file:text-white file:px-3 file:py-2 file:text-sm file:font-semibold max-w-full">
                    <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-4 py-2 text-sm min-h-[44px]" data-photo-upload>{{ $student->photo_path ? 'Replace photo' : 'Upload photo' }}</button>
                </form>
                @if ($student->photo_path)
                    <form method="POST" action="{{ route('registrar.students.photo.destroy', $student) }}"
                          data-confirm="Remove {{ $student->name }}'s photo?" onsubmit="return confirm(this.dataset.confirm);">
                        @csrf @method('DELETE')
                        <button type="submit" class="border border-neutral-300 text-neutral-700 font-semibold rounded-lg px-4 py-2 text-sm min-h-[44px]">Remove photo</button>
                    </form>
                @endif
                <p class="w-full text-xs text-neutral-500">JPG or PNG, up to 10 MB. Scaled to fit 600 × 600 pixels. Many at once: <a href="{{ route('registrar.student-photos.bulk') }}" class="underline">Student Photos</a>.</p>
                @error('photo')<p class="w-full text-sm text-danger" data-photo-error>{{ $message }}</p>@enderror
            </div>
            <dl class="text-sm space-y-2">
                <div class="flex justify-between"><dt class="text-neutral-500">Department</dt><dd class="font-semibold">{{ $student->department?->name }}</dd></div>
                <div class="flex justify-between"><dt class="text-neutral-500">Birth date</dt><dd>{{ $student->date_of_birth?->format('j M Y') ?? '—' }}</dd></div>
                <div class="flex justify-between"><dt class="text-neutral-500">Gender</dt><dd>{{ $student->gender ?? '—' }}</dd></div>
                @if ($student->name_my)<div class="flex justify-between"><dt class="text-neutral-500">Name (Myanmar)</dt><dd>{{ $student->name_my }}</dd></div>@endif
                <div class="flex justify-between"><dt class="text-neutral-500">Nationality</dt><dd>{{ $student->nationality ?? '—' }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-neutral-500">Last school</dt><dd class="text-right">{{ $student->last_school ?? '—' }}</dd></div>
                <div class="flex justify-between"><dt class="text-neutral-500">Admission number</dt><dd>{{ $student->admission_number ?? '—' }}</dd></div>
                <div class="flex justify-between"><dt class="text-neutral-500">Admission date</dt><dd>{{ $student->admission_date->format('j M Y') }}</dd></div>
                <div class="flex justify-between"><dt class="text-neutral-500">Status</dt><dd><x-badge :color="$student->enrollment_status === 'Enrolled' ? 'green' : 'pink'">{{ $student->enrollment_status }}</x-badge></dd></div>
            </dl>
            {{-- Private (online registration, section 7): the Registrar's pages only. --}}
            <dl class="text-sm space-y-2 mt-4 pt-4 border-t border-neutral-100" data-student-private>
                <p class="text-xs text-neutral-500">Private: seen by the Registrar and the Principal only.</p>
                <div class="flex justify-between"><dt class="text-neutral-500">Ethnicity</dt><dd>{{ $student->ethnicity ?? '—' }}</dd></div>
                <div class="flex justify-between"><dt class="text-neutral-500">Blood type</dt><dd>{{ $student->blood_type ?? '—' }}</dd></div>
                <div class="flex justify-between"><dt class="text-neutral-500">Religion</dt><dd>{{ $student->religious_background ?? '—' }}</dd></div>
                <div class="flex justify-between"><dt class="text-neutral-500">Denomination</dt><dd>{{ $student->denomination ?? '—' }}</dd></div>
                <div class="flex justify-between"><dt class="text-neutral-500">Church</dt><dd>{{ $student->church ?? '—' }}</dd></div>
                <div class="flex justify-between"><dt class="text-neutral-500">Baptism date</dt><dd>{{ $student->baptism_date?->format('j M Y') ?? '—' }}</dd></div>
                <div class="flex justify-between"><dt class="text-neutral-500">NRC</dt><dd>{{ $student->maskedNrc() ?? '—' }}</dd></div>
            </dl>
            <a href="{{ route('registrar.students.edit', $student) }}" class="inline-block mt-4 text-sm font-semibold text-brand hover:underline">Edit profile</a>
        </x-card>

        <x-card title="Guardians">
            @forelse ($student->guardians as $guardian)
                <div class="flex justify-between items-center py-2 border-b border-neutral-100 last:border-0 text-sm">
                    <div>
                        {{-- REG-3: the parent's own page is one tap away, and so is giving a sign-in. --}}
                        <p class="font-semibold"><a href="{{ route('registrar.guardians.show', $guardian) }}" class="text-brand hover:underline" data-guardian-link>{{ $guardian->displayName() }}</a></p>
                        @php
                            // Acceptance test 8: a parent who signs in with their own phone number has it listed once.
                            $loginPhone = $guardian->hasLogin() ? $guardian->user->login_phone : null;
                            $samePhone = $loginPhone && $guardian->phone
                                && \App\Support\PhoneNumber::normalize($loginPhone) === \App\Support\PhoneNumber::normalize($guardian->phone);
                            $signIn = ! $guardian->hasLogin() ? 'no sign-in' : ($samePhone ? $guardian->user->email : $guardian->user->loginLabel());
                            $phoneNotes = collect([$samePhone ? 'sign-in' : null, $guardian->viber === $guardian->phone ? 'Viber' : null])->filter()->implode(', ');
                        @endphp
                        <p class="text-neutral-500">{{ collect([$guardian->relationship, $guardian->occupation, $signIn, $guardian->phone ? $guardian->phone.($phoneNotes !== '' ? ' ('.$phoneNotes.')' : '') : null])->filter()->implode(' · ') }}
                            @unless ($guardian->hasLogin())
                                · <a href="{{ route('registrar.guardians.show', $guardian) }}#sign-in" class="font-semibold text-brand hover:underline" data-give-sign-in>Give a sign-in</a>
                            @endunless
                        </p>
                    </div>
                    @if ($guardian->pivot->is_primary)
                        <x-badge color="green">Primary</x-badge>
                    @endif
                </div>
            @empty
                <p class="text-sm text-neutral-400">No guardian linked yet.</p>
            @endforelse
            <a href="{{ route('registrar.guardians.index', ['student' => $student->id]) }}" class="inline-block mt-4 text-sm font-semibold text-brand hover:underline">Manage guardian links</a>
        </x-card>

        <x-card title="Portal login" subtitle="The student's own sign-in to view grades, attendance and schedule.">
            @if ($student->user)
                <p class="text-sm text-neutral-500 mb-3" data-student-login-label>Signs in with {{ $student->user->loginLabel() }}</p>
                <x-badge :color="match ($student->user->status) { 'Active' => 'green', 'Inactive' => 'pink', default => 'yellow' }">Portal {{ strtolower($student->user->status) }}</x-badge>
                @include('registrar.partials.account-status-actions', ['account' => $student->user])
            @else
                <p class="text-sm text-neutral-500 mb-3">No sign-in yet. The student signs in with their student ID, <span class="font-semibold">{{ $student->student_id_number }}</span>, and a temporary password shown to you once. They choose their own password the first time.</p>
                <form method="POST" action="{{ route('registrar.students.login.store', $student) }}" class="flex flex-col sm:flex-row gap-2" data-student-login-form>
                    @csrf
                    <label for="student-login-email" class="sr-only">Student e-mail (optional)</label>
                    <input id="student-login-email" type="email" name="email" value="{{ old('email') }}" placeholder="E-mail (optional)"
                           class="flex-1 rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2 text-sm">
                    <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-4 py-2 text-sm hover:bg-brand-dark transition-colors">Create sign-in and temporary password</button>
                </form>
                @error('email') <p class="mt-1 text-sm text-danger">{{ $message }}</p> @enderror
            @endif
        </x-card>

        <x-card title="Enrollment">
            @forelse ($student->enrollments as $enrollment)
                <div class="flex justify-between items-center py-2 border-b border-neutral-100 last:border-0 text-sm">
                    <span>{{ $enrollment->section?->name }}</span>
                    <x-badge :color="$enrollment->status === 'Left' ? 'neutral' : 'blue'">{{ $enrollment->status }}{{ isset($leftOn[$enrollment->id]) ? ' on '.\Illuminate\Support\Carbon::parse($leftOn[$enrollment->id])->format('j M Y') : '' }}</x-badge>
                </div>
            @empty
                <p class="text-sm text-neutral-400">Not enrolled in a section yet.</p>
            @endforelse
        </x-card>

        <x-card title="Student exit" subtitle="Transfer/drop or graduation processing.">
            @foreach ($pendingExitRequests as $exitRequest)
                <div role="status" class="mb-4 flex items-start gap-3 bg-warning-soft border border-warning-line text-warning text-sm rounded-xl px-4 py-3">
                    <x-icon name="alert" class="w-5 h-5 mt-0.5 shrink-0" />
                    <p><span class="font-semibold">Pending exit request</span> from an expulsion review, created {{ $exitRequest->created_at->format('j M Y') }}. {{ $exitRequest->reason }}
                        The student’s status has not been changed. Process it with Transfer / Drop below and tick the box there to confirm this exit is that request.</p>
                </div>
            @endforeach
            @if ($student->enrollment_status === 'Enrolled')
                <p class="mb-3 text-sm text-neutral-600">The next page asks for the last school day and shows what changes before you confirm.</p>
                <div class="flex flex-wrap gap-3 items-start">
                    <a href="{{ route('registrar.students.leave', [$student, 'transfer']) }}" class="inline-flex items-center min-h-[44px] bg-neutral-900 text-white font-semibold rounded-lg px-4 py-2.5 text-sm hover:bg-neutral-700 transition-colors">Transfer / Drop</a>
                    <a href="{{ route('registrar.students.leave', [$student, 'graduate']) }}" class="inline-flex items-center min-h-[44px] bg-brand text-white font-semibold rounded-lg px-4 py-2.5 text-sm hover:bg-brand-dark transition-colors">Mark Graduated</a>
                </div>
            @else
                <x-badge color="blue">Already {{ $student->enrollment_status }}</x-badge>
                @if ($batchGraduation)
                    <p class="mt-3 text-sm text-neutral-600" data-batch-graduation>Graduated by the promotion batch of {{ $batchGraduation->batch->fromSection->name }} on {{ $batchGraduation->batch->applied_at?->format('j M Y') }}. If that was a mistake, the Principal can undo it on Approvals until the next school year becomes active.</p>
                @endif
                @if ($leaving)
                    <p class="mt-3 text-sm" data-last-day>Last school day: <span class="font-semibold">{{ $leaving->last_day->format('j M Y') }}</span>. Recorded by {{ $leaving->recordedBy?->name ?? 'a former account' }} on {{ $leaving->created_at->format('j M Y') }}.</p>
                    @if ($returnChoices)
                        <details class="mt-3" data-enrol-again @if ($errors->hasAny(['first_day', 'section_id'])) open @endif>
                            <summary class="cursor-pointer inline-flex items-center min-h-[44px] text-sm font-semibold text-brand">Enrol again this school year</summary>
                            <form method="POST" action="{{ route('registrar.students.enrol-again', $student) }}" class="mt-2 space-y-3">
                                @csrf
                                <p class="text-sm text-neutral-600">For a student who really left and came back. The days away don't count in attendance. The certificate drafts made when they left are kept. The class's teachers get a notice.</p>
                                @if ($lockedWithout)
                                    <p class="text-sm text-warning font-semibold">{{ implode(' and ', $lockedWithout) }} {{ count($lockedWithout) === 1 ? 'was' : 'were' }} locked while the student was away. They stay without a position there.</p>
                                @endif
                                @if ($placesNotBack->isNotEmpty())
                                    <p class="text-sm text-warning font-semibold" data-not-given-back>Their place in {{ $placesNotBack->map(fn ($e) => $e->section->name.' for '.$e->section->academicYear?->year_label)->implode(' and ') }} isn't given back. Choose a class for that year with their promotion.</p>
                                @endif
                                <div>
                                    <label for="first_day" class="block text-sm font-semibold mb-1">First day back</label>
                                    <input id="first_day" type="date" name="first_day" required min="{{ $leaving->last_day->copy()->addDay()->toDateString() }}" max="{{ today()->toDateString() }}" value="{{ old('first_day', today()->toDateString()) }}" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm min-h-[44px]">
                                    @error('first_day')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label for="return_section" class="block text-sm font-semibold mb-1">Class</label>
                                    <select id="return_section" name="section_id" required class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm min-h-[44px]">
                                        @foreach ($returnChoices['sections'] as $section)
                                            <option value="{{ $section->id }}" @selected((int) old('section_id', $returnChoices['place']->section_id) === $section->id)>{{ $section->name }}</option>
                                        @endforeach
                                    </select>
                                    @if ($returnChoices['recorded'])<p class="mt-1 text-xs text-neutral-500" data-only-their-class>They have {{ $returnChoices['recorded'] }} in {{ $returnChoices['place']->section->name }}, so they can only come back to that class.</p>@endif
                                    @error('section_id')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
                                </div>
                                <button type="submit" class="bg-neutral-900 text-white font-semibold rounded-lg px-4 py-2.5 text-sm min-h-[44px] hover:bg-neutral-700">Enrol again</button>
                            </form>
                        </details>
                    @elseif ($graduatedProblem)
                        <p class="mt-3 text-sm text-neutral-600" data-graduated-no-return>{{ $graduatedProblem }}</p>
                    @endif
                    <details class="mt-3" data-undo-leaving @if ($errors->has('undo_reason')) open @endif>
                        <summary class="cursor-pointer inline-flex items-center min-h-[44px] text-sm font-semibold text-brand">Undo leaving</summary>
                        <form method="POST" action="{{ route('registrar.students.undo-leaving', $student) }}" class="mt-2 space-y-3">
                            @csrf
                            <p class="text-sm text-neutral-600">Only for a mistake. The student is Enrolled again in the same class, their attendance after that day counts again, and the drafts made when they left are removed if they weren't sent for approval yet.</p>
                            @if ($leavingDocuments->contains(fn ($d) => $d->generated_at || $d->status === 'Printed'))
                                <p class="text-sm text-warning font-semibold">A document from this leaving was already printed, so the documents will be kept. Ask for the printed copy back.</p>
                            @endif
                            @if ($lockedWithout)
                                <p class="text-sm text-warning font-semibold" data-locked-without>{{ implode(' and ', $lockedWithout) }} {{ count($lockedWithout) === 1 ? 'was' : 'were' }} locked while the student was marked as left. They stay without a position there{{ $canCountAgain ? ', unless the Principal asks to count them again with a reopen' : '' }}.</p>
                            @endif
                            @if ($placesNotBack->isNotEmpty())
                                <p class="text-sm text-warning font-semibold" data-not-given-back>Their place in {{ $placesNotBack->map(fn ($e) => $e->section->name.' for '.$e->section->academicYear?->year_label)->implode(' and ') }} isn't given back. Choose a class for that year with their promotion.</p>
                            @endif
                            <div>
                                <label for="undo_reason" class="block text-sm font-semibold mb-1">Reason</label>
                                <input id="undo_reason" type="text" name="undo_reason" required maxlength="255" value="{{ old('undo_reason') }}" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm min-h-[44px]">
                                @error('undo_reason')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
                            </div>
                            <button type="submit" class="bg-neutral-900 text-white font-semibold rounded-lg px-4 py-2.5 text-sm min-h-[44px] hover:bg-neutral-700">Undo leaving</button>
                        </form>
                    </details>
                @elseif ($noLastDay)
                    <form method="POST" action="{{ route('registrar.students.last-day', $student) }}" class="mt-3 space-y-3" data-add-last-day>
                        @csrf
                        <p class="text-sm text-neutral-600">No last school day is recorded. Add it, so attendance after that day doesn't count and the student moves to Left in their class. Terms already locked don't change.</p>
                        <div>
                            <label for="last_day" class="block text-sm font-semibold mb-1">Last school day</label>
                            <input id="last_day" type="date" name="last_day" required max="{{ today()->toDateString() }}" value="{{ old('last_day') }}" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm min-h-[44px]">
                            @error('last_day')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
                        </div>
                        <button type="submit" class="bg-neutral-900 text-white font-semibold rounded-lg px-4 py-2.5 text-sm min-h-[44px] hover:bg-neutral-700">Save last school day</button>
                    </form>
                @endif
            @endif
            @foreach ($timesAway as $away)
                <p class="mt-3 text-sm text-neutral-600" data-time-away>Away after {{ $away->last_day->format('j M Y') }}, back on {{ $away->return_date->format('j M Y') }}.</p>
            @endforeach
        </x-card>
    </div>

    <x-card title="Document requests" subtitle="Transcripts and certificates for this student.">
        <table class="w-full text-sm">
            <thead>
                <tr class="text-left text-neutral-500 border-b border-neutral-200">
                    <th class="py-2 font-semibold">Type</th>
                    <th class="py-2 font-semibold">Status</th>
                    <th class="py-2 font-semibold">Requested</th>
                    <th class="py-2 font-semibold"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($student->documentRequests as $doc)
                    <tr class="border-b border-neutral-100 last:border-0">
                        <td class="py-2.5">{{ $doc->type }}</td>
                        <td class="py-2.5"><x-badge color="yellow">{{ $doc->statusLabel() }}</x-badge></td>
                        <td class="py-2.5 text-neutral-500">{{ $doc->created_at->format('j M Y') }}</td>
                        <td class="py-2.5 text-right"><a href="{{ route('registrar.documents.index') }}" class="text-xs font-semibold text-brand hover:underline">Manage</a></td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="py-4 text-neutral-400">No documents requested yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </x-card>
</x-app-layout>
