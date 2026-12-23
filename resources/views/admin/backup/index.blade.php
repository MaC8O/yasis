<x-app-layout title="Data & Backup" subtitle="Backup status, on-demand data snapshots, and data-retention actions." badge="Admin" role="admin">
    <div class="grid grid-cols-2 sm:grid-cols-3 gap-4">
        <x-stat-tile label="Last database backup" :href="route('admin.settings.index').'#backups'" color="{{ $backup ? 'green' : 'pink' }}">{{ $backup ? $backup['at']->diffForHumans() : 'None found' }}</x-stat-tile>
        <x-stat-tile label="Database backups kept" color="blue">{{ $backup['count'] ?? 0 }}</x-stat-tile>
        <x-stat-tile label="Last data snapshot" color="pink">{{ $lastExportAt ? $lastExportAt->diffForHumans() : 'Never' }}</x-stat-tile>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <x-card title="On-demand data snapshot" subtitle="A ZIP of CSV exports of the core tables for offline review. It is not a backup.">
            <div class="space-y-1.5 mb-5">
                @foreach ($recordCounts as $label => $count)
                    <div class="flex items-center justify-between text-sm border-b border-neutral-100 last:border-0 py-1.5">
                        <span class="text-neutral-500">{{ $label }}</span>
                        <span class="font-semibold tabular-nums">{{ number_format($count) }}</span>
                    </div>
                @endforeach
            </div>
            <form method="POST" action="{{ route('admin.export-snapshot') }}" class="space-y-4">
                @csrf
                <input type="hidden" name="_form" value="export">
                <x-own-password id="export-password" :errors="old('_form') === 'export' ? $errors->get('current_password') : []" />
                <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm min-h-[44px] hover:bg-brand-dark transition-colors">Generate &amp; download snapshot (ZIP)</button>
            </form>
            <p class="text-xs text-neutral-400 mt-3">Includes {{ count($snapshotTables) }} tables. Last generated: {{ $lastExportAt ? $lastExportAt->format('j M Y, H:i') : 'never' }}.</p>
        </x-card>

        <x-card title="What's in a snapshot" subtitle="Tables exported as CSV inside the ZIP.">
            <div class="flex flex-wrap gap-1.5">
                @foreach ($snapshotTables as $table)
                    <span class="inline-block rounded-md bg-neutral-100 text-neutral-600 text-xs font-medium px-2 py-1">{{ $table }}</span>
                @endforeach
            </div>
            <p class="mt-4 text-sm font-semibold">Left out</p>
            <ul class="mt-1 list-disc pl-5 text-sm text-neutral-600 space-y-0.5" data-left-out>
                @foreach ($leftOut as $item)
                    <li>{{ $item }}</li>
                @endforeach
            </ul>
        </x-card>
    </div>

    <x-card title="Sun ledger files" subtitle="The Account Listings the Treasurer imported, kept privately (real names and balances). Back up storage/app/private/fee-imports together with the database.">
        @if ($ledgerFiles->isEmpty())
            <p class="text-sm text-neutral-400">None stored.</p>
        @else
            <ul class="divide-y divide-neutral-100 text-sm">
                @foreach ($ledgerFiles as $file)
                    <li class="py-2 flex flex-wrap justify-between gap-2">
                        <span><span class="font-medium break-all">{{ $file->source_file }}</span> <span class="text-neutral-500">· {{ $file->yearLabel() }} · imported {{ $file->created_at->format('j M Y') }}{{ $file->isReverted() ? ' · reverted' : '' }}</span></span>
                        <a href="{{ route('admin.ledger-files.download', $file) }}" class="text-xs font-semibold text-brand hover:underline">Download</a>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-card>

    <x-card title="Data retention & erasure" subtitle="§6.2 — action an erasure request against a student or guardian. Records are anonymized, never hard-deleted; academic history is retained without PII. This action is audited.">
        <form method="POST" action="{{ route('admin.retention-actions.store') }}" onsubmit="return confirm('Erase and anonymize this record? This cannot be undone.');" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 items-start">
            @csrf
            <div>
                <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Subject</label>
                <select id="{{ $__fid }}" name="subject_type" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                    <option value="student">Student</option>
                    <option value="guardian" @selected(old('subject_type') === 'guardian')>Guardian</option>
                </select>
            </div>
            <div>
                <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Identifier</label>
                <input id="{{ $__fid }}" type="text" name="identifier" value="{{ old('identifier') }}" placeholder="Student ID / guardian e-mail, phone or G-123" required
                       class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
            </div>
            <div>
                <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Reason</label>
                <input id="{{ $__fid }}" type="text" name="reason" value="{{ old('reason') }}" maxlength="200" required
                       class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
            </div>
            <x-own-password id="erasure-password" :errors="old('_form') === 'export' ? [] : $errors->get('current_password')" />
            <div class="sm:col-span-2 lg:col-span-4 flex flex-wrap items-center gap-x-4 gap-y-2">
                <button type="submit" class="bg-danger text-white font-semibold rounded-lg px-5 py-2.5 text-sm min-h-[44px] hover:bg-danger-dark transition-colors">Action erasure</button>
                <div><x-field-errors :messages="array_merge($errors->get('subject_type'), $errors->get('identifier'), $errors->get('reason'))" /></div>
            </div>
        </form>
    </x-card>

    <x-card title="Recent snapshot exports" subtitle="Audit trail of data snapshots generated.">
        <table class="w-full text-sm">
            <thead>
                <tr class="text-left text-neutral-500 border-b border-neutral-200">
                    <th class="py-2 font-semibold">When</th>
                    <th class="py-2 font-semibold">By</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($lastExportEvents as $event)
                    <tr class="border-b border-neutral-100 last:border-0">
                        <td class="py-2.5">{{ $event->created_at->format('j M Y, H:i') }}</td>
                        <td class="py-2.5">{{ $event->user?->name ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="2" class="py-4 text-neutral-400">No snapshots generated yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </x-card>
</x-app-layout>
