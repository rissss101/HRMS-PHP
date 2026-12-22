<?php

namespace App\Services;

use App\Models\LeaveRequest;
use App\Models\User;
use Throwable;

/*
 * Replaces: the leave e-mails and notices of LeaveController.java, ReminderScheduler.java and
 * EmailUtility.notifyApproverMcUploaded. E-mails go out after the response, as Java's threads do.
 * Values typed by users are escaped before they enter the HTML (S19).
 */
class LeaveNotifier
{
    private const MODULE = 'LEAVE MANAGEMENT';

    public function __construct(
        private EmailService $email,
        private RecipientResolver $recipients,
        private NotificationService $notifications,
    ) {}

    /** After an edit moved days to unpaid leave, which now await approval. */
    public function splitByEdit(User $user, string $note): void
    {
        $this->safely(function () use ($user, $note) {
            $name = (string) ($user->full_name ?? 'Employee');
            $this->send(
                $this->recipients->approverEmail((int) $user->id, $this->managerId($user->manager_id)),
                "Action Required - A new Leave request from $name requires your approval.",
                'Action Required: Pending Leave Request',
                'Approver',
                e($name).' has changed a leave application that now includes Unpaid Leave.',
                'Approval Required:',
                e($note),
                'Log In & Review Request →',
                '/approvals',
                'Please log in to the Glosev HRMS portal to approve or reject this request.'
            );
        });
    }

    public function submitted(User $user, string $type, string $start, string $end, int $days, bool $medicalWithoutSlip, ?string $splitNote = null): void
    {
        $this->safely(function () use ($user, $type, $start, $end, $days, $medicalWithoutSlip, $splitNote) {
            $this->notifications->create(
                (int) $user->id,
                'LEAVE_SUBMITTED',
                'Leave Application Submitted',
                "Your $type request ($start to $end, $days days) has been submitted.".($splitNote ? " $splitNote" : '')
            );

            $to = trim((string) $user->email) !== '' ? trim($user->email) : $this->recipients->userEmail((int) $user->id);
            $name = (string) ($user->full_name ?? 'Employee');

            if ($medicalWithoutSlip) {
                $this->send(
                    $to,
                    'Application Received - Please upload your MC slip within 48 hours',
                    'Application Received: Medical Leave Submitted',
                    $name,
                    'Your medical leave application has been logged into Glosev HRMS. Please upload your MC slip within 48 hours to complete your application.',
                    'Action Required (Within 48 Hours):',
                    "Please upload your MC slip within 48 hours to complete your application.<br><strong>Leave Period:</strong> $start to $end<br><strong>Chargeable Duration:</strong> $days working day(s)<br><em>Note: Unverified medical leave without an attached MC slip will automatically convert to Annual Leave (or Unpaid Leave if Annual Leave quota is exhausted) after 48 hours.</em>",
                    'Upload MC Slip Now →',
                    '/leave.jsp',
                    'Please upload your MC slip within 48 hours to complete your application.'
                );

                return;
            }

            $this->send(
                $to,
                'Application Received - Your Leave request has been successfully submitted.',
                'Application Received: Leave Request Submitted',
                $name,
                'Your leave application has been successfully submitted and logged into Glosev HRMS. It is now awaiting review by your reporting supervisor.',
                'Leave Application Summary:',
                "<strong>Type:</strong> $type<br><strong>Period:</strong> $start to $end<br><strong>Duration:</strong> $days working day(s)".($splitNote ? '<br><strong>Note:</strong> '.e($splitNote) : ''),
                'View My Leave Status →',
                '/leave.jsp',
                'You will receive an automated confirmation email as soon as your supervisor reviews this application.'
            );

            $this->send(
                $this->recipients->approverEmail((int) $user->id, $this->managerId($user->manager_id)),
                "Action Required - A new Leave request from $name requires your approval.",
                'Action Required: Pending Leave Request',
                'Approver',
                e($name).' has submitted a new leave application that requires your review and approval.',
                'Approval Required:',
                e($name)." requested $days day(s) of $type Leave starting on $start (until $end). Please review this before it impacts operations.",
                'Log In & Review Request →',
                '/approvals',
                'Please log in to the Glosev HRMS portal to approve or reject this request.'
            );
        });
    }

    public function mcUploaded(User $user, ?LeaveRequest $leave): void
    {
        $this->safely(function () use ($user, $leave) {
            $name = trim((string) $user->full_name) !== '' ? trim($user->full_name) : 'Employee';
            $managerId = $this->managerId($user->manager_id);
            $period = $leave && $leave->start_date && $leave->end_date
                ? ' ('.$leave->start_date->format('Y-m-d').' to '.$leave->end_date->format('Y-m-d').', '.$leave->days().' working day(s))'
                : '';

            $this->send(
                $this->recipients->approverEmail((int) $user->id, $managerId),
                "Action Required - $name submitted MC slip for Medical Leave review",
                'Action Required: MC Slip Uploaded for Review',
                'Approver',
                e($name)." has submitted their MC slip for a pending Medical Leave application$period. The application is now ready for your review and verification.",
                'Approval Required:',
                e($name)." has submitted their MC slip and the application is now ready for review$period. Please inspect the medical document and approve or decline the leave request.",
                'Log In & Review Request →',
                '/approvals',
                'Please log into the Glosev HRMS portal to verify the attached medical certificate and finalize approval.'
            );

            $approverId = $managerId ?? app(ApproverRules::class)->approverUserId((int) $user->id); // the CEO when there is no supervisor
            if ($approverId !== null) {
                $this->notifications->create(
                    $approverId,
                    'MC_SLIP_UPLOADED',
                    'MC Slip Uploaded for Review',
                    "$name has uploaded an MC slip for Medical Leave$period. Ready for your review."
                );
            }
        });
    }

    /** 24 hours after an application that still has no slip. */
    public function mcReminder(int $userId, string $name, ?string $email, string $createdAt, string $startDate): void
    {
        $this->safely(function () use ($userId, $name, $email, $createdAt, $startDate) {
            $this->send(
                $this->address($email, $userId),
                'Reminder: MC Slip Required - 24 Hours Remaining',
                'Reminder: MC Slip Required',
                $name,
                "Our system records indicate that your Medical Leave application submitted on $createdAt does not yet have an attached Medical Certificate (MC) slip.",
                'Pending Action:',
                'You have 24 hours remaining to upload your Medical Certificate. Failure to do so will automatically convert this absence to Annual Leave (or Unpaid Leave if Annual Leave quota is exhausted).',
                'Upload MC Slip Now →',
                '/leave.jsp',
                'Please log in to Glosev HRMS and attach your medical slip to complete your application before the 48-hour deadline.'
            );

            $this->notifications->create(
                $userId,
                'MC_24H_REMINDER',
                'Reminder: MC Slip Required',
                "You have 24 hours remaining to upload your Medical Certificate for leave starting $startDate. Failure to do so will automatically convert this absence to Annual Leave (or Unpaid Leave if Annual Leave quota is exhausted)."
            );
        });
    }

    /** After 48 hours without a slip: tells the employee, HR and the approver. */
    public function autoConverted(
        int $userId, string $name, ?string $email, ?int $managerId, string $start, string $end, string $days, bool $toAnnual,
    ): void {
        $this->safely(function () use ($userId, $name, $email, $managerId, $start, $end, $days, $toAnnual) {
            $new = $toAnnual ? 'Annual Leave' : 'Unpaid Leave';
            $hr = $this->recipients->hrEmail();
            $approver = $this->recipients->approverEmail($userId, $managerId);
            $who = e($name);

            $this->send(
                $this->address($email, $userId),
                $toAnnual
                    ? 'Notice: Medical Leave Converted to Annual Leave (AL) - Quota Deducted'
                    : 'Notice: Medical Leave Converted to Unpaid Leave (UL) due to missing documentation',
                "Notice: Medical Leave Converted to $new",
                $name,
                $toAnnual
                    ? "Because an official Medical Certificate (MC) slip was not uploaded within the required 48-hour window for your absence from $start to $end ($days day(s)), your leave record has been automatically converted to Annual Leave, and $days day(s) have been deducted from your Annual Leave balance."
                    : "Because an official Medical Certificate (MC) slip was not uploaded within the required 48-hour window for your absence from $start to $end ($days day(s)) and your Annual Leave balance was insufficient to cover the duration, your leave record has been automatically converted to Unpaid Leave.",
                'Conversion Notice:',
                '<strong>Original Type:</strong> Medical Leave (MC)<br>'
                    .'<strong>Converted Type:</strong> '.($toAnnual ? 'Annual Leave (AL)' : 'Unpaid Leave (UL)').'<br>'
                    .'<strong>Status:</strong> COMPLETED<br>'
                    ."<strong>Duration:</strong> $days working day(s) ($start to $end)<br>"
                    .($toAnnual ? "<strong>Annual Leave Quota Deducted:</strong> $days day(s)<br>" : '')
                    .'<strong>Reason:</strong> '.($toAnnual
                        ? 'MC document not submitted within the mandatory 48-hour SLA; covered by available Annual Leave quota.'
                        : 'MC document not submitted within the mandatory 48-hour SLA and Annual Leave quota is exhausted/insufficient.'),
                'View My Leave Status →',
                '/leave.jsp',
                $toAnnual
                    ? 'This absence is now covered by your Annual Leave entitlement. Your updated leave balance is reflected on your dashboard.'
                    : 'This absence will be reflected as Unpaid Leave in official attendance logs and monthly payroll reconciliation.'
            );

            $this->send(
                $hr,
                "Notice: Staff Medical Leave Auto-Converted to $new - $name",
                "Notice: Staff Medical Leave Auto-Converted to $new",
                'Human Resources',
                "$who (ID: #$userId) failed to submit an official Medical Certificate (MC) slip within the required 48-hour window. ".($toAnnual
                    ? "The system has automatically converted the absence to Annual Leave and deducted $days day(s) from their Annual Leave balance."
                    : 'As their Annual Leave quota was insufficient, the system has automatically converted the absence to Unpaid Leave.'),
                'Employee Absence Converted:',
                "<strong>Employee:</strong> $who (ID: #$userId)<br>"
                    ."<strong>Leave Period:</strong> $start to $end<br>"
                    ."<strong>Total Duration:</strong> $days working day(s)<br>"
                    .'<strong>Action Taken:</strong> '.($toAnnual
                        ? "Converted to Annual Leave (COMPLETED). $days day(s) deducted from Annual Leave balance."
                        : 'Converted to Unpaid Leave (COMPLETED) due to missing MC evidence and insufficient AL quota. Please account for this during payroll processing.'),
                'View in Management Console →',
                '/admin/approvals.jsp',
                $toAnnual
                    ? "Automated system audit trail logged. Annual leave quota deduction has been recorded in the employee's balance profile."
                    : "Automated system audit trail logged. Unpaid leave days have been recorded in the employee's balance profile."
            );

            if (strcasecmp($approver, $hr) !== 0) {
                $this->send(
                    $approver,
                    "Notice: Team Member Medical Leave Auto-Converted to $new - $name",
                    "Notice: Team Member Medical Leave Auto-Converted to $new",
                    'Approver',
                    $toAnnual
                        ? "$who did not submit an official Medical Certificate (MC) within 48 hours. The application has been automatically converted to Annual Leave (deducting $days day(s) from their AL balance) and finalized."
                        : "$who did not submit an official Medical Certificate (MC) within 48 hours, and had insufficient Annual Leave quota. The application has been automatically converted to Unpaid Leave and finalized.",
                    'Absence Converted:',
                    "<strong>Employee:</strong> $who<br><strong>Period:</strong> $start to $end ($days day(s))<br>"
                        .'<strong>New Status:</strong> COMPLETED ('.($toAnnual ? 'Annual Leave - Quota Deducted' : 'Unpaid Leave').')',
                    'View Approvals Console →',
                    '/approvals',
                    "No further approval action is required from you as this absence is now recorded as $new."
                );
            }

            $this->notifications->create(
                $userId,
                'MC_AUTO_CONVERTED',
                "Notice: Medical Leave Converted to $new",
                $toAnnual
                    ? "Your Medical Leave ($start to $end) was converted to Annual Leave ($days day(s) deducted) due to missing MC slip within 48 hours."
                    : "Your Medical Leave ($start to $end) was converted to Unpaid Leave due to missing MC slip and insufficient Annual Leave quota."
            );
        });
    }

    private function send(
        ?string $to, string $subject, string $title, string $greeting, string $body,
        string $calloutTitle, string $callout, string $button, string $path, string $footer,
    ): void {
        $html = $this->email->html(
            self::MODULE, $title, e($greeting), $body, $calloutTitle, $callout, $button, $this->email->url($path), $footer
        );

        $this->email->sendLater($to, $subject, $html);
    }

    private function address(?string $email, int $userId): ?string
    {
        return trim((string) $email) !== '' ? trim($email) : $this->recipients->userEmail($userId);
    }

    private function managerId(mixed $value): ?int
    {
        return (int) $value > 0 ? (int) $value : null;
    }

    /** A failed message never fails the request that caused it. */
    private function safely(callable $callback): void
    {
        try {
            $callback();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
