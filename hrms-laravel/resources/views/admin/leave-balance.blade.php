{{-- Replaces: the page written by hrms-java/.../controller/admin/LeaveBalanceAdminController.java --}}
<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Leave balance maintenance</title>
    <style>body{font-family:Inter,Segoe UI,sans-serif;max-width:640px;margin:40px auto;padding:0 16px;color:#1f2937}form{border:1px solid #e5e7eb;border-radius:12px;padding:16px;margin:16px 0}input,button{font:inherit;padding:6px 10px}pre{background:#f9fafb;border:1px solid #e5e7eb;border-radius:8px;padding:12px;white-space:pre-wrap}small{color:#6b7280}</style>
    @include('partials.session-guard')
</head>
<body>
    <h2>Leave balance maintenance</h2>
    @if ($message !== null)
        <pre>{{ $message }}</pre>
    @endif
    <form method="post" action="{{ route('admin.leave.balance.run') }}">
        @csrf
        <input type="hidden" name="action" value="carryForward">
        <h3>Annual leave carry-forward</h3>
        <p><small>Sets each employee's AL for the year to 18 + min(3, previous year's remaining). Safe to run again.</small></p>
        Year <input name="year" size="6" value="{{ $year + 1 }}"> <button type="submit">Run carry-forward</button>
    </form>
    <form method="post" action="{{ route('admin.leave.balance.run') }}">
        @csrf
        <input type="hidden" name="action" value="reconcile">
        <h3>Reconcile used days</h3>
        <p><small>Recalculates total_used from the leave requests of the year.</small></p>
        Year <input name="year" size="6" value="{{ $year }}"> <button type="submit">Reconcile</button>
    </form>
    <p><a href="{{ route('admin.dashboard') }}">&larr; Admin dashboard</a></p>
</body>
</html>
