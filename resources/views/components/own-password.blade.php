@props(['id', 'errors' => []])
{{-- The signed-in person's own password, asked for again before an action that can't be undone (OwnPasswordCheck). --}}
<div x-data="{ show: false }">
    <label for="{{ $id }}" class="block text-sm font-semibold mb-1">Your own password</label>
    <div class="relative">
        <input id="{{ $id }}" type="password" :type="show ? 'text' : 'password'" name="{{ \App\Services\OwnPasswordCheck::FIELD }}" required autocomplete="current-password"
               @if ($errors) aria-invalid="true" @endif aria-describedby="{{ $id }}-errors"
               class="w-full min-h-[44px] rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 pr-16 text-sm">
        <button type="button" @click="show = !show" :aria-label="show ? 'Hide password' : 'Show password'" class="absolute inset-y-0 right-0 px-3 text-xs font-semibold text-neutral-500 hover:text-neutral-800" x-text="show ? 'Hide' : 'Show'">Show</button>
    </div>
    <div id="{{ $id }}-errors"><x-field-errors :messages="$errors" /></div>
</div>
