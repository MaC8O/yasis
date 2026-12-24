@php
    $role = $role ?? auth()->user()?->getRoleNames()->first();
    $nav = config("portal_nav.$role", ['portal_label' => 'Portal', 'items' => []]);
    // PR C2: while online registration is off, its menu items (Admissions, Registration Periods) are hidden.
    if (! \App\Support\OnlineRegistration::enabled()) {
        $nav['items'] = array_values(array_filter($nav['items'], fn ($item) => ! \App\Support\OnlineRegistration::isAdmissionsRoute($item['route'])));
    }
    // Sidebar PR A: one current item, the most specific match (an item's sub-pages light it too).
    $currentItem = \App\Support\NavActive::pick($nav['items'], request()->route()?->getName());
    $sidebarKey = 'isms.sidebar.'.($role ?? 'none');
    $initials = collect(explode(' ', auth()->user()?->name ?? '?'))->map(fn ($w) => mb_substr($w, 0, 1))->take(2)->implode('');

    // Flash messages: 'status' is the app-wide success key; 'warning' / 'error' are also honoured.
    $flashes = collect([
        ['key' => 'status', 'icon' => 'check', 'class' => 'bg-success-soft border-success-line text-success'],
        ['key' => 'warning', 'icon' => 'alert', 'class' => 'bg-warning-soft border-warning-line text-warning'],
        ['key' => 'error', 'icon' => 'alert', 'class' => 'bg-danger-soft border-danger-line text-danger'],
    ])->filter(fn ($f) => session($f['key']));
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#141a17">
    <title>{{ $title ?? 'ISMS' }} — {{ \App\Support\SchoolProfile::current()->nameEn() }}</title>
    <x-favicons />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-canvas min-h-screen text-neutral-900 antialiased" x-data="{ sidebarOpen: false }" @keydown.escape.window="sidebarOpen = false">
    <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-[60] focus:bg-white focus:text-brand focus:font-semibold focus:rounded-lg focus:px-4 focus:py-2 focus:shadow-lg">
        Skip to content
    </a>

    {{-- Mobile top bar (spec 3.5: sidebar becomes a hamburger drawer below the desktop breakpoint) --}}
    <header class="lg:hidden sticky top-0 z-30 bg-ink text-white flex items-center gap-2 pl-1 pr-4 h-14">
        <button type="button" @click="sidebarOpen = true" aria-label="Open menu"
                class="w-11 h-11 flex items-center justify-center shrink-0 rounded-lg hover:bg-white/5">
            <x-icon name="menu" class="w-6 h-6" />
        </button>
        <x-school-logo size="w-7 h-7" />
        <p class="font-bold tracking-wide">YASIS ISMS</p>
        <p class="text-xs text-neutral-400 truncate">· {{ $nav['portal_label'] }}</p>
    </header>

    {{-- Drawer backdrop --}}
    <div x-show="sidebarOpen" x-cloak @click="sidebarOpen = false"
         x-transition.opacity class="fixed inset-0 z-40 bg-black/50 lg:hidden"></div>

    <div class="flex min-h-screen">
    <aside id="app-sidebar" data-sidebar-key="{{ $sidebarKey }}" :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'"
           class="fixed inset-y-0 left-0 z-50 w-[260px] shrink-0 bg-ink text-white flex flex-col px-4 py-6 overflow-y-auto
                  transform transition-transform duration-200 -translate-x-full lg:translate-x-0 lg:sticky lg:top-0 lg:h-screen">
        <div class="mb-7 px-2 flex items-start justify-between">
            <div class="flex items-center gap-3">
                <x-school-logo size="w-10 h-10" />
                <div>
                    <p class="font-bold tracking-wide leading-tight">YASIS ISMS</p>
                    <p class="text-xs text-neutral-400 mt-0.5">{{ $nav['portal_label'] }}</p>
                </div>
            </div>
            <button type="button" @click="sidebarOpen = false" aria-label="Close menu"
                    class="lg:hidden w-11 h-11 -mr-2 -mt-1 flex items-center justify-center rounded-lg text-neutral-400 hover:text-white hover:bg-white/5">
                <x-icon name="x" />
            </button>
        </div>

        <nav class="flex-1 space-y-0.5" aria-label="Main">
            @foreach ($nav['items'] as $item)
                <x-nav-link :route="$item['route']" :label="$item['label']" :icon="$item['icon'] ?? 'dot'" :active="$item['route'] === $currentItem" />
            @endforeach
            {{-- Advisor review, point 6: Help, in every role's menu, opens the manual at the role's section. --}}
            @php $helpActive = request()->routeIs('help'); @endphp
            <a href="{{ \App\Http\Controllers\HelpController::urlFor($role) }}" @if ($helpActive) aria-current="page" @endif data-help-menu
               class="group flex items-center gap-3 rounded-xl px-3.5 py-2.5 text-sm font-medium transition-colors {{ $helpActive ? \App\Support\NavActive::CURRENT : 'text-neutral-300 hover:bg-white/5 hover:text-white' }}">
                <x-icon name="help" class="w-[18px] h-[18px] shrink-0 {{ $helpActive ? 'text-gold' : 'text-neutral-500 group-hover:text-neutral-300' }}" />
                <span class="truncate">Help</span>
            </a>
        </nav>

        @auth
            @php $unreadNotices = auth()->user()->unreadNotifications()->count(); @endphp
            @php $noticesActive = request()->routeIs('notifications.*'); @endphp
            <a href="{{ route('notifications.index') }}" @if ($noticesActive) aria-current="page" @endif
               class="group mt-4 flex items-center gap-3 rounded-xl px-3.5 py-2.5 text-sm font-medium transition-colors {{ $noticesActive ? \App\Support\NavActive::CURRENT : 'text-neutral-300 hover:bg-white/5 hover:text-white' }}">
                <x-icon name="bell" class="w-[18px] h-[18px] shrink-0 {{ $noticesActive ? 'text-gold' : 'text-neutral-500 group-hover:text-neutral-300' }}" />
                <span class="flex-1 truncate">My notifications</span>
                @if ($unreadNotices > 0)
                    <span class="rounded-full bg-gold text-ink text-[11px] font-bold px-2 py-0.5 tabular-nums" aria-label="{{ $unreadNotices }} unread">{{ $unreadNotices }}</span>
                @endif
            </a>
        @endauth

        <div class="mt-6 pt-5 border-t border-white/10">
            <div class="flex items-center gap-3 mb-4 px-2">
                @if ($avatar = auth()->user()?->avatarUrl())
                    <img src="{{ $avatar }}" alt=""
                         class="w-9 h-9 rounded-full object-cover border border-neutral-600 shrink-0">
                @else
                    <span class="w-9 h-9 rounded-full bg-gold text-ink font-bold text-xs flex items-center justify-center shrink-0">
                        {{ $initials }}
                    </span>
                @endif
                <div class="min-w-0">
                    <p class="text-sm font-semibold truncate">{{ auth()->user()?->name }}</p>
                    <p class="text-xs text-neutral-400 truncate">{{ auth()->user()?->email }}</p>
                </div>
            </div>

            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="w-full flex items-center justify-center gap-2 bg-white/10 hover:bg-white/15 text-white font-semibold rounded-xl py-2.5 text-sm transition-colors">
                    <x-icon name="logout" class="w-4 h-4" />
                    Sign out
                </button>
            </form>
        </div>
    </aside>
    {{-- Sidebar PR A: every page is a fresh load, so the sidebar would start at the top. Its scroll
         position is kept for the visit (one per portal) and put back here, before the page is drawn;
         with none kept, the current item is brought into view. --}}
    <script>
        (() => {
            const bar = document.getElementById('app-sidebar');
            const key = bar.dataset.sidebarKey;
            let kept = null;
            try { kept = sessionStorage.getItem(key); } catch (e) {}
            if (kept !== null) bar.scrollTop = Number(kept) || 0;
            const current = bar.querySelector('nav [aria-current="page"]');
            if (current) {
                const item = current.getBoundingClientRect(), box = bar.getBoundingClientRect();
                if (item.top < box.top || item.bottom > box.bottom) bar.scrollTop += item.top - box.top - (box.height - item.height) / 2;
            }
            const keep = () => { try { sessionStorage.setItem(key, String(Math.round(bar.scrollTop))); } catch (e) {} };
            bar.addEventListener('click', (e) => { if (e.target.closest('a')) keep(); });
            window.addEventListener('pagehide', keep);
        })();
    </script>

    <main id="main" tabindex="-1" class="flex-1 min-w-0 p-4 sm:p-6 lg:p-8 space-y-6 max-w-[1280px] focus:outline-none">
        <div class="relative overflow-hidden bg-white rounded-2xl border border-neutral-200 px-5 py-5 sm:px-8 sm:py-6 flex items-start justify-between gap-4 sm:gap-6 flex-wrap">
            <span class="absolute inset-y-0 left-0 w-1.5 bg-brand" aria-hidden="true"></span>
            <div>
                <h1 class="text-2xl sm:text-3xl font-bold text-ink">{{ $title }}</h1>
                @isset($subtitle)
                    <p class="text-neutral-500 mt-1">{{ $subtitle }}</p>
                @endisset
            </div>
            @isset($badge)
                <span class="shrink-0 bg-tint-yellow text-ink font-semibold text-sm rounded-full px-4 py-2">
                    {{ $badge }}
                </span>
            @endisset
        </div>

        @foreach ($flashes as $flash)
            <div x-data="{ show: true }" x-show="show" x-transition.opacity.duration.200ms role="status"
                 class="flex items-start gap-3 border text-sm rounded-xl pl-4 pr-2 py-2.5 {{ $flash['class'] }}">
                <x-icon :name="$flash['icon']" class="w-5 h-5 mt-0.5" />
                @if (is_array(session($flash['key'])))
                    {{-- Several separate problems: one line each (QA suggestion, Setup & Controls release). --}}
                    <ul class="flex-1 py-0.5 space-y-1.5" data-flash-list>
                        @foreach (session($flash['key']) as $line)<li>{{ $line }}</li>@endforeach
                    </ul>
                @else
                    <p class="flex-1 py-0.5">{{ session($flash['key']) }}</p>
                @endif
                <button type="button" @click="show = false" aria-label="Dismiss"
                        class="w-7 h-7 flex items-center justify-center rounded-lg opacity-70 hover:opacity-100 hover:bg-black/5">
                    <x-icon name="x" class="w-4 h-4" />
                </button>
            </div>
        @endforeach
        @if (session('not_saved'))
            {{-- A save refused because a student is no longer on the list (App\Exceptions\NotOnList): what was typed for them. --}}
            <div class="bg-warning-soft border border-warning-line text-sm rounded-xl px-4 py-3" data-not-saved>
                <p class="font-semibold text-warning">Not saved. Copy it if you still need it:</p>
                <dl class="mt-1 space-y-1">
                    @foreach (session('not_saved') as $row)
                        <div><dt class="inline font-semibold">{{ $row['name'] }}:</dt> <dd class="inline break-words">{{ $row['typed'] }}</dd></div>
                    @endforeach
                </dl>
            </div>
        @endif
        @if ($errors->any())
            <div role="alert" class="flex items-start gap-3 bg-danger-soft border border-danger-line text-danger text-sm rounded-xl px-4 py-3">
                <x-icon name="alert" class="w-5 h-5 mt-0.5" />
                <div>
                    <p class="font-semibold">Please fix the following {{ Str::plural('issue', $errors->count()) }}:</p>
                    <ul class="list-disc list-inside mt-1 space-y-0.5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        @endif

        {{ $slot }}

        <footer class="pt-2 pb-1 text-xs text-neutral-400 flex flex-wrap justify-between gap-2">
            <span>© {{ now()->year }} {{ \App\Support\SchoolProfile::current()->nameEn() }} · Integrated School Management System</span>
            <span>{{ now()->format('l, j F Y') }}</span>
        </footer>
    </main>
    </div>
    <x-session-timeout />
</body>
</html>
