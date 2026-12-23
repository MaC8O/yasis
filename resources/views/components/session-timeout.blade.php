{{--
    The idle warning, on every signed-in page: 2 minutes before sign-out, a countdown and "Stay signed
    in" (resources/js/session-timer.js). The server enforces the limit (EnforceSessionTimeout).
--}}
@auth
    <dialog data-session-timer data-seconds="{{ \App\Support\SecurityPolicy::sessionTimeoutMinutes() * 60 }}"
            data-status-url="{{ route('session.status', [], false) }}" data-keep-url="{{ route('session.keep-alive', [], false) }}" data-login-url="{{ route('login', ['timed_out' => 1], false) }}"
            role="alertdialog" aria-labelledby="session-timer-title" aria-describedby="session-timer-text"
            class="m-auto w-11/12 max-w-md rounded-2xl border border-neutral-200 bg-white p-6 text-neutral-900 shadow-xl backdrop:bg-black/50">
        <h2 id="session-timer-title" class="text-lg font-bold">Are you still there?</h2>
        <p id="session-timer-text" class="mt-2 text-sm text-neutral-600">
            You will be signed out in <strong class="tabular-nums text-neutral-900" data-session-countdown>2:00</strong>, because nothing has happened for a while. Anything not saved on this page will be lost.
        </p>
        <p class="mt-2 text-sm text-danger" data-session-offline hidden>The server can't be reached. Check the connection, then choose "Stay signed in" again.</p>
        <div class="mt-5 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="w-full min-h-[44px] rounded-lg border border-neutral-200 px-5 text-sm font-semibold hover:bg-neutral-50">Sign out now</button>
            </form>
            <button type="button" data-session-stay autofocus class="min-h-[44px] rounded-lg bg-brand px-5 text-sm font-semibold text-white hover:bg-brand-dark">Stay signed in</button>
        </div>
    </dialog>
@endauth
