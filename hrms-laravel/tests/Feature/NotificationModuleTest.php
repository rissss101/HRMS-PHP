<?php

namespace Tests\Feature;

use App\Mail\HtmlNotification;
use App\Services\EmailService;
use App\Services\NotificationService;
use App\Services\RecipientResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\LocalDatabaseTestCase;

class NotificationModuleTest extends LocalDatabaseTestCase
{
    private function note(int $userId, array $overrides = []): int
    {
        return DB::table('notifications')->insertGetId($overrides + [
            'user_id' => $userId, 'type' => 'LEAVE_APPROVED', 'title' => 'Title', 'message' => 'Message',
        ]);
    }

    private function row(int $id): object
    {
        return DB::table('notifications')->find($id);
    }

    public function test_guests_get_401(): void
    {
        $this->getJson('/api/notifications')->assertStatus(401)->assertExactJson(['success' => false, 'error' => 'Unauthorized']);
        $this->postJson('/api/notifications/mark-read')->assertStatus(401);
        $this->postJson('/api/notifications/acknowledge', ['id' => 1])->assertStatus(401);
    }

    public function test_list_is_unread_first_with_java_keys(): void
    {
        $user = $this->staff();
        $unread = $this->note($user->id, ['created_at' => '2026-01-01 08:00:00']);
        $read = $this->note($user->id, ['is_read' => 1, 'created_at' => '2026-02-01 08:00:00']);
        $this->note($this->staff()->id);
        $this->actingAs($user, 'web');

        $this->getJson('/api/notifications')->assertOk()
            ->assertJsonPath('unreadCount', 1)
            ->assertJsonCount(2, 'notifications')
            ->assertJsonPath('notifications.0.id', $unread)
            ->assertJsonPath('notifications.0.isRead', false)
            ->assertJsonPath('notifications.0.createdAt', '2026-01-01 08:00:00.0')
            ->assertJsonPath('notifications.1.id', $read);

        $this->get('/dashboard')->assertOk()->assertSee('1 new');
    }

    public function test_mark_one_and_all_as_read(): void
    {
        $user = $this->staff();
        [$first, $second] = [$this->note($user->id), $this->note($user->id)];
        $foreign = $this->note($this->staff()->id);
        $this->actingAs($user, 'web');

        $this->post('/api/notifications/mark-read', ['id' => $foreign])->assertExactJson(['success' => false, 'unreadCount' => 2]);
        $this->post('/api/notifications/mark-read', ['id' => $first])->assertExactJson(['success' => true, 'unreadCount' => 1]);
        $this->post('/api/notifications')->assertExactJson(['success' => true, 'unreadCount' => 0]);
        $this->assertSame(1, $this->row($second)->is_read);
        $this->assertSame(0, $this->row($foreign)->is_read);
    }

    public function test_staff_acknowledge_only_their_own(): void
    {
        $user = $this->staff();
        $own = $this->note($user->id);
        $foreign = $this->note($this->staff()->id);
        $this->actingAs($user, 'web');

        $this->post('/api/notifications/acknowledge', ['id' => $own])->assertExactJson(['success' => true, 'id' => $own]);
        $this->post('/api/notification/acknowledge', ['notification_id' => $foreign])->assertOk();

        $this->assertSame(1, $this->row($own)->is_acknowledged);
        $this->assertSame(1, $this->row($own)->is_read);
        $this->assertSame(0, $this->row($foreign)->is_acknowledged);

        $this->postJson('/api/notifications/acknowledge')->assertStatus(400)->assertJsonPath('error', 'Missing ID parameter');
        $this->postJson('/api/notifications/acknowledge', ['id' => 'abc'])->assertStatus(400)->assertJsonPath('error', 'Invalid ID format');
    }

    private function signIn(\App\Models\User $user): void
    {
        $this->flushSession();
        \Illuminate\Support\Facades\Auth::forgetGuards();
        $this->post('/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertRedirect(route('dashboard'));
    }

    public function test_cards_stay_until_the_next_sign_in(): void
    {
        $user = $this->staff();
        $this->signIn($user);
        $seen = $this->note($user->id);

        foreach (['/dashboard', '/profile', '/dashboard'] as $page) {
            $this->get($page)->assertOk()->assertSee('id="notif-'.$seen.'"', false);
        }

        $this->post(route('logout'));
        $while_away = $this->note($user->id, ['title' => 'Came overnight']);
        $foreign = $this->note($this->staff()->id);
        $this->signIn($user);

        $this->get('/dashboard')->assertOk()->assertDontSee('id="notif-'.$seen.'"', false)
            ->assertSee('id="notif-'.$while_away.'"', false)
            ->assertSee('data-notif-id="'.$seen.'"', false); // still in the bell list
        $this->assertSame([1, 1], [$this->row($seen)->is_read, $this->row($seen)->is_acknowledged]);
        $this->assertSame(0, $this->row($foreign)->is_read);

        $this->signIn($user); // the session ended without "Log Out"
        $this->get('/dashboard')->assertOk()->assertDontSee('id="notif-', false);
    }

    public function test_a_card_does_not_wait_for_the_next_sign_in_when_only_another_page_was_opened(): void
    {
        $user = $this->staff();
        $this->signIn($user);
        $id = $this->note($user->id, ['type' => 'CLAIM_SUBMITTED']);
        $this->get('/claims')->assertOk();
        $this->post(route('logout'));

        $this->signIn($user);
        $this->get('/dashboard')->assertOk()->assertDontSee('id="notif-'.$id.'"', false);
    }

    public function test_card_shows_the_page_and_look_of_its_type(): void
    {
        $user = $this->staff();
        $this->actingAs($user, 'web');
        $expected = [
            'CLAIM_SUBMITTED' => ['send', 'claim.index', 'View Claims'],
            'CASH_ADV_INCOMPLETE_PENALTY' => ['warning', 'claim.index', 'View Claims'],
            'PAYOUT_PROCESSED' => ['check_circle', 'claim.index', 'View Claims'],
            'PAYOUT_BLOCKED' => ['cancel', 'claim.index', 'View Claims'],
            'LEAVE_APPROVED' => ['check_circle', 'leave.index', 'View Leave'],
            'MC_24H_REMINDER' => ['warning', 'leave.index', 'View Leave'],
            'MC_SLIP_UPLOADED' => ['info', 'approvals.index', 'View Approvals'],
            'ACTIVITY_REJECTED' => ['cancel', 'activity.index', 'View Activities'],
            'ASSET_REMINDER' => ['warning', 'profile.show', 'Update Profile'],
            'BANK_DETAILS_REJECTED' => ['cancel', 'profile.show', 'View Profile'],
            'GENERAL' => ['info', null, null],
        ];

        foreach ($expected as $type => [$icon, $route, $text]) {
            DB::table('notifications')->where('user_id', $user->id)->delete();
            $id = $this->note($user->id, ['type' => $type, 'title' => '<b>Title</b>']);
            $card = function (string $page) use ($id) {
                $html = $this->get($page)->assertOk()->getContent();
                $this->assertSame(1, preg_match('~id="notif-'.$id.'".*?</section>~s', $html, $m));

                return $m[0];
            };

            $html = $card('/dashboard');
            $this->assertStringContainsString('aria-hidden="true">'.$icon.'</span>', $html, $type);
            $this->assertStringContainsString('&lt;b&gt;Title&lt;/b&gt;', $html);
            $route
                ? $this->assertMatchesRegularExpression('~<a href="'.preg_quote(route($route), '~').'"[^>]*>'.$text.'</a>~', $html, $type)
                : $this->assertStringNotContainsString('<a ', $html, $type);

            if ($route === 'profile.show') {
                $this->assertStringNotContainsString('<a ', $card('/profile'), "$type links to the page it is on");
            }
        }
    }

    public function test_other_peoples_request_flags_are_left_alone(): void
    {
        $request = DB::table('bank_change_requests')->first();
        DB::table('bank_change_requests')->where('id', $request->id)->update(['is_acknowledged' => 0]);

        $this->actingAs($this->staff(), 'web');
        $this->post('/api/notifications/acknowledge', ['id' => $request->id])->assertOk();
        $this->assertSame(0, DB::table('bank_change_requests')->find($request->id)->is_acknowledged);
    }

    public function test_admin_can_acknowledge_any(): void
    {
        $id = $this->note($this->staff()->id);
        $this->actingAs($this->admin(), 'admin');

        $this->post('/api/notifications/acknowledge', ['id' => $id])->assertOk();
        $this->assertSame(1, $this->row($id)->is_acknowledged);
    }

    public function test_create_applies_defaults(): void
    {
        $user = $this->staff();
        $service = app(NotificationService::class);

        $this->assertFalse($service->create(0, 'X', 'Y', 'Z'));
        $this->assertTrue($service->create($user->id, null, null, null));
        $this->assertSame('GENERAL', $service->lastOfType($user->id, 'GENERAL')?->type);
    }

    public function test_plain_text_email_is_wrapped_and_escaped(): void
    {
        app(EmailService::class)->send('a@glosev.com', 'Subject', "Line one\n<script>x</script>");
        app(EmailService::class)->send('', 'Subject', 'ignored');

        Mail::assertSent(HtmlNotification::class, 1);
        Mail::assertSent(HtmlNotification::class, function (HtmlNotification $mail) {
            return $mail->hasTo('a@glosev.com')
                && str_contains($mail->htmlBody, 'GLOSEV HRMS • NOTIFICATION')
                && str_contains($mail->htmlBody, 'Line one<br>&lt;script&gt;')
                && str_contains($mail->htmlBody, '/dashboard.jsp');
        });
    }

    public function test_approver_email_follows_the_manager(): void
    {
        $manager = $this->staff(['role_id' => 2]);
        $user = $this->staff(['manager_id' => $manager->id]);
        $resolver = app(RecipientResolver::class);

        $this->assertSame($manager->email, $resolver->approverEmail($user->id, null));
        $this->assertSame($manager->email, $resolver->approverEmail($user->id, $manager->id));
        $this->assertSame($user->email, $resolver->userEmail($user->id));
    }
}
