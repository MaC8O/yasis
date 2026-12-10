<x-app-layout :title="$guardian->displayName()" subtitle="Guardian profile, linked children, and portal access." badge="Registrar" role="registrar">
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <x-card title="Guardian profile">
            <div class="flex items-center gap-3 mb-4">
                <span class="w-12 h-12 rounded-full bg-gold text-neutral-900 font-bold flex items-center justify-center">
                    {{ mb_strtoupper(mb_substr($guardian->displayName(), 0, 1)) }}
                </span>
                <div>
                    <p class="font-bold">{{ $guardian->displayName() }}</p>
                    <p class="text-sm text-neutral-500">G-{{ $guardian->id }} · {{ $guardian->user?->email ?? 'No e-mail' }} · {{ $guardian->phone ?? 'No phone' }}{{ $guardian->viber ? ' · Viber '.$guardian->viber : '' }}</p>
                    @if ($guardian->contact_email || $guardian->other_phones)
                        <p class="text-sm text-neutral-500">{{ collect([$guardian->contact_email ? 'Contact e-mail '.$guardian->contact_email : null, $guardian->other_phones ? 'Other phones '.$guardian->other_phones : null])->filter()->implode(' · ') }}</p>
                    @endif
                </div>
            </div>
            @if ($guardian->contact_to_check)
                {{-- C8: the student list doesn't say which parent a phone number or the e-mail belongs to. --}}
                <p class="mb-3 rounded-lg bg-tint-yellow text-tint-yellow-ink px-3 py-2 text-sm" data-contact-to-check>
                    <span class="font-semibold">Check which parent:</span> this phone number{{ $guardian->contact_email ? ' and e-mail' : '' }} came from the school's student list, which doesn't say whose number is whose. Ask the family, correct it below, and tick "Checked".
                </p>
            @endif
            @if ($guardian->hasLogin())
                <x-badge :color="match ($guardian->user->status) { 'Active' => 'green', 'Inactive' => 'pink', default => 'yellow' }">Portal {{ strtolower($guardian->user->status) }}</x-badge>

                @include('registrar.partials.account-status-actions', ['account' => $guardian->user])
            @else
                <x-badge color="neutral" data-no-login>No login yet</x-badge>
            @endif

            {{-- R3: sign-in by phone or e-mail. A number is the login of one account only. --}}
            <div id="sign-in" class="mt-5 pt-5 border-t border-neutral-100 scroll-mt-6" data-guardian-signin>
                <h3 class="font-bold text-sm">Sign-in</h3>
                @if (session('phone_holder'))
                    <p class="text-sm text-warning mt-1" data-phone-holder>That number belongs to {{ session('phone_holder.name') }}@if (session('phone_holder.url')): <a href="{{ session('phone_holder.url') }}" class="font-semibold underline">open their page</a>@endif.</p>
                @endif
                @if ($guardian->hasLogin())
                    <p class="text-sm text-neutral-600 mt-1">Signs in with {{ $guardian->user->loginLabel() }}.</p>
                    <form method="POST" action="{{ route('registrar.guardians.login.phone', $guardian) }}" class="mt-2 flex flex-wrap gap-2 items-end" data-phone-login-form>
                        @csrf @method('PUT')
                        <div class="flex-1 min-w-[12rem]">
                            <label for="login_phone" class="block text-xs font-semibold mb-1 text-neutral-500 uppercase">Phone login</label>
                            <input id="login_phone" name="login_phone" value="{{ old('login_phone', $guardian->user->login_phone) }}" inputmode="tel" placeholder="09 400 111 222" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2 text-sm">
                        </div>
                        <button type="submit" class="rounded-lg border border-neutral-300 bg-white px-4 py-2 text-sm font-semibold min-h-[40px]">Save phone login</button>
                    </form>
                    <p class="text-xs text-neutral-500 mt-1">Leave it empty to remove the phone login (only when they have an e-mail).</p>
                    @error('login_phone')<p class="text-sm text-danger mt-1">{{ $message }}</p>@enderror
                @else
                    <p class="text-sm text-neutral-600 mt-1">Added without a login. Give one with a phone number (or an e-mail); a reset code is shown on the next page to read out to them.</p>
                    <form method="POST" action="{{ route('registrar.guardians.login.enable', $guardian) }}" class="mt-2 grid grid-cols-1 sm:grid-cols-2 gap-2" data-enable-login-form>
                        @csrf
                        <div>
                            <label for="login_phone" class="block text-xs font-semibold mb-1 text-neutral-500 uppercase">Phone number</label>
                            <input id="login_phone" name="login_phone" value="{{ old('login_phone', $guardian->phone) }}" inputmode="tel" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2 text-sm">
                        </div>
                        <div>
                            <label for="login_email" class="block text-xs font-semibold mb-1 text-neutral-500 uppercase">E-mail (optional)</label>
                            <input id="login_email" type="email" name="login_email" value="{{ old('login_email') }}" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2 text-sm">
                        </div>
                        <div class="sm:col-span-2">
                            <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-4 py-2 text-sm min-h-[40px]">Give a login and issue a reset code</button>
                        </div>
                    </form>
                    @error('login_phone')<p class="text-sm text-danger mt-1">{{ $message }}</p>@enderror
                    @error('login_email')<p class="text-sm text-danger mt-1">{{ $message }}</p>@enderror
                @endif
            </div>

            <form method="POST" action="{{ route('registrar.guardians.update', $guardian) }}" class="mt-5 pt-5 border-t border-neutral-100 grid grid-cols-1 sm:grid-cols-2 gap-3">
                @csrf @method('PUT')
                <div>
                    <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-xs font-semibold mb-1 text-neutral-500 uppercase">Name</label>
                    <input id="{{ $__fid }}" type="text" name="name" value="{{ old('name', $guardian->displayName()) }}" required class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2 text-sm">
                </div>
                @if ($guardian->hasLogin())
                <div>
                    <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-xs font-semibold mb-1 text-neutral-500 uppercase">Email</label>
                    <input id="{{ $__fid }}" type="email" name="email" value="{{ old('email', $guardian->user->email) }}" @required(! $guardian->user->login_phone) class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2 text-sm">
                </div>
                @endif
                <div>
                    <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-xs font-semibold mb-1 text-neutral-500 uppercase">Phone</label>
                    <input id="{{ $__fid }}" type="text" name="phone" value="{{ old('phone', $guardian->phone) }}" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2 text-sm">
                </div>
                <div>
                    <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-xs font-semibold mb-1 text-neutral-500 uppercase">Relationship</label>
                    <input id="{{ $__fid }}" type="text" name="relationship" value="{{ old('relationship', $guardian->relationship) }}" placeholder="Mother / Father / …" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2 text-sm">
                </div>
                <div>
                    <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-xs font-semibold mb-1 text-neutral-500 uppercase">Occupation</label>
                    <input id="{{ $__fid }}" type="text" name="occupation" value="{{ old('occupation', $guardian->occupation) }}" maxlength="100" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2 text-sm">
                </div>
                <div>
                    <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-xs font-semibold mb-1 text-neutral-500 uppercase">Viber</label>
                    <input id="{{ $__fid }}" type="text" name="viber" value="{{ old('viber', $guardian->viber) }}" maxlength="30" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2 text-sm">
                </div>
                <div>
                    <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-xs font-semibold mb-1 text-neutral-500 uppercase">Contact e-mail (not a sign-in)</label>
                    <input id="{{ $__fid }}" type="email" name="contact_email" value="{{ old('contact_email', $guardian->contact_email) }}" maxlength="255" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2 text-sm">
                </div>
                <div>
                    <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-xs font-semibold mb-1 text-neutral-500 uppercase">Other phones</label>
                    <input id="{{ $__fid }}" type="text" name="other_phones" value="{{ old('other_phones', $guardian->other_phones) }}" maxlength="255" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2 text-sm">
                </div>
                <div class="sm:col-span-2">
                    <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-xs font-semibold mb-1 text-neutral-500 uppercase">Address</label>
                    <textarea id="{{ $__fid }}" name="address" rows="2" maxlength="500" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2 text-sm">{{ old('address', $guardian->address) }}</textarea>
                </div>
                @if ($guardian->contact_to_check)
                    <label class="sm:col-span-2 flex items-center gap-2 text-sm">
                        <input type="checkbox" name="contact_checked" value="1" class="rounded border-neutral-300" data-contact-checked>
                        Checked: these contact details belong to this parent
                    </label>
                @endif
                <div class="sm:col-span-2">
                    <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-4 py-2 text-sm hover:bg-brand-dark transition-colors">Save contact</button>
                </div>
            </form>
        </x-card>

        <x-card title="Link another student">
            <form method="POST" action="{{ route('registrar.guardians.link', $guardian) }}" class="flex gap-3 items-end">
                @csrf
                <div class="flex-1">
                    <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Student ID</label>
                    <input id="{{ $__fid }}" type="text" name="student_id_number" required placeholder="YAS-2026-0001"
                        class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                </div>
                <label class="flex items-center gap-1.5 text-sm font-semibold mb-2.5">
                    <input type="checkbox" name="is_primary" value="1"> Primary
                </label>
                <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-4 py-2.5 text-sm hover:bg-brand-dark transition-colors">Link</button>
            </form>
        </x-card>
    </div>

    <x-card title="Linked children">
        <table class="w-full text-sm">
            <thead>
                <tr class="text-left text-neutral-500 border-b border-neutral-200">
                    <th class="py-2 font-semibold">Student</th>
                    <th class="py-2 font-semibold">Department</th>
                    <th class="py-2 font-semibold">Relationship</th>
                    <th class="py-2 font-semibold"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($guardian->students as $student)
                    <tr class="border-b border-neutral-100 last:border-0">
                        <td class="py-2.5">{{ $student->name }}</td>
                        <td class="py-2.5 text-neutral-500">{{ $student->department?->name }}</td>
                        <td class="py-2.5">
                            @if ($student->pivot->is_primary)
                                <x-badge color="green">Primary</x-badge>
                            @else
                                {{ $guardian->relationship ?? '—' }}
                            @endif
                        </td>
                        <td class="py-2.5 text-right space-x-3 whitespace-nowrap">
                            @unless ($student->pivot->is_primary)
                                <form method="POST" action="{{ route('registrar.guardians.set-primary', [$guardian, $student]) }}" class="inline">
                                    @csrf
                                    <button type="submit" class="text-xs font-semibold text-warning hover:underline">Make primary</button>
                                </form>
                            @endunless
                            <form method="POST" action="{{ route('registrar.guardians.unlink', [$guardian, $student]) }}" class="inline"
                                  onsubmit="return confirm('Unlink {{ $student->name }} from this guardian?');">
                                @csrf @method('DELETE')
                                <button type="submit" class="text-xs font-semibold text-danger hover:underline">Unlink</button>
                            </form>
                            <a href="{{ route('registrar.students.show', $student) }}" class="text-xs font-semibold text-brand hover:underline">View</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="py-4 text-neutral-400">No children linked yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </x-card>

    <a href="{{ route('registrar.guardians.index') }}" class="inline-block text-sm font-semibold text-neutral-500 hover:underline">Back to guardians</a>
</x-app-layout>
