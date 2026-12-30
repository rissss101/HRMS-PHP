{{-- New on request (2026-12-22), not in Java (its sidebar only had a disabled "Activations: coming soon" item). --}}
@extends('layouts.admin')

@php
    $returnUrl = route('admin.activations');
    $registered = function ($at) {
        if (! $at) return ['—', ''];
        $d = \Illuminate\Support\Carbon::parse($at);
        return [$d->format('j M Y, g:i A'), $d->diffForHumans()];
    };
@endphp

@section('content')
@include('partials.admin.toast', ['toastMsg' => $adminError ?? $adminSuccess, 'toastType' => $adminError !== null ? 'error' : 'success'])

<div class="max-w-7xl mx-auto">
    <x-admin.page-header title="Account Activations" icon="how_to_reg"
        subtitle="People who registered on the login page wait here. Approving emails them an activation link; their account becomes active once they connect an authenticator app." />

    <!-- How it works -->
    <ol class="grid grid-cols-1 md:grid-cols-3 gap-3 mb-8">
        @foreach ([
            ['person_add', 'Registers', 'Staff sign up with their company email. The account stays switched off.'],
            ['task_alt', 'You approve', 'Check the person and their department, then approve. A link is emailed to them.'],
            ['qr_code_scanner', 'They activate', 'They open the link, scan the QR code with an authenticator app, and can then sign in.'],
        ] as $i => [$icon, $label, $text])
        <li class="adm-card flex items-start gap-3 p-4">
            <span class="w-8 h-8 rounded-full bg-primary text-white flex items-center justify-center text-sm font-extrabold flex-shrink-0">{{ $i + 1 }}</span>
            <div>
                <p class="text-xs font-bold text-gray-900 uppercase tracking-wide flex items-center gap-1.5">
                    <span class="material-symbols-outlined icon-filled text-[18px] text-primary">{{ $icon }}</span>{{ $label }}
                </p>
                <p class="text-xs text-gray-500 mt-0.5 leading-relaxed">{{ $text }}</p>
            </div>
        </li>
        @endforeach
    </ol>

    @foreach ([
        ['awaiting', 'Waiting for your approval', 'Not approved yet. Nobody has been sent a link.', $awaiting, 'adm-badge-amber', 'Awaiting approval', 'inbox', 'pending_actions', 'No registrations are waiting for approval.'],
        ['link-sent', 'Approved, not activated yet', 'A link was emailed, but the person has not used it. It works for 7 days; resend it if it was lost or has expired.', $linkSent, 'adm-badge-blue', 'Link sent', 'mark_email_read', 'outgoing_mail', 'Nobody is waiting to activate their account.'],
    ] as [$key, $title, $hint, $rows, $badge, $badgeText, $emptyIcon, $headIcon, $emptyText])
    <section id="section-{{ $key }}" class="adm-card mb-6 overflow-hidden" aria-labelledby="heading-{{ $key }}">
        <div class="adm-card-header">
            <div class="flex-1 min-w-0">
                <h2 id="heading-{{ $key }}" class="adm-card-title flex items-center gap-2">
                    <span class="material-symbols-outlined icon-filled text-primary text-[20px]" aria-hidden="true">{{ $headIcon }}</span>
                    {{ $title }}
                    <span class="adm-badge {{ $rows->isEmpty() ? 'adm-badge-gray' : $badge }}">{{ $rows->count() }}</span>
                </h2>
                <p class="text-xs text-gray-500 mt-0.5">{{ $hint }}</p>
            </div>
        </div>

        @if ($rows->isEmpty())
        <div class="px-5 py-10 text-center">
            <div class="w-12 h-12 rounded-full bg-red-50 text-primary flex items-center justify-center mx-auto mb-3">
                <span class="material-symbols-outlined text-2xl">{{ $emptyIcon }}</span>
            </div>
            <p class="text-sm font-bold text-gray-900">{{ $emptyText }}</p>
        </div>
        @else
        <div class="overflow-x-auto">
            <table class="w-full m-cards">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="adm-th">Applicant</th>
                        <th class="adm-th">Phone</th>
                        <th class="adm-th">Department</th>
                        <th class="adm-th">Role requested</th>
                        <th class="adm-th">Registered</th>
                        <th class="adm-th">Status</th>
                        <th class="adm-th text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($rows as $emp)
                    @php [$when, $ago] = $registered($emp->created_at); @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="adm-td">
                            <div class="flex items-center gap-3">
                                <div class="adm-avatar">{{ strtoupper(mb_substr((string) $emp->full_name, 0, 1)) }}</div>
                                <div class="min-w-0">
                                    <p class="font-bold text-gray-900 truncate">{{ $emp->full_name ?? '—' }}</p>
                                    <p class="text-xs text-gray-500 truncate">{{ $emp->email }}</p>
                                </div>
                            </div>
                        </td>
                        <td class="adm-td whitespace-nowrap">{{ $emp->phone_number ?: '—' }}</td>
                        <td class="adm-td">{{ $emp->dept_name ?? '—' }}</td>
                        <td class="adm-td">
                            {{ $emp->role_name ?? '—' }}
                            @if ($emp->employment_type)
                            <span class="block text-xs text-gray-500">{{ $emp->employment_type }}</span>
                            @endif
                        </td>
                        <td class="adm-td whitespace-nowrap">
                            {{ $when }}
                            @if ($ago)<span class="block text-xs text-gray-500">{{ $ago }}</span>@endif
                        </td>
                        <td class="adm-td"><span class="adm-badge {{ $badge }}">{{ $badgeText }}</span></td>
                        <td class="adm-td text-right">@include('admin._approve-registration')</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </section>
    @endforeach
</div>
@endsection
