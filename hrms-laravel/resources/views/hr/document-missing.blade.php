{{-- Replaces: the "not found" page written by DocumentViewController.java --}}
<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Document Not Found</title>
<style>body{font-family:'Segoe UI',sans-serif;text-align:center;padding:60px 20px;background:#f9fafb;color:#374151;}
.card{max-width:500px;margin:0 auto;background:#fff;padding:32px;border:1px solid #e5e7eb;border-radius:12px;box-shadow:0 4px 6px rgba(0,0,0,0.05);}
h2{color:#111827;font-size:20px;margin-bottom:8px;}.badge{display:inline-block;padding:4px 10px;background:#fee2e2;color:#b91c1c;border-radius:6px;font-weight:600;font-size:12px;margin-bottom:16px;}
p{color:#6b7280;font-size:14px;line-height:1.5;}</style></head>
<body><div class="card">
<div class="badge">{{ $type }} FILE UNAVAILABLE</div>
<h2>Document Record Not Found</h2>
<p>No official {{ $type }} document has been uploaded yet for employee <strong>#{{ $userId }}</strong>.</p>
<p style="font-size:12px;margin-top:16px;color:#9ca3af;">Please request the employee or HR administrator to upload their digital onboarding credentials.</p>
</div></body></html>
