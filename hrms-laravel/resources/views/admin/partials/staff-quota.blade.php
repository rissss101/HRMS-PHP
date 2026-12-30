{{-- Replaces: hrms-java/HRMS/web/admin/components/staff_quota.jsp --}}
<div class="mb-6 flex flex-col md:flex-row md:items-center justify-between gap-4">
    <div>
        <div class="flex items-center gap-2">
            <span class="material-symbols-outlined icon-filled text-primary text-[24px]">balance</span>
            <h1 class="text-xl font-extrabold text-gray-900 tracking-tight">Manage Leave &mdash; Staff Leave Quota</h1>
        </div>
        <p class="text-xs text-gray-500 mt-1">Manual override for cases the automatic rules cannot handle. Used days always come from leave records.</p>
    </div>
</div>

<!-- Filters -->
<form method="get" action="{{ route('admin.leave.manage') }}" class="flex flex-wrap items-center gap-2 mb-4">
    <input type="hidden" name="tab" value="quota" />
    <select name="year" aria-label="Year" onchange="this.form.submit()" class="text-sm rounded border-gray-300 focus:border-primary focus:ring-primary/20 py-2">
        @for ($y = $year - 2; $y <= $year + 2; $y++)
            <option value="{{ $y }}" @selected($y === $year)>{{ $y }}</option>
        @endfor
    </select>
    <input type="search" name="q" value="{{ $q }}" placeholder="Search name or staff ID" aria-label="Search name or staff ID"
           class="text-sm rounded border-gray-300 focus:border-primary focus:ring-primary/20 py-2 w-56" />
    <select name="dept" aria-label="Department" onchange="this.form.submit()" class="text-sm rounded border-gray-300 focus:border-primary focus:ring-primary/20 py-2">
        <option value="">All departments</option>
        @foreach ($departments as $d)
            <option value="{{ $d }}" @selected($d === $dept)>{{ $d }}</option>
        @endforeach
    </select>
    <select name="type" aria-label="Leave type" onchange="this.form.submit()" class="text-sm rounded border-gray-300 focus:border-primary focus:ring-primary/20 py-2">
        <option value="">All leave types</option>
        @foreach ($allTypes as $t)
            <option value="{{ $t }}" @selected($t === $type)>{{ $t }}</option>
        @endforeach
    </select>
    <button type="submit" class="px-4 py-2 bg-primary hover:opacity-90 text-white rounded-lg text-xs font-bold shadow-sm">Search</button>
</form>

<!-- History of the selected staff member -->
@if ($historyStaff)
    <div class="mb-8">
        <div class="flex items-center justify-between mb-3">
            <div class="flex items-center gap-2">
                <span class="material-symbols-outlined icon-filled text-amber-600 text-[20px]">history</span>
                <h2 class="text-sm font-bold text-gray-900 uppercase tracking-wide">Adjustment history &mdash; {{ $historyStaff->full_name }}</h2>
            </div>
            <a href="{{ route('admin.leave.manage', ['tab' => 'quota', 'year' => $year]) }}"
               class="text-xs font-semibold text-gray-600 hover:text-gray-900 no-underline">Close</a>
        </div>
        <div class="bg-white border border-gray-200 rounded-xl shadow-sm overflow-hidden">
            @if (! $history)
                <div class="py-8 text-center"><p class="text-sm font-bold text-gray-900">No manual adjustments yet</p></div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left m-cards">
                        <thead class="bg-gray-50 text-xs font-semibold text-gray-500 uppercase border-b border-gray-100">
                            <tr>
                                <th class="px-5 py-3.5">When</th>
                                <th class="px-4 py-3.5">Leave</th>
                                <th class="px-4 py-3.5">Action</th>
                                <th class="px-4 py-3.5">Allocation</th>
                                <th class="px-4 py-3.5">Reason</th>
                                <th class="px-5 py-3.5">By</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 text-xs">
                            @foreach ($history as $a)
                                <tr class="hover:bg-gray-50 transition-colors">
                                    <td class="px-5 py-3.5 whitespace-nowrap">{{ \Carbon\Carbon::parse($a->adjusted_at)->format('j M Y, H:i') }}</td>
                                    <td class="px-4 py-3.5 font-semibold text-gray-800">{{ $a->leave_type }} {{ $a->year }}</td>
                                    <td class="px-4 py-3.5">{{ $a->action }}</td>
                                    <td class="px-4 py-3.5 whitespace-nowrap">
                                        {{ \App\Services\Balance::days($a->old_allocated) }} &rarr;
                                        <span class="font-bold text-gray-900">{{ \App\Services\Balance::days($a->new_allocated) }}</span>
                                    </td>
                                    <td class="px-4 py-3.5 text-gray-600">{{ $a->reason }}</td>
                                    <td class="px-5 py-3.5 text-gray-600">{{ $a->adjusted_by }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
@endif

<!-- Quota table -->
<div class="bg-white border border-gray-200 rounded-xl shadow-sm overflow-hidden">
    @if (! $staff)
        <div class="py-12 text-center"><p class="text-sm font-bold text-gray-900">No staff match</p></div>
    @else
        <div class="overflow-x-auto">
            <table class="w-full text-left m-cards">
                <thead class="bg-gray-50 text-xs font-semibold text-gray-500 uppercase border-b border-gray-100">
                    <tr>
                        <th class="px-5 py-3.5">Staff</th>
                        @foreach ($types as $t)
                            <th class="px-3 py-3.5 whitespace-nowrap">{{ $t }}<span class="block text-[10px] font-medium normal-case text-gray-400">alloc / used / left</span></th>
                        @endforeach
                        <th class="px-5 py-3.5 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 text-xs">
                    @foreach ($staff as $s)
                        <tr class="hover:bg-gray-50 transition-colors">
                            <td class="px-5 py-3.5">
                                <p class="font-bold text-gray-900">{{ $s->full_name }}</p>
                                <p class="text-gray-500 mt-0.5">#{{ $s->id }} &middot; {{ $s->department ?: 'No department' }}</p>
                            </td>
                            @foreach ($types as $t)
                                @php $b = $quotas[$s->id][$t]; @endphp
                                <td class="px-3 py-3.5 whitespace-nowrap {{ $b->exists ? '' : 'text-gray-400' }}" title="{{ $b->exists ? '' : 'No record yet: default shown' }}">
                                    {{ \App\Services\Balance::days($b->allocated) }} /
                                    {{ \App\Services\Balance::days($b->used) }} /
                                    <span class="font-bold {{ $b->remaining() < 0 ? 'px-2 py-0.5 rounded-full bg-red-100 text-red-700' : 'text-gray-900' }}">{{ \App\Services\Balance::days($b->remaining()) }}</span>
                                </td>
                            @endforeach
                            <td class="px-5 py-3.5 text-right whitespace-nowrap">
                                <div class="act-cell act-cell--tight">
                                    <button type="button" onclick="openQuotaModal(this)"
                                            data-user="{{ $s->id }}" data-name="{{ $s->full_name }}"
                                            @foreach ($adjustableTypes as $t) data-alloc-{{ $t }}="{{ $quotas[$s->id][$t]->allocated }}" data-used-{{ $t }}="{{ $quotas[$s->id][$t]->used }}" @endforeach
                                            class="px-3 py-1 rounded-md text-xs font-semibold text-amber-700 bg-white border border-amber-200 hover:bg-amber-50">Adjust</button>
                                    <a href="{{ route('admin.leave.manage', ['tab' => 'quota', 'year' => $year, 'history' => $s->id]) }}"
                                       class="px-3 py-1 rounded-md text-xs font-semibold text-gray-700 bg-white border border-gray-200 hover:bg-gray-50 no-underline">View History</a>
                                    <form method="post" action="{{ route('admin.leave.manage.update') }}" class="m-0">
                                        @csrf
                                        <input type="hidden" name="tab" value="quota" />
                                        <input type="hidden" name="action" value="recalcStaff" />
                                        <input type="hidden" name="year" value="{{ $year }}" />
                                        <input type="hidden" name="userId" value="{{ $s->id }}" />
                                        <input type="hidden" name="q" value="{{ $q }}" />
                                        <input type="hidden" name="dept" value="{{ $dept }}" />
                                        <input type="hidden" name="type" value="{{ $type }}" />
                                        <button type="submit" class="px-3 py-1 rounded-md text-xs font-semibold text-gray-700 bg-white border border-gray-200 hover:bg-gray-50">Recalculate used</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>

<!-- Adjust quota modal -->
<div id="quotaModal" class="fixed inset-0 z-[100] hidden items-center justify-center bg-gray-900/50 backdrop-blur-sm p-4">
    <form method="post" action="{{ route('admin.leave.manage.update') }}"
          class="bg-white rounded-xl shadow-2xl w-full max-w-lg border border-gray-200 flex flex-col overflow-hidden m-0">
        @csrf
        <input type="hidden" name="tab" value="quota" />
        <input type="hidden" name="action" value="adjust" />
        <input type="hidden" name="year" value="{{ $year }}" />
        <input type="hidden" name="userId" id="quotaUserId" />
        <input type="hidden" name="expectedOld" id="quotaExpectedOld" />
        <input type="hidden" name="q" value="{{ $q }}" />
        <input type="hidden" name="dept" value="{{ $dept }}" />
        <input type="hidden" name="type" value="{{ $type }}" />
        <div class="px-5 py-4 border-b border-gray-100">
            <h3 class="font-bold text-gray-900 text-sm">Adjust Leave Quota ({{ $year }})</h3>
            <p class="text-xs text-gray-500" id="quotaName"></p>
        </div>
        <div class="p-5 space-y-4">
            <div class="grid grid-cols-3 gap-3">
                <div>
                    <label for="quotaType" class="block text-xs font-semibold text-gray-700 mb-1">Leave Type</label>
                    <select name="leaveType" id="quotaType" class="w-full text-sm rounded border-gray-300 focus:border-primary focus:ring-primary/20 p-2">
                        @foreach ($adjustableTypes as $t)<option value="{{ $t }}">{{ $t }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label for="quotaAction" class="block text-xs font-semibold text-gray-700 mb-1">Action</label>
                    <select name="adjustment" id="quotaAction" class="w-full text-sm rounded border-gray-300 focus:border-primary focus:ring-primary/20 p-2">
                        <option value="ADD">Add days</option>
                        <option value="DEDUCT">Deduct days</option>
                        <option value="CORRECT">Correct to</option>
                    </select>
                </div>
                <div>
                    <label for="quotaDays" class="block text-xs font-semibold text-gray-700 mb-1">Days</label>
                    <input type="number" name="days" id="quotaDays" min="1" max="365" step="1" required
                           class="w-full text-sm rounded border-gray-300 focus:border-primary focus:ring-primary/20 p-2" />
                </div>
            </div>
            <p class="text-xs text-gray-600 bg-gray-50 border border-gray-200 rounded-lg px-3 py-2" id="quotaPreview"></p>
            <label id="quotaNegative" class="hidden items-center gap-2 text-xs font-semibold text-red-700">
                <input type="checkbox" name="allowNegative" value="yes" id="quotaAllow" class="rounded border-gray-300 text-primary focus:ring-primary/20" />
                Allow negative remaining
            </label>
            <div>
                <label for="quotaReason" class="block text-xs font-semibold text-gray-700 mb-1">Reason (required)</label>
                <textarea name="reason" id="quotaReason" rows="2" required minlength="5" maxlength="255"
                          class="w-full text-sm rounded border-gray-300 focus:border-primary focus:ring-primary/20 p-2"></textarea>
            </div>
        </div>
        <div class="px-5 py-4 border-t border-gray-100 flex justify-end gap-2 bg-gray-50">
            <button type="button" onclick="closeModal('quotaModal')" class="px-4 py-2 text-xs font-semibold text-gray-600 hover:text-gray-900">Cancel</button>
            <button type="submit" class="px-4 py-2 bg-primary hover:opacity-90 text-white rounded-lg text-xs font-bold shadow-sm">Save</button>
        </div>
    </form>
</div>

@push('scripts')
<script>
    var quotaData = null;
    function openQuotaModal(button) {
        quotaData = button;
        document.getElementById('quotaUserId').value = button.dataset.user;
        document.getElementById('quotaName').textContent = button.dataset.name + ' (#' + button.dataset.user + ')';
        document.getElementById('quotaDays').value = '';
        document.getElementById('quotaReason').value = '';
        updateQuotaPreview();
        showModal('quotaModal');
    }
    function updateQuotaPreview() {
        if (!quotaData) return;
        var type = document.getElementById('quotaType').value;
        var action = document.getElementById('quotaAction').value;
        var old = parseFloat(quotaData.getAttribute('data-alloc-' + type));
        var used = parseFloat(quotaData.getAttribute('data-used-' + type));
        var days = parseInt(document.getElementById('quotaDays').value, 10);
        var next = isNaN(days) ? null : action === 'ADD' ? old + days : action === 'DEDUCT' ? old - days : days;
        document.getElementById('quotaExpectedOld').value = old;
        document.getElementById('quotaPreview').textContent = 'Allocated now: ' + old + ', used: ' + used +
            (next === null ? '' : next < 0 ? '. The allocation cannot go below 0.' : '. New allocation: ' + next + ' (remaining ' + (next - used) + ')');
        var below = next !== null && action !== 'ADD' && next >= 0 && next < used && type !== 'EL';
        if (type === 'EL' && action !== 'ADD' && next !== null && next >= 0 && next < used) {
            document.getElementById('quotaPreview').textContent += ' Not allowed: EL cannot go below used.';
        }
        var box = document.getElementById('quotaNegative');
        box.classList.toggle('hidden', !below);
        box.classList.toggle('flex', below);
        if (!below) document.getElementById('quotaAllow').checked = false;
    }
    ['quotaType', 'quotaAction', 'quotaDays'].forEach(function (id) {
        document.getElementById(id).addEventListener('input', updateQuotaPreview);
    });
</script>
@endpush
