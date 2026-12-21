{{-- Replaces: ReminderService.buildStatutoryDetailsEmailHtml (the link was hardcoded to localhost) --}}
<!DOCTYPE html><html><head><meta charset='UTF-8'></head><body style='font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif; background-color:#f8fafc; margin:0; padding:24px; color:#1e293b;'><table width='100%' cellpadding='0' cellspacing='0' style='max-width:600px; margin:0 auto; background:#ffffff; border-radius:12px; overflow:hidden; border:1px solid #e2e8f0; box-shadow:0 4px 6px -1px rgba(0,0,0,0.05);'>  <tr>    <td style='background:linear-gradient(135deg, #0284c7 0%, #0369a1 100%); padding:28px 32px; text-align:left; color:#ffffff;'>      <div style='font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:1px; opacity:0.9;'>Glosev HRMS &bull; Statutory &amp; Payroll Compliance</div>      <h1 style='margin:8px 0 0; font-size:20px; font-weight:700;'>Action Required: Complete Your Statutory Details</h1>    </td>  </tr>  <tr>    <td style='padding:32px;'>      <p style='font-size:15px; margin:0 0 16px;'>Dear <strong>{{ $name }}</strong>,</p>      <p style='font-size:14px; line-height:1.6; color:#475569; margin:0 0 16px;'>        Your tenure with Glosev has reached <strong>{{ $days }} days</strong> (commencement: {{ $hireDate }}).         To maintain compliance with Malaysian statutory employment regulations, your statutory tax and social security numbers must be fully documented.      </p>      <div style='background:#f0fdf4; border:1px solid #bbf7d0; border-radius:8px; padding:16px; margin:20px 0;'>        <strong style='font-size:13px; color:#166534; display:block; margin-bottom:8px;'>Required Statutory Information Status:</strong>        <ul style='margin:0; padding-left:20px; font-size:13px; color:#1e293b; line-height:1.8;'>          <li><strong>EPF / KWSP Number:</strong> 
@if ($missingKwsp)
<span style='color:#dc2626; font-weight:bold;'>Missing (Action Required)</span>
@else
<span style='color:#16a34a;'>Recorded</span>
@endif
</li>          <li><strong>SOCSO / PERKESO Number:</strong> 
@if ($missingSocso)
<span style='color:#dc2626; font-weight:bold;'>Missing (Action Required)</span>
@else
<span style='color:#16a34a;'>Recorded</span>
@endif
</li>          <li><strong>LHDN Income Tax Number:</strong> 
@if ($missingTax)
<span style='color:#dc2626; font-weight:bold;'>Missing (Action Required)</span>
@else
<span style='color:#16a34a;'>Recorded</span>
@endif
</li>        </ul>      </div>      <div style='text-align:center; margin:28px 0;'>        <a href='{{ $link }}' style='background:#0284c7; color:#ffffff; font-weight:600; font-size:14px; text-decoration:none; padding:12px 28px; border-radius:8px; display:inline-block; box-shadow:0 2px 4px rgba(2,132,199,0.25);'>          Update Statutory Details &rarr;        </a>      </div>      <p style='font-size:12px; color:#94a3b8; line-height:1.5; margin:24px 0 0; border-top:1px solid #f1f5f9; padding-top:16px;'>        Please navigate to <strong>My Profile &rarr; Statutory Information</strong> to update these details. Accurate statutory information ensures timely EPF and SOCSO monthly contributions.      </p>    </td>  </tr>  <tr>    <td style='background:#f8fafc; padding:16px 32px; font-size:11px; color:#94a3b8; border-top:1px solid #e2e8f0; text-align:center;'>      Glosev HRMS Notification System &bull; Human Resources Department &bull; Automated Message    </td>  </tr></table></body></html>
