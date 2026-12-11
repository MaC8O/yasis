{{-- The browser tab and home-screen icons: the school's uploaded logo, or the plain default (System Settings).
     Every icon is a /branding PNG, so a browser never needs /favicon.ico (some hosts answer that path themselves). --}}
<link rel="icon" href="{{ \App\Services\SchoolLogo::url('icon-32.png') }}" type="image/png" sizes="32x32">
<link rel="icon" href="{{ \App\Services\SchoolLogo::url('icon-16.png') }}" type="image/png" sizes="16x16">
<link rel="apple-touch-icon" href="{{ \App\Services\SchoolLogo::url('apple-touch-icon.png') }}" sizes="180x180">
<link rel="shortcut icon" href="{{ \App\Services\SchoolLogo::url('icon-32.png') }}" type="image/png">
