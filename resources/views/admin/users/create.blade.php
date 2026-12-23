<x-app-layout title="Add User" subtitle="Create a login account and assign a role." badge="Admin" role="admin">
    <x-card>
        <form method="POST" action="{{ route('admin.users.store') }}" class="space-y-5" x-data="{ role: @js(old('role', 'admin')) }">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Full name</label>
                    <input id="{{ $__fid }}" type="text" name="name" value="{{ old('name') }}" required
                        class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                    <x-field-errors :messages="$errors->get('name')" />
                </div>
                <div>
                    <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Email</label>
                    <input id="{{ $__fid }}" type="email" name="email" value="{{ old('email') }}" required
                        class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                    <x-field-errors :messages="$errors->get('email')" />
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
                <div>
                    <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Date of birth</label>
                    <input id="{{ $__fid }}" type="date" name="date_of_birth" value="{{ old('date_of_birth') }}"
                        class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                    <x-field-errors :messages="$errors->get('date_of_birth')" />
                </div>
                <div>
                    <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Gender</label>
                    <select id="{{ $__fid }}" name="gender" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                        <option value="">—</option>
                        <option value="Male" @selected(old('gender') === 'Male')>Male</option>
                        <option value="Female" @selected(old('gender') === 'Female')>Female</option>
                    </select>
                    <x-field-errors :messages="$errors->get('gender')" />
                </div>
                <div>
                    <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Phone</label>
                    <input id="{{ $__fid }}" type="text" name="phone" value="{{ old('phone') }}" placeholder="+95 9…"
                        class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                    <x-field-errors :messages="$errors->get('phone')" />
                </div>
                <div>
                    <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Address</label>
                    <input id="{{ $__fid }}" type="text" name="address" value="{{ old('address') }}" placeholder="Township, City"
                        class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                    <x-field-errors :messages="$errors->get('address')" />
                </div>
            </div>

            <div>
                <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Role</label>
                <select id="{{ $__fid }}" name="role" x-model="role" required class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                    @foreach ($roles as $r)
                        <option value="{{ $r }}" @selected(old('role') === $r)>{{ \App\Support\RoleName::label($r) }}</option>
                    @endforeach
                </select>
                    <x-field-errors :messages="$errors->get('role')" />
            </div>

            <div x-show="['admin','principal','vp_academic','registrar','teacher','treasurer','hr_office'].includes(role)" class="grid grid-cols-1 sm:grid-cols-3 gap-4 border-t border-neutral-100 pt-4">
                <div>
                    <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Staff ID number</label>
                    <input id="{{ $__fid }}" type="text" name="staff_id_number" value="{{ old('staff_id_number') }}"
                        class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                    <x-field-errors :messages="$errors->get('staff_id_number')" />
                </div>
                <div>
                    <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Department (optional)</label>
                    <select id="{{ $__fid }}" name="department_id" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                        <option value="">—</option>
                        @foreach ($departments as $department)
                            <option value="{{ $department->id }}" @selected((string) old('department_id') === (string) $department->id)>{{ $department->name }}</option>
                        @endforeach
                    </select>
                    <x-field-errors :messages="$errors->get('department_id')" />
                </div>
                <div>
                    <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Joined date</label>
                    <input id="{{ $__fid }}" type="date" name="joined_date" value="{{ old('joined_date') }}"
                        class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                    <x-field-errors :messages="$errors->get('joined_date')" />
                </div>
            </div>

            <div class="border-t border-neutral-100 pt-4" x-data="{ mode: @js(old('activation') === 'password' ? 'password' : 'invite'), password: '' }">
                <label class="block text-sm font-semibold mb-2">Account activation</label>
                <div class="flex flex-wrap gap-2 mb-3">
                    <label class="cursor-pointer">
                        <input type="radio" name="activation" value="invite" x-model="mode" class="peer sr-only">
                        <span class="inline-block px-3 py-1.5 rounded-lg text-xs font-semibold border border-neutral-200 text-neutral-600 peer-checked:bg-brand peer-checked:text-white peer-checked:border-brand">Send setup email (pending until they choose a password)</span>
                    </label>
                    <label class="cursor-pointer">
                        <input type="radio" name="activation" value="password" x-model="mode" class="peer sr-only">
                        <span class="inline-block px-3 py-1.5 rounded-lg text-xs font-semibold border border-neutral-200 text-neutral-600 peer-checked:bg-brand peer-checked:text-white peer-checked:border-brand">Set a password now (active immediately)</span>
                    </label>
                </div>
                <div x-show="mode === 'password'" x-cloak class="grid grid-cols-1 sm:grid-cols-3 gap-4 items-end">
                    <div>
                        <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Password</label>
                        <input id="{{ $__fid }}" type="text" name="password" x-model="password" :required="mode === 'password'" minlength="8"
                            :disabled="mode !== 'password'"
                            class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm font-mono">
                    </div>
                    <div>
                        <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Confirm password</label>
                        <input id="{{ $__fid }}" type="text" name="password_confirmation" :required="mode === 'password'" minlength="8"
                            :disabled="mode !== 'password'"
                            class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm font-mono">
                    </div>
                    <button type="button"
                        @click="password = Array.from(crypto.getRandomValues(new Uint8Array(12))).map(b => 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789!@#$%'[b % 60]).join(''); $el.closest('form').querySelector('[name=password_confirmation]').value = password"
                        class="text-sm font-semibold text-neutral-600 hover:underline justify-self-start pb-2.5">Generate strong password</button>
                </div>
                <p class="text-xs text-neutral-500 mt-2" x-show="mode === 'invite'">The account is created as <span class="font-semibold">Pending</span> and becomes Active when the person completes the emailed setup link.</p>
                <p class="text-xs text-neutral-500 mt-2" x-show="mode === 'password'" x-cloak>Hand the password over in person — it is never emailed.</p>
            </div>

            <p class="text-xs text-neutral-500" data-family-note>
                Staff accounts only. A student or parent gets a sign-in from their record:
                <a href="{{ route('admin.users.family') }}" class="font-semibold text-brand hover:underline">Student and parent sign-ins</a>.
            </p>

            <div class="flex gap-3">
                <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm hover:bg-brand-dark transition-colors">Create user</button>
                <a href="{{ route('admin.users.index') }}" class="text-sm font-semibold text-neutral-500 self-center">Cancel</a>
            </div>
        </form>
    </x-card>
</x-app-layout>
