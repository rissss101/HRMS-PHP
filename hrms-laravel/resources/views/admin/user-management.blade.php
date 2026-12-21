{{-- Replaces: hrms-java/HRMS/web/admin/user-management.jsp (web/user-management.jsp only forwarded here) --}}
@extends('layouts.admin')

@php
    $toastMsg = $adminError ?? $adminSuccess;
    $toastType = $adminError !== null ? 'error' : 'success';
    $returnUrl = route('admin.users.index');
    $role = $isSuperAdmin ? 'Superadmin' : ($isHrAdmin ? 'HR Admin' : 'User');
@endphp

@section('content')
@if ($toastMsg !== null)
<div id="adminToast"
     class="toast-animate fixed top-5 right-5 z-50 flex items-center gap-3 px-4 py-3 rounded-xl shadow-lg border text-sm font-medium max-w-sm
            {{ $toastType === 'error' ? 'bg-red-50 border-red-200 text-red-700' : 'bg-emerald-50 border-emerald-200 text-emerald-700' }}"
     role="alert">
    <span class="material-symbols-outlined icon-filled text-base flex-shrink-0">
        {{ $toastType === 'error' ? 'error' : 'check_circle' }}
    </span>
    {{ $toastMsg }}
</div>
@endif

        <div class="mb-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <div class="flex items-center gap-2">
                    <span class="material-symbols-outlined icon-filled text-primary text-[24px]">manage_accounts</span>
                    <h1 class="text-xl font-extrabold text-gray-900 tracking-tight">User Account Management</h1>
                </div>
                <p class="text-xs text-gray-500 mt-1">
                    {{ $isSuperAdmin
                        ? 'Superadmin Console: Full account lifecycle control. Enable, disable, or suspend user access.'
                        : 'HR Admin Portal: Directory view. Account status modifications are restricted to Superadmin.' }}
                </p>
            </div>

            <div class="flex items-center gap-2">
                @if ($role === 'Superadmin')
                    <span class="inline-flex items-center gap-1 px-3 py-1.5 rounded-full text-xs font-bold bg-purple-50 text-purple-700 border border-purple-200">
                        <span class="material-symbols-outlined text-[15px]">admin_panel_settings</span>
                        Full Lifecycle Control
                    </span>
                @else
                    <span class="inline-flex items-center gap-1 px-3 py-1.5 rounded-full text-xs font-semibold bg-gray-100 text-gray-600 border border-gray-200">
                        <span class="material-symbols-outlined text-[15px]">lock</span>
                        Read-Only View
                    </span>
                @endif
            </div>
        </div>

        <!-- Metrics Grid -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
            @foreach ([
                ['Total Users', 'group', 'bg-blue-50 text-blue-700', 'text-gray-900', $totalEmp, 'Registered staff'],
                ['Active', 'check_circle', 'bg-emerald-50 text-emerald-700', 'text-emerald-600', $activeCount, 'Enabled accounts'],
                ['Disabled / Inactive', 'block', 'bg-red-50 text-red-700', 'text-red-600', $inactiveCount, 'Access revoked'],
                ['Pending Activations', 'pending', 'bg-amber-50 text-amber-700', 'text-amber-600', $pendingCount, 'Registrations awaiting approval'],
            ] as [$label, $icon, $iconCss, $numCss, $value, $note])
            <div class="stat-card bg-white border border-gray-200 rounded-xl p-4 shadow-sm">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-xs font-semibold uppercase tracking-wider text-gray-500">{{ $label }}</span>
                    <div class="w-8 h-8 rounded-lg {{ $iconCss }} flex items-center justify-center">
                        <span class="material-symbols-outlined text-[18px]">{{ $icon }}</span>
                    </div>
                </div>
                <p class="text-2xl font-black {{ $numCss }}">{{ $value }}</p>
                <p class="text-[11px] text-gray-400 mt-1">{{ $note }}</p>
            </div>
            @endforeach
        </div>

        <!-- Table Container -->
        <div class="bg-white border border-gray-200 rounded-xl shadow-sm overflow-hidden">
            <div class="flex items-center justify-between px-5 py-3.5 border-b border-gray-100 flex-wrap gap-3">
                <h2 class="text-sm font-bold text-gray-900">User Directory &amp; Status Controls</h2>
                <div class="relative">
                    <span class="material-symbols-outlined absolute left-2.5 top-1/2 -translate-y-1/2 text-gray-400 text-[16px] pointer-events-none">search</span>
                    <input type="text" id="userSearch" placeholder="Search staff accounts..."
                           class="pl-8 pr-3 py-1.5 text-xs bg-gray-50 border border-gray-200 rounded-lg outline-none focus:border-primary focus:ring-1 focus:ring-primary/20 w-52" />
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left" id="userTable">
                    <thead>
                        <tr class="bg-gray-50 border-b border-gray-100 text-xs font-semibold text-gray-500 uppercase tracking-wider">
                            <th class="px-5 py-3 w-12">#</th>
                            <th class="px-5 py-3">Employee</th>
                            <th class="px-5 py-3">Role</th>
                            <th class="px-5 py-3">Department</th>
                            <th class="px-5 py-3">Account Status</th>
                            <th class="px-5 py-3 text-right">Lifecycle Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 text-sm">
                        @foreach ($empList as $emp)
                        <tr class="hover:bg-slate-50 transition-colors user-row" data-name="{{ $emp->full_name }}" data-email="{{ $emp->email }}">
                            <td class="px-5 py-3.5 text-xs text-gray-400 font-mono">{{ $loop->iteration }}</td>
                            <td class="px-5 py-3.5">
                                <p class="font-bold text-gray-900 text-xs">{{ $emp->full_name }}</p>
                                <p class="text-xs text-gray-400">{{ $emp->email }}</p>
                            </td>
                            <td class="px-5 py-3.5 text-xs">
                                <span class="px-2 py-0.5 rounded-full bg-slate-100 text-gray-700 font-medium border border-gray-200">
                                    {{ $emp->role_name }}
                                </span>
                            </td>
                            <td class="px-5 py-3.5 text-xs text-gray-600">{{ $emp->dept_name }}</td>

                            <td class="px-5 py-3.5 text-xs">
                                @if ($emp->registration !== null)
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold bg-amber-50 text-amber-700 border border-amber-200">
                                        <span class="w-1.5 h-1.5 rounded-full bg-current"></span>
                                        {{ str_replace('_', ' ', $emp->registration) }}
                                    </span>
                                @elseif ($role === 'Superadmin')
                                    <div class="inline-flex items-center gap-2">
                                        @if ($emp->account_status === 'ENABLED')
                                            <form method="POST" action="{{ route('admin.users.toggle') }}" style="display:inline; margin:0">
                                                @csrf
                                                <input type="hidden" name="userId" value="{{ $emp->id }}" />
                                                <input type="hidden" name="status" value="INACTIVE" />
                                                <input type="hidden" name="returnUrl" value="{{ $returnUrl }}" />
                                                <button type="submit" onclick="return confirm({{ \Illuminate\Support\Js::from('Disable account for '.$emp->full_name.'?') }});"
                                                        class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 hover:bg-red-50 hover:text-red-700 hover:border-red-200 transition-all cursor-pointer shadow-sm group">
                                                    <span class="material-symbols-outlined text-[14px]">toggle_on</span>
                                                    <span class="group-hover:hidden">ENABLED</span>
                                                    <span class="hidden group-hover:inline">Click to Disable</span>
                                                </button>
                                            </form>
                                        @else
                                            <form method="POST" action="{{ route('admin.users.toggle') }}" style="display:inline; margin:0">
                                                @csrf
                                                <input type="hidden" name="userId" value="{{ $emp->id }}" />
                                                <input type="hidden" name="status" value="ACTIVE" />
                                                <input type="hidden" name="returnUrl" value="{{ $returnUrl }}" />
                                                <button type="submit" onclick="return confirm({{ \Illuminate\Support\Js::from('Enable account for '.$emp->full_name.'?') }});"
                                                        class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-red-50 text-red-700 border border-red-200 hover:bg-emerald-50 hover:text-emerald-700 hover:border-emerald-200 transition-all cursor-pointer shadow-sm group">
                                                    <span class="material-symbols-outlined text-[14px]">toggle_off</span>
                                                    <span class="group-hover:hidden">DISABLED</span>
                                                    <span class="hidden group-hover:inline">Click to Enable</span>
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                @else
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold {{ $emp->account_status === 'ENABLED' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-red-50 text-red-700 border border-red-200' }}">
                                        <span class="w-1.5 h-1.5 rounded-full bg-current"></span>
                                        {{ $emp->account_status }}
                                    </span>
                                @endif
                            </td>

                            <td class="px-5 py-3.5 text-right whitespace-nowrap text-xs">
                                @if ($role === 'Superadmin')
                                    <div class="inline-flex items-center gap-1">
                                        @if ($emp->registration !== null)
                                        @include('admin._approve-registration')
                                        @elseif ($emp->account_status !== 'DISABLED')
                                        <form method="POST" action="{{ route('admin.users.toggle') }}" style="display:inline; margin:0">
                                            @csrf
                                            <input type="hidden" name="userId" value="{{ $emp->id }}" />
                                            <input type="hidden" name="status" value="SUSPENDED" />
                                            <input type="hidden" name="returnUrl" value="{{ $returnUrl }}" />
                                            <button type="submit" onclick="return confirm('Suspend user #{{ $emp->id }}?');"
                                                    class="px-2.5 py-1 text-xs font-semibold rounded-lg bg-amber-50 text-amber-700 border border-amber-200 hover:bg-amber-100 transition-colors cursor-pointer">
                                                Suspend
                                            </button>
                                        </form>
                                        @endif
                                    </div>
                                @else
                                    <span class="inline-flex items-center gap-1 text-xs text-gray-400 font-medium">
                                        <span class="material-symbols-outlined text-[13px]">lock</span> Read-Only
                                    </span>
                                @endif
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
@endsection

@push('scripts')
<script>
    document.getElementById('userSearch')?.addEventListener('input', function(e) {
        const val = e.target.value.toLowerCase().trim();
        document.querySelectorAll('.user-row').forEach(row => {
            const name = (row.getAttribute('data-name') || '').toLowerCase();
            const email = (row.getAttribute('data-email') || '').toLowerCase();
            row.style.display = (name.includes(val) || email.includes(val)) ? '' : 'none';
        });
    });

    // Toast auto-dismiss (same behaviour as the dashboard)
    const toast = document.getElementById('adminToast');
    if (toast) {
        setTimeout(() => toast.remove(), 5000);
    }
</script>
@endpush
