<x-app-layout title="Leave Management" subtitle="Requests, approvals, and leave balances. HR can enter leave on behalf of non-portal staff." badge="{{ $counts['Pending'] }} pending" role="hr_office">
    <x-card title="Enter leave on behalf of staff" subtitle="For non-portal staff (receptionist, maintenance, canteen, etc.) who can't submit their own request.">
        @include('leave.partials.split-offer', ['offer' => $splitOffer, 'action' => route('hr_office.leave.submit-on-behalf'), 'withStaff' => true])
        <form method="POST" action="{{ route('hr_office.leave.submit-on-behalf') }}" class="grid grid-cols-1 sm:grid-cols-5 gap-4 items-end">
            @csrf
            <div>
                <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-xs font-semibold text-neutral-500 mb-1">STAFF</label>
                <select id="{{ $__fid }}" name="staff_id" required class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                    @foreach ($staffList as $member)
                        <option value="{{ $member->id }}">{{ $member->user->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-xs font-semibold text-neutral-500 mb-1">TYPE</label>
                <select id="{{ $__fid }}" name="leave_type_id" required class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                    @foreach ($leaveTypes as $type)
                        <option value="{{ $type->id }}">{{ $type->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-xs font-semibold text-neutral-500 mb-1">FROM</label>
                <input id="{{ $__fid }}" type="date" name="from_date" required class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
            </div>
            <div>
                <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-xs font-semibold text-neutral-500 mb-1">TO</label>
                <input id="{{ $__fid }}" type="date" name="to_date" required class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
            </div>
            <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm hover:bg-brand-dark transition-colors">Submit</button>
            <div class="sm:col-span-5">
                <input type="text" name="reason" aria-label="Reason" placeholder="Reason (e.g. family event, entered by HR on behalf)" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
            </div>
        </form>
    </x-card>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 space-y-6">
            <div class="flex gap-3">
                @foreach (['Pending', 'Approved', 'Rejected'] as $t)
                    <a href="{{ route('hr_office.leave.index', ['tab' => $t]) }}"
                        class="px-4 py-2 rounded-lg text-sm font-semibold {{ $tab === $t ? 'bg-brand text-white' : 'bg-white border border-neutral-200 text-neutral-600' }}">
                        {{ $t }} ({{ $counts[$t] }})
                    </a>
                @endforeach
            </div>

            <x-card>
                <div class="space-y-5">
                    @forelse ($requests as $req)
                        <div class="border-b border-neutral-100 last:border-0 pb-5">
                            <div class="flex items-center justify-between">
                                <div>
                                    <p class="font-semibold">{{ $req->staff->user->name }}</p>
                                    <p class="text-xs text-neutral-500">{{ $req->from_date->format('j M') }} – {{ $req->to_date->format('j M') }} · {{ $req->days }} day(s) · applied {{ $req->created_at->format('j M') }}</p>
                                </div>
                                <x-badge color="blue">{{ $req->leaveType->name }} leave</x-badge>
                            </div>
                            @if ($partner = $req->splitPartner())
                                <p class="text-xs text-neutral-500 mt-1" data-split>Part of a split request, with {{ $partner->leaveType->name }} leave ({{ $partner->from_date->format('j M') }} – {{ $partner->to_date->format('j M') }}, {{ $partner->status }}). Decide each on its own.</p>
                            @endif
                            <p class="text-sm text-neutral-600 mt-2">
                                {{ $req->reason ?? 'No reason given' }}
                                @if ($req->submitted_by !== $req->staff_id)
                                    <span class="text-neutral-400">· entered by HR on behalf</span>
                                @endif
                            </p>
                            @if ($req->status === 'Rejected' && $req->rejection_reason)
                                <p class="text-sm text-neutral-700 mt-1" data-rejection-reason><span class="font-semibold">Why it was rejected:</span> {{ $req->rejection_reason }}</p>
                            @endif
                            @if ($tab === 'Pending')
                                @php $bal = $requestBalances[$req->id] ?? null; @endphp
                                <p class="text-sm mt-1 {{ $bal && $bal->allocated - $bal->used - $bal->pending < 0 ? 'text-danger' : 'text-neutral-700' }}" data-request-balance>
                                    @if (! $req->leaveType->keepsBalance())
                                        {{ $req->leaveType->name }} leave: no limit and no balance; this request is {{ $req->days }} {{ Str::plural('day', $req->days) }}.
                                    @elseif ($bal)
                                        {{ $req->leaveType->name }} leave: {{ $bal->allocated - $bal->used - ($bal->pending - $req->days) }} of {{ $bal->allocated }} {{ Str::plural('day', $bal->allocated) }} left; this request is {{ $req->days }} {{ Str::plural('day', $req->days) }}.
                                    @else
                                        No {{ mb_strtolower($req->leaveType->name) }} leave balance for this leave year.
                                    @endif
                                </p>
                            @endif
                            @if ($tab === 'Pending')
                                <div class="flex flex-wrap items-start gap-3 mt-3">
                                    <form method="POST" action="{{ route('hr_office.leave.approve', $req) }}">
                                        @csrf
                                        <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-4 py-2 text-sm hover:bg-brand-dark transition-colors">Approve</button>
                                    </form>
                                    {{-- LEAD-4 / HR-2: an optional reason, shown to the person affected and kept in the audit entry. --}}
                                    <details class="w-full sm:w-auto" data-reason-fold>
                                        <summary class="tap inline-flex items-center cursor-pointer list-none border border-danger-line text-danger font-semibold rounded-lg px-4 py-2 text-sm hover:bg-danger-soft transition-colors">Reject…</summary>
                                        <form method="POST" action="{{ route('hr_office.leave.reject', $req) }}" class="mt-2 space-y-2 sm:w-80">
                                            @csrf
                                            <label for="reject-leave-{{ $req->id }}" class="block text-xs font-semibold text-neutral-700">@if ($req->staff->user?->hasPortalAccess())Reason (optional, shown to {{ $req->staff->user->name }})@else Reason (optional, kept with the request; {{ $req->staff->user->name ?? 'this staff member' }} has no login, so tell them yourself)@endif</label>
                                            <textarea id="reject-leave-{{ $req->id }}" name="reason" rows="2" maxlength="500" class="w-full rounded-lg border border-neutral-200 px-3 py-2 text-sm"></textarea>
                                            <button type="submit" class="tap border border-danger-line text-danger font-semibold rounded-lg px-4 py-2 text-sm hover:bg-danger-soft transition-colors">Reject</button>
                                        </form>
                                    </details>
                                </div>
                            @endif
                        </div>
                    @empty
                        <p class="text-sm text-neutral-400">No {{ strtolower($tab) }} requests.</p>
                    @endforelse
                </div>
            </x-card>
        </div>

        <x-card title="Leave balances" :subtitle="'Leave year '.\App\Support\LeaveYear::describe(\App\Support\LeaveYear::current()).'. Remaining = allocated − used − pending.'">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-neutral-500 border-b border-neutral-200">
                        <th class="py-2 font-semibold">Staff</th>
                        <th class="py-2 font-semibold">Personal</th>
                        <th class="py-2 font-semibold">Sick</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($balances as $staffId => $rows)
                        <tr class="border-b border-neutral-100 last:border-0">
                            <td class="py-2.5">{{ $rows->first()->staff->user->name }}</td>
                            @foreach (['Personal', 'Sick'] as $typeName)
                                @php $b = $rows->firstWhere('leaveType.name', $typeName); @endphp
                                <td class="py-2.5">{{ $b ? $b->allocated - $b->used - $b->pending : '—' }}d</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="text-xs text-neutral-400 mt-3">Pending requests are already reserved in these balances, so a request that would exceed the remaining figure is blocked at submission.</p>
        </x-card>
    </div>
</x-app-layout>
