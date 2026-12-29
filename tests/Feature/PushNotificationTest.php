<?php

namespace Tests\Feature;

use App\Http\Controllers\VoyagerNotificationController;
use App\Jobs\SendPushNotification;
use App\Models\Club;
use App\Models\DeviceToken;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;
use TCG\Voyager\Models\Permission;
use TCG\Voyager\Models\Role;

class PushNotificationTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

    private string $credentialsPath;

    private Role $baseRole;

    protected function setUp(): void
    {
        parent::setUp();

        // Ключ сервисного аккаунта с настоящим RSA-ключом: проверяем и подпись JWT.
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        openssl_pkey_export($key, $pem);
        $this->credentialsPath = tempnam(sys_get_temp_dir(), 'fcm');
        file_put_contents($this->credentialsPath, json_encode([
            'project_id' => 'test-project',
            'client_email' => 'svc@test-project.iam.gserviceaccount.com',
            'private_key' => $pem,
            'token_uri' => 'https://oauth2.googleapis.com/token',
        ]));
        config(['services.fcm.credentials' => $this->credentialsPath, 'services.fcm.project_id' => null]);
        Cache::flush();

        // На чистой схеме Voyager делает users.role_id NOT NULL — даём обычным юзерам роль.
        $this->baseRole = Role::create(['name' => 'user', 'display_name' => 'User']);
    }

    protected function tearDown(): void
    {
        @unlink($this->credentialsPath);
        parent::tearDown();
    }

    private function user(?Club $club = null, string $name = 'Иван Иванов'): User
    {
        $this->seq++;

        return User::forceCreate([
            'name' => $name,
            'email' => "u{$this->seq}@example.com",
            'phone' => '+7701000'.str_pad((string) $this->seq, 4, '0', STR_PAD_LEFT),
            'password' => bcrypt('secret123'),
            'club_id' => $club?->id,
            'role_id' => $this->baseRole->id,
        ]);
    }

    private function token(User $user, string $token): DeviceToken
    {
        return DeviceToken::create(['user_id' => $user->id, 'token' => $token]);
    }

    private function club(string $name): Club
    {
        return Club::create(['name' => $name]);
    }

    /** Фейк FCM: токен "dead" — незарегистрирован, "flaky" — 500, остальные ок. Возвращает список отправленных токенов. */
    private function fakeFcm(): \ArrayObject
    {
        $sent = new \ArrayObject();

        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'AT-1', 'expires_in' => 3600]),
            'fcm.googleapis.com/*' => function (Request $request) use ($sent) {
                $message = $request->data()['message'];
                $sent[] = $request->data();

                return match ($message['token']) {
                    'dead' => Http::response(['error' => ['status' => 'NOT_FOUND', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404),
                    'flaky' => Http::response(['error' => ['status' => 'INTERNAL']], 500),
                    default => Http::response(['name' => 'projects/test-project/messages/1']),
                };
            },
        ]);

        return $sent;
    }

    private function sentTokens(\ArrayObject $sent): array
    {
        $tokens = array_map(fn ($d) => $d['message']['token'], $sent->getArrayCopy());
        sort($tokens);

        return $tokens;
    }

    private function runJob(Notification $n): Notification
    {
        (new SendPushNotification($n->id))->handle(app(\App\Services\Push\PushService::class));

        return $n->fresh();
    }

    // ───────────── токены устройств ─────────────

    public function test_device_token_requires_auth(): void
    {
        $this->postJson('/api/device-tokens', ['token' => 'abc'])->assertUnauthorized();
    }

    public function test_device_token_is_registered_and_moves_to_new_owner(): void
    {
        $a = $this->user();
        $b = $this->user();

        $this->actingAs($a, 'sanctum')->postJson('/api/device-tokens', ['token' => 'tok-1', 'platform' => 'ios'])->assertOk();
        $this->assertSame($a->id, DeviceToken::where('token', 'tok-1')->value('user_id'));

        // На том же телефоне зашёл другой пользователь — токен переходит к нему, дубля нет.
        $this->actingAs($b, 'sanctum')->postJson('/api/device-tokens', ['token' => 'tok-1', 'platform' => 'ios'])->assertOk();
        $this->assertSame(1, DeviceToken::count());
        $this->assertSame($b->id, DeviceToken::first()->user_id);

        $this->postJson('/api/device-tokens', ['platform' => 'windows'])->assertUnprocessable();
    }

    public function test_device_token_can_be_removed_only_by_owner(): void
    {
        $a = $this->user();
        $b = $this->user();
        $this->token($a, 'tok-1');

        $this->actingAs($b, 'sanctum')->deleteJson('/api/device-tokens', ['token' => 'tok-1'])->assertOk();
        $this->assertSame(1, DeviceToken::count());

        $this->actingAs($a, 'sanctum')->deleteJson('/api/device-tokens', ['token' => 'tok-1'])->assertOk();
        $this->assertSame(0, DeviceToken::count());
    }

    // ───────────── лента уведомлений в приложении ─────────────

    public function test_in_app_list_respects_audience(): void
    {
        $c1 = $this->club('C1');
        $c2 = $this->club('C2');
        $inC1 = $this->user($c1);
        $inC2 = $this->user($c2);
        $noClub = $this->user();

        Notification::create(['title' => 'ALL', 'body' => 'b', 'audience' => 'all']);
        Notification::create(['title' => 'CLUB1', 'body' => 'b', 'audience' => 'club', 'club_id' => $c1->id]);
        $picked = Notification::create(['title' => 'PICKED', 'body' => 'b', 'audience' => 'users']);
        $picked->recipients()->sync([$inC2->id]);

        $titles = fn ($user) => collect($this->actingAs($user, 'sanctum')->getJson('/api/notifications')->json('data'))->pluck('title')->sort()->values()->all();

        $this->assertSame(['ALL', 'CLUB1'], $titles($inC1));
        $this->assertSame(['ALL', 'PICKED'], $titles($inC2));
        $this->assertSame(['ALL'], $titles($noClub));

        $this->app['auth']->forgetGuards();
        $this->assertSame(['ALL'], collect($this->getJson('/api/notifications')->json('data'))->pluck('title')->all());
    }

    // ───────────── отправка ─────────────

    public function test_audience_all_sends_to_every_device(): void
    {
        $c1 = $this->club('C1');
        $u1 = $this->user($c1);
        $u2 = $this->user();
        $this->token($u1, 'a1');
        $this->token($u1, 'a2'); // два устройства у одного пользователя
        $this->token($u2, 'b1');
        $sent = $this->fakeFcm();

        $n = $this->runJob(Notification::create(['title' => 'Привет', 'body' => 'Текст', 'audience' => 'all']));

        $this->assertSame(['a1', 'a2', 'b1'], $this->sentTokens($sent));
        $this->assertSame(Notification::STATUS_SENT, $n->status);
        $this->assertSame([3, 3, 0], [$n->devices_count, $n->success_count, $n->failure_count]);
        $this->assertNotNull($n->sent_at);

        $payload = $sent[0]['message'];
        $this->assertSame(['title' => 'Привет', 'body' => 'Текст'], $payload['notification']);
        $this->assertSame((string) $n->id, ((array) $payload['data'])['notification_id']);

        // Авторизация: сначала OAuth по подписанному JWT, затем Bearer в запросах к FCM.
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'oauth2.googleapis.com')
            && substr_count($r['assertion'], '.') === 2);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://fcm.googleapis.com/v1/projects/test-project/messages:send'
            && $r->hasHeader('Authorization', 'Bearer AT-1'));
        Http::assertSentCount(1 + 3); // 1 запрос токена + 3 сообщения
    }

    public function test_audience_club_sends_only_to_that_club(): void
    {
        $c1 = $this->club('C1');
        $c2 = $this->club('C2');
        $this->token($this->user($c1), 'c1-dev');
        $this->token($this->user($c2), 'c2-dev');
        $this->token($this->user(), 'noclub-dev');
        $sent = $this->fakeFcm();

        $n = $this->runJob(Notification::create(['title' => 't', 'body' => 'b', 'audience' => 'club', 'club_id' => $c1->id]));

        $this->assertSame(['c1-dev'], $this->sentTokens($sent));
        $this->assertSame(1, $n->devices_count);
    }

    public function test_audience_users_sends_only_to_selected(): void
    {
        $c1 = $this->club('C1');
        $picked = $this->user($c1);
        $other = $this->user($c1);
        $this->token($picked, 'picked-dev');
        $this->token($other, 'other-dev');
        $sent = $this->fakeFcm();

        $notification = Notification::create(['title' => 't', 'body' => 'b', 'audience' => 'users']);
        $notification->recipients()->sync([$picked->id]);
        $this->runJob($notification);

        $this->assertSame(['picked-dev'], $this->sentTokens($sent));
    }

    public function test_dead_tokens_are_deleted_and_failures_counted(): void
    {
        $u = $this->user();
        $this->token($u, 'good');
        $this->token($u, 'dead');
        $this->token($u, 'flaky');
        $this->fakeFcm();

        $n = $this->runJob(Notification::create(['title' => 't', 'body' => 'b', 'audience' => 'all']));

        $this->assertSame([3, 1, 2], [$n->devices_count, $n->success_count, $n->failure_count]);
        $this->assertSame(Notification::STATUS_SENT, $n->status);
        // Мёртвый токен удалён, временно упавший сохранён.
        $this->assertEqualsCanonicalizing(['good', 'flaky'], DeviceToken::pluck('token')->all());
    }

    public function test_status_failed_when_nothing_was_delivered(): void
    {
        $this->token($this->user(), 'flaky');
        $this->fakeFcm();

        $n = $this->runJob(Notification::create(['title' => 't', 'body' => 'b', 'audience' => 'all']));

        $this->assertSame(Notification::STATUS_FAILED, $n->status);
    }

    public function test_no_devices_is_a_sent_notification_with_zero_counts(): void
    {
        $sent = $this->fakeFcm();

        $n = $this->runJob(Notification::create(['title' => 't', 'body' => 'b', 'audience' => 'all']));

        $this->assertSame(Notification::STATUS_SENT, $n->status);
        $this->assertSame(0, $n->devices_count);
        $this->assertCount(0, $sent);
    }

    public function test_large_audience_is_chunked_and_job_is_idempotent(): void
    {
        $u = $this->user();
        $rows = [];
        for ($i = 0; $i < 450; $i++) {
            $rows[] = ['user_id' => $u->id, 'token' => "bulk-$i", 'created_at' => now(), 'updated_at' => now()];
        }
        DeviceToken::insert($rows);
        $sent = $this->fakeFcm();

        $n = Notification::create(['title' => 't', 'body' => 'b', 'audience' => 'all']);
        $n = $this->runJob($n);

        $this->assertSame(450, $n->devices_count);
        $this->assertCount(450, array_unique($this->sentTokens($sent)));

        // Повторный запуск уже отправленного уведомления ничего не шлёт.
        $this->runJob($n);
        $this->assertCount(450, $sent);
    }

    public function test_missing_credentials_marks_job_failed(): void
    {
        $this->token($this->user(), 'x');
        config(['services.fcm.credentials' => null]);
        $n = Notification::create(['title' => 't', 'body' => 'b', 'audience' => 'all']);

        $job = new SendPushNotification($n->id);
        try {
            $job->handle(app(\App\Services\Push\PushService::class));
            $this->fail('Ожидалось исключение');
        } catch (\RuntimeException $e) {
            $job->failed($e);
        }

        $this->assertSame(Notification::STATUS_FAILED, $n->fresh()->status);
    }

    // ───────────── админка ─────────────

    private function admin(array $permissions): User
    {
        $role = Role::create(['name' => 'admin_'.$this->seq, 'display_name' => 'Admin']);
        foreach ($permissions as $key) {
            $role->permissions()->attach(Permission::firstOrCreate(['key' => $key], ['table_name' => 'notifications'])->id);
        }
        $admin = $this->user(null, 'Админ');
        $admin->role_id = $role->id;
        $admin->save();

        return $admin;
    }

    private function adminRoutes(): void
    {
        Route::middleware('web')->group(function () {
            Route::post('/_t/notifications', [VoyagerNotificationController::class, 'store']);
            Route::put('/_t/notifications/{id}', [VoyagerNotificationController::class, 'update']);
            Route::get('/_t/notifications', fn () => 'index')->name('voyager.notifications.index');
        });
        $this->app['router']->getRoutes()->refreshNameLookups();
    }

    public function test_admin_creates_notification_for_everyone(): void
    {
        $this->adminRoutes();
        Queue::fake();
        $admin = $this->admin(['add_notifications']);

        $this->actingAs($admin)->post('/_t/notifications', ['title' => 'T', 'body' => 'B', 'audience' => 'all'])
            ->assertRedirect(route('voyager.notifications.index'));

        $n = Notification::firstOrFail();
        $this->assertSame(['all', null, 'pending'], [$n->audience, $n->club_id, $n->status]);
        Queue::assertPushed(SendPushNotification::class, fn ($j) => $j->notificationId === $n->id);
    }

    public function test_admin_creates_club_notification_and_ignores_stray_user_ids(): void
    {
        $this->adminRoutes();
        Queue::fake();
        $club = $this->club('C1');
        $admin = $this->admin(['add_notifications']);

        $this->actingAs($admin)->post('/_t/notifications', [
            'title' => 'T', 'body' => 'B', 'audience' => 'club', 'club_id' => $club->id, 'user_ids' => [$admin->id],
        ])->assertRedirect();

        $n = Notification::firstOrFail();
        $this->assertSame($club->id, $n->club_id);
        $this->assertSame(0, $n->recipients()->count());
    }

    public function test_admin_creates_notification_for_selected_users(): void
    {
        $this->adminRoutes();
        Queue::fake();
        $admin = $this->admin(['add_notifications']);
        $u1 = $this->user();
        $u2 = $this->user();

        $this->actingAs($admin)->post('/_t/notifications', [
            'title' => 'T', 'body' => 'B', 'audience' => 'users', 'user_ids' => [$u1->id, $u2->id, 999999],
        ])->assertRedirect();

        $n = Notification::firstOrFail();
        $this->assertEqualsCanonicalizing([$u1->id, $u2->id], $n->recipients()->pluck('users.id')->all());
        Queue::assertPushed(SendPushNotification::class);
    }

    public function test_admin_validation_and_permissions(): void
    {
        $this->adminRoutes();
        Queue::fake();
        $admin = $this->admin(['add_notifications']);

        $this->actingAs($admin)->post('/_t/notifications', ['title' => 'T', 'body' => 'B', 'audience' => 'club'])
            ->assertSessionHasErrors('club_id');
        $this->actingAs($admin)->post('/_t/notifications', ['title' => 'T', 'body' => 'B', 'audience' => 'users'])
            ->assertSessionHasErrors('user_ids');
        $this->actingAs($admin)->post('/_t/notifications', ['title' => 'T', 'body' => 'B', 'audience' => 'users', 'user_ids' => [999999]])
            ->assertSessionHasErrors('user_ids');
        $this->actingAs($admin)->post('/_t/notifications', ['title' => 'T', 'body' => 'B', 'audience' => 'nobody'])
            ->assertSessionHasErrors('audience');

        $readOnly = $this->admin(['browse_notifications']);
        $this->actingAs($readOnly)->post('/_t/notifications', ['title' => 'T', 'body' => 'B', 'audience' => 'all'])->assertForbidden();

        $this->assertSame(0, Notification::count());
        Queue::assertNothingPushed();
    }

    public function test_editing_does_not_resend_or_change_audience(): void
    {
        $this->adminRoutes();
        Queue::fake();
        $admin = $this->admin(['edit_notifications']);
        $n = Notification::create(['title' => 'old', 'body' => 'old', 'audience' => 'all', 'status' => 'sent']);

        $this->actingAs($admin)->put("/_t/notifications/{$n->id}", ['title' => 'new', 'body' => 'new', 'audience' => 'users'])->assertRedirect();

        $n->refresh();
        $this->assertSame(['new', 'new', 'all', 'sent'], [$n->title, $n->body, $n->audience, $n->status]);
        Queue::assertNothingPushed();
    }

    public function test_user_search_by_name_phone_email_with_pagination_and_permission(): void
    {
        $admin = $this->admin(['browse_admin', 'add_notifications']);
        $anna = $this->user(null, 'Анна Петрова');
        $anna->update(['phone' => '+77011234567', 'email' => 'anna@mail.kz']);
        for ($i = 0; $i < 25; $i++) {
            $this->user(null, "Массовый Пользователь $i");
        }

        $search = fn (string $q, int $page = 1) => $this->actingAs($admin)->getJson(route('voyager.push-recipients.search', ['q' => $q, 'page' => $page]));

        $this->assertSame([$anna->id], collect($search('Петров')->json('results'))->pluck('id')->all());
        $this->assertSame([$anna->id], collect($search('77011234')->json('results'))->pluck('id')->all());
        $this->assertSame([$anna->id], collect($search('+7 701 123')->json('results'))->pluck('id')->all());
        $this->assertSame([$anna->id], collect($search('anna@mail')->json('results'))->pluck('id')->all());
        $this->assertSame([], $search('%')->json('results')); // спецсимволы LIKE экранируются

        $first = $search('Массовый');
        $this->assertCount(20, $first->json('results'));
        $this->assertTrue($first->json('pagination.more'));
        $this->assertCount(5, $search('Массовый', 2)->json('results'));

        $noPerm = $this->admin(['browse_admin']);
        $this->actingAs($noPerm)->getJson(route('voyager.push-recipients.search', ['q' => 'Анна']))->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->getJson(route('voyager.push-recipients.search', ['q' => 'Анна']))->assertRedirect();
    }
}
