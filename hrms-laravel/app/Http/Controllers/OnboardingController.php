<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ReadsParameters;
use App\Services\OnboardingService;
use App\Services\ProfileService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\View\View;
use Throwable;

// Replaces: hrms-java/.../controller/onboarding/OnboardingController.java
class OnboardingController extends Controller
{
    use ReadsParameters;

    /** @MultipartConfig maxFileSize */
    private const MAX_FILE_BYTES = 10 * 1024 * 1024;

    private const SAVE_FAILED = 'Failed to save onboarding data. Please try again.';

    public function __construct(private OnboardingService $onboarding, private ProfileService $profile) {}

    public function show(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if ($user->is_onboarded) {
            return redirect()->route('dashboard');
        }

        $value = fn (string $key) => is_string($request->query($key)) ? $request->query($key) : session($key);
        $name = (string) $user->full_name;

        return view('onboarding.index', [
            'displayName' => str_contains($name, ' ') ? (preg_split('/\s+/', $name)[0] ?? '') : $name,
            'errorMsg' => $value('error'),
            'successMsg' => $value('message'),
        ]);
    }

    public function complete(Request $request): RedirectResponse
    {
        $user = $request->user();

        // S8: a replayed request must not overwrite the bank details without approval.
        if ($user->is_onboarded) {
            return redirect()->route('dashboard');
        }

        $bankName = $this->param($request, 'bankName');

        if ($bankName === 'OTHER') {
            $custom = trim((string) $this->param($request, 'customBankName'));

            if ($custom === '') {
                return $this->back('MissingCustomBank');
            }

            $bankName = $custom;
        }

        $required = [
            'bank_name' => $bankName,
            'account_number' => $this->param($request, 'accountNumber'),
            'bank_account_holder_name' => $this->param($request, 'bankAccountHolderName'),
            'emergency_contact_name' => $this->param($request, 'emergencyContactName'),
            'emergency_contact_phone' => $this->param($request, 'emergencyContactPhone'),
            'emergency_contact_relation' => $this->param($request, 'emergencyContactRelation'),
        ];
        $required = array_map(fn (?string $value) => trim((string) $value), $required);

        if (in_array('', $required, true)) {
            return $this->back('All required fields must be filled in.');
        }

        if (! $this->profile->isValidAccountNumber($required['account_number'])) {
            return $this->back('InvalidBankAccountFormat');
        }

        $ic = $this->upload($request, 'ic_file', 'icPassport');
        $cv = $this->upload($request, 'cv_file', 'cvUpload');

        if (! $ic || ! $cv) {
            return $this->back('Both IC / Passport and CV documents are mandatory.');
        }

        if (! $ic->isValid() || ! $cv->isValid()
            || $ic->getSize() > self::MAX_FILE_BYTES || $cv->getSize() > self::MAX_FILE_BYTES) {
            return $this->back(self::SAVE_FAILED);
        }

        try {
            $icPath = $this->onboarding->storeDocument($user->id, $ic, 'IC_document');
            $cvPath = $this->onboarding->storeDocument($user->id, $cv, 'CV_document');
        } catch (Throwable $e) {
            report($e);

            return $this->back(self::SAVE_FAILED);
        }

        // Company assets are optional here; a failure does not stop onboarding.
        $models = $request->input('model_name');

        if (is_array($models)) {
            $this->profile->addAssets($user->id, $models,
                (array) $request->input('serial_number'), (array) $request->input('remark'));
        }

        $optional = [];
        foreach (['kwsp_number' => 'kwspNumber', 'socso_number' => 'socsoNumber', 'tax_number' => 'taxNumber'] as $column => $field) {
            $text = trim((string) $this->param($request, $field));
            $optional[$column] = $text !== '' ? $text : null;
        }

        if (! $this->onboarding->complete($user->id, $required + $optional, $icPath, $cvPath)) {
            return $this->back(self::SAVE_FAILED);
        }

        return redirect()->route('dashboard')
            ->with('message', 'Welcome to Glosev HRMS! Your profile setup is complete.');
    }

    /** The named file, or the older field name; null when neither has content. */
    private function upload(Request $request, string $name, string $fallback): ?UploadedFile
    {
        foreach ([$name, $fallback] as $field) {
            $file = $request->file($field);

            // An upload PHP rejected (too large) is returned so that it is reported as a failed save.
            if ($file instanceof UploadedFile && (! $file->isValid() || $file->getSize() > 0)) {
                return $file;
            }
        }

        return null;
    }

    private function back(string $error): RedirectResponse
    {
        return redirect()->route('onboarding.show')->with('error', $error);
    }
}
