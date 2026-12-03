{{--
    A period's agreement wording (R4c, section 11.3): Part III statements and the Part IV paragraph, in
    English and Myanmar. Add, edit, reorder and remove statements; nothing is saved until "Save
    wording". The preview shows the wording as the public form does in each language: in Myanmar the
    Myanmar text comes first. **bold** is the only formatting, and the preview escapes everything
    else just as ApplicationForm::emphasis() does.
--}}
@php
    $input = 'w-full rounded-lg border border-neutral-200 bg-white px-3 py-2 text-sm min-h-[44px]';
    $btn = 'rounded-lg border border-neutral-300 bg-white px-3 py-2 text-sm font-semibold min-h-[44px] min-w-[44px] disabled:opacity-40';
    $start = [
        'student' => collect($texts['student'])->values()->map(fn ($s) => ['en' => (string) ($s['en'] ?? ''), 'my' => (string) ($s['my'] ?? '')])->all(),
        'parent' => ['en' => (string) ($texts['parent']['en'] ?? ''), 'my' => (string) ($texts['parent']['my'] ?? '')],
        'errors' => collect($errors->getMessages())->map(fn ($m) => $m[0])->all(),
        'max' => $limits['max'],
    ];
@endphp
<x-app-layout :title="'Agreement wording: '.$period->academicYear->year_label" subtitle="Parts III and IV of the application form, in English and Myanmar." :badge="ucfirst(str_replace('_', ' ', $role))" :role="$role">
    <div class="rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-neutral-800" data-own-copy>
        Each application keeps its own copy of the wording it agreed to, so a change here never changes an application already sent
        ({{ $applications }} {{ Str::plural('application', $applications) }} in this period so far). Parents with the form open when you save are asked to read the new wording and tick again.
    </div>

    {{-- Errors are listed by the layout at the top, and under each field below. --}}

    <form method="POST" action="{{ route('admissions.periods.wording.update', $period) }}" class="space-y-4" x-data="agreementEditor(@js($start))" data-wording-form>
        @csrf @method('PUT')

        <x-card title="Part III: the student's statements" subtitle="Numbered 3.1, 3.2 … in the order shown. Put two stars around words to show them in bold, **like this**; nothing else is formatted.">
            <ol class="space-y-4" data-statements>
                <template x-for="(s, i) in student" :key="s.uid">
                    <li class="rounded-xl border border-neutral-200 p-3 sm:p-4" data-statement>
                        <div class="flex flex-wrap items-center gap-2 mb-2">
                            <span class="font-bold text-ink mr-auto" x-text="'3.' + (i + 1)" data-statement-code></span>
                            <button type="button" class="{{ $btn }}" @click="move(i, -1)" :disabled="i === 0" :aria-label="'Move 3.' + (i + 1) + ' up'" data-up>↑</button>
                            <button type="button" class="{{ $btn }}" @click="move(i, 1)" :disabled="i === student.length - 1" :aria-label="'Move 3.' + (i + 1) + ' down'" data-down>↓</button>
                            <button type="button" class="{{ $btn }} text-danger border-danger-line" @click="remove(i)" :disabled="student.length === 1" data-remove>Remove</button>
                        </div>
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-semibold mb-1" :for="'st-' + s.uid + '-en'">English</label>
                                <textarea :id="'st-' + s.uid + '-en'" :name="'student[' + i + '][en]'" x-model="s.en" @input="s.errEn = null" rows="3" maxlength="{{ $limits['statement']['en'] }}" required class="{{ $input }}" data-en></textarea>
                                <p class="text-xs text-danger mt-1" x-show="s.errEn" x-text="s.errEn" data-field-error></p>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold mb-1" :for="'st-' + s.uid + '-my'">Myanmar <span class="font-normal text-neutral-500">(optional)</span></label>
                                <textarea :id="'st-' + s.uid + '-my'" :name="'student[' + i + '][my]'" x-model="s.my" @input="s.errMy = null" rows="3" maxlength="{{ $limits['statement']['my'] }}" lang="my" class="{{ $input }} font-public" data-my></textarea>
                                <p class="text-xs text-danger mt-1" x-show="s.errMy" x-text="s.errMy" data-field-error></p>
                            </div>
                        </div>
                    </li>
                </template>
            </ol>
            <div class="mt-4 flex flex-wrap items-center gap-3">
                <button type="button" class="{{ $btn }}" @click="add()" :disabled="student.length >= max" data-add>Add a statement</button>
                <span class="text-xs text-neutral-500" x-text="student.length + ' of at most ' + max + ' statements'"></span>
            </div>
        </x-card>

        <x-card title="Part IV: the parent's agreement">
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-3">
                <div>
                    <label for="parent-en" class="block text-xs font-semibold mb-1">English</label>
                    <textarea id="parent-en" name="parent[en]" x-model="parent.en" @input="errors['parent.en'] = null" rows="7" maxlength="{{ $limits['parent']['en'] }}" required class="{{ $input }}"></textarea>
                    <p class="text-xs text-danger mt-1" x-show="errors['parent.en']" x-text="errors['parent.en']" data-field-error></p>
                </div>
                <div>
                    <label for="parent-my" class="block text-xs font-semibold mb-1">Myanmar <span class="font-normal text-neutral-500">(optional)</span></label>
                    <textarea id="parent-my" name="parent[my]" x-model="parent.my" @input="errors['parent.my'] = null" rows="7" maxlength="{{ $limits['parent']['my'] }}" lang="my" class="{{ $input }} font-public"></textarea>
                    <p class="text-xs text-danger mt-1" x-show="errors['parent.my']" x-text="errors['parent.my']" data-field-error></p>
                </div>
            </div>
        </x-card>

        <x-card title="Preview" subtitle="As parents see it on the form. Changes show here as you type; nothing is saved yet.">
            <div class="flex gap-2 mb-4" role="tablist">
                <button type="button" role="tab" class="rounded-lg px-4 py-2 text-sm font-semibold min-h-[44px] border" :class="lang === 'en' ? 'bg-brand text-white border-brand' : 'bg-white border-neutral-300'" :aria-selected="lang === 'en'" @click="lang = 'en'" data-preview-tab="en">English</button>
                <button type="button" role="tab" class="rounded-lg px-4 py-2 text-sm font-semibold min-h-[44px] border font-public" :class="lang === 'my' ? 'bg-brand text-white border-brand' : 'bg-white border-neutral-300'" :aria-selected="lang === 'my'" @click="lang = 'my'" data-preview-tab="my">မြန်မာ</button>
            </div>
            <div class="font-public" :lang="lang" data-preview>
                <ul class="space-y-2">
                    <template x-for="(s, i) in student" :key="'p' + s.uid">
                        <li class="flex items-start gap-3 rounded-lg border border-neutral-200 px-3 py-2.5" data-preview-statement>
                            <span class="mt-1 w-5 h-5 shrink-0 rounded border border-neutral-400" aria-hidden="true"></span>
                            <span class="text-sm"><span class="font-semibold" x-text="'3.' + (i + 1)"></span>
                                <span x-html="bold(first(s))" data-preview-first></span>
                                <span class="block text-neutral-600 mt-0.5" x-show="then(s)" x-html="bold(then(s))"></span></span>
                        </li>
                    </template>
                </ul>
                <div class="mt-4 flex items-start gap-3 rounded-lg border border-neutral-200 px-3 py-2.5" data-preview-parent>
                    <span class="mt-1 w-5 h-5 shrink-0 rounded border border-neutral-400" aria-hidden="true"></span>
                    <span class="text-sm"><span x-html="bold(first(parent))"></span>
                        <span class="block text-neutral-600 mt-1" x-show="then(parent)" x-html="bold(then(parent))"></span></span>
                </div>
            </div>
        </x-card>

        <div class="flex flex-wrap gap-3 items-center">
            <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-6 py-3 text-sm min-h-[44px]" data-save-wording>Save wording</button>
            <a href="{{ route('admissions.periods.wording.edit', $period) }}" class="text-sm font-semibold text-neutral-500" data-undo>Undo unsaved changes</a>
            <a href="{{ route('admissions.periods.index') }}" class="text-sm font-semibold text-neutral-500">Back to periods</a>
        </div>
    </form>

    <script>
        window.agreementEditor = function (cfg) {
            let next = 0;
            const item = (s, i) => ({ uid: ++next, en: s.en, my: s.my, errEn: cfg.errors[`student.${i}.en`] || null, errMy: cfg.errors[`student.${i}.my`] || null });
            return {
                student: cfg.student.map(item),
                parent: { ...cfg.parent },
                errors: { 'parent.en': cfg.errors['parent.en'] || null, 'parent.my': cfg.errors['parent.my'] || null },
                max: cfg.max,
                lang: 'en',
                add() {
                    if (this.student.length >= this.max) return;
                    this.student.push({ uid: ++next, en: '', my: '', errEn: null, errMy: null });
                    this.$nextTick(() => document.getElementById(`st-${next}-en`)?.focus());
                },
                remove(i) { if (this.student.length > 1) this.student.splice(i, 1); },
                move(i, by) {
                    const j = i + by;
                    if (j < 0 || j >= this.student.length) return;
                    const [s] = this.student.splice(i, 1);
                    this.student.splice(j, 0, s);
                },
                // The public form: in Myanmar the Myanmar text first (when there is one), the other under it.
                first(t) { return this.lang === 'my' && t.my.trim() ? t.my : t.en; },
                then(t) { return this.lang === 'my' && t.my.trim() ? t.en : t.my; },
                // Same as ApplicationForm::emphasis(): escape everything, then **text** in bold.
                bold(text) {
                    const safe = String(text ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
                    return safe.replace(/\*\*([\s\S]+?)\*\*/g, '<strong>$1</strong>');
                },
            };
        };
    </script>
</x-app-layout>
