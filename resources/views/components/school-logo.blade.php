@props(['size' => 'w-10 h-10'])
{{-- The school's logo (System Settings), or the plain default icon. Decorative: the name is next to it. --}}
<img src="{{ \App\Services\SchoolLogo::url('logo.png') }}" alt="" aria-hidden="true" {{ $attributes->merge(['class' => $size.' object-contain shrink-0']) }}>
