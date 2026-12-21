<?php

namespace App\Services;

use App\Models\User;
use Throwable;

/*
 * Replaces: the notice and the two e-mails sent by controller/activity/ActivityController.java
 * after a submission. E-mails go out after the response, as Java's thread does.
 * Values typed by users are escaped before they enter the HTML (S19).
 */
class ActivityNotifier
{
    private const MODULE = 'ACTIVITY MOVEMENT';

    public function __construct(
        private EmailService $email,
        private RecipientResolver $recipients,
        private NotificationService $notifications,
    ) {}

    public function submitted(User $user, string $category, string $name, string $date): void
    {
        try {
            $this->notifications->create(
                (int) $user->id,
                'ACTIVITY_SUBMITTED',
                'Activity Movement Submitted',
                "Your $category activity '$name' on $date has been submitted."
            );

            $userEmail = trim((string) $user->email) !== '' ? trim($user->email) : $this->recipients->userEmail((int) $user->id);
            $userName = trim((string) $user->full_name) !== '' ? (string) $user->full_name : 'Employee';
            $managerId = (int) $user->manager_id > 0 ? (int) $user->manager_id : null;
            $cat = e($category);
            $act = e($name);
            $who = e($userName);

            $this->email->sendLater(
                $userEmail,
                'Application Received - Your Activity request has been successfully submitted.',
                $this->email->html(
                    self::MODULE,
                    'Application Received: Activity Report Submitted',
                    $who,
                    'Your activity movement request has been successfully submitted and logged into Glosev HRMS. It is now awaiting review by your reporting supervisor.',
                    'Activity Movement Summary:',
                    "<strong>Category:</strong> $cat<br><strong>Activity:</strong> $act<br><strong>Scheduled Date:</strong> ".e($date),
                    'View My Activity Status →',
                    $this->email->url('/activity.jsp'),
                    'You will receive an automated notification as soon as your supervisor reviews this report.'
                )
            );

            $this->email->sendLater(
                $this->recipients->approverEmail((int) $user->id, $managerId),
                "Action Required - A new Activity request from $userName requires your approval.",
                $this->email->html(
                    self::MODULE,
                    'Action Required: Pending Activity Report',
                    'Approver',
                    "$who has scheduled an out-of-office activity that requires your review and approval.",
                    'Approval Required:',
                    "$who scheduled a $cat activity ('$act') for ".e($date).'. Please review and authorize this movement.',
                    'Log In & Review Request →',
                    $this->email->url('/approvals'),
                    'Please log in to the Glosev HRMS portal to review and approve this activity.'
                )
            );
        } catch (Throwable $e) {
            report($e); // a failed message never fails the submission
        }
    }
}
