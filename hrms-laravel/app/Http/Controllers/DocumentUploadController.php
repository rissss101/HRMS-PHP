<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ReadsParameters;
use App\Http\Controllers\Concerns\ReadsUploads;
use App\Services\ClaimService;
use App\Services\LeaveNotifier;
use App\Services\LeaveService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

/*
 * Replaces: hrms-java/.../controller/DocumentUploadController.java: the "Upload MC Slip" dialog of the
 * leave page and the "Upload Receipt" dialog of the claims page (cash advance, stage 2).
 */
class DocumentUploadController extends Controller
{
    use ReadsParameters, ReadsUploads;

    public function store(Request $request, LeaveService $leaves, ClaimService $claims, LeaveNotifier $notifier): RedirectResponse
    {
        $type = strtoupper(trim((string) $this->param($request, 'type')));
        // B30: MEDICAL is a leave type here; Java sent it to the claims page.
        $isLeave = $type === 'LEAVE' || $type === 'MEDICAL' || str_starts_with($type, 'MC');

        $id = '';
        foreach (['id', 'leaveId', 'claimId'] as $name) {
            if (trim($id) === '') {
                $id = (string) $this->param($request, $name);
            }
        }
        $id = trim($id);

        if ($id === '') {
            return $this->back($isLeave, 'error', 'Invalid record ID for document upload.');
        }
        if (! preg_match('/^[+-]?\d{1,9}$/D', $id)) {
            return $this->back($isLeave, 'error', 'Invalid record ID format.');
        }
        $recordId = (int) $id;

        $file = $this->upload($request, 'file', 'documentFile', 'mcSlipFile', 'receiptFile', 'receipt');
        if ($file === null) {
            return $this->back($isLeave, 'error', 'Please select a valid document file to upload.');
        }
        if (! $this->isImageOrPdf($file)) {
            return $this->back($isLeave, 'error', 'Invalid file type. Please upload a PDF, PNG, or JPG file.');
        }

        $user = auth('web')->user();
        $userId = (int) ($user?->id ?? 0);

        $claim = $isLeave ? null : $claims->find($recordId);
        if (($refusal = $claims->evidenceRefusal($claim)) !== null) { // B8
            return $this->back(false, 'error', $refusal);
        }
        $actualAmount = null;
        if (! $isLeave) { // new (28 Dec 2026): what was really spent settles the advance
            [$actualAmount, $problem] = $claims->actualAmount($this->param($request, 'actualAmount'));
            if ($problem !== null) {
                return $this->back(false, 'error', $problem);
            }
        }

        try {
            $url = $isLeave
                ? 'Leave/'.$leaves->storeSlip($file, 'mc_'.$userId.'_'.$recordId.'_'.bin2hex(random_bytes(4)))
                : $claims->storeReceipt($file, 'receipt_'.$userId.'_'.$recordId.'_'.bin2hex(random_bytes(4)));
        } catch (Throwable $e) {
            report($e);

            return $this->back($isLeave, 'error', 'Error saving uploaded file.');
        }

        $updated = $isLeave ? $leaves->uploadMcSlip($recordId, $userId, $url) : $claims->uploadReceipt($recordId, $userId, $url, (string) $actualAmount);

        if (! $updated) {
            return $this->back($isLeave, 'error', 'Failed to update document. Please ensure the record is currently in INCOMPLETE or '.($isLeave ? 'PENDING' : 'APPROVED').' status.');
        }

        if ($isLeave) {
            $notifier->mcUploaded($user, $leaves->find($recordId));
        }

        return $this->back($isLeave, 'message', $isLeave
            ? 'MC slip uploaded successfully. Your request has been routed for manager verification.'
            : 'Receipt uploaded successfully. Your cash advance has been routed for manager verification.');
    }

    private function back(bool $isLeave, string $key, string $message): RedirectResponse
    {
        return redirect()->route($isLeave ? 'leave.index' : 'claim.index')->with($key, $message);
    }
}
