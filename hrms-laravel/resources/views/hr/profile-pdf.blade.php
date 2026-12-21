{{-- Replaces: the iText layout of HrDirectoryController.generateEmployeePdf --}}
@php
    $safe = fn ($value) => trim((string) $value) !== '' ? trim((string) $value) : '—';
    $date = fn ($value, $empty) => $value ? date('d M Y', strtotime((string) $value)) : $empty;
    $intern = $employee->employment_type === 'Intern' && (int) $employee->intern_duration > 0;
    $sections = [
        '1. Personal Information' => array_filter([
            'Full Name' => $employee->full_name,
            'Email Address' => $employee->email,
            'Phone Number' => $employee->phone_number,
            'Home Address' => $employee->address,
            'Department' => $employee->department?->name,
            'Role' => $employee->role?->name,
            'Employment Type' => $employee->employment_type,
            'Intern Duration' => $intern ? $employee->intern_duration.' months' : false,
            'Hire Date' => $date($employee->hire_date, 'Not recorded'),
        ], fn ($value) => $value !== false),
        '2. Emergency Contact' => [
            'Contact Name' => $employee->emergency_contact_name,
            'Contact Phone' => $employee->emergency_contact_phone,
            'Relationship' => $employee->emergency_contact_relation,
        ],
        '3. Financial & Payroll Information' => [
            'Bank Name' => $employee->bank_name,
            'Account Number' => $employee->account_number,
            'Account Holder Name' => $employee->bank_account_holder_name,
            'KWSP / EPF No.' => $employee->kwsp_number,
            'SOCSO No.' => $employee->socso_number,
            'Income Tax / LHDN' => $employee->tax_number,
        ],
    ];
@endphp
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<style>
    @page { margin: 60px 50px 50px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1e1e1e; }
    h1 { font-size: 20px; color: #b7131a; margin: 0; }
    h2 { font-size: 11px; margin: 14px 0 6px; }
    .sub { font-size: 11px; color: #808080; margin: 0 0 4px; }
    hr { border: 0; border-top: 1.5px solid #b7131a; margin: 6px 0 14px; }
    table { width: 100%; border-collapse: collapse; }
    td, th { padding: 6px; border-bottom: 1px solid #e6e6e6; text-align: left; vertical-align: top; }
    td.label { width: 30%; background: #f5f5f5; color: #808080; font-weight: bold; font-size: 9px; }
    td.value { background: #fcfcfc; }
    th { background: #f5f5f5; font-size: 9px; color: #404040; }
    .notice { font-size: 9px; font-weight: bold; color: #404040; margin: 0 0 8px; }
    .footer { font-size: 8px; font-style: italic; color: #808080; text-align: center; margin-top: 18px; }
</style>
</head>
<body>
    <h1>GLOSEV HRMS</h1>
    <p class="sub">Employee Profile — Confidential HR Document</p>
    <hr>
    <p class="sub">Generated: {{ now()->format('d F Y, h:i A') }}  |  Exported by HR Department</p>

    @foreach ($sections as $title => $rows)
        <h2>{{ $title }}</h2>
        @if ($loop->last)
            <p class="notice">⚠ SENSITIVE — For authorised HR and payroll personnel only.</p>
        @endif
        <table>
            @foreach ($rows as $label => $value)
                <tr><td class="label">{{ $label }}</td><td class="value">{{ $safe($value) }}</td></tr>
            @endforeach
        </table>
    @endforeach

    <h2>4. Assigned Equipment &amp; Asset Handover</h2>
    @if ($assets->isEmpty())
        <p>No company equipment currently assigned to this employee.</p>
    @else
        <table>
            <tr><th>Asset Type / Model</th><th>Serial Number / Tag</th><th>Date Issued</th></tr>
            @foreach ($assets as $asset)
                <tr><td>{{ $safe($asset->model_name) }}</td><td>{{ $safe($asset->serial_number) }}</td><td>{{ $date($asset->created_at, '—') }}</td></tr>
            @endforeach
        </table>
    @endif

    <p class="footer">This document is generated automatically by the Glosev HRMS. It is intended solely for authorised HR and payroll personnel. Unauthorised distribution of this document is strictly prohibited.</p>
</body>
</html>
