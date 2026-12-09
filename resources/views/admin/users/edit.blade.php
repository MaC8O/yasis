<x-app-layout title="Edit User" :subtitle="$editUser->email" badge="Admin" role="admin">
    <x-card title="Profile photo">
        <div class="flex items-center gap-6" x-data="{ preview: null }">
            <div class="relative shrink-0">
                <template x-if="preview">
                    <img :src="preview" alt="Preview" class="w-24 h-24 rounded-full object-cover border-2 border-dashed border-brand">
                </template>
                <template x-if="!preview">
                    <div>
                        @if ($avatar = $editUser->avatarUrl())
                            <img src="{{ $avatar }}" alt="{{ $editUser->name }}"
                                class="w-24 h-24 rounded-full object-cover border border-neutral-200">
                        @else
                            <div class="w-24 h-24 rounded-full bg-gold text-neutral-900 font-bold text-2xl flex items-center justify-center">
                                {{ collect(explode(' ', $editUser->name))->map(fn ($w) => mb_substr($w, 0, 1))->take(2)->implode('') }}
                            </div>
                        @endif
                    </div>
                </template>
            </div>
            <div class="space-y-3">
                @error('photo')
                    <p class="text-sm text-danger" data-photo-error>{{ $message }}</p>
                @enderror
                @if ($editUser->isStudentAccount())
                    {{-- C9: a student account shows the student's private photo; no upload here. --}}
                    <p class="text-sm text-neutral-600 max-w-prose" data-student-account-photo>
                        A student account shows the student's photo, which is kept private. The Registrar adds or changes it on the student's page.
                    </p>
                @else
                <form method="POST" action="{{ route('admin.users.photo.upload', $editUser) }}" enctype="multipart/form-data" class="flex flex-wrap gap-3 items-center">
                    @csrf
                    <label class="cursor-pointer border border-neutral-300 rounded-lg px-4 py-2 text-sm font-semibold text-neutral-700 hover:bg-neutral-50">
                        Choose photo…
                        <input type="file" name="photo" required accept=".jpg,.jpeg,.png,.webp" class="sr-only"
                               @change="preview = $event.target.files[0] ? URL.createObjectURL($event.target.files[0]) : null">
                    </label>
                    <span class="text-xs text-neutral-500" x-show="preview" x-cloak>Preview shown — click Upload to save.</span>
                    <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-4 py-2 text-sm hover:bg-brand-dark transition-colors" :disabled="!preview" :class="{ 'opacity-50': !preview }">Upload</button>
                </form>
                <p class="text-xs text-neutral-500">JPG, PNG, or WebP · up to 10 MB. Photos are straightened, center-cropped to a square, and resized automatically.</p>
                @endif
                @if ($editUser->photo_path)
                    <form method="POST" action="{{ route('admin.users.photo.delete', $editUser) }}">
                        @csrf @method('DELETE')
                        <button type="submit" class="text-sm font-semibold text-danger hover:underline">{{ $editUser->isStudentAccount() ? 'Remove old account photo' : 'Remove photo' }}</button>
                    </form>
                @endif
            </div>
        </div>
    </x-card>

    <x-card>
        <form method="POST" action="{{ route('admin.users.update', $editUser) }}" class="space-y-5">
            @csrf
            @method('PUT')
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Full name</label>
                    <input id="{{ $__fid }}" type="text" name="name" value="{{ old('name', $editUser->name) }}" required
                        class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                </div>
                <div>
                    <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Email</label>
                    <input id="{{ $__fid }}" type="email" name="email" value="{{ old('email', $editUser->email) }}" @required(! $editUser->login_phone)
                        class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
                <div>
                    <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Date of birth</label>
                    <input id="{{ $__fid }}" type="date" name="date_of_birth" value="{{ old('date_of_birth', $editUser->date_of_birth?->toDateString()) }}"
                        class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                </div>
                <div>
                    <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Gender</label>
                    <select id="{{ $__fid }}" name="gender" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                        <option value="">—</option>
                        <option value="Male" @selected(old('gender', $editUser->gender) === 'Male')>Male</option>
                        <option value="Female" @selected(old('gender', $editUser->gender) === 'Female')>Female</option>
                    </select>
                </div>
                <div>
                    <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Phone</label>
                    <input id="{{ $__fid }}" type="text" name="phone" value="{{ old('phone', $editUser->phone) }}"
                        class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                </div>
                <div>
                    <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Address</label>
                    <input id="{{ $__fid }}" type="text" name="address" value="{{ old('address', $editUser->address) }}"
                        class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                </div>
            </div>

            <div>
                <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Role</label>
                <select id="{{ $__fid }}" name="role" required class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                    @foreach ($roles as $r)
                        <option value="{{ $r }}" @selected(old('role', $editUser->roles->first()?->name) === $r)>{{ ucwords(str_replace('_', ' ', $r)) }}</option>
                    @endforeach
                </select>
            </div>

            @if ($editUser->staffProfile)
                <div class="border-t border-neutral-100 pt-4 text-sm text-neutral-500">
                    Staff ID: <span class="font-semibold text-neutral-800">{{ $editUser->staffProfile->staff_id_number }}</span>
                    · Employment status: <span class="font-semibold text-neutral-800">{{ $editUser->staffProfile->status }}</span>
                </div>
            @endif

            <div class="flex gap-3">
                <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm hover:bg-brand-dark transition-colors">Save changes</button>
                <a href="{{ route('admin.users.index') }}" class="text-sm font-semibold text-neutral-500 self-center">Cancel</a>
            </div>
        </form>
    </x-card>

    {{-- A Pending account is brought in with Activate (temporary password, forced change at first
         sign-in); a password set here would leave it Pending. The server refuses it too. --}}
    @if ($editUser->status === 'Pending')
    <x-card title="Set a new password">
        <p class="text-sm text-neutral-600">{{ $editUser->name }} hasn't finished setting up their account, so a password can't be set here. Use <span class="font-semibold">Activate</span> in the user list to give them a temporary password, or <span class="font-semibold">Resend invite</span> to e-mail the setup link again.</p>
    </x-card>
    @else
    <x-card title="Set a new password" subtitle="Directly sets the login password — use this for in-person handoff. The self-service reset-link email is still available from the user list.">
        <form method="POST" action="{{ route('admin.users.set-password', $editUser) }}" class="space-y-4" x-data="{ password: '' }">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">New password</label>
                    <input id="{{ $__fid }}" type="text" name="password" x-model="password" required minlength="8"
                        class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm font-mono">
                </div>
                <div>
                    <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Confirm password</label>
                    <input id="{{ $__fid }}" type="text" name="password_confirmation" required minlength="8"
                        class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm font-mono">
                </div>
            </div>
            <div class="flex gap-3">
                <button type="submit" class="bg-neutral-900 text-white font-semibold rounded-lg px-5 py-2.5 text-sm hover:bg-neutral-700 transition-colors">Set password</button>
                <button type="button"
                    @click="password = Array.from(crypto.getRandomValues(new Uint8Array(12))).map(b => 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789!@#$%'[b % 60]).join(''); $el.closest('form').querySelector('[name=password_confirmation]').value = password"
                    class="text-sm font-semibold text-neutral-600 hover:underline self-center">Generate strong password</button>
            </div>
            <p class="text-xs text-neutral-500">Minimum 8 characters. The account's failed-attempt counter and any lock are cleared when a new password is set.</p>
        </form>
    </x-card>
    @endif
</x-app-layout>
