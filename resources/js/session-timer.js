/*
 * The idle sign-out warning (x-session-timeout). The server enforces the limit; this shows it.
 *
 * - The time left comes from the server: a page load is activity, so it starts at the full limit.
 * - Open tabs share one sign-out time through localStorage, so they warn, stay and leave together.
 * - Typing in a form keeps the session alive, with at most one request a minute.
 * - Before warning, and before leaving the page, the server is asked: asking never extends the
 *   session, and only the server's answer ends it.
 */
const box = document.querySelector('[data-session-timer]');

if (box) {
    const KEY = 'isms.session';
    const PING_EVERY = 60000;
    const limit = Number(box.dataset.seconds);
    const warnAt = Math.min(120, Math.floor(limit / 2));
    const countdown = box.querySelector('[data-session-countdown]');
    const offline = box.querySelector('[data-session-offline]');

    let deadline = Date.now() + limit * 1000;
    let lastPing = Date.now();
    let trailing = null;
    let confirmed = false; // the server has agreed that the time is nearly up
    let asking = false;
    let retryAt = 0;
    let left = false;

    const share = (value) => {
        try { localStorage.setItem(KEY, JSON.stringify({ ...value, at: Date.now() })); } catch { /* each tab still asks the server */ }
    };
    const secondsLeft = () => Math.ceil((deadline - Date.now()) / 1000);

    const leave = (tell = true) => {
        if (left) return;
        left = true;
        if (tell) share({ ended: true });
        window.location.assign(box.dataset.loginUrl);
    };
    const adopt = (time) => {
        deadline = time;
        if (secondsLeft() > warnAt) confirmed = false;
        offline.hidden = true;
        draw();
    };

    /** Asks the server; true when it answered. A refused or redirected answer means the session is over. */
    const ask = async (url, method = 'GET') => {
        if (asking || left) return false;
        asking = true;
        try {
            const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
            // The cookie always holds the current token, also after a sign-in in another tab.
            const token = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);
            if (method === 'POST' && token) headers['X-XSRF-TOKEN'] = decodeURIComponent(token[1]);
            const res = await fetch(url, { method, headers, credentials: 'same-origin', cache: 'no-store' });
            if (res.redirected || res.status === 401 || res.status === 419) {
                leave();
                return false;
            }
            if (!res.ok) throw new Error(String(res.status));
            const time = Date.now() + (await res.json()).seconds_left * 1000;
            share({ deadline: time });
            confirmed = true;
            adopt(time);
            return true;
        } catch {
            retryAt = Date.now() + 5000;
            offline.hidden = false;
            return false;
        } finally {
            asking = false;
        }
    };
    const keepAlive = () => {
        lastPing = Date.now();
        return ask(box.dataset.keepUrl, 'POST');
    };

    function draw() {
        const s = Math.max(0, secondsLeft());
        if (s > warnAt || !confirmed) {
            if (box.open) box.close();
            return;
        }
        countdown.textContent = `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
        if (!box.open) {
            box.showModal();
            box.querySelector('[data-session-stay]').focus();
        }
    }
    const tick = () => {
        if (left) return;
        const s = secondsLeft();
        if ((s <= 0 || (s <= warnAt && !confirmed)) && Date.now() >= retryAt) ask(box.dataset.statusUrl);
        draw();
    };

    box.addEventListener('cancel', (e) => e.preventDefault()); // Escape doesn't hide the warning
    box.querySelector('[data-session-stay]').addEventListener('click', keepAlive);
    document.addEventListener('input', (e) => {
        if (!e.isTrusted || !e.target.closest?.('form')) return;
        clearTimeout(trailing);
        const wait = lastPing + PING_EVERY - Date.now();
        const send = () => {
            // A form on its way to the server is activity itself.
            if (!document.querySelector('form[data-submitting]')) keepAlive();
        };
        if (wait <= 0) send();
        else trailing = setTimeout(send, wait);
    });
    window.addEventListener('storage', (e) => {
        if (e.key !== KEY || !e.newValue) return;
        try {
            const value = JSON.parse(e.newValue);
            if (value.ended) return leave(false);
            confirmed = true;
            adopt(value.deadline);
        } catch { /* not ours */ }
    });
    document.addEventListener('visibilitychange', tick);

    // A page brought back with the Back button may be an old copy: ask instead of starting afresh.
    if (performance.getEntriesByType('navigation')[0]?.type === 'back_forward') ask(box.dataset.statusUrl);
    else share({ deadline });
    window.addEventListener('pageshow', (e) => { if (e.persisted) { left = false; ask(box.dataset.statusUrl); } });
    setInterval(tick, 1000);
}
