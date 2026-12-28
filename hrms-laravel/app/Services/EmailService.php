<?php

namespace App\Services;

use App\Mail\HtmlNotification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/*
 * Replaces: hrms-java/.../util/EmailUtility.java (sendEmail, sendEmailAsync, getBaseAppUrl,
 * buildHtmlEmail). The templates in service/EmailService.java have no caller and are not ported.
 */
class EmailService
{
    /** Never throws: a failed email is logged and the action carries on. */
    public function send(?string $to, string $subject, ?string $body): void
    {
        if ($to === null || trim($to) === '') {
            Log::error('Email not sent: recipient is empty.', ['subject' => $subject]);

            return;
        }

        $body = (string) $body;

        // A plain-text body is placed in the standard layout.
        if (! str_starts_with(trim($body), '<div') && ! str_starts_with(trim($body), '<!DOCTYPE')) {
            $body = $this->html(
                'NOTIFICATION', e($subject), 'Team Member', str_replace("\n", '<br>', e($body)),
                'Notification Details', e($subject), 'Log In to HRMS →', $this->url('dashboard.jsp'),
                'This is an automated notification from Glosev HRMS.'
            );
        }

        try {
            $recipients = array_values(array_filter(array_map('trim', preg_split('/[;,]/', $to))));
            Mail::to($recipients)->send(new HtmlNotification($subject, $body));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Java sends on a background thread; here it runs after the response (no queue worker). */
    public function sendLater(?string $to, string $subject, ?string $body): void
    {
        dispatch(fn () => app(self::class)->send($to, $subject, $body))->afterResponse();
    }

    /**
     * The standard HTML email. Arguments are inserted as HTML: pass every value that
     * comes from a user (names, remarks, reasons) through e() first.
     */
    public function html(
        ?string $module, ?string $title, ?string $greetingName, ?string $mainBody,
        ?string $calloutTitle, ?string $calloutText, ?string $buttonText, ?string $buttonUrl, ?string $footer,
    ): string {
        $or = fn (?string $value, string $default) => trim((string) $value) !== '' ? trim($value) : $default;

        return view('mail.notification', [
            'module' => mb_strtoupper($or($module, 'HRMS NOTIFICATION')),
            'title' => $or($title, 'HRMS Notification'),
            'greeting' => $or($greetingName, 'Valued Team Member'),
            'body' => trim((string) $mainBody),
            'calloutTitle' => $or($calloutTitle, 'Request Details:'),
            'calloutText' => trim((string) $calloutText),
            'buttonText' => $or($buttonText, 'Log In & Review in HRMS →'),
            'buttonUrl' => $or($buttonUrl, $this->url('approvals')),
            'footer' => $or($footer, 'Please log into the Glosev HRMS portal to take action or review real-time updates.'),
        ])->render();
    }

    /**
     * New (28 Dec 2026): the detail lines of an e-mail, escaped. A value is text, or [old, new] for something that changed;
     * empty values are left out.
     *
     * @param  array<string, string|array{0: ?string, 1: ?string}|null>  $values  label => value
     */
    public function rows(array $values): string
    {
        $text = fn (?string $value) => trim((string) $value) !== '' ? nl2br(e(trim($value)), false) : 'none';
        $lines = [];
        foreach ($values as $label => $value) {
            if (is_array($value) && trim((string) $value[0]) === trim((string) $value[1])) {
                $value = $value[1];
            }
            if (is_array($value)) {
                $lines[] = '<strong>'.e($label).':</strong> '.$text($value[0]).' &rarr; <strong>'.$text($value[1]).'</strong>';
            } elseif (trim((string) $value) !== '') {
                $lines[] = '<strong>'.e($label).':</strong> '.$text($value);
            }
        }

        return implode('<br>', $lines);
    }

    /** A link into the application, based on APP_URL (Java: APP_BASE_URL). */
    public function url(string $path = ''): string
    {
        return rtrim((string) config('app.url'), '/').($path === '' ? '' : '/'.ltrim($path, '/'));
    }
}
