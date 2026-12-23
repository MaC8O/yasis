{{--
    Admin → Users → Student and parent sign-ins. A student or guardian account always belongs to a
    record: find the record, then give the sign-in with the Registrar's own actions.
--}}
<x-app-layout title="Student and parent sign-ins" subtitle="Give a student or a parent a sign-in from their record." badge="Admin" role="admin">
    <div class="space-y-6">
        @if ($unlinked->isNotEmpty())
            <x-card title="Accounts without a record" subtitle="Student or guardian accounts made before every sign-in had to belong to a record. Link each to its record, or deactivate it. Nothing is changed automatically." data-unlinked>
                <ul class="divide-y divide-neutral-100">
                    @foreach ($unlinked as $account)
                        @php $isStudent = $account->hasRole('student'); @endphp
                        <li class="py-3 flex flex-col lg:flex-row lg:items-end gap-3" data-unlinked-account="{{ $account->id }}">
                            <div class="min-w-0 flex-1">
                                <p class="font-semibold text-ink break-words">{{ $account->name }}</p>
                                <p class="text-sm text-neutral-500 break-words">{{ $isStudent ? 'Student' : 'Guardian' }} account · {{ $account->loginLabel() }} · {{ $account->status }}</p>
                            </div>
                            <form method="POST" action="{{ route('admin.users.family.link', $account) }}" class="flex flex-wrap items-end gap-2">
                                @csrf
                                <div>
                                    <label for="record-{{ $account->id }}" class="block text-xs font-semibold mb-1 text-neutral-500 uppercase">{{ $isStudent ? 'Student ID' : 'Guardian number' }}</label>
                                    <input id="record-{{ $account->id }}" name="record" required placeholder="{{ $isStudent ? 'A050' : 'G-12' }}" class="w-36 rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2 text-sm">
                                </div>
                                <button type="submit" class="rounded-lg border border-neutral-300 bg-white px-4 py-2 text-sm font-semibold min-h-[40px]">Link to the record</button>
                            </form>
                            @if ($account->status !== 'Inactive')
                                <form method="POST" action="{{ route('admin.users.deactivate', $account) }}">
                                    @csrf
                                    <button type="submit" class="text-sm font-semibold text-danger hover:underline min-h-[40px]">Deactivate</button>
                                </form>
                            @endif
                        </li>
                    @endforeach
                </ul>
                @error('record')<p class="mt-2 text-sm text-danger" data-record-error>{{ $message }}</p>@enderror
            </x-card>
        @endif

        <x-card title="Find the student or parent">
            <form method="GET" class="flex flex-col sm:flex-row gap-3 sm:items-end">
                <div class="flex-1">
                    <label for="q" class="block text-sm font-semibold mb-1">Name, student ID or phone</label>
                    <input id="q" type="search" name="q" value="{{ $q }}" minlength="2" required class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                </div>
                <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm min-h-[44px] hover:bg-brand-dark">Search</button>
            </form>
            @if ($errors->hasAny(['login_phone', 'login_email', 'email']))
                <p class="mt-3 text-sm text-danger" data-sign-in-error>{{ $errors->first('login_phone') ?: ($errors->first('login_email') ?: $errors->first('email')) }}</p>
            @endif
            <p class="mt-3 text-sm text-neutral-500">Staff accounts are made with <a href="{{ route('admin.users.create') }}" class="font-semibold text-brand hover:underline">Add User</a>. A student or parent gets a sign-in only from their record.</p>
        </x-card>

        @if ($q !== '')
            @if ($students->isEmpty() && $guardians->isEmpty())
                <x-card data-no-record>
                    <p class="text-sm text-neutral-700 font-semibold">No student or parent record matches "{{ $q }}".</p>
                    <p class="text-sm text-neutral-600 mt-1">Ask the Registrar to register the student first. Parents are added to a student's record by the Registrar too.</p>
                </x-card>
            @endif

            @if ($students->isNotEmpty())
                <x-card title="Students">
                    <ul class="divide-y divide-neutral-100">
                        @foreach ($students as $student)
                            <li class="py-3 flex flex-col sm:flex-row sm:items-end gap-3" data-student-result="{{ $student->id }}">
                                <div class="min-w-0 flex-1">
                                    <p class="font-semibold text-ink break-words">{{ $student->name }}</p>
                                    <p class="text-sm text-neutral-500">{{ $student->student_id_number }} · {{ $student->enrollment_status }}</p>
                                    <a href="{{ route('admin.users.student', $student->id) }}" class="tap text-sm font-semibold text-brand hover:underline" data-student-overview>Student overview</a>
                                </div>
                                @if ($student->user)
                                    <p class="text-sm text-neutral-600">Has a sign-in ({{ $student->user->status }}). <a href="{{ route('admin.users.index', ['selected' => $student->user->id]) }}" class="font-semibold text-brand hover:underline">Open the account</a></p>
                                @else
                                    <form method="POST" action="{{ route('admin.users.family.student', $student) }}" class="flex flex-wrap items-end gap-2">
                                        @csrf
                                        <div>
                                            <label for="email-{{ $student->id }}" class="block text-xs font-semibold mb-1 text-neutral-500 uppercase">E-mail (optional)</label>
                                            <input id="email-{{ $student->id }}" type="email" name="email" class="w-56 max-w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2 text-sm">
                                        </div>
                                        <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-4 py-2 text-sm min-h-[40px] hover:bg-brand-dark" data-create-student-sign-in>Create sign-in</button>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    <p class="mt-3 text-xs text-neutral-500">The student signs in with their student ID and a temporary password shown once, and chooses their own password the first time.</p>
                </x-card>
            @endif

            @if ($guardians->isNotEmpty())
                <x-card title="Parents and guardians">
                    <ul class="divide-y divide-neutral-100">
                        @foreach ($guardians as $guardian)
                            <li class="py-3 flex flex-col sm:flex-row sm:items-end gap-3" data-guardian-result="{{ $guardian->id }}">
                                <div class="min-w-0 flex-1">
                                    <p class="font-semibold text-ink break-words">{{ $guardian->displayName() }} <span class="text-neutral-400 font-normal">G-{{ $guardian->id }}</span></p>
                                    <p class="text-sm text-neutral-500 break-words">{{ collect([$guardian->relationship, $guardian->phone, $guardian->students->pluck('name')->implode(', ')])->filter()->implode(' · ') }}</p>
                                </div>
                                @if ($guardian->user)
                                    <p class="text-sm text-neutral-600">Has a sign-in ({{ $guardian->user->status }}). <a href="{{ route('admin.users.index', ['selected' => $guardian->user->id]) }}" class="font-semibold text-brand hover:underline">Open the account</a></p>
                                @else
                                    <form method="POST" action="{{ route('admin.users.family.guardian', $guardian) }}" class="flex flex-wrap items-end gap-2">
                                        @csrf
                                        <div>
                                            <label for="phone-{{ $guardian->id }}" class="block text-xs font-semibold mb-1 text-neutral-500 uppercase">Phone login</label>
                                            <input id="phone-{{ $guardian->id }}" name="login_phone" value="{{ $guardian->phone }}" inputmode="tel" class="w-40 rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2 text-sm">
                                        </div>
                                        <div>
                                            <label for="gemail-{{ $guardian->id }}" class="block text-xs font-semibold mb-1 text-neutral-500 uppercase">Or e-mail</label>
                                            <input id="gemail-{{ $guardian->id }}" type="email" name="login_email" class="w-48 max-w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2 text-sm">
                                        </div>
                                        <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-4 py-2 text-sm min-h-[40px] hover:bg-brand-dark" data-create-guardian-sign-in>Give a login</button>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    <p class="mt-3 text-xs text-neutral-500">A reset code is shown on the next page to read out to them; they choose their password with it.</p>
                </x-card>
            @endif
        @endif
    </div>
</x-app-layout>
