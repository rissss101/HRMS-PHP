<?php

namespace App\Services;

use App\Models\Authenticator;
use App\Models\SuperAdmin;
use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use PragmaRX\Google2FA\Google2FA;

/*
 * New on request (2026-12-26), no Java equivalent: the 6-digit code of an authenticator app (Google Authenticator,
 * Microsoft Authenticator, or any other app that follows RFC 6238). It replaces the activation code Java sent by e-mail,
 * and every sign-in asks for it. Nothing is sent to Google or Microsoft: the QR code gives the app a key, and the app and
 * this server work out the same code from that key and the time. Both clocks must therefore be right.
 *
 * An account that must use an app has a row in `authenticators`; confirmed_at is set once its first code was entered.
 */
class AuthenticatorService
{
    public const WRONG_CODE = 'Invalid code. Enter the 6-digit code your authenticator app shows now.';

    public const USED_CODE = 'This code was already used. Wait for the next one in your app (up to 30 seconds), then try again.';

    public const SCAN_AGAIN = 'Please scan the QR code below, then enter the code your authenticator app shows.';

    private const STEP_SECONDS = 30;

    /** A code has only six digits, so 5 wrong ones block the account's code check for 5 minutes, from any address. */
    private const MAX_WRONG_CODES = 5;

    private const BLOCK_SECONDS = 300;

    /** How long the right password stays good for entering the code or setting up the app. */
    private const WAITING_MINUTES = 15;

    public function __construct(private Google2FA $totp) {}

    /**
     * For the staff login; the admin login always asks. Everyone who registers from now on has a row. Staff accounts from
     * before have none and sign in with the password only, as agreed (they are test accounts), except a Superadmin: the staff
     * login takes them to the admin portal.
     */
    public function isRequired(User $user): bool
    {
        return $user->isSuperadmin() || $this->row($user) !== null;
    }

    /** From now on the user cannot sign in without an app. */
    public function requireFor(User $user): void
    {
        Authenticator::firstOrCreate($this->owner($user));
    }

    /** The password was right; nobody is signed in until the code is too. The session remembers who is waiting. */
    public function startSignIn(User|SuperAdmin $account): void
    {
        session()->regenerate();
        session()->put($this->waitingKey($account->getTable()), [
            'id' => $account->getKey(),
            'until' => now()->addMinutes(self::WAITING_MINUTES)->timestamp,
        ]);
    }

    public function waitingUser(): ?User
    {
        $id = $this->waitingId('users');

        return $id === null ? null : User::whereKey($id)->where('account_status', 'ENABLED')->first();
    }

    public function waitingAdmin(): ?SuperAdmin
    {
        $id = $this->waitingId('super_admins');

        return $id === null ? null : SuperAdmin::find($id);
    }

    /**
     * The second step of a sign-in. For an account that still has to set up its app, the right code also saves the app.
     * Returns null when the account may be signed in, otherwise the message.
     */
    public function confirmSignIn(User|SuperAdmin $account, ?string $code): ?string
    {
        $error = $this->isSetUp($account) ? $this->check($account, $code) : $this->finishSetUp($account, $code);

        if ($error === null) {
            session()->forget($this->waitingKey($account->getTable()));
        }

        return $error;
    }

    /** What auth/_authenticator shows at a sign-in: the code field, with the QR code when the app still has to be set up. */
    public function signInForm(User|SuperAdmin $account): array
    {
        return $this->isSetUp($account) ? ['setUp' => false, 'account' => $this->label($account)] : $this->setUpForm($account);
    }

    /**
     * The QR code and the same key as text. The key waits in this browser's session (encrypted) until its first code is
     * entered: opening the page saves nothing, and someone who opened an e-mailed link earlier holds a different key.
     */
    public function setUpForm(User|SuperAdmin $account): array
    {
        $secret = $this->secretInSetUp($account);

        if ($secret === null) {
            $secret = $this->totp->generateSecretKey(32);
            session()->put($this->setUpKey($account), Crypt::encryptString($secret));
        }

        $uri = $this->totp->getQRCodeUrl(
            $account instanceof SuperAdmin ? 'Glosev HRMS Admin' : 'Glosev HRMS', $this->label($account), $secret);

        return [
            'setUp' => true,
            'account' => $this->label($account),
            'key' => $secret,
            'uri' => $uri,
            'qr' => 'data:image/svg+xml;base64,'.base64_encode(
                (new Writer(new ImageRenderer(new RendererStyle(220), new SvgImageBackEnd)))->writeString($uri)),
        ];
    }

    /** Saves the app whose QR code this browser was shown, if the code proves it was scanned. Null on success, otherwise the message. */
    public function finishSetUp(User|SuperAdmin $account, ?string $code): ?string
    {
        $secret = $this->secretInSetUp($account);

        if ($secret === null) {
            return self::SCAN_AGAIN;
        }

        $step = $this->stepOf($secret, $code);

        if ($step === false) {
            return self::WRONG_CODE;
        }

        Authenticator::updateOrCreate($this->owner($account),
            ['secret' => $secret, 'confirmed_at' => now(), 'last_used_step' => $step]);
        session()->forget($this->setUpKey($account));

        return null;
    }

    /** For a lost or new phone: the old app stops working and the next sign-in shows a new QR code. False when no app is set up. */
    public function reset(User|SuperAdmin $account, string $by): bool
    {
        $row = $this->row($account);

        if ($row?->confirmed_at === null) {
            return false;
        }

        DB::transaction(function () use ($row, $account, $by) {
            $row->update(['secret' => null, 'confirmed_at' => null, 'last_used_step' => null]);
            DB::table('audit_logs')->insert([
                'entity_type' => $account instanceof SuperAdmin ? 'SUPER_ADMIN' : 'USER',
                'entity_id' => $account->getKey(),
                'action' => 'AUTHENTICATOR_RESET',
                'user_id' => $account instanceof User ? $account->getKey() : null,
                'performed_by' => mb_substr($by, 0, 100),
            ]);
        });

        return true;
    }

    // ── My Profile of an admin (new on request, 2026-12-28) ─────────────────────

    /** The code asked for again before a sensitive change by someone who is already signed in. Null when it is right. */
    public function confirmChange(SuperAdmin $account, ?string $code): ?string
    {
        return $this->isSetUp($account) ? $this->check($account, $code)
            : 'Your account has no authenticator app yet. Sign out and sign in again to set it up.';
    }

    /** Moving to a new phone, step 1: the code of the old app. After it, setUpForm() shows a new QR code. The old app keeps working. */
    public function startMove(SuperAdmin $account, ?string $code): ?string
    {
        if ($error = $this->confirmChange($account, $code)) {
            return $error;
        }
        session()->forget($this->setUpKey($account));
        session()->put($this->moveKey($account), now()->addMinutes(self::WAITING_MINUTES)->timestamp);

        return null;
    }

    public function isMoving(SuperAdmin $account): bool
    {
        return (int) session($this->moveKey($account)) >= now()->timestamp;
    }

    /** Step 2: the code of the new app. From then on the old app does not work any more. */
    public function finishMove(SuperAdmin $account, ?string $code): ?string
    {
        if (! $this->isMoving($account)) {
            return 'The time to connect the new phone is over. Please start again.';
        }
        $error = $this->finishSetUp($account, $code);
        if ($error === null) {
            session()->forget($this->moveKey($account));
        }

        return $error;
    }

    public function cancelMove(SuperAdmin $account): void
    {
        session()->forget([$this->moveKey($account), $this->setUpKey($account)]);
    }

    private function moveKey(SuperAdmin $account): string
    {
        return 'authenticator.moving.'.$account->getKey();
    }

    // ── Internals ──────────────────────────────────────────────────────────────

    private function isSetUp(User|SuperAdmin $account): bool
    {
        return $this->row($account)?->confirmed_at !== null;
    }

    /** Null when the code is right, otherwise the message. The row is locked, so codes of one account are checked one at a time. */
    private function check(User|SuperAdmin $account, ?string $code): ?string
    {
        return DB::transaction(function () use ($account, $code) {
            $row = Authenticator::where($this->owner($account))->lockForUpdate()->firstOrFail();
            $key = 'authenticator|'.$row->id;

            if (RateLimiter::hit($key, self::BLOCK_SECONDS) > self::MAX_WRONG_CODES) {
                return 'Too many attempts. Please try again in '.RateLimiter::availableIn($key).' seconds.';
            }

            $step = $this->stepOf((string) $row->secret, $code, (int) $row->last_used_step);

            if ($step === false) {
                return $this->stepOf((string) $row->secret, $code) === false ? self::WRONG_CODE : self::USED_CODE;
            }

            $row->update(['last_used_step' => $step]);
            RateLimiter::clear($key);

            return null;
        });
    }

    /**
     * The 30-second step the code belongs to, or false. The step before and the step after count too, because phone clocks
     * differ a little. Steps up to $lastUsed are refused, so nobody can use a code a second time.
     */
    private function stepOf(string $secret, ?string $code, int $lastUsed = 0): int|false
    {
        $code = preg_replace('/\s+/', '', (string) $code); // the apps show "123 456"

        if (preg_match('/^\d{6}$/D', $code) !== 1) {
            return false;
        }

        // $lastUsed must be a number: with null the library answers true instead of the step.
        return $this->totp->verifyKeyNewer($secret, $code, $lastUsed, 1, intdiv(now()->timestamp, self::STEP_SECONDS));
    }

    private function row(User|SuperAdmin $account): ?Authenticator
    {
        return Authenticator::where($this->owner($account))->first();
    }

    private function owner(User|SuperAdmin $account): array
    {
        return [$account instanceof SuperAdmin ? 'super_admin_id' : 'user_id' => $account->getKey()];
    }

    /** The name of the account on the page and in the app. */
    private function label(User|SuperAdmin $account): string
    {
        return $account instanceof SuperAdmin ? $account->username : $account->email;
    }

    private function secretInSetUp(User|SuperAdmin $account): ?string
    {
        $stored = session($this->setUpKey($account));

        return is_string($stored) ? Crypt::decryptString($stored) : null;
    }

    private function setUpKey(User|SuperAdmin $account): string
    {
        return 'authenticator.set_up.'.$account->getTable().'_'.$account->getKey();
    }

    private function waitingKey(string $table): string
    {
        return 'authenticator.waiting.'.$table;
    }

    private function waitingId(string $table): ?int
    {
        $waiting = session($this->waitingKey($table));

        return is_array($waiting) && $waiting['until'] >= now()->timestamp ? (int) $waiting['id'] : null;
    }
}
