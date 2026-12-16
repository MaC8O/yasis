@use('App\Support\LeaveYear')
<x-app-layout title="Leave Request" subtitle="Submit a leave request and track its approval status." badge="Teacher" role="teacher">
    <x-card>
        <p class="text-sm text-neutral-600 mb-3" data-leave-year>Leave year {{ LeaveYear::describe(LeaveYear::current()) }}. A request counts in the leave year of its first day.</p>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            @foreach ($leaveTypes as $type)
                @php $balance = $balances[$type->id] ?? null; @endphp
                <div class="rounded-2xl border border-neutral-200 px-5 py-4 {{ $type->name === 'Personal' ? 'bg-tint-green' : ($type->name === 'Sick' ? 'bg-tint-blue' : 'bg-neutral-50') }}" data-leave-card="{{ $type->name }}">
                    <p class="font-semibold text-sm">{{ $type->name }} leave
                        @if (! $type->keepsBalance() && $type->pending_question)
                            <span class="ml-1 rounded-full bg-tint-yellow px-2 py-0.5 text-[11px] font-semibold text-tint-yellow-ink" title="Waiting on the school's answer" data-question="{{ $type->pending_question }}">{{ $type->pending_question }}</span>
                        @endif
                    </p>
                    @if (! $balance)
                        <p class="text-xs text-neutral-500 mt-1">No limit{{ $type->is_paid ? '' : ', not paid' }}</p>
                    @else
                        <p class="text-xs text-neutral-500 mt-1">{{ $balance->remaining }} of {{ $balance->allocated }} days left
                            @if ($balance->carried > 0) <span data-carried>({{ $balance->own_days }} + {{ $balance->carried }} carried)</span> @endif
                            @if ($balance->pending > 0) · {{ $balance->pending }} reserved @endif
                        </p>
                    @endif
                </div>
            @endforeach
        </div>
    </x-card>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <x-card title="New leave request" subtitle="Requests route to HR. Pending days are reserved against your balance until decided.">
            @include('leave.partials.split-offer', ['offer' => $splitOffer, 'action' => route('teacher.leave.store'), 'withStaff' => false])
            <form method="POST" action="{{ route('teacher.leave.store') }}" class="space-y-4">
                @csrf
                <div>
                    <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-xs font-semibold text-neutral-500 mb-1">LEAVE TYPE</label>
                    <select id="{{ $__fid }}" name="leave_type_id" required class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                        @foreach ($leaveTypes as $type)
                            <option value="{{ $type->id }}">{{ $type->name }} leave</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-xs font-semibold text-neutral-500 mb-1">FROM</label>
                        <input id="{{ $__fid }}" type="date" name="from_date" required class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                    </div>
                    <div>
                        <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-xs font-semibold text-neutral-500 mb-1">TO</label>
                        <input id="{{ $__fid }}" type="date" name="to_date" required class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                    </div>
                </div>
                <div>
                    <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-xs font-semibold text-neutral-500 mb-1">REASON</label>
                    <textarea id="{{ $__fid }}" name="reason" rows="3" placeholder="Briefly explain the reason for leave..." class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm"></textarea>
                </div>
                <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-6 py-3 text-sm hover:bg-brand-dark transition-colors">Submit request</button>
                <span class="text-xs text-neutral-400 ml-2">Class coverage is arranged by the Registrar.</span>
            </form>
        </x-card>

        <x-card title="My requests" subtitle="Status of your submitted requests.">
            <div class="space-y-4">
                @forelse ($requests as $req)
                    <div x-data="{ editing: false }">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="font-semibold text-sm">{{ $req->leaveType->name }} leave</p>
                                @if ($partner = $req->splitPartner())
                                    <p class="text-xs text-neutral-500" data-split>Part of a split request, with {{ $partner->leaveType->name }} leave ({{ $partner->days }} {{ Str::plural('day', $partner->days) }})</p>
                                @endif
                                <p class="text-xs text-neutral-500">{{ $req->from_date->format('j M') }} – {{ $req->to_date->format('j M') }} · {{ $req->days }} day(s) · applied {{ $req->created_at->format('j M') }}</p>
                            </div>
                            <x-badge :color="$req->status === 'Approved' ? 'green' : ($req->status === 'Rejected' ? 'pink' : ($req->status === 'Cancelled' ? 'blue' : 'yellow'))">
                                {{ $req->status }}
                            </x-badge>
                        </div>
                        @if ($req->status === 'Rejected' && $req->rejection_reason)
                            {{-- HR-2: HR's optional reason. --}}
                            <p class="text-sm text-neutral-700 mt-1" data-rejection-reason><span class="font-semibold">HR's reason:</span> {{ $req->rejection_reason }}</p>
                        @endif
                        @if ($req->status === 'Pending')
                            <div class="flex gap-3 mt-2">
                                <button type="button" @click="editing = !editing" class="text-xs font-semibold text-neutral-700 border border-neutral-300 rounded-lg px-3 py-1.5 hover:bg-neutral-50 transition-colors">Edit</button>
                                <form method="POST" action="{{ route('teacher.leave.cancel', $req) }}" onsubmit="return confirm('Cancel this leave request?');">
                                    @csrf
                                    <button type="submit" class="text-xs font-semibold text-danger border border-danger-line rounded-lg px-3 py-1.5 hover:bg-danger-soft transition-colors">Cancel</button>
                                </form>
                            </div>
                            <form x-show="editing" method="POST" action="{{ route('teacher.leave.update', $req) }}" class="grid grid-cols-3 gap-2 mt-3">
                                @csrf @method('PUT')
                                <input type="date" name="from_date" value="{{ $req->from_date->toDateString() }}" class="rounded-lg border border-neutral-200 bg-neutral-50 px-2 py-1.5 text-xs">
                                <input type="date" name="to_date" value="{{ $req->to_date->toDateString() }}" class="rounded-lg border border-neutral-200 bg-neutral-50 px-2 py-1.5 text-xs">
                                <button type="submit" class="text-xs font-semibold bg-brand text-white rounded-lg px-3 py-1.5 hover:bg-brand-dark transition-colors">Save</button>
                            </form>
                        @else
                            <p class="text-xs text-neutral-400 mt-1">Locked — already decided.</p>
                        @endif
                        <hr class="mt-4 border-neutral-100">
                    </div>
                @empty
                    <p class="text-sm text-neutral-400">No leave requests submitted yet.</p>
                @endforelse
            </div>
        </x-card>
    </div>
</x-app-layout>
