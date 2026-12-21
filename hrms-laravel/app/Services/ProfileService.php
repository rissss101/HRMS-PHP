<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\BankChangeRequest;
use App\Models\StatutoryChangeRequest;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
 * Replaces: the writes of hrms-java/.../dao/AssetDAO.java, StatutoryDAO.java (createRequest),
 * BankAmendmentDAO.java (createRequest) and UserDAO.java (updateStatutoryInfo, updateContactInfo).
 * As in Java, a failed query is logged and reported as false.
 */
class ProfileService
{
    /**
     * Saves the rows that have a model name. The three arrays are matched by position.
     *
     * @param  array<int, mixed>  $models
     * @param  array<int, mixed>  $serials
     * @param  array<int, mixed>  $remarks
     */
    public function addAssets(int $userId, array $models, array $serials, array $remarks): bool
    {
        $text = fn (mixed $value) => is_string($value) ? trim($value) : '';
        $rows = [];

        foreach (array_values($models) as $i => $model) {
            if ($text($model) !== '') {
                $rows[] = [
                    'user_id' => $userId,
                    'model_name' => $text($model),
                    'serial_number' => $text(array_values($serials)[$i] ?? null),
                    'remark' => $text(array_values($remarks)[$i] ?? null),
                ];
            }
        }

        return $this->attempt(function () use ($rows) {
            DB::transaction(fn () => $rows === [] || Asset::insert($rows));
        });
    }

    public function requestStatutoryChange(int $userId, ?string $kwsp, ?string $socso, ?string $tax, string $justification): bool
    {
        return $this->attempt(fn () => StatutoryChangeRequest::create([
            'user_id' => $userId,
            'kwsp_number' => $this->orNull($kwsp),
            'socso_number' => $this->orNull($socso),
            'tax_number' => $this->orNull($tax),
            'justification' => trim($justification),
            'status' => 'PENDING',
        ]));
    }

    public function hasPendingStatutory(int $userId): bool
    {
        return StatutoryChangeRequest::where('user_id', $userId)->where('status', 'PENDING')->exists();
    }

    /** Withdraws the user's own pending request; nothing else is touched. */
    public function cancelStatutory(int $userId): bool
    {
        return StatutoryChangeRequest::where('user_id', $userId)->where('status', 'PENDING')->delete() > 0;
    }

    public function cancelBank(int $userId): bool
    {
        return BankChangeRequest::where('user_id', $userId)->where('status', 'PENDING')->delete() > 0;
    }

    public function hasStatutoryNumbers(User $user): bool
    {
        return $this->orNull($user->kwsp_number) !== null
            || $this->orNull($user->socso_number) !== null
            || $this->orNull($user->tax_number) !== null;
    }

    public function updateStatutory(int $userId, ?string $kwsp, ?string $socso, ?string $tax): bool
    {
        return $this->attempt(fn () => User::findOrFail($userId)->forceFill([
            'kwsp_number' => $this->orNull($kwsp),
            'socso_number' => $this->orNull($socso),
            'tax_number' => $this->orNull($tax),
        ])->save());
    }

    /** A blank field keeps the stored value (COALESCE in the Java query). */
    public function updateContact(int $userId, array $values): bool
    {
        $changes = array_filter(array_map($this->orNull(...), $values), fn ($value) => $value !== null);

        return $this->attempt(fn () => $changes === [] || User::where('id', $userId)->update($changes));
    }

    public function pendingBankRequest(int $userId): ?BankChangeRequest
    {
        return BankChangeRequest::where('user_id', $userId)->where('status', 'PENDING')->orderByDesc('id')->first();
    }

    public function createBankRequest(int $userId, string $bankName, string $accountNumber, string $holder): bool
    {
        return $this->attempt(fn () => BankChangeRequest::create([
            'user_id' => $userId,
            'bank_name' => trim($bankName),
            'account_number' => trim($accountNumber),
            'bank_account_holder_name' => trim($holder),
            'status' => 'PENDING',
        ]));
    }

    public function isValidAccountNumber(string $accountNumber): bool
    {
        return preg_match('/^\d{10,16}$/D', trim($accountNumber)) === 1;
    }

    /** Trimmed text, or null when blank. */
    private function orNull(?string $value): ?string
    {
        return $value !== null && trim($value) !== '' ? trim($value) : null;
    }

    private function attempt(callable $write): bool
    {
        try {
            $write();

            return true;
        } catch (QueryException $e) {
            report($e);

            return false;
        }
    }
}
