<?php

namespace Tests\Feature;

use App\Mail\HtmlNotification;
use App\Models\User;
use App\Services\PasswordResetService;
use Illuminate\Support\Facades\Mail;
use Tests\LocalDatabaseTestCase;

// New feature (2026-12-23): forgot password e-mails a signed, single-use, 60-minute link (PasswordResetService).
class PasswordResetTest extends LocalDatabaseTestCase
{
    private const SENT = 'If an active account uses that email, a password reset link has been sent to it. The link expires in 60 minutes.';

    private const NEW_PASSWORD = 'NewPassword##27';

    private function requestLink(string $email)
    {
        return $this->sendOnce($this->post(route('auth.forgot'), ['action' => 'forgot', 'email' => $email]));
    }

    /**
     * The e-mails go out after the response (EmailService::sendLater). In a test the same application handles every
     * request and never forgets those callbacks, so the next request would send them again; on a server each request is
     * a new process. Forget them, as a new request would.
     */
    private function sendOnce($response)
    {
        (fn () => $this->terminatingCallbacks = [])->call($this->app);

        return $response;
    }

    private function resetMails(string $email)
    {
        return Mail::sent(HtmlNotification::class,
            fn ($mail) => $mail->hasTo($email) && $mail->subject === 'Glosev HRMS Password Reset');
    }

    /** The link from the last reset e-mail, as the user would click it. */
    private function linkFor(User $user): string
    {
        $mail = $this->resetMails($user->email)->last();
        $this->assertNotNull($mail, 'No reset e-mail was sent');
        $this->assertSame(1, preg_match('/href="([^"]*reset-password[^"]*)"/', $mail->htmlBody, $match));

        return html_entity_decode($match[1]);
    }

    private function submit(string $link, string $password, ?string $confirm = null)
    {
        return $this->sendOnce($this->post($link, ['password' => $password, 'confirmPassword' => $confirm ?? $password]));
    }

    public function test_the_forgot_form_answers_the_same_for_known_and_unknown_addresses(): void
    {
        $user = $this->staff();

        $this->requestLink($user->email)->assertRedirect(route('login'))->assertSessionHas('message', self::SENT);
        $this->requestLink('nobody.'.uniqid().'@glosev.com')->assertRedirect(route('login'))->assertSessionHas('message', self::SENT);

        $this->assertCount(1, $this->resetMails($user->email));
        $this->assertCount(1, Mail::sent(HtmlNotification::class));
        $this->assertStringStartsWith(rtrim(config('app.url'), '/').'/auth/reset-password/'.$user->id.'?', $this->linkFor($user));
    }

    public function test_disabled_and_unactivated_accounts_get_no_link(): void
    {
        $disabled = $this->staff(['account_status' => 'DISABLED']);
        $pending = $this->staff(['account_status' => 'DISABLED', 'activation_code' => User::AWAITING_APPROVAL]);

        $this->requestLink($disabled->email)->assertSessionHas('message', self::SENT);
        $this->requestLink($pending->email)->assertSessionHas('message', self::SENT);

        Mail::assertNothingSent();
    }

    public function test_an_invalid_address_is_refused(): void
    {
        $this->requestLink('not-an-email')
            ->assertRedirect(route('login'))
            ->assertSessionHas('error', 'Please enter a valid email address.')
            ->assertSessionHas('view', 'forgot');
    }

    public function test_the_link_opens_the_reset_card_with_private_headers(): void
    {
        $user = $this->staff();
        $this->requestLink($user->email);

        $this->get($this->linkFor($user))
            ->assertOk()
            ->assertSee('data-initial-card="resetCard"', false)
            ->assertSee('id="resetForm"', false)
            ->assertSee($user->email)
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_the_page_cannot_be_opened_from_the_address_bar_or_with_a_changed_link(): void
    {
        $user = $this->staff();
        $other = $this->staff();
        $this->requestLink($user->email);
        $link = $this->linkFor($user);

        $tampered = [
            '/auth/reset-password/'.$user->id,                                              // typed in, no signature
            str_replace('/reset-password/'.$user->id.'?', '/reset-password/'.$other->id.'?', $link), // someone else's account
            preg_replace('/fp=[0-9a-f]+/', 'fp='.str_repeat('0', 32), $link),               // forged fingerprint
            preg_replace('/expires=\d+/', 'expires='.now()->addYear()->timestamp, $link),    // stretched expiry
            preg_replace('/signature=[0-9a-f]+/', 'signature='.str_repeat('a', 64), $link),  // forged signature
        ];

        foreach ($tampered as $url) {
            $this->get($url)
                ->assertRedirect(route('login'))
                ->assertSessionHas('error', PasswordResetService::INVALID_LINK)
                ->assertSessionHas('view', 'forgot');
            $this->submit($url, self::NEW_PASSWORD)->assertSessionHas('error', PasswordResetService::INVALID_LINK);
        }

        $this->assertSame($user->password_hash, $user->fresh()->password_hash);
        $this->assertSame($other->password_hash, $other->fresh()->password_hash);
        $this->get('/auth?view=reset')->assertOk()->assertDontSee('id="resetForm"', false);
    }

    public function test_the_link_expires_after_60_minutes(): void
    {
        $user = $this->staff();
        $this->requestLink($user->email);
        $link = $this->linkFor($user);

        $this->travel(59)->minutes();
        $this->get($link)->assertOk();

        $this->travel(2)->minutes();
        $this->get($link)->assertSessionHas('error', PasswordResetService::INVALID_LINK);
        $this->submit($link, self::NEW_PASSWORD)->assertSessionHas('error', PasswordResetService::INVALID_LINK);
    }

    public function test_the_new_password_follows_the_registration_rules(): void
    {
        $user = $this->staff();
        $this->requestLink($user->email);
        $link = $this->linkFor($user);

        $cases = [
            'Abcdefghi12!@' => 'Password must be at least 14 characters long.',
            'abcdefghij12!@' => 'Password must contain at least one uppercase letter.',
            'ABCDEFGHIJ12!@' => 'Password must contain at least one lowercase letter.',
            'Abcdefghijk1!@' => 'Password must contain at least 2 numbers (0–9).',
            'Abcdefghijk12!' => 'Password must contain at least 2 special characters (!@#$%...).',
        ];

        foreach ($cases as $password => $error) {
            $this->submit($link, $password)->assertRedirect($link)->assertSessionHas('error', $error);
        }

        $this->submit($link, self::NEW_PASSWORD, 'DifferentPass##27')->assertRedirect($link)->assertSessionHas('error', 'Passwords do not match.');
        $this->assertSame($user->password_hash, $user->fresh()->password_hash);

        // After an error the user lands back on the same page, which still works.
        $this->get($link)->assertOk()->assertSee('id="resetForm"', false);
    }

    public function test_a_successful_reset_changes_the_password_once_and_goes_to_the_login_page(): void
    {
        $user = $this->staff(['needs_password_reset' => 1]);
        $this->requestLink($user->email);
        $link = $this->linkFor($user);

        $this->submit($link, self::NEW_PASSWORD)
            ->assertRedirect(route('login'))
            ->assertSessionHas('message', 'Your password has been reset successfully. Please sign in with your new password.');

        $fresh = $user->fresh();
        $this->assertFalse($fresh->needs_password_reset);
        $this->assertSame(1, Mail::sent(HtmlNotification::class,
            fn ($mail) => $mail->hasTo($user->email) && $mail->subject === 'Glosev HRMS Password Changed')->count());

        // Single use: the same link no longer works.
        $this->get($link)->assertSessionHas('error', PasswordResetService::INVALID_LINK);
        $this->submit($link, 'AnotherPass##28')->assertSessionHas('error', PasswordResetService::INVALID_LINK);
        $this->assertSame($fresh->password_hash, $user->fresh()->password_hash);

        // The old password is gone, the new one signs in.
        $this->post('/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertSessionHas('error', 'Invalid credentials or disabled account');
        $this->post('/auth/login', ['email' => $user->email, 'password' => self::NEW_PASSWORD])->assertRedirect(route('dashboard'));
    }

    public function test_requests_are_throttled(): void
    {
        $user = $this->staff();

        // One e-mail per address per minute: a second request in that minute sends nothing more.
        $this->requestLink($user->email);
        $this->requestLink($user->email)->assertSessionHas('message', self::SENT);
        $this->assertCount(1, $this->resetMails($user->email));

        // Five requests a minute per IP address, whatever addresses they name.
        foreach (range(1, 3) as $i) {
            $this->requestLink('nobody'.$i.'@glosev.com')->assertSessionHas('message', self::SENT);
        }
        $this->requestLink('nobody4@glosev.com')->assertSessionHas('error', fn ($m) => str_starts_with($m, 'Too many attempts.'));

        $this->travel(61)->seconds();
        $this->requestLink($user->email)->assertSessionHas('message', self::SENT);
        $this->assertCount(2, $this->resetMails($user->email));
    }
}
