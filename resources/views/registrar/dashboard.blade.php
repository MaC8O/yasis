<x-app-layout title="Registrar Dashboard" subtitle="Manage student records, enrollment, guardians, sections & homeroom, transcripts & certificates, and student exits." badge="Registrar" role="registrar">
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
        <x-stat-tile label="Active students" :href="route('registrar.students.index')" color="blue">{{ number_format($activeStudents) }}</x-stat-tile>
        <x-stat-tile label="Guardian link rate" :href="route('registrar.guardians.index')" color="yellow">{{ $guardianLinkRate }}%</x-stat-tile>
        <x-stat-tile label="Total guardians" :href="route('registrar.guardians.index')" color="green">{{ number_format($totalGuardians) }}</x-stat-tile>
        <x-stat-tile label="Documents queue" :href="route('registrar.documents.index')" color="pink">{{ number_format($documentsQueue) }}</x-stat-tile>
    </div>

    {{-- R4b: online registration at a glance; PR C2: only while online registration is on. --}}
    @if ($onlineRegistration)
    <x-card title="Online registration" data-registration-card>
        <div class="flex flex-col sm:flex-row sm:items-center gap-3">
            <div class="flex-1 min-w-0">
                @if ($registrationPeriod)
                    <p class="font-semibold">{{ $registrationPeriod->academicYear->year_label }}</p>
                    <p class="text-sm {{ $registrationPeriod->isOpen() ? 'text-success' : 'text-neutral-700' }}" data-registration-state>{{ \App\Services\Admissions\AdmissionPeriodService::stateLabel($registrationPeriod) }} <span class="text-neutral-500">· Yangon time</span></p>
                @else
                    <p class="text-sm text-neutral-700" data-registration-state>No period open or planned. The public form says registration is closed.</p>
                @endif
                @if ($registrationPeriod)
                    <p class="text-sm text-neutral-600 mt-1"><span class="font-semibold" data-applications-waiting>{{ $applicationsWaiting }}</span> {{ Str::plural('application', $applicationsWaiting) }} for {{ $registrationPeriod->academicYear->year_label }} waiting for review</p>
                @endif
                @if ($applicationsWaitingElsewhere)
                    <p class="text-sm text-neutral-600 mt-1" data-applications-waiting-elsewhere><span class="font-semibold">{{ $applicationsWaitingElsewhere }}</span> {{ Str::plural('application', $applicationsWaitingElsewhere) }} {{ $registrationPeriod ? 'in other periods' : '' }} waiting for review: choose the period on <a href="{{ route('admissions.applications.index') }}" class="text-brand underline">Applications</a>.</p>
                @endif
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('admissions.applications.index', $registrationPeriod ? ['period' => $registrationPeriod->id] : []) }}" class="bg-brand text-white rounded-lg px-4 py-2 text-sm font-semibold min-h-[44px] inline-flex items-center">Applications</a>
                <a href="{{ route('admissions.periods.index') }}" class="rounded-lg border border-neutral-300 bg-white px-4 py-2 text-sm font-semibold min-h-[44px] inline-flex items-center">Registration periods</a>
            </div>
        </div>
    </x-card>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <x-card title="Registrar work queue" subtitle="Daily record and enrollment tasks.">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-neutral-500 border-b border-neutral-200">
                        <th class="py-2 font-semibold">Task</th>
                        <th class="py-2 font-semibold">Count</th>
                        <th class="py-2 font-semibold">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <tr class="border-b border-neutral-100">
                        <td class="py-2.5">Students missing guardian</td>
                        <td class="py-2.5">{{ $missingGuardian }}</td>
                        <td class="py-2.5"><a href="{{ route('registrar.students.index') }}" class="tap text-xs font-semibold text-brand hover:underline">Review</a></td>
                    </tr>
                    <tr class="border-b border-neutral-100">
                        <td class="py-2.5">Document requests queued</td>
                        <td class="py-2.5">{{ $documentsQueue }}</td>
                        <td class="py-2.5"><a href="{{ route('registrar.documents.index') }}" class="tap text-xs font-semibold text-brand hover:underline">Prepare</a></td>
                    </tr>
                    <tr class="border-b border-neutral-100">
                        <td class="py-2.5">Promotion batches pending co-approval</td>
                        <td class="py-2.5">{{ $pendingPromotions }}</td>
                        <td class="py-2.5"><a href="{{ route('registrar.promotions.index') }}" class="tap text-xs font-semibold text-brand hover:underline">View</a></td>
                    </tr>
                    @if ($waitingPromotions > 0)
                        <tr class="border-b border-neutral-100" data-waiting-promotions>
                            <td class="py-2.5">Students waiting for a promotion decision<span class="block text-xs text-neutral-500">Skipped by their class's batch, or added to the class after it.</span></td>
                            <td class="py-2.5">{{ $waitingPromotions }}</td>
                            <td class="py-2.5"><a href="{{ route('registrar.promotions.index') }}" class="tap text-xs font-semibold text-brand hover:underline">Decide</a></td>
                        </tr>
                    @endif
                    <tr class="border-b border-neutral-100" data-without-track>
                        <td class="py-2.5">Students without a track<span class="block text-xs text-neutral-500">They are on both tracks' lesson lists until a track is set.</span></td>
                        <td class="py-2.5">{{ $withoutTrack }}</td>
                        <td class="py-2.5"><a href="{{ $withoutTrackLink }}" class="tap text-xs font-semibold text-brand hover:underline" data-set-tracks>Set tracks</a></td>
                    </tr>
                    <tr>
                        <td class="py-2.5">Absence classifications needing correction</td>
                        <td class="py-2.5">{{ $needsCorrection }}</td>
                        <td class="py-2.5"><a href="{{ route('registrar.attendance-corrections.index') }}" class="tap text-xs font-semibold text-brand hover:underline">Correct</a></td>
                    </tr>
                </tbody>
            </table>
        </x-card>

        <x-card title="Quick actions">
            {{-- REG-8: jobs with a count, not the menu again. --}}
            <div class="space-y-1 text-sm font-semibold" data-quick-actions>
                <a href="{{ route('registrar.placement.index') }}" class="flex items-center min-h-[44px] text-brand hover:underline">Place students not yet in a class ({{ $unplacedCount }})</a>
                <a href="{{ route('registrar.guardians.index') }}" class="flex items-center min-h-[44px] text-brand hover:underline">Give parents a sign-in ({{ $guardiansWithoutSignIn }} without one)</a>
            </div>
            <a href="{{ route('registrar.students.create') }}" class="inline-block mt-4 bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm hover:bg-brand-dark transition-colors">Register Student</a>
        </x-card>
    </div>

    <x-card title="Enrollment by class" subtitle="Students in each class this school year, in grade order.">
        <x-chart.bar-list :items="$enrollmentByClass" label-width="w-32" />
    </x-card>

    <x-card title="Recent record activity" subtitle="Latest registrar actions.">
        <table class="w-full text-sm">
            <thead>
                <tr class="text-left text-neutral-500 border-b border-neutral-200">
                    <th class="py-2 font-semibold">Time</th>
                    <th class="py-2 font-semibold">By</th>
                    <th class="py-2 font-semibold">Action</th>
                    <th class="py-2 font-semibold">Entity</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($recentActivity as $log)
                    <tr class="border-b border-neutral-100 last:border-0">
                        <td class="py-2.5">{{ $log->created_at->format('j M, H:i') }}</td>
                        <td class="py-2.5">{{ $log->user?->name ?? '—' }}</td>
                        <td class="py-2.5">{{ $log->action }}</td>
                        <td class="py-2.5 text-neutral-500">{{ $log->entity_type }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="py-4 text-neutral-400">No activity recorded yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </x-card>
</x-app-layout>
