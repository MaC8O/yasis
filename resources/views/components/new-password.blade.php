@props(['id' => 'password', 'label', 'confirmLabel', 'generate' => false, 'autofocus' => false, 'columns' => false, 'replaces' => true])
{{--
    A new password and its confirmation, the same on every page where one is chosen: hidden, with a
    Show button for both fields; the rules (Settings → Security) listed before typing; and every rule
    it breaks beside the field. `generate` adds "Generate strong password" for the Admin, who has to
    read it out, so it is shown. `replaces`: the account has a password already (not on Add User).
--}}
@php
    $min = \App\Support\SecurityPolicy::passwordMinLength();
    $broken = $errors->get('password');
    $input = 'w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-base sm:text-sm focus:outline-none focus:ring-2 focus:ring-gold min-h-[44px]';
@endphp
<div x-data="newPassword({{ $min }})" data-new-password {{ $attributes->merge(['class' => 'space-y-4']) }}>
    <div class="{{ $columns ? 'grid grid-cols-1 sm:grid-cols-2 gap-4 items-start' : 'space-y-4' }}">
        <div>
            <label for="{{ $id }}" class="block text-sm font-semibold text-neutral-900 mb-1">{{ $label }}</label>
            <div class="relative">
                <input id="{{ $id }}" type="password" :type="show ? 'text' : 'password'" name="password" x-ref="password" required @if ($autofocus) autofocus @endif autocomplete="new-password"
                    aria-describedby="{{ $id }}-rules {{ $id }}-errors" @if ($broken) aria-invalid="true" @endif class="{{ $input }} pr-20">
                <button type="button" @click="show = !show" :aria-label="show ? @js(__('new_password.hide_label')) : @js(__('new_password.show_label'))" data-show-password
                    class="absolute inset-y-0 right-0 px-3 text-xs font-semibold text-neutral-500 hover:text-neutral-800" x-text="show ? @js(__('new_password.hide')) : @js(__('new_password.show'))">{{ __('new_password.show') }}</button>
            </div>
            <div id="{{ $id }}-errors"><x-field-errors :messages="$broken" /></div>
            <div id="{{ $id }}-rules" class="mt-1.5 text-xs text-neutral-600" data-password-rules>
                <p>{{ __('new_password.rules') }}</p>
                <ul class="list-disc pl-5">
                    @foreach (\App\Support\SecurityPolicy::passwordRules($replaces) as $rule)<li>{{ $rule }}</li>@endforeach
                </ul>
            </div>
        </div>
        <div>
            <label for="{{ $id }}_confirmation" class="block text-sm font-semibold text-neutral-900 mb-1">{{ $confirmLabel }}</label>
            <input id="{{ $id }}_confirmation" type="password" :type="show ? 'text' : 'password'" name="password_confirmation" x-ref="confirmation" required autocomplete="new-password" class="{{ $input }}">
        </div>
    </div>
    @if ($generate)
        <button type="button" @click="generate()" data-generate-password class="min-h-[44px] text-sm font-semibold text-neutral-600 hover:underline">Generate strong password</button>
    @endif
</div>
