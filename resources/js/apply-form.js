/*
 * The public application form (/apply, R4): five steps a parent can open in any order, a Review
 * step, and a draft of the typed text kept in this browser only. Nothing blocks moving between
 * steps: each step shows whether it is not started, done, or how many items are still to
 * complete, and Submit (on the Review step) stays off, with a list of what is missing, until every
 * field the server requires is complete. The server checks everything again. Loaded before Alpine starts (it is
 * listed before app.js in the public layout). Every word shown comes from window.applyMessages,
 * which the page fills from lang/<locale>/apply.php.
 *
 * The draft (localStorage) never holds the NRC number, the private details of section 7
 * (ethnicity, blood type, religion, denomination, baptism date), the agreement ticks, the
 * signatures or files: families often share a phone. It expires after 7 days, is cleared by
 * "Start again" and by the receipt page after a successful submit, and every read and write is
 * wrapped so the form still works when storage is blocked.
 */
const DRAFT_DAYS = 7;
const NOT_KEPT = new Set([
    '_token', 'wording_hash', 'website',
    'nrc_number', 'student_signature_name', 'parent_signature_name',
    'ethnicity', 'blood_type', 'religion_choice', 'religion_other', 'denomination_choice', 'denomination_other',
    'baptism_date_day', 'baptism_date_month', 'baptism_date_year',
    'agree_student[]', 'agree_parent',
]);
const MAX_BYTES = 5 * 1024 * 1024;
const MAX_FILES = 10;
// Filled in by the page itself: a field still holding its preset value doesn't count as "started".
const PRESET = { nationality: 'Myanmar', main_contact: 'father', 'mother[same_address_as_father]': '1' };

const fmt = (text, params = {}) => String(text ?? '').replace(/:(\w+)/g, (all, key) => (key in params ? params[key] : all));

/** The same rule as the server: a Myanmar number (+95 or 0, then 7 to 11 digits) or another country's (+, 8 to 15 digits). */
export function phoneIsValid(value) {
    const v = String(value ?? '').trim();
    if (v === '') return true;
    if (!/^[\d\s\-+().]+$/.test(v)) return false;
    let digits = v.replace(/\D/g, '');
    if (v.startsWith('+') && !digits.startsWith('95')) return digits.length >= 8 && digits.length <= 15;
    if (digits.startsWith('95') && digits.length >= 9) digits = '0' + digits.slice(2);
    return /^0\d{7,11}$/.test(digits);
}

function storage(key) {
    return {
        get() { try { return JSON.parse(window.localStorage.getItem(key) || 'null'); } catch (e) { return null; } },
        set(value) { try { window.localStorage.setItem(key, JSON.stringify(value)); } catch (e) { /* blocked or full */ } },
        clear() { try { window.localStorage.removeItem(key); } catch (e) { /* blocked */ } },
    };
}

window.applyForm = function applyForm(cfg) {
    const M = window.applyMessages || {};
    const draft = storage('yasis-apply-draft:' + cfg.period);

    return {
        step: cfg.firstStep,
        type: cfg.type || '',
        grade: cfg.grade ? String(cfg.grade) : '',
        sameAddress: cfg.sameAddress,
        religion: cfg.religion || '',
        denomination: cfg.denomination || '',
        fileCount: 0,
        sending: false,
        status: { 1: { items: [], notes: [], started: false }, 2: { items: [], notes: [], started: false }, 3: { items: [], notes: [], started: false }, 4: { items: [], notes: [], started: false } },
        total: 0,
        flags: [],
        dismissed: {},
        timer: null,
        restoredAt: null,
        cleared: false,
        confirmReset: false,
        langTarget: null,
        review: [],
        ready: false,

        init() {
            if (window.location.hash === '#cleared') {
                this.cleared = true;
                history.replaceState(null, '', window.location.pathname);
            }
            this.$nextTick(() => {
                if (!cfg.hasOld) this.restoreDraft();
                this.countFiles();
                this.flags = (cfg.serverErrors || []).map((f) => ({ ...f, el: this.elFor(f.key) }));
                this.refresh();
                this.ready = true;
            });
            // The language links are in the page header, outside the form.
            document.querySelectorAll('[data-lang-switch]').forEach((link) => link.addEventListener('click', (event) => {
                this.saveDraft();
                if (this.wouldLose()) {
                    event.preventDefault();
                    this.langTarget = link.href;
                    this.$nextTick(() => this.$root.querySelector('[data-lang-warning]')?.scrollIntoView({ block: 'center' }));
                }
            }));
            const edited = (event) => {
                this.clearFieldError(event.target);
                this.clearFlags(event.target);
                this.refreshSoon();
            };
            this.$root.addEventListener('input', edited);
            this.$root.addEventListener('change', edited);
            // A format problem (phone, e-mail, date) shows beside the field when the parent leaves it.
            this.$root.addEventListener('focusout', (event) => this.checkFormat(event));
            this.$root.addEventListener('keydown', (event) => {
                // Enter in a text box moves to the next step; it never sends the form, and on the last
                // step it does nothing (Submit is the button, and only when it is on).
                if (event.key === 'Enter' && event.target.tagName === 'INPUT') {
                    event.preventDefault();
                    if (this.step < 5) this.go(this.step + 1);
                }
            });
        },

        msg(key, params) { return fmt(M[key], params); },
        get stepOf() { return fmt(M.step_of, { n: this.step, total: 5 }); },
        get isKg() {
            const option = this.$root?.querySelector('#grade_level_id option[value="' + this.grade + '"]');
            return !!option && option.dataset.kg === '1';
        },
        get restoredMessage() {
            if (!this.restoredAt) return '';
            let time;
            try {
                time = new Date(this.restoredAt).toLocaleString(cfg.locale === 'my' ? 'my-MM' : 'en-GB', { day: 'numeric', month: 'long', hour: 'numeric', minute: '2-digit' });
            } catch (e) { time = new Date(this.restoredAt).toLocaleString(); }
            return fmt(M.restored, { time });
        },

        section(n) { return this.$root.querySelector('[data-step="' + n + '"]'); },
        form() { return this.$root; },

        // ── The draft in this browser ─────────────────────────────────────────────────────────
        saveDraft() {
            if (!this.ready) return;
            const fields = {};
            for (const el of this.form().elements) {
                if (!el.name || NOT_KEPT.has(el.name) || el.type === 'file' || el.type === 'submit' || el.type === 'button') continue;
                if (el.type === 'radio') {
                    if (el.checked) fields[el.name] = el.value;
                } else if (el.type === 'checkbox') {
                    fields[el.name] = fields[el.name] || [];
                    if (el.checked) fields[el.name].push(el.value);
                } else {
                    fields[el.name] = el.value;
                }
            }
            draft.set({ savedAt: Date.now(), step: Math.min(this.step, 4), fields });
        },
        restoreDraft() {
            const saved = draft.get();
            if (!saved || !saved.fields) return;
            if (!saved.savedAt || Date.now() - saved.savedAt > DRAFT_DAYS * 24 * 3600 * 1000) {
                draft.clear();
                return;
            }
            for (const el of this.form().elements) {
                if (!el.name || NOT_KEPT.has(el.name) || el.type === 'file' || !(el.name in saved.fields)) continue;
                const value = saved.fields[el.name];
                if (el.type === 'radio') el.checked = el.value === value;
                else if (el.type === 'checkbox') el.checked = Array.isArray(value) && value.includes(el.value);
                else el.value = value;
            }
            // Fields bound to the page's state.
            this.type = saved.fields.applicant_type || '';
            this.grade = saved.fields.grade_level_id || '';
            this.sameAddress = Array.isArray(saved.fields['mother[same_address_as_father]']) && saved.fields['mother[same_address_as_father]'].includes('1');
            this.step = Math.max(1, Math.min(saved.step || 1, 4));
            this.restoredAt = saved.savedAt;
        },
        startAgain() {
            draft.clear();
            this.ready = false;
            window.location.assign(this.form().getAttribute('action') + '#cleared');
            window.location.reload();
        },
        /** Would reloading the page lose something the draft doesn't keep? */
        wouldLose() {
            for (const el of this.form().elements) {
                if (el.type === 'file' && el.files.length) return true;
                if (!el.name || !NOT_KEPT.has(el.name) || ['_token', 'wording_hash', 'website'].includes(el.name)) continue;
                if ((el.type === 'checkbox' || el.type === 'radio') ? el.checked : String(el.value).trim() !== '') return true;
            }
            return false;
        },

        // ── What is complete ──────────────────────────────────────────────────────────────────
        fieldsIn(n) {
            return [...this.section(n).querySelectorAll('input, select, textarea')]
                .filter((el) => el.type !== 'hidden' && !el.matches(':disabled'));
        },
        /** The problem with a day/month/year group, or ''. */
        dateProblem(wrap) {
            const [d, m, y] = [...wrap.querySelectorAll('select')];
            const chosen = [d, m, y].filter((x) => x.value !== '').length;
            if (chosen > 0 && chosen < 3) return M.date;
            if (chosen === 3) {
                const date = new Date(+y.value, +m.value - 1, +d.value);
                if (date.getMonth() !== +m.value - 1) return M.date_invalid;
                // QA finding 3: a date that must be in the past (the school's today, from the server).
                if (wrap.dataset.before) {
                    const iso = [y.value, String(m.value).padStart(2, '0'), String(d.value).padStart(2, '0')].join('-');
                    if (iso >= wrap.dataset.before) return wrap.dataset.beforeMessage;
                }
            }
            return '';
        },
        customChecks() {
            const $ = (sel) => this.$root.querySelector(sel);
            this.$root.querySelectorAll('[data-phone]').forEach((el) => el.setCustomValidity(phoneIsValid(el.value) ? '' : M.phone));
            this.$root.querySelectorAll('[data-date-parts]').forEach((wrap) => wrap.querySelector('select').setCustomValidity(this.dateProblem(wrap)));
            const filled = (sel) => ($(sel)?.value || '').trim() !== '';
            const anyPhone = ['father', 'mother', 'other'].some((r) => filled('#' + r + '-name') && filled('#' + r + '-phone'));
            if (phoneIsValid($('#father-phone').value)) $('#father-phone').setCustomValidity(anyPhone ? '' : M.one_phone);
            const main = this.$root.querySelector('input[name="main_contact"]:checked');
            const mainProblem = main && !(filled('#' + main.value + '-name') && filled('#' + main.value + '-phone')) ? M.main_contact : '';
            this.$root.querySelectorAll('input[name="main_contact"]').forEach((r) => r.setCustomValidity(mainProblem));
            $('#other-relationship').setCustomValidity(filled('#other-name') && !filled('#other-relationship') ? M.relationship : '');
            $('#doc-cpr').setCustomValidity(this.fileCount > MAX_FILES ? fmt(M.max_files, { max: MAX_FILES }) : '');
        },
        messageFor(el) {
            const v = el.validity;
            if (v.customError) return el.validationMessage;
            if (v.valueMissing) return el.type === 'checkbox' ? M.required_tick : (el.type === 'radio' || el.tagName === 'SELECT') ? M.required_choice : M.required;
            if (v.typeMismatch) return M.email;
            if (v.patternMismatch) return M.phone;
            if (v.tooLong) return M.too_long;
            return M.complete_step;
        },
        /** Every field that isn't right in step n, one per radio group or date. */
        invalidIn(n) {
            this.customChecks();
            const seen = new Set();
            return this.fieldsIn(n).filter((el) => {
                if (el.checkValidity()) return false;
                const group = el.type === 'radio' ? 'radio:' + el.name : (el.closest('[data-date-parts]') ? 'date:' + el.closest('[data-date-parts]').dataset.dateParts : el);
                if (seen.has(group)) return false;
                seen.add(group);
                return true;
            });
        },
        labelOf(el) {
            return el.dataset.label || el.closest('[data-label]')?.dataset.label || el.name;
        },
        /** Has the parent put anything in step n (apart from what the page presets)? */
        startedIn(n) {
            for (const el of this.section(n).querySelectorAll('input, select, textarea')) {
                if (el.type === 'hidden' || el.matches(':disabled')) continue;
                if (el.type === 'file') { if (el.files.length) return true; continue; }
                if (el.type === 'radio' || el.type === 'checkbox') {
                    if (el.checked && PRESET[el.name] !== el.value) return true;
                    continue;
                }
                const value = String(el.value).trim();
                if (value !== '' && PRESET[el.name] !== value) return true;
            }
            return false;
        },
        /** The field a server error key belongs to ("father.phone" is father[phone]), if the page has one. */
        elFor(key) {
            const base = String(key).replace(/\.\d+$/, '');
            const bracket = base.replace(/\.(\w+)/g, '[$1]');
            for (const name of [bracket, bracket + '[]', base + '_day', base + '_choice']) {
                // A hidden input (the wording check) is no field to fill in: its message stays a note.
                const found = [...this.$root.querySelectorAll('[name="' + name + '"]')].filter((el) => !el.disabled && el.type !== 'hidden');
                if (found.length) return found.find((el) => el.required) || found[0];
            }
            return null;
        },
        /** The parent changed this field: the server's message about it no longer holds. */
        clearFlags(target) {
            if (!target || !target.name) return;
            const wrap = target.closest?.('[data-date-parts]');
            for (const f of this.flags) {
                if (!f.el) continue;
                const fWrap = f.el.closest('[data-date-parts]');
                if (f.el === target || f.el.name === target.name || (wrap && fWrap === wrap)) this.dismissed[f.key] = true;
            }
        },
        /**
         * Works out, for every step, what is still to complete: the fields the server requires that
         * are empty or wrong, plus what the server refused and the parent hasn't changed since.
         */
        refresh() {
            const status = {};
            let total = 0;
            for (let n = 1; n <= 4; n++) {
                const bad = this.invalidIn(n);
                const items = bad.map((el) => ({ step: n, el, text: this.labelOf(el) + ': ' + this.messageFor(el) }));
                const notes = [];
                for (const f of this.flags.filter((x) => x.step === n && !this.dismissed[x.key])) {
                    if (!f.el) notes.push(M.server_note + ' ' + f.message);
                    else if (!bad.includes(f.el)) items.push({ step: n, el: f.el, text: this.labelOf(f.el) + ': ' + f.message });
                }
                status[n] = { items, notes, started: this.startedIn(n) };
                total += items.length;
            }
            this.status = status;
            this.total = total;
        },
        refreshSoon() {
            clearTimeout(this.timer);
            // After Alpine has shown or hidden the fields that apply to this child.
            this.timer = setTimeout(() => this.refresh(), 150);
        },
        stateOf(n) {
            const s = this.status[n];
            if (!s) return '';
            return s.items.length === 0 ? 'done' : (s.started ? 'to_fix' : 'not_started');
        },
        stateText(n) {
            const state = this.stateOf(n);
            if (state === 'done') return M.state_done;
            if (state === 'not_started') return M.state_not_started;
            return state === 'to_fix' ? fmt(M.state_to_fix, { n: this.status[n].items.length }) : '';
        },
        stateClass(n) {
            return {
                done: 'bg-brand-soft text-brand border-brand-soft',
                to_fix: 'bg-warning-soft text-ink border-warning-line',
            }[this.stateOf(n)] || 'bg-white text-neutral-600 border-neutral-200';
        },
        get canSubmit() { return this.total === 0; },
        get submitWhy() {
            if (this.total === 0) return M.missing_none;
            return this.total === 1 ? M.submit_why_one : fmt(M.submit_why_many, { n: this.total });
        },
        /** What is missing, grouped by step, for the list under Submit. */
        get missingGroups() {
            return [1, 2, 3, 4]
                .map((n) => ({ step: n, title: (M.titles || {})[n] || '', items: this.status[n].items, notes: this.status[n].notes }))
                .filter((g) => g.items.length || g.notes.length);
        },
        /** A list item: open its step and put the cursor in the field. */
        focusItem(item) {
            this.go(item.step, false);
            this.$nextTick(() => {
                item.el.focus({ preventScroll: true });
                item.el.scrollIntoView({ block: 'center', behavior: 'smooth' });
            });
        },

        // ── Format checks beside the field, when the parent leaves it ─────────────────────────
        // They only say how a typed value is wrong (phone, e-mail, date); what is merely empty or
        // incomplete is listed under Submit. Nothing here stops the parent moving on.
        checkFormat(event) {
            const el = event.target;
            if (!el.matches || !el.matches('input, select, textarea') || el.type === 'file') return;
            const wrap = el.closest('[data-date-parts]');
            if (wrap) {
                if (event.relatedTarget && wrap.contains(event.relatedTarget)) return; // still inside the date
                const first = wrap.querySelector('select');
                const problem = this.dateProblem(wrap);
                if (problem && [...wrap.querySelectorAll('select')].some((x) => x.value !== '')) this.markField(first, problem);
                else this.clearFieldError(first);
                return;
            }
            const value = String(el.value ?? '').trim();
            if (value === '' || el.type === 'checkbox' || el.type === 'radio') return;
            let problem = '';
            if (el.matches('[data-phone]') && !phoneIsValid(value)) problem = M.phone;
            else if (el.type === 'email' && !el.checkValidity()) problem = M.email;
            if (problem) this.markField(el, problem);
            else this.clearFieldError(el);
        },
        markField(el, message) {
            el.setAttribute('aria-invalid', 'true');
            const field = el.closest('[data-field]');
            if (!field) return;
            let note = field.querySelector(':scope > [data-field-error]');
            if (!note) {
                note = document.createElement('p');
                note.className = 'text-xs text-danger mt-1 font-semibold';
                note.setAttribute('data-field-error', '');
                field.appendChild(note);
            }
            note.textContent = message;
        },
        clearFieldError(el) {
            if (!el || !el.closest) return;
            el.removeAttribute('aria-invalid');
            const field = el.closest('[data-field]');
            field?.querySelector(':scope > [data-field-error]')?.remove();
            field?.querySelector(':scope > [data-server-error]')?.remove();
        },

        // ── Moving between steps: always allowed ─────────────────────────────────────────────
        go(n, scroll = true) {
            this.step = n;
            this.refresh();
            if (n === 5) this.buildReview();
            this.saveDraft();
            if (scroll) this.$nextTick(() => this.$root.scrollIntoView({ block: 'start', behavior: 'smooth' }));
        },
        next() { this.go(Math.min(5, this.step + 1)); },
        submit(event) {
            // One send at a time, and never while something is missing (Enter, a script, a double click).
            if (this.sending) { event.preventDefault(); return; }
            if (this.step < 5) { event.preventDefault(); this.next(); return; }
            this.refresh();
            if (!this.canSubmit) {
                event.preventDefault();
                this.$nextTick(() => this.$root.querySelector('[data-missing-list]')?.focus());
                return;
            }
            this.saveDraft();
            this.sending = true;
        },

        // ── The Review step ───────────────────────────────────────────────────────────────────
        buildReview() {
            const notGiven = M.not_given;
            const shown = (el) => !el.closest('fieldset:disabled') && !el.querySelector?.(':scope > fieldset:disabled');
            const parts = [];
            for (let n = 1; n <= 4; n++) {
                const rows = [];
                for (const el of this.section(n).querySelectorAll('[data-review]')) {
                    if (!shown(el)) continue;
                    const kind = el.dataset.review;
                    const label = this.labelOf(el);
                    let value = '';
                    if (kind === 'text') {
                        if (el.id === 'mother-address' && this.sameAddress) { rows.push({ label, value: M.same_address }); continue; }
                        if (el.matches(':disabled')) continue;
                        value = el.tagName === 'SELECT' ? (el.value === '' ? '' : el.selectedOptions[0]?.text || '') : el.value.trim();
                        if (value === '' && !el.required) continue;
                    } else if (kind === 'date') {
                        const [d, m, y] = [...el.querySelectorAll('select')];
                        value = d.value && m.value && y.value ? d.value + ' ' + m.selectedOptions[0].text + ' ' + y.value : '';
                        if (value === '' && !d.required) continue;
                    } else if (kind === 'radio') {
                        const checked = el.querySelector('input[type=radio]:checked');
                        value = checked ? checked.closest('label').innerText.trim() : '';
                    } else if (kind === 'check') {
                        const box = el.querySelector('input[type=checkbox]');
                        const names = [...el.querySelectorAll('input[type=file]')].flatMap((f) => [...f.files].map((file) => file.name));
                        value = (box.checked ? M.ticked : M.not_ticked) + (names.length ? ' · ' + names.join(', ') : '');
                    } else if (kind === 'statements') {
                        const boxes = [...el.querySelectorAll('input[type=checkbox]')];
                        value = fmt(M.statements, { n: boxes.filter((b) => b.checked).length, total: boxes.length });
                    } else if (kind === 'tick') {
                        value = el.querySelector('input[type=checkbox]').checked ? M.ticked : M.not_ticked;
                    }
                    rows.push({ label, value: value === '' ? notGiven : value, empty: value === '' });
                }
                parts.push({ step: n, title: (M.titles || {})[n] || '', rows });
            }
            this.review = parts;
        },

        // ── Files ─────────────────────────────────────────────────────────────────────────────
        countFiles() {
            this.fileCount = [...this.$root.querySelectorAll('input[type=file]')].filter((el) => !el.matches(':disabled')).reduce((n, el) => n + el.files.length, 0);
        },
        // Photos over 5 MB are made smaller here; a PDF over 5 MB, or any other file type, is refused.
        async files(event) {
            const input = event.target;
            const note = input.parentElement.querySelector('[data-file-note]');
            const kept = new DataTransfer();
            const messages = [];
            let refused = false;
            for (const file of input.files) {
                const isImage = ['image/jpeg', 'image/png'].includes(file.type);
                if (!isImage && file.type !== 'application/pdf') { messages.push(fmt(M.not_type, { name: file.name })); refused = true; continue; }
                if (file.size <= MAX_BYTES) { kept.items.add(file); continue; }
                if (!isImage) { messages.push(fmt(M.pdf_large, { name: file.name })); refused = true; continue; }
                const smaller = await this.shrink(file);
                if (smaller && smaller.size <= MAX_BYTES) { kept.items.add(smaller); messages.push(fmt(M.made_smaller, { name: file.name })); }
                else { messages.push(fmt(M.too_large, { name: file.name })); refused = true; }
            }
            input.files = kept.files;
            note.textContent = messages.join(' ');
            note.className = 'text-xs mt-1 ' + (refused ? 'text-danger' : 'text-neutral-500');
            this.countFiles();
            this.refreshSoon();
        },
        async shrink(file) {
            try {
                const bitmap = await createImageBitmap(file);
                for (const [side, quality] of [[2400, 0.85], [1800, 0.75], [1400, 0.7]]) {
                    const scale = Math.min(1, side / Math.max(bitmap.width, bitmap.height));
                    const canvas = document.createElement('canvas');
                    canvas.width = Math.round(bitmap.width * scale);
                    canvas.height = Math.round(bitmap.height * scale);
                    canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
                    const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', quality));
                    if (blob && blob.size <= MAX_BYTES) return new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' });
                }
            } catch (e) { /* the browser can't read it: refused by the caller */ }
            return null;
        },
    };
};
