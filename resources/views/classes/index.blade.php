{{-- Phase 11a: Classes & Teachers, read-only for the Admin, Principal and VP. The Registrar manages them. --}}
@php
    $badge = ['admin' => 'Admin', 'principal' => 'Principal', 'vp_academic' => 'VP Academic'][$portal] ?? 'Staff';
@endphp
<x-app-layout title="Classes & Teachers" subtitle="Each school year's classes and who teaches what. Read-only: the Registrar manages classes and assignments." :badge="$badge" :role="$portal">
    <div class="space-y-6">
        <x-card>
            <form method="GET" class="flex flex-wrap items-end gap-3">
                <div>
                    <label for="cl-year" class="block text-sm font-semibold mb-1">School year</label>
                    <select id="cl-year" name="academic_year" onchange="this.form.submit()" class="rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm min-h-[44px]">
                        @foreach ($years as $y)
                            <option value="{{ $y->id }}" @selected($year?->id === $y->id)>{{ $y->is_active ? $y->year_label.' (current)' : $y->listLabel() }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="cl-grade" class="block text-sm font-semibold mb-1">Grade level</label>
                    <select id="cl-grade" name="grade" onchange="this.form.submit()" class="rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm min-h-[44px]">
                        <option value="">All grades</option>
                        @foreach ($levels as $l)
                            <option value="{{ $l->code }}" @selected($level?->id === $l->id)>{{ $l->name }}</option>
                        @endforeach
                    </select>
                </div>
                <noscript><button type="submit" class="min-h-[44px] px-4 rounded-lg border border-neutral-200 text-sm font-semibold">Show</button></noscript>
            </form>
        </x-card>

        @include('classes.partials.overview', ['overview' => $overview, 'tab' => $tab, 'manage' => false])
    </div>
</x-app-layout>
