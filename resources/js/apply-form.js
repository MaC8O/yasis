/*
 * The public application form (/apply, R4): five steps, checks before moving on, a Review step,
 * and a draft of the typed text kept in this browser only. Loaded before Alpine starts (it is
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
        problem: '',
        sending: false,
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
            const edited = (event) => this.clearFieldError(event.target);
            this.$root.addEventListener('input', edited);
            this.$root.addEventListener('change', edited);
            this.$root.addEventListener('keydown', (event) => {
                // Enter in a text box moves on, it doesn't send the form from an early step.
                if (event.key === 'Enter' && event.target.tagName === 'INPUT' && this.step < 5) {
                    event.preventDefault();
                    this.next();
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

        // ── Checks ────────────────────────────────────────────────────────────────────────────
        fieldsIn(n) {
            return [...this.section(n).querySelectorAll('input, select, textarea')]
                .filter((el) => el.type !== 'hidden' && !el.matches(':disabled'));
        },
        customChecks() {
            const $ = (sel) => this.$root.querySelector(sel);
            this.$root.querySelectorAll('[data-phone]').forEach((el) => el.setCustomValidity(phoneIsValid(el.value) ? '' : M.phone));
            this.$root.querySelectorAll('[data-date-parts]').forEach((wrap) => {
                const [d, m, y] = [...wrap.querySelectorAll('select')];
                let problem = '';
                const chosen = [d, m, y].filter((s) => s.value !== '').length;
                if (chosen > 0 && chosen < 3) problem = M.date;
                else if (chosen === 3) {
                    const date = new Date(+y.value, +m.value - 1, +d.value);
                    if (date.getMonth() !== +m.value - 1) problem = M.date_invalid;
                    // QA finding 3: a date that must be in the past (the school's today, from the server).
                    else if (wrap.dataset.before) {
                        const iso = [y.value, String(m.value).padStart(2, '0'), String(d.value).padStart(2, '0')].join('-');
                        if (iso >= wrap.dataset.before) problem = wrap.dataset.beforeMessage;
                    }
                }
                d.setCustomValidity(problem);
            });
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
        /** The problems listed at the top of the step, and each one beside its field. */
        showProblems(n, list) {
            this.step = n;
            const box = this.section(n).querySelector('[data-step-errors]');
            box.innerHTML = '';
            box.className = 'rounded-xl bg-danger-soft border border-danger-line text-danger text-sm px-4 py-3';
            box.setAttribute('role', 'alert');
            const title = document.createElement('p');
            title.className = 'font-semibold';
            title.textContent = M.step_problems;
            const ul = document.createElement('ul');
            ul.className = 'list-disc list-inside mt-1 space-y-0.5';
            for (const el of list) {
                const message = this.messageFor(el);
                const li = document.createElement('li');
                const link = document.createElement('a');
                link.href = '#';
                link.className = 'underline';
                link.textContent = this.labelOf(el) + ': ' + message;
                link.addEventListener('click', (event) => { event.preventDefault(); el.focus(); });
                li.appendChild(link);
                ul.appendChild(li);
                this.markField(el, message);
            }
            box.append(title, ul);
            this.problem = '';
            this.$nextTick(() => { box.scrollIntoView({ block: 'start', behavior: 'smooth' }); list[0]?.focus({ preventScroll: true }); });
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
            el.closest('[data-field]')?.querySelector(':scope > [data-field-error]')?.remove();
        },
        clearProblems(n) {
            const box = this.section(n)?.querySelector('[data-step-errors]');
            if (box) { box.innerHTML = ''; box.className = 'hidden'; }
        },

        // ── Moving between steps ──────────────────────────────────────────────────────────────
        go(n) {
            this.problem = '';
            this.step = n;
            if (n === 5) this.buildReview();
            this.saveDraft();
            this.$nextTick(() => this.$root.scrollIntoView({ block: 'start', behavior: 'smooth' }));
        },
        next() {
            const bad = this.invalidIn(this.step);
            if (bad.length) { this.showProblems(this.step, bad); return; }
            this.clearProblems(this.step);
            this.go(this.step + 1);
        },
        /** The step buttons: back freely, forward only through steps that are complete. */
        jump(n) {
            for (let s = this.step; s < n && s <= 4; s++) {
                const bad = this.invalidIn(s);
                if (bad.length) { this.showProblems(s, bad); return; }
                this.clearProblems(s);
            }
            this.go(n);
        },
        submit(event) {
            if (this.step < 5) { event.preventDefault(); this.next(); return; }
            for (let n = 1; n <= 4; n++) {
                const bad = this.invalidIn(n);
                if (bad.length) { event.preventDefault(); this.showProblems(n, bad); return; }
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
