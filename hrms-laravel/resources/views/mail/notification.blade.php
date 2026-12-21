{{-- Replaces: EmailUtility.buildHtmlEmail. Values are HTML; callers escape user data. --}}
<div style="font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; max-width: 600px; margin: 0 auto; background-color: #ffffff; border: 1px solid #e5e7eb; border-radius: 8px; overflow: hidden; box-shadow: 0 4px 6px rgba(0,0,0,0.05);">
<div style="background-color: #6d28d9; padding: 32px 24px; color: #ffffff;">
<div style="font-size: 12px; font-weight: 700; letter-spacing: 1px; text-transform: uppercase; margin-bottom: 8px;">GLOSEV HRMS • {!! $module !!}</div>
<h1 style="margin: 0; font-size: 24px; font-weight: 700;">{!! $title !!}</h1>
</div>
<div style="padding: 32px 24px; color: #374151; font-size: 15px; line-height: 1.6;">
<p style="margin-top: 0;">Dear <strong>{!! $greeting !!}</strong>,</p>
<p>{!! $body !!}</p>
<div style="background-color: #f8fafc; border-left: 4px solid #6d28d9; padding: 16px 20px; margin: 24px 0; border-radius: 0 4px 4px 0;">
<strong style="display: block; margin-bottom: 6px; color: #111827;">{!! $calloutTitle !!}</strong>
<span style="font-size: 14px; color: #4b5563;">{!! $calloutText !!}</span>
</div>
<div style="text-align: center; margin: 32px 0;">
<a href="{!! $buttonUrl !!}" style="background-color: #5b21b6; color: #ffffff; padding: 12px 24px; text-decoration: none; border-radius: 6px; font-weight: 600; font-size: 15px; display: inline-block;">{!! $buttonText !!}</a>
</div>
<hr style="border: 0; border-top: 1px solid #e5e7eb; margin: 24px 0;" />
<p style="font-size: 13px; color: #9ca3af; margin: 0;">{!! $footer !!}</p>
</div>
<div style="background-color: #f9fafb; padding: 16px 24px; text-align: center; border-top: 1px solid #e5e7eb; font-size: 12px; color: #9ca3af;">Glosev HRMS Notification System • Human Resources Department • Automated Message</div>
</div>
