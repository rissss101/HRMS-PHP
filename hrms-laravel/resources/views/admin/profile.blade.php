{{-- New on request (28 Dec 2026), not in Java: the signed-in admin's account box, three buttons under it, and below them only
     the chosen one: notification e-mail, password or authenticator app. Each has its own address (ProfileController::SECTIONS). --}}
@extends('layouts.admin')

@section('content')
@include('partials.admin.toast', ['toastMsg' => $adminSuccess, 'toastType' => 'success'])

<div class="max-w-3xl mx-auto">
    <x-admin.page-header title="My Profile" icon="account_circle"
        subtitle="Settings of the account you are signed in with. When the admin role goes to someone else, they enter their own details here." />

    <!-- Account -->
    <div class="adm-card flex flex-wrap items-center gap-4 px-5 py-4">
        <span class="adm-avatar">{{ strtoupper(mb_substr($admin->username, 0, 2)) }}</span>
        <div class="min-w-0 flex-1">
            <p class="text-sm font-bold text-gray-900 truncate" id="profileName">{{ $admin->username }}</p>
            <p class="text-xs text-gray-500">{{ $admin->isSuperadmin() ? 'Superadmin' : 'HR Admin' }} account</p>
        </div>
        @if ($ownAccount)
        <span class="adm-badge {{ $emailSaved ? 'adm-badge-green' : 'adm-badge-amber' }}" id="emailStatus">
            {{ $emailSaved ? 'Notifications on' : 'No email set yet' }}
        </span>
        @endif
    </div>

    @if (! $ownAccount)
    <div class="adm-card p-5 mt-6 text-sm text-gray-700 leading-relaxed" id="staffAccountNote">
        You came in through the staff login, so your email and password belong to your staff account.
        To change the settings of an admin account, sign in with it on the <strong>admin login page</strong>.
    </div>
    @else
    <nav class="grid grid-cols-1 sm:grid-cols-3 gap-3 mt-4 mb-6" aria-label="Profile settings" id="profileButtons">
        @foreach ($sections as $key => [$label, $icon])
        <a href="{{ route('admin.profile.section', $key) }}" id="button-{{ $key }}" @if ($key === $section) aria-current="page" @endif
           class="flex items-center justify-center gap-2 px-4 py-3 rounded-xl border text-sm font-semibold no-underline transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/40
                  {{ $key === $section ? 'bg-primary border-primary text-white shadow-sm' : 'bg-white border-gray-300 text-gray-700 hover:border-primary hover:text-primary' }}">
            <span class="material-symbols-outlined {{ $key === $section ? 'icon-filled' : '' }} text-[20px]" aria-hidden="true">{{ $icon }}</span>{{ $label }}
        </a>
        @endforeach
    </nav>

    <section class="adm-card" id="{{ $section }}" aria-labelledby="sectionTitle">
        <div class="adm-card-header">
            <span class="material-symbols-outlined icon-filled text-primary text-[20px]" aria-hidden="true">{{ $sections[$section][1] }}</span>
            <h2 class="adm-card-title" id="sectionTitle">{{ $sections[$section][0] }}</h2>
        </div>

        {{-- Left: what it is for. Right: the form. --}}
        <div class="grid grid-cols-1 sm:grid-cols-[13rem_minmax(0,1fr)] gap-x-8 gap-y-5 p-5 sm:p-6">
            <div class="text-xs text-gray-600 leading-relaxed space-y-2">
                @if ($section === 'email')
                <p>The system emails this address about every change made in the admin portal, by any admin.</p>
                @if ($admin->isHrAdmin())<p>It also receives the requests of the CEO that you decide.</p>@endif
                <p>Several admin accounts may use the same address. When it changes, the old address is told.</p>
                @elseif ($section === 'password')
                <p>The new password needs:</p>
                <ul class="list-disc pl-4 space-y-1">
                    <li>at least 14 characters</li>
                    <li>upper and lower case letters</li>
                    <li>2 numbers</li>
                    <li>2 special characters</li>
                </ul>
                @elseif ($authenticator !== null)
                <p>Use the <strong>new</strong> phone for these steps.</p>
                <p>The old phone keeps working until the new one is connected.</p>
                @else
                <p>Use this to move to a new phone, or to hand this account to another person.</p>
                <p>After the code you get a QR code to scan with the new phone.</p>
                @endif
            </div>

            <div class="min-w-0">
                @if ($section === 'email')
                <form method="POST" action="{{ route('admin.profile.email') }}" class="space-y-4" id="emailForm">
                    @include('admin.partials.profile-error', ['form' => 'email'])
                    <div>
                        <label for="notificationEmail" class="block text-xs font-semibold text-gray-700 mb-1">Email address</label>
                        <input id="notificationEmail" name="email" type="email" maxlength="150" autocomplete="email" required class="adm-input"
                               value="{{ old('email', $admin->email) }}" />
                        @unless ($emailSaved)
                        <p class="mt-1.5 text-xs text-amber-800">Not confirmed yet, so nothing is sent to it. Enter the address you really use and save it.</p>
                        @endunless
                    </div>
                    @include('admin.partials.authenticator-code', ['id' => 'emailCode'])
                    <button type="submit" class="adm-btn adm-btn-primary">Save Email</button>
                    @csrf
                </form>
                @elseif ($section === 'password')
                <form method="POST" action="{{ route('admin.profile.password') }}" class="space-y-4" id="passwordForm">
                    @include('admin.partials.profile-error', ['form' => 'password'])
                    <input type="text" name="username" value="{{ $admin->username }}" autocomplete="username" hidden />
                    @foreach ([
                        ['currentPassword', 'Current password', 'current-password'],
                        ['newPassword', 'New password', 'new-password'],
                        ['confirmPassword', 'New password again', 'new-password'],
                    ] as [$name, $label, $autocomplete])
                    <div>
                        <label for="{{ $name }}" class="block text-xs font-semibold text-gray-700 mb-1">{{ $label }}</label>
                        <input id="{{ $name }}" name="{{ $name }}" type="password" autocomplete="{{ $autocomplete }}" required class="adm-input" />
                    </div>
                    @endforeach
                    @include('admin.partials.authenticator-code', ['id' => 'passwordCode'])
                    <button type="submit" class="adm-btn adm-btn-primary">Reset Password</button>
                    @csrf
                </form>
                @else
                @include('admin.partials.profile-error', ['form' => 'authenticator'])
                @if ($authenticator !== null)
                <div class="mt-4 first:mt-0">
                    @include('auth._authenticator', ['inputClass' => 'adm-input', 'buttonClass' => 'adm-btn adm-btn-primary w-full'])
                    <form method="POST" action="{{ route('admin.profile.authenticator.cancel') }}" class="mt-3">
                        <button type="submit" class="adm-btn adm-btn-ghost w-full">Cancel, keep the old phone</button>
                        @csrf
                    </form>
                </div>
                @else
                <form method="POST" action="{{ route('admin.profile.authenticator') }}" class="space-y-4 mt-4 first:mt-0" id="moveForm">
                    @include('admin.partials.authenticator-code', ['id' => 'moveCode', 'codeLabel' => 'Code from the phone that is connected now'])
                    <button type="submit" class="adm-btn adm-btn-primary">Move to a New Phone</button>
                    @csrf
                </form>
                @endif
                @endif
            </div>
        </div>
    </section>
    @endif
</div>
@endsection

@push('scripts')
<script>
    // A code works only once: a double click must not send it twice.
    document.querySelectorAll('main form').forEach(function (form) {
        form.addEventListener('submit', function () {
            const button = form.querySelector('button[type="submit"]');
            setTimeout(function () { button.disabled = true; }, 0);
        });
    });
    window.addEventListener('pageshow', function () { // Back button
        document.querySelectorAll('main form button[type="submit"]').forEach(function (b) { b.disabled = false; });
    });
</script>
@endpush
