@props(['title' => 'Apply online — Yangon Adventist Seminary'])
{{-- Public pages of online registration (no account): a wide, light page that works on a phone. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#141a17">
    <meta name="robots" content="noindex">
    <title>{{ $title }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>@media print { .no-print { display: none !important; } body { background: #fff !important; } }</style>
</head>
<body class="bg-neutral-100 min-h-screen antialiased text-neutral-900">
    <header class="bg-ink text-white no-print">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 py-4 flex items-center gap-3">
            <span class="w-10 h-10 rounded-xl bg-gold text-ink font-extrabold text-lg flex items-center justify-center shrink-0" aria-hidden="true">Y</span>
            <div class="min-w-0">
                <p class="font-bold leading-tight">Yangon Adventist Seminary International School</p>
                <p class="text-xs text-white/70 leading-tight">34, Natmauk Lane (1) Bahan, Yangon 11201 · Phone 09 787 6666 19 · info@yasis.education</p>
            </div>
        </div>
    </header>

    <main class="max-w-3xl mx-auto px-3 sm:px-6 py-5 sm:py-8 space-y-4">
        @if (session('warning'))
            <div role="alert" class="flex items-start gap-3 bg-warning-soft border border-warning-line text-warning text-sm rounded-xl px-4 py-3" data-flash="warning">
                <x-icon name="alert" class="w-5 h-5 mt-0.5" />
                <p>{{ session('warning') }}</p>
            </div>
        @endif
        @if (session('reattach'))
            <div role="alert" class="flex items-start gap-3 bg-warning-soft border border-warning-line text-warning text-sm rounded-xl px-4 py-3" data-reattach>
                <x-icon name="upload" class="w-5 h-5 mt-0.5" />
                <p><span class="font-semibold">Please attach your files again.</span> The application was not sent, so the files you chose were not kept. Everything you typed is still here.</p>
            </div>
        @endif
        @if ($errors->any())
            <div role="alert" class="flex items-start gap-3 bg-danger-soft border border-danger-line text-danger text-sm rounded-xl px-4 py-3" data-errors>
                <x-icon name="alert" class="w-5 h-5 mt-0.5" />
                <div>
                    <p class="font-semibold">The application was not sent. Please fix the following {{ Str::plural('item', $errors->count()) }}:</p>
                    <ul class="list-disc list-inside mt-1 space-y-0.5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        @endif

        {{ $slot }}

        <footer class="pt-2 pb-6 text-xs text-neutral-500 flex flex-wrap justify-between gap-2 no-print">
            <span>© {{ now()->year }} Yangon Adventist Seminary</span>
            <span><a href="{{ route('apply.create') }}" class="underline">Application form</a> · <a href="{{ route('apply.status') }}" class="underline">Check an application</a> · <a href="{{ route('login') }}" class="underline">Staff and family sign-in</a></span>
        </footer>
    </main>
</body>
</html>
