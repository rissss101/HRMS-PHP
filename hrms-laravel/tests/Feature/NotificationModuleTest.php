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
