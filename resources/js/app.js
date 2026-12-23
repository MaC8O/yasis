import Alpine from 'alpinejs';
import './session-timer';

window.Alpine = Alpine;

// Data tables that don't use the stacked-card layout (.rt) scroll sideways on narrow
// screens instead of overflowing the page. Done before Alpine starts so no bound
// element is moved after initialisation.
document.querySelectorAll('main table:not(.rt)').forEach((table) => {
    if (table.closest('.overflow-x-auto, .table-scroll')) return;
    const wrap = document.createElement('div');
    wrap.className = 'table-scroll overflow-x-auto';
    table.replaceWith(wrap);
    wrap.appendChild(table);
});

/*
 * Usability review ALL-1: a table that is wider than its box says so ("Scroll sideways for more
 * columns →") until it has been scrolled to the end. One mechanism for every sideways-scrolling
 * table; teacher attendance keeps its own hint (data-attendance-scroller).
 */
const scrollHint = (box) => {
    if (box.hasAttribute('data-attendance-scroller') || box.dataset.hinted || !box.querySelector('table')) return;
    box.dataset.hinted = '1';
    const hint = document.createElement('p');
    hint.className = 'mb-1 px-1 text-xs font-semibold text-neutral-500';
    hint.setAttribute('data-wide-table-hint', '');
    hint.textContent = 'Scroll sideways for more columns →';
    hint.hidden = true;
    box.before(hint);
    const check = () => { hint.hidden = box.scrollLeft + box.clientWidth >= box.scrollWidth - 4; };
    box.addEventListener('scroll', check, { passive: true });
    window.addEventListener('resize', check);
    check();
};
document.querySelectorAll('main .overflow-x-auto, main .table-scroll').forEach(scrollHint);

/*
 * Master-detail list (User Management, Student Records): a single click on a row swaps the
 * detail panel in place and records ?selected= in the URL, so a panel action that redirects
 * back() returns to the same record; a double click opens the record's full profile.
 *   <div x-data="masterDetail(5)"> … <tr @click="select(id, panelUrl)" @dblclick="open(fullUrl)"> … <div x-ref="panel">
 */
Alpine.data('masterDetail', (initial = null) => ({
    selected: initial,
    // ALL-1: a record the user chose (a tap, or ?selected= in the address), not the default first row.
    chosen: new URL(window.location.href).searchParams.has('selected'),
    loading: false,
    // Set once this page starts navigating away. A panel load still in flight is then cancelled
    // and must be ignored — otherwise the double-click that opens the full profile would also
    // trigger the error fallback below and send the user back to the list.
    leaving: false,
    request: null,
    init() {
        window.addEventListener('pagehide', () => this.leave());
    },
    async select(id, url) {
        if (this.leaving || this.loading) return;
        if (id === this.selected) {
            // The record already shown (the default first row): bring its details up on a phone.
            this.chosen = true;
            if (window.matchMedia('(max-width: 1279px)').matches) this.$nextTick(() => this.$refs.panel.scrollIntoView({ behavior: 'smooth', block: 'start' }));
            return;
        }
        const pageUrl = new URL(window.location.href);
        pageUrl.searchParams.set('selected', id);

        this.selected = id;
        this.chosen = true;
        this.loading = true;
        this.request = new AbortController();
        try {
            const res = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, signal: this.request.signal });
            if (this.leaving) return;
            // Expired session or other failure: fall back to a full page load.
            if (!res.ok || res.redirected) return this.go(pageUrl);
            this.$refs.panel.innerHTML = await res.text();
            history.replaceState(null, '', pageUrl);
            if (window.matchMedia('(max-width: 1279px)').matches) {
                this.$refs.panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        } catch {
            if (!this.leaving) this.go(pageUrl);
        } finally {
            this.loading = false;
            this.request = null;
        }
    },
    open(url) {
        this.go(url);
    },
    go(url) {
        this.leave();
        window.location.assign(url);
    },
    leave() {
        this.leaving = true;
        this.request?.abort();
    },
}));

/*
 * The new-password field (x-new-password): Show/Hide for both boxes, and "Generate strong password".
 * A generated password always has a lower and an upper case letter, a number and a symbol, so the
 * policy never refuses it; letters and digits that look alike (I, l, 1, O, 0) are left out.
 */
Alpine.data('newPassword', (min = 8) => ({
    show: false,
    generate() {
        const sets = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghjkmnpqrstuvwxyz', '23456789', '!@#$%'];
        // An even pick: values past the last whole multiple of n are drawn again.
        const pick = (n) => {
            const top = Math.floor(2 ** 32 / n) * n;
            let v;
            do { [v] = crypto.getRandomValues(new Uint32Array(1)); } while (v >= top);
            return v % n;
        };
        const chars = sets.map((set) => set[pick(set.length)]);
        const all = sets.join('');
        while (chars.length < Math.max(12, min)) chars.push(all[pick(all.length)]);
        for (let i = chars.length - 1; i > 0; i--) {
            const j = pick(i + 1);
            [chars[i], chars[j]] = [chars[j], chars[i]];
        }
        this.$refs.password.value = this.$refs.confirmation.value = chars.join('');
        this.show = true;
    },
}));

/**
 * Behavior policy page: previews how many students each threshold change would newly flag or
 * unflag (read-only endpoint), before the VP saves. Save is disabled only for invalid numbers;
 * if the preview merely fails to load, the VP can still save.
 */
Alpine.data('behaviorPolicy', (initial, url, enabled) => ({
    values: initial,
    stages: null,
    error: null,
    invalid: false,
    loading: false,
    init() {
        if (enabled) this.preview();
    },
    async preview() {
        if (!enabled) return;
        this.loading = true;
        const query = new URLSearchParams(Object.entries(this.values).map(([k, v]) => [k, v ?? '']));
        try {
            const res = await fetch(`${url}?${query}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            const body = await res.json();
            if (res.status === 422) {
                this.error = Object.values(body.errors).flat()[0];
                this.invalid = true;
                this.stages = null;
            } else if (res.ok) {
                this.error = null;
                this.invalid = false;
                this.stages = body.stages;
            } else {
                this.error = 'The preview could not be loaded. You can still save.';
                this.invalid = false;
            }
        } catch {
            this.error = 'The preview could not be loaded. You can still save.';
            this.invalid = false;
        }
        this.loading = false;
    },
}));

/*
 * Timetable PR 4: the Today card. Every minute, on the school's clock (Asia/Yangon), marks the period
 * or break running now and says "First period at ...", "School is in session" or "Done for today".
 * The server drew the same state when the page loaded; this keeps it right while the page stays open.
 */
Alpine.data('todayCard', (date, timeZone) => ({
    timer: null,
    init() {
        this.tick();
        this.timer = setInterval(() => this.tick(), 60000);
    },
    destroy() {
        clearInterval(this.timer);
    },
    tick() {
        const parts = Object.fromEntries(new Intl.DateTimeFormat('en-CA', {
            timeZone, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
        }).formatToParts(new Date()).map((p) => [p.type, p.value]));
        const today = `${parts.year}-${parts.month}-${parts.day}`;
        const time = `${parts.hour}:${parts.minute}`;
        const items = [...this.$el.querySelectorAll('[data-today-item]')];
        if (!items.length) return;
        const periods = items.filter((li) => li.querySelector('[data-today-period]'));
        const lastEnd = items.reduce((m, li) => (li.dataset.end > m ? li.dataset.end : m), '');
        let state = 'during';
        if (today > date) state = 'after';
        else if (today < date || (periods.length && time < periods[0].dataset.start)) state = 'before';
        else if (time >= lastEnd) state = 'after';
        this.$el.dataset.state = state;
        this.$el.querySelectorAll('[data-state-text]').forEach((s) => { s.hidden = s.dataset.stateText !== state; });
        items.forEach((li) => {
            const now = state === 'during' && li.dataset.start <= time && time < li.dataset.end;
            li.toggleAttribute('data-current', now);
            li.classList.toggle('ring-2', now);
            li.classList.toggle('ring-brand', now);
            li.classList.toggle('ring-offset-1', now);
            const badge = li.querySelector('[data-now-badge]');
            if (badge) badge.hidden = !now;
        });
    },
}));

Alpine.start();

/*
 * Double-submit guard: once a form is submitted, further submits are ignored and the
 * clicked button shows a spinner. The button is NOT disabled, because a disabled
 * submitter drops its name/value (e.g. action=approve vs action=reject).
 * Opt out per form with data-no-loading. Forms that trigger a file download never
 * navigate away, so the guard releases itself after a few seconds.
 */
const release = (form) => {
    delete form.dataset.submitting;
    form.querySelectorAll('.is-submitting').forEach((b) => {
        b.classList.remove('is-submitting');
        b.removeAttribute('aria-busy');
    });
};

document.addEventListener('submit', (e) => {
    const form = e.target;
    if (!(form instanceof HTMLFormElement) || form.hasAttribute('data-no-loading')) return;
    if (form.dataset.submitting) {
        e.preventDefault();
        return;
    }
    // An inline onsubmit="return confirm(...)" that was cancelled already prevented it.
    if (e.defaultPrevented) return;

    form.dataset.submitting = '1';
    const button = e.submitter ?? form.querySelector('[type=submit]');
    if (button && button.tagName === 'BUTTON') {
        button.style.setProperty('--spin', getComputedStyle(button).color);
        button.classList.add('is-submitting');
        button.setAttribute('aria-busy', 'true');
    }
    setTimeout(() => release(form), 6000);
});

// Restore buttons when the page comes back from the back/forward cache.
window.addEventListener('pageshow', (e) => {
    if (e.persisted) document.querySelectorAll('form[data-submitting]').forEach(release);
});
