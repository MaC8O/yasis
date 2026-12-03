<x-app-layout :title="$guardian->displayName()" subtitle="Guardian profile, linked children, and portal access." badge="Registrar" role="registrar">
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <x-card title="Guardian profile">
            <div class="flex items-center gap-3 mb-4">
                <span class="w-12 h-12 rounded-full bg-gold text-neutral-900 font-bold flex items-center justify-center">
                    {{ mb_strtoupper(mb_substr($guardian->displayName(), 0, 1)) }}
                </span>
                <div>
                    <p class="font-bold">{{ $guardian->displayName() }}</p>
                    <p class="text-sm text-neutral-500">{{ $guardian->user?->email ?? 'No e-mail' }} · {{ $guardian->phone ?? 'No phone' }}{{ $guardian->viber ? ' · Viber '.$guardian->viber : '' }}</p>
                </div>
            </div>
            @if ($guardian->hasLogin())
                <x-badge :color="match ($guardian->user->status) { 'Active' => 'green', 'Inactive' => 'pink', default => 'yellow' }">Portal {{ strtolower($guardian->user->status) }}</x-badge>

                @include('registrar.partials.account-status-actions', ['account' => $guardian->user])
            @else
                <x-badge color="neutral" data-no-login>No login yet</x-badge>
                <p class="text-sm text-neutral-500 mt-2">Added from an online application without a usable e-mail. Sign-in by phone comes in a later update.</p>
            @endif

            <form method="POST" action="{{ route('registrar.guardians.update', $guardian) }}" class="mt-5 pt-5 border-t border-neutral-100 grid grid-cols-1 sm:grid-cols-2 gap-3">
                @csrf @method('PUT')
                <div>
                    <label class="block text-xs font-semibold mb-1 text-neutral-500 uppercase">Name</label>
                    <input type="text" name="name" value="{{ old('name', $guardian->displayName()) }}" required class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2 text-sm">
                </div>
                @if ($guardian->hasLogin())
                <div>
                    <label class="block text-xs font-semibold mb-1 text-neutral-500 uppercase">Email</label>
                    <input type="email" name="email" value="{{ old('email', $guardian->user->email) }}" required class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2 text-sm">
                </div>
                @endif
                <div>
                    <label class="block text-xs font-semibold mb-1 text-neutral-500 uppercase">Phone</label>
                    <input type="text" name="phone" value="{{ old('phone', $guardian->phone) }}" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold mb-1 text-neutral-500 uppercase">Relationship</label>
                    <input type="text" name="relationship" value="{{ old('relationship', $guardian->relationship) }}" placeholder="Mother / Father / …" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold mb-1 text-neutral-500 uppercase">Occupation</label>
                    <input type="text" name="occupation" value="{{ old('occupation', $guardian->occupation) }}" maxlength="100" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold mb-1 text-neutral-500 uppercase">Viber</label>
                    <input type="text" name="viber" value="{{ old('viber', $guardian->viber) }}" maxlength="30" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2 text-sm">
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-xs font-semibold mb-1 text-neutral-500 uppercase">Address</label>
                    <textarea name="address" rows="2" maxlength="500" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2 text-sm">{{ old('address', $guardian->address) }}</textarea>
                </div>
                <div class="sm:col-span-2">
                    <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-4 py-2 text-sm hover:bg-brand-dark transition-colors">Save contact</button>
                </div>
            </form>
        </x-card>

        <x-card title="Link another student">
            <form method="POST" action="{{ route('registrar.guardians.link', $guardian) }}" class="flex gap-3 items-end">
                @csrf
                <div class="flex-1">
                    <label class="block text-sm font-semibold mb-1">Student ID</label>
                    <input type="text" name="student_id_number" required placeholder="YAS-2026-0001"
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
