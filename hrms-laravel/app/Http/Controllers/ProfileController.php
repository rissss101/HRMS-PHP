<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ReadsParameters;
use App\Models\Asset;
use App\Models\StatutoryChangeRequest;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\ProfileService;
use App\Services\ReminderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

// Replaces: hrms-java/.../controller/ProfileController.java
class ProfileController extends Controller
{
    use ReadsParameters;

    public function __construct(private ProfileService $profile) {}

    public function show(Request $request, NotificationService $notifications, ReminderService $reminders): View|RedirectResponse
    {
        $user = $this->user($request);

        if (! $user->is_onboarded) {
            return redirect()->route('onboarding.show');
        }

        $reminders->checkLater($user->id);

        // A query value wins, so links such as /profile?error=InvalidBankAccountFormat still work.
        $value = fn (string $key) => is_string($request->query($key)) ? $request->query($key) : session($key);

        return view('profile.index', [
            'pageTitle' => 'My Profile',
            'profileUser' => $user,
            'userRole' => $user->roleName() ?? 'Staff',
            'assignedAssets' => Asset::where('user_id', $user->id)->orderBy('id')->get(),
            'pendingStatutoryRequest' => StatutoryChangeRequest::where('user_id', $user->id)
                ->where('status', 'PENDING')->orderByDesc('id')->first(),
            'pendingBankRequest' => $this->profile->pendingBankRequest($user->id),
            'unreadNotifs' => $notifications->unread($user->id),
            'isStatutoryLocked' => $this->profile->hasStatutoryNumbers($user),
            'userManual' => $this->userManual(),
            'errorMsg' => $value('error'),
            'successMsg' => $value('message'),
        ]);
    }

    public function addAsset(Request $request): RedirectResponse
    {
        $model = $this->param($request, 'model_name');
        if (trim((string) $model) === '') {
            $model = $this->param($request, 'modelName');
        }

        if (trim((string) $model) === '') {
            return $this->error('Asset Model Name / Type is required.');
        }

        $saved = $this->profile->addAssets(
            $this->user($request)->id,
            [$model],
            [$this->param($request, 'serial_number') ?? $this->param($request, 'serialNumber')],
            [$this->param($request, 'remark')],
        );

        return $saved
            ? $this->message('Company asset registered successfully.')
            : $this->error('Failed to save asset. Please try again.');
    }

    public function requestStatutory(Request $request): RedirectResponse
    {
        $justification = (string) $this->param($request, 'justification');

        if (trim($justification) === '') {
            return $this->error('A justification is required for statutory change requests.');
        }

        if ($this->profile->hasPendingStatutory($this->user($request)->id)) {
            return $this->error('A statutory update request is already pending Admin review. Cancel it first if you want to submit a new one.');
        }

        $saved = $this->profile->requestStatutoryChange(
            $this->user($request)->id,
            $this->param($request, 'kwspNumber'),
            $this->param($request, 'socsoNumber'),
            $this->param($request, 'taxNumber'),
            $justification,
        );

        return $saved
            ? $this->message('Statutory details update request submitted for Admin review.')
            : $this->error('Failed to submit change request. Please try again.');
    }

    public function cancelStatutory(Request $request): RedirectResponse
    {
        return $this->profile->cancelStatutory($this->user($request)->id)
            ? $this->message('Statutory update request cancelled. You can now submit a new one.')
            : $this->error('There is no pending statutory update request to cancel.');
    }

    public function cancelBank(Request $request): RedirectResponse
    {
        return $this->profile->cancelBank($this->user($request)->id)
            ? $this->message('Bank details amendment request cancelled. You can now submit a new one.')
            : $this->error('There is no pending bank details amendment request to cancel.');
    }

    public function updateStatutory(Request $request): RedirectResponse
    {
        $user = $this->user($request);

        if ($this->profile->hasStatutoryNumbers($user)) {
            return $this->error("Statutory numbers are locked. Please use 'Update Statutory Details' to submit an Admin request.");
        }

        $saved = $this->profile->updateStatutory(
            $user->id,
            $this->param($request, 'kwspNumber'),
            $this->param($request, 'socsoNumber'),
            $this->param($request, 'taxNumber'),
        );

        return $saved
            ? $this->message('Statutory information saved and locked successfully.')
            : $this->error('Failed to save statutory information.');
    }

    public function updateContact(Request $request): RedirectResponse
    {
        $user = $this->user($request);

        $saved = $this->profile->updateContact($user->id, [
            'phone_number' => $this->param($request, 'phoneNumber'),
            'address' => $this->param($request, 'address'),
            'emergency_contact_name' => $this->param($request, 'emergencyContactName'),
            'emergency_contact_phone' => $this->param($request, 'emergencyContactPhone'),
            'emergency_contact_relation' => $this->param($request, 'emergencyContactRelation'),
        ]);

        // Bank details never change directly: a difference becomes a request for approval.
        [$bankName, $account, $holder] = $this->bankFields($request);
        $bankPending = false;
        $same = fn (string $new, ?string $old) => $old !== null && mb_strtolower(trim($new)) === mb_strtolower($old);

        if (trim($bankName) !== '' && trim($account) !== '' && trim($holder) !== ''
            && ! ($same($bankName, $user->bank_name) && $same($account, $user->account_number)
                && $same($holder, $user->bank_account_holder_name))) {
            if (! $this->profile->isValidAccountNumber($account)) {
                return $this->error('InvalidBankAccountFormat');
            }

            if (! $this->profile->pendingBankRequest($user->id)) {
                $bankPending = $this->profile->createBankRequest($user->id, $bankName, $account, $holder);
            }
        }

        if (! $saved) {
            return $this->error('Failed to update profile details.');
        }

        return $this->message('Profile contact details updated successfully.'
            .($bankPending ? ' Bank amendment request submitted for Super Admin approval.' : ''));
    }

    public function requestBank(Request $request): RedirectResponse
    {
        [$bankName, $account, $holder] = $this->bankFields($request);

        if (trim($bankName) === '' || trim($account) === '' || trim($holder) === '') {
            return $this->error('All banking fields (Bank Name, Account Number, Account Holder Name) are required.');
        }

        if (! $this->profile->isValidAccountNumber($account)) {
            return $this->error('InvalidBankAccountFormat');
        }

        $userId = $this->user($request)->id;

        if ($this->profile->pendingBankRequest($userId)) {
            return $this->error('An amendment request is already pending Super Admin approval. Cancel it first if you want to submit a new one.');
        }

        return $this->profile->createBankRequest($userId, $bankName, $account, $holder)
            ? $this->message('Bank details amendment request submitted for Super Admin approval.')
            : $this->error('Failed to submit bank amendment request. Please try again.');
    }

    /** @return array{string, string, string} bank name, account number, account holder */
    private function bankFields(Request $request): array
    {
        $account = (string) $this->param($request, 'bankAccountNumber');

        if (trim($account) === '') {
            $account = (string) $this->param($request, 'accountNumber');
        }

        return [
            (string) $this->param($request, 'bankName'),
            $account,
            (string) $this->param($request, 'bankAccountHolderName'),
        ];
    }

    private function user(Request $request): User
    {
        return $request->user();
    }

    /**
     * New on request (2026-12-29): the staff user manual (config hrms.user_manual), opened through FileController.
     * Null when the file is not on this server, so no broken link is shown.
     *
     * @return array{url: string, size: string}|null
     */
    private function userManual(): ?array
    {
        $path = (string) config('hrms.user_manual');
        $disk = Storage::disk('uploads');

        if ($path === '' || ! $disk->exists($path)) {
            return null;
        }

        return [
            'url' => url('Upload/'.implode('/', array_map('rawurlencode', explode('/', $path)))),
            'size' => number_format($disk->size($path) / 1048576, 1).' MB',
        ];
    }

    private function message(string $text): RedirectResponse
    {
        return redirect()->route('profile.show')->with('message', $text);
    }

    private function error(string $text): RedirectResponse
    {
        return redirect()->route('profile.show')->with('error', $text);
    }
}
