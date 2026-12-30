{{-- Replaces: hrms-java/HRMS/web/admin/manage_leave.jsp (branch feature/el-to-ul-split) --}}
@extends('layouts.admin')

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/action-slots.css') }}" />
@endpush

@section('content')
@if ($adminError || $adminSuccess)
    <div id="adminToast" role="alert"
         class="toast-animate fixed top-5 right-5 z-50 flex items-center gap-3 px-4 py-3 rounded-xl shadow-lg border text-sm font-medium max-w-sm {{ $adminError ? 'bg-red-50 border-red-200 text-red-700' : 'bg-emerald-50 border-emerald-200 text-emerald-700' }}">
        <span class="material-symbols-outlined icon-filled text-base flex-shrink-0">{{ $adminError ? 'error' : 'check_circle' }}</span>
        {{ $adminError ?: $adminSuccess }}
    </div>
@endif

<!-- Tabs -->
<div class="flex items-center gap-2 mb-5">
    <a href="{{ route('admin.leave.manage', ['tab' => 'holidays', 'year' => $year]) }}"
       class="px-4 py-2 rounded-lg text-xs font-bold no-underline {{ $tab === 'quota' ? 'bg-white border border-gray-200 text-gray-600 hover:bg-gray-50' : 'bg-primary text-white shadow-sm' }}">Public Holidays</a>
    <a href="{{ route('admin.leave.manage', ['tab' => 'quota', 'year' => $year]) }}"
       class="px-4 py-2 rounded-lg text-xs font-bold no-underline {{ $tab === 'quota' ? 'bg-primary text-white shadow-sm' : 'bg-white border border-gray-200 text-gray-600 hover:bg-gray-50' }}">Staff Leave Quota</a>
</div>

@if ($tab === 'quota')
    @include('admin.partials.staff-quota')
@else
    <!-- Page header -->
    <div class="mb-6 flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2">
                <span class="material-symbols-outlined icon-filled text-primary text-[24px]">event_available</span>
                <h1 class="text-xl font-extrabold text-gray-900 tracking-tight">Manage Leave &mdash; Public Holidays</h1>
            </div>
            <p class="text-xs text-gray-500 mt-1">Holidays listed here are not charged as leave days anywhere in the system.</p>
        </div>
        <div class="flex items-center gap-2">
            <form method="get" action="{{ route('admin.leave.manage') }}" class="m-0">
                <label for="yearSelect" class="sr-only">Year</label>
                <select id="yearSelect" name="year" onchange="this.form.submit()"
                        class="text-sm rounded border-gray-300 focus:border-primary focus:ring-primary/20 py-2">
                    @for ($y = $year - 2; $y <= $year + 2; $y++)
                        <option value="{{ $y }}" @selected($y === $year)>{{ $y }}</option>
                    @endfor
                </select>
            </form>
            <button type="button" onclick="openHolidayModal()"
                    class="px-4 py-2 bg-primary hover:opacity-90 text-white rounded-lg text-xs font-bold shadow-sm transition-colors flex items-center gap-1">
                <span class="material-symbols-outlined text-[14px]">add</span> Add Holiday
            </button>
        </div>
    </div>

    @if (! $fromGoogle)
        <div class="mb-6 flex items-center gap-3 px-4 py-3 rounded-xl border bg-amber-50 border-amber-200 text-amber-800 text-xs font-medium">
            <span class="material-symbols-outlined icon-filled text-base">cloud_off</span>
            Google Calendar could not be reached. The saved copy is shown and used; Google is tried again within an hour.
            Check day counts carefully before recalculating leave.
        </div>
    @endif

    <!-- Affected leave preview -->
    @if ($reviewDates)
        <div class="mb-8">
            <div class="flex items-center gap-2 mb-3">
                <span class="material-symbols-outlined icon-filled text-amber-600 text-[20px]">rule</span>
                <h2 class="text-sm font-bold text-gray-900 uppercase tracking-wide">
                    Affected leave for {{ implode(', ', $reviewDates) }} ({{ count($affected) }})
                </h2>
            </div>
            <div class="bg-white border border-gray-200 rounded-xl shadow-sm overflow-hidden">
                @if (! $affected)
                    <div class="py-8 text-center">
                        <p class="text-sm font-bold text-gray-900">No leave requests need to change</p>
                        <p class="text-xs text-gray-400 mt-1">No day count differs for this date.</p>
                    </div>
                @else
                    <form method="post" action="{{ route('admin.leave.manage.update') }}" class="m-0">
                        @csrf
                        <input type="hidden" name="action" value="recalculate" />
                        <input type="hidden" name="year" value="{{ $year }}" />
                        <div class="overflow-x-auto">
                            <table class="w-full text-left m-cards">
                                <thead class="bg-gray-50 text-xs font-semibold text-gray-500 uppercase border-b border-gray-100">
                                    <tr>
                                        <th class="px-5 py-3.5">Apply</th>
                                        <th class="px-4 py-3.5">Employee</th>
                                        <th class="px-4 py-3.5">Type</th>
                                        <th class="px-4 py-3.5">Dates</th>
                                        <th class="px-4 py-3.5">Status</th>
                                        <th class="px-4 py-3.5">Days</th>
                                        <th class="px-5 py-3.5">Balance after</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 text-xs">
                                    @foreach ($affected as $a)
                                        <tr class="hover:bg-gray-50 transition-colors">
                                            <td class="px-5 py-3.5">
                                                <input type="checkbox" name="leaveId[]" value="{{ $a->id }}" checked
                                                       class="rounded border-gray-300 text-primary focus:ring-primary/20" />
                                                <input type="hidden" name="newDays_{{ $a->id }}" value="{{ $a->new_days }}" />
                                            </td>
                                            <td class="px-4 py-3.5 font-bold text-gray-900">{{ $a->full_name }}</td>
                                            <td class="px-4 py-3.5 text-gray-600">{{ $a->leave_type }}</td>
                                            <td class="px-4 py-3.5 font-semibold text-gray-800 whitespace-nowrap">{{ $a->start_date }} to {{ $a->end_date }}</td>
                                            <td class="px-4 py-3.5 text-gray-600">{{ str_replace('_', ' ', $a->status) }}</td>
                                            <td class="px-4 py-3.5 whitespace-nowrap">
                                                <span class="text-gray-500">{{ \App\Services\Balance::days($a->current_days) }}</span>
                                                &rarr; <span class="font-bold text-gray-900">{{ $a->new_days }}</span>
                                                @if (abs($a->new_days - $a->current_days) > 1)
                                                    <span class="ml-1 px-2 py-0.5 rounded-full text-[11px] font-bold bg-amber-100 text-amber-800">check</span>
                                                @endif
                                            </td>
                                            <td class="px-5 py-3.5">
                                                @if ($a->remaining_after === null)
                                                    <span class="text-gray-400">&mdash;</span>
                                                @elseif ($a->remaining_after < 0)
                                                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-red-100 text-red-700">
                                                        Over by {{ \App\Services\Balance::days(-$a->remaining_after) }}
                                                    </span>
                                                    @if ($a->leave_type === 'EL')<span class="block text-[11px] text-gray-500 mt-1">Extra days will move to Unpaid Leave</span>@endif
                                                @else
                                                    {{ \App\Services\Balance::days($a->remaining_after) }} day(s)
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <div class="px-5 py-4 border-t border-gray-100 flex items-center justify-between gap-2 bg-gray-50">
                            <p class="text-xs text-gray-500">Nothing changes until you confirm. Affected employees are notified.</p>
                            <div class="flex gap-2">
                                <a href="{{ route('admin.leave.manage', ['year' => $year]) }}"
                                   class="px-4 py-2 text-xs font-semibold text-gray-600 hover:text-gray-900 transition-colors no-underline">Not now</a>
                                <button type="submit" class="px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white rounded-lg text-xs font-bold shadow-sm transition-colors">
                                    Recalculate selected
                                </button>
                            </div>
                        </div>
                    </form>
                @endif
            </div>
        </div>
    @endif

    <!-- Holiday list -->
    <div class="flex items-center gap-2 mb-3">
        <span class="material-symbols-outlined icon-filled text-primary text-[20px]">calendar_month</span>
        <h2 class="text-sm font-bold text-gray-900 uppercase tracking-wide">Public Holidays {{ $year }}</h2>
    </div>
    <div class="bg-white border border-gray-200 rounded-xl shadow-sm overflow-hidden">
        @if (! $holidays)
            <div class="py-12 text-center">
                <p class="text-sm font-bold text-gray-900">No holidays for {{ $year }}</p>
                <p class="text-xs text-gray-400 mt-1">Use Add Holiday to create one.</p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left m-cards">
                    <thead class="bg-gray-50 text-xs font-semibold text-gray-500 uppercase border-b border-gray-100">
                        <tr>
                            <th class="px-5 py-3.5">Date</th>
                            <th class="px-4 py-3.5">Name</th>
                            <th class="px-4 py-3.5">Source</th>
                            <th class="px-4 py-3.5">Added by</th>
                            <th class="px-5 py-3.5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 text-xs">
                        @foreach ($holidays as $h)
                            <tr class="hover:bg-gray-50 transition-colors {{ $h->excluded ? 'opacity-60' : '' }}">
                                <td class="px-5 py-3.5 font-semibold text-gray-800 whitespace-nowrap">
                                    {{ $h->dateLabel }}
                                    @if ($h->weekend)<span class="ml-1 text-gray-400 font-normal">(weekend)</span>@endif
                                </td>
                                <td class="px-4 py-3.5">
                                    <p class="font-bold text-gray-900 {{ $h->excluded ? 'line-through' : '' }}">{{ $h->name }}</p>
                                    @if ($h->note)<p class="text-gray-500 mt-0.5">{{ $h->note }}</p>@endif
                                </td>
                                <td class="px-4 py-3.5 whitespace-nowrap">
                                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $h->manual ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-100 text-gray-700' }}">{{ $h->manual ? 'MANUAL' : 'GOOGLE' }}</span>
                                    @if ($h->excluded)<span class="ml-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-red-100 text-red-700">REMOVED</span>@endif
                                </td>
                                <td class="px-4 py-3.5 text-gray-600">{{ $h->createdBy ?: '—' }}</td>
                                <td class="px-5 py-3.5 text-right whitespace-nowrap">
                                    <div class="act-cell act-cell--tight">
                                        <a href="{{ route('admin.leave.manage', ['year' => $year, 'review' => $h->date]) }}"
                                           class="px-3 py-1 rounded-md text-xs font-semibold text-gray-700 bg-white border border-gray-200 hover:bg-gray-50 no-underline">Affected leave</a>
                                        <span class="act-slot act-w-amend">
                                            @if ($h->manual)
                                                <button type="button" onclick="openHolidayModal(this)"
                                                        data-id="{{ $h->id }}" data-date="{{ $h->date }}" data-name="{{ $h->name }}" data-note="{{ $h->note }}"
                                                        class="px-3 py-1 rounded-md text-xs font-semibold text-amber-700 bg-white border border-amber-200 hover:bg-amber-50">Edit</button>
                                            @endif
                                        </span>
                                        <span class="act-slot act-w-approve-hr">
                                            @if ($h->excluded)
                                                <form method="post" action="{{ route('admin.leave.manage.update') }}">
                                                    @csrf
                                                    <input type="hidden" name="action" value="restore" />
                                                    <input type="hidden" name="year" value="{{ $year }}" />
                                                    <input type="hidden" name="date" value="{{ $h->date }}" />
                                                    <button type="submit" class="px-3 py-1 rounded-md text-xs font-semibold text-emerald-700 bg-white border border-emerald-200 hover:bg-emerald-50">Restore</button>
                                                </form>
                                            @else
                                                <button type="button" onclick="openRemoveModal(this)"
                                                        data-manual="{{ $h->manual ? 'true' : 'false' }}" data-id="{{ $h->id }}" data-date="{{ $h->date }}" data-name="{{ $h->name }}"
                                                        class="px-3 py-1 rounded-md text-xs font-semibold text-red-700 bg-white border border-red-200 hover:bg-red-50">{{ $h->manual ? 'Delete' : 'Remove' }}</button>
                                            @endif
                                        </span>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endif

<!-- Add / Edit Holiday Modal -->
<div id="holidayModal" class="fixed inset-0 z-[100] hidden items-center justify-center bg-gray-900/50 backdrop-blur-sm p-4">
    <form method="post" action="{{ route('admin.leave.manage.update') }}"
          class="bg-white rounded-xl shadow-2xl w-full max-w-lg border border-gray-200 flex flex-col overflow-hidden m-0">
        @csrf
        <input type="hidden" name="action" id="holidayAction" value="add" />
        <input type="hidden" name="id" id="holidayId" value="" />
        <input type="hidden" name="year" value="{{ $year }}" />
        <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between">
            <h3 class="font-bold text-gray-900 text-sm" id="holidayModalTitle">Add Holiday</h3>
            <button type="button" onclick="closeModal('holidayModal')" class="text-gray-400 hover:text-gray-600 transition-colors" aria-label="Close">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>
        <div class="p-5 space-y-4">
            <div>
                <label for="holidayDate" class="block text-xs font-semibold text-gray-700 mb-1">Date</label>
                <input type="date" name="date" id="holidayDate" required min="2000-01-01" max="2100-12-31"
                       class="w-full text-sm rounded border-gray-300 focus:border-primary focus:ring-primary/20 p-2" />
            </div>
            <div>
                <label for="holidayName" class="block text-xs font-semibold text-gray-700 mb-1">Holiday Name</label>
                <input type="text" name="name" id="holidayName" required maxlength="150"
                       class="w-full text-sm rounded border-gray-300 focus:border-primary focus:ring-primary/20 p-2" />
            </div>
            <div>
                <label for="holidayNote" class="block text-xs font-semibold text-gray-700 mb-1">Note (optional)</label>
                <input type="text" name="note" id="holidayNote" maxlength="255"
                       class="w-full text-sm rounded border-gray-300 focus:border-primary focus:ring-primary/20 p-2" />
            </div>
        </div>
        <div class="px-5 py-4 border-t border-gray-100 flex justify-end gap-2 bg-gray-50">
            <button type="button" onclick="closeModal('holidayModal')" class="px-4 py-2 text-xs font-semibold text-gray-600 hover:text-gray-900 transition-colors">Cancel</button>
            <button type="submit" class="px-4 py-2 bg-primary hover:opacity-90 text-white rounded-lg text-xs font-bold shadow-sm transition-colors">Save</button>
        </div>
    </form>
</div>

<!-- Delete / Remove confirmation Modal -->
<div id="removeModal" class="fixed inset-0 z-[100] hidden items-center justify-center bg-gray-900/50 backdrop-blur-sm p-4">
    <form method="post" action="{{ route('admin.leave.manage.update') }}"
          class="bg-white rounded-xl shadow-2xl w-full max-w-lg border border-gray-200 flex flex-col overflow-hidden m-0">
        @csrf
        <input type="hidden" name="action" id="removeAction" value="" />
        <input type="hidden" name="id" id="removeId" value="" />
        <input type="hidden" name="date" id="removeDate" value="" />
        <input type="hidden" name="year" value="{{ $year }}" />
        <input type="hidden" name="confirm" value="yes" />
        <div class="px-5 py-4 border-b border-gray-100">
            <h3 class="font-bold text-gray-900 text-sm" id="removeTitle"></h3>
        </div>
        <div class="p-5">
            <p class="text-sm font-semibold text-gray-900" id="removeWhat"></p>
            <p class="text-xs text-gray-500 mt-2" id="removeText"></p>
        </div>
        <div class="px-5 py-4 border-t border-gray-100 flex justify-end gap-2 bg-gray-50">
            <button type="button" onclick="closeModal('removeModal')" class="px-4 py-2 text-xs font-semibold text-gray-600 hover:text-gray-900 transition-colors">Cancel</button>
            <button type="submit" id="removeSubmit" class="px-4 py-2 bg-red-600 hover:bg-red-700 text-white rounded-lg text-xs font-bold shadow-sm transition-colors"></button>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
    const toast = document.getElementById('adminToast');
    if (toast) {
        setTimeout(() => {
            toast.style.transition = 'opacity 0.35s, transform 0.35s';
            toast.style.opacity = '0';
            toast.style.transform = 'translateX(20px)';
            setTimeout(() => toast.remove(), 350);
        }, 5000);
    }

    function showModal(id) {
        const m = document.getElementById(id);
        m.classList.remove('hidden');
        m.classList.add('flex');
    }
    function closeModal(id) {
        const m = document.getElementById(id);
        m.classList.add('hidden');
        m.classList.remove('flex');
    }
    function openHolidayModal(button) {
        const d = button ? button.dataset : {};
        document.getElementById('holidayModalTitle').textContent = button ? 'Edit Holiday' : 'Add Holiday';
        document.getElementById('holidayAction').value = button ? 'edit' : 'add';
        document.getElementById('holidayId').value = d.id || '';
        document.getElementById('holidayDate').value = d.date || '';
        document.getElementById('holidayName').value = d.name || '';
        document.getElementById('holidayNote').value = d.note || '';
        showModal('holidayModal');
    }
    function openRemoveModal(button) {
        const d = button.dataset;
        const manual = d.manual === 'true';
        document.getElementById('removeAction').value = manual ? 'delete' : 'removeGoogle';
        document.getElementById('removeId').value = d.id;
        document.getElementById('removeDate').value = d.date;
        document.getElementById('removeTitle').textContent = manual ? 'Delete holiday?' : 'Remove Google holiday?';
        document.getElementById('removeWhat').textContent = d.name + ' (' + d.date + ')';
        document.getElementById('removeText').textContent = manual
            ? 'The date becomes a normal day again, unless Google also lists it. You will then see any affected leave.'
            : 'This date comes from Google Calendar. It will count as a working day and stay removed after future syncs until you restore it.';
        document.getElementById('removeSubmit').textContent = manual ? 'Delete' : 'Remove holiday';
        showModal('removeModal');
    }
</script>
@endpush
