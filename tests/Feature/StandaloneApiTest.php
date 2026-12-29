<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Membership;
use App\Models\PhoneVerification;
use App\Models\User;
use App\Models\UserMembership;
use App\Services\Sms\SmsProvider;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StandaloneApiTest extends TestCase
{
    use RefreshDatabase;

    private string $lastSms = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(SmsProvider::class, new class($this) implements SmsProvider {
            public function __construct(private $t) {}
            public function send(string $phone, string $message): void
            {
                $this->t->setLastSms($message);
            }
        });
    }

    public function setLastSms(string $m): void
    {
        $this->lastSms = $m;
    }

    private function code(): string
    {
        preg_match('/(\d{4})/', $this->lastSms, $m);
        return $m[1];
    }

    private function club(): Club
    {
        return Club::create(['name' => 'Клуб 1', 'address' => 'Адрес', 'latitude' => 43.2, 'longitude' => 76.9]);
    }

    public function test_gym_list_comes_from_database(): void
    {
        $club = $this->club();
        Club::create(['name' => 'Скрытый', 'is_active' => false]);

        $this->getJson('/api/gyms')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.uid', $club->uid)
            ->assertJsonPath('data.0.coords.latitude', 43.2);
    }

    public function test_register_then_verify_creates_client_and_returns_token(): void
    {
        $club = $this->club();

        $this->postJson('/api/register/send-code', [
            'name' => 'Айдос Нуртаев', 'birth_date' => '1995-03-02',
            'email' => 'a@example.com', 'phone' => '8 701 111 22 33', 'club_id' => $club->id,
        ])->assertOk()->assertJsonPath('message', 'Код отправлен');

        $this->assertDatabaseMissing('users', ['phone' => '+77011112233']);

        $this->postJson('/api/auth/verify', ['phone' => '+77011112233', 'password' => '0000'])
            ->assertStatus(403);

        $token = $this->postJson('/api/auth/verify', ['phone' => '+77011112233', 'password' => $this->code()])
            ->assertOk()->json('token');
        $this->assertNotEmpty($token);

        $user = User::where('phone', '+77011112233')->first();
        $this->assertSame('Айдос', $user->first_name);
        $this->assertSame('Нуртаев', $user->last_name);
        $this->assertSame('1995-03-02', $user->birthdate->toDateString());
        $this->assertNotEmpty($user->uid);

        $this->withToken($token)->getJson('/api/user/profile')->assertOk()
            ->assertJsonPath('data.full_name', 'Нуртаев Айдос')
            ->assertJsonPath('data.club', 'Клуб 1')
            ->assertJsonPath('data.birthdate', '1995-03-02');
    }

    public function test_code_is_single_use_and_login_requires_existing_user(): void
    {
        $this->postJson('/api/login/send-code', ['phone' => '+77019999999'])->assertStatus(422);

        User::create(['phone' => '+77012223344', 'first_name' => 'Иван']);
        $this->postJson('/api/login/send-code', ['phone' => '87012223344'])->assertOk();
        $code = $this->code();

        $this->postJson('/api/auth/verify', ['phone' => '+77012223344', 'password' => $code])->assertOk();
        $this->postJson('/api/auth/verify', ['phone' => '+77012223344', 'password' => $code])->assertStatus(422);
    }

    public function test_resend_cooldown_and_attempt_limit(): void
    {
        User::create(['phone' => '+77012223344', 'first_name' => 'Иван']);
        $this->postJson('/api/login/send-code', ['phone' => '+77012223344'])->assertOk();
        $this->postJson('/api/login/send-code', ['phone' => '+77012223344'])->assertStatus(429);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/verify', ['phone' => '+77012223344', 'password' => '9999'])->assertStatus(403);
        }
        $this->postJson('/api/auth/verify', ['phone' => '+77012223344', 'password' => $this->code()])->assertStatus(429);
    }

    public function test_profile_update_and_photo_upload(): void
    {
        $user = User::create(['phone' => '+77010000001', 'first_name' => 'Иван', 'last_name' => 'Петров']);
        \Illuminate\Support\Facades\Storage::fake('public');

        $this->actingAs($user, 'sanctum')->putJson('/api/user/profile', [
            'first_name' => 'Пётр', 'second_name' => 'Сергеевич', 'birthdate' => '1990-01-05', 'email' => 'p@example.com',
        ])->assertOk()->assertJsonPath('data.full_name', 'Петров Пётр Сергеевич')->assertJsonPath('data.birthdate', '1990-01-05');

        $this->actingAs($user, 'sanctum')->postJson('/api/user/profile/photo', [
            'photo' => \Illuminate\Http\UploadedFile::fake()->image('a.jpg'),
        ])->assertOk();
        \Illuminate\Support\Facades\Storage::disk('public')->assertExists($user->fresh()->avatar);
    }

    public function test_memberships_list_and_detail_from_database(): void
    {
        $club = $this->club();
        $plan = Membership::create([
            'club_id' => $club->id, 'name' => 'Год', 'price' => 1000, 'duration' => 365,
            'tag_list' => [['tag' => 'Хит']], 'payment_schedule' => [['paymentNumber' => 1, 'amount' => 1000]],
        ]);
        Membership::create(['club_id' => $this->club()->id, 'name' => 'Чужой', 'price' => 1]);

        $this->getJson('/api/memberships?gym_id=' . $club->uid)->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.gym_uid', $club->uid)
            ->assertJsonPath('data.0.amount', 1000)
            ->assertJsonPath('data.0.tagList.0.tag', 'Хит');

        $this->getJson('/api/memberships/detail?membership_uid=' . $plan->membership_uid)->assertOk()
            ->assertJsonPath('data.paymentSchedule.0.amount', 1000)
            ->assertJsonPath('data.available', true);
    }

    public function test_admin_text_json_roundtrip_and_validation(): void
    {
        $club = $this->club();
        $m = new Membership(['club_id' => $club->id, 'name' => 'X', 'price' => 5]);
        $m->tag_list = '[{"tag":"A"}]';
        $m->save();
        $this->assertSame([['tag' => 'A']], $m->fresh()->tag_list_data);

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $m->tag_list = 'not json';
    }

    public function test_current_membership_and_freeze_rules(): void
    {
        $club = $this->club();
        $user = User::create(['phone' => '+77010000002', 'first_name' => 'Иван', 'club_id' => $club->id]);
        $plan = Membership::create(['club_id' => $club->id, 'name' => 'Год', 'price' => 10, 'duration' => 365, 'freezing' => 30, 'service_quantity' => 5]);
        $card = UserMembership::create(['user_id' => $user->id, 'membership_id' => $plan->id]);

        $this->assertSame(30, $card->freeze_days);
        $this->assertSame($club->id, $card->club_id);

        $this->actingAs($user, 'sanctum')->getJson('/api/my-membership')->assertOk()
            ->assertJsonPath('data.id', $card->uid)
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.can_freeze', true)
            ->assertJsonPath('data.gym_uid', $club->uid);

        $start = Carbon::today()->addDays(2);
        $payload = ['uid' => $card->uid, 'start_date' => $start->toDateString(), 'end_date' => $start->copy()->addDays(9)->toDateString()];
        $endBefore = $card->end_date->copy();

        $this->actingAs($user, 'sanctum')->postJson('/api/membership/freeze', $payload)->assertOk()
            ->assertJsonPath('data.remaining_days', 20);
        $this->assertTrue($card->fresh()->end_date->eq($endBefore->addDays(10)));

        // повторная/пересекающаяся заморозка
        $this->actingAs($user, 'sanctum')->postJson('/api/membership/freeze', $payload)
            ->assertStatus(422)->assertJsonPath('message', 'Абонемент уже заморожен');

        // больше остатка
        $s2 = Carbon::today()->addDays(60);
        $this->actingAs($user, 'sanctum')->postJson('/api/membership/freeze', [
            'uid' => $card->uid, 'start_date' => $s2->toDateString(), 'end_date' => $s2->copy()->addDays(24)->toDateString(),
        ])->assertStatus(422);

        // чужая карта
        $other = User::create(['phone' => '+77010000003', 'first_name' => 'Другой']);
        $this->actingAs($other, 'sanctum')->postJson('/api/membership/freeze', $payload)->assertStatus(404);
    }

    public function test_active_freeze_shows_frozen_status(): void
    {
        $user = User::create(['phone' => '+77010000004', 'first_name' => 'Иван']);
        $card = UserMembership::create([
            'user_id' => $user->id, 'name' => 'Карта', 'start_date' => Carbon::today()->subDays(5),
            'end_date' => Carbon::today()->addDays(100), 'freeze_days' => 10,
        ]);
        $card->freezes()->create(['start_date' => Carbon::today()->subDay(), 'end_date' => Carbon::today()->addDay()]);

        $this->actingAs($user, 'sanctum')->getJson('/api/my-memberships')->assertOk()
            ->assertJsonPath('data.0.status', 'frozen')
            ->assertJsonPath('data.0.can_freeze', false);
    }

    public function test_no_cards_returns_404(): void
    {
        $user = User::create(['phone' => '+77010000005', 'first_name' => 'Иван']);
        $this->actingAs($user, 'sanctum')->getJson('/api/my-membership')->assertStatus(404);
    }

    public function test_validation_messages_are_russian_text_not_keys(): void
    {
        // Даже если APP_LOCALE=en, API отвечает по-русски и без ключей вида validation.exists.
        config(['app.locale' => 'en']);

        $this->postJson('/api/login/send-code', ['phone' => '+77011234567'])
            ->assertStatus(422)
            ->assertJsonPath('errors.phone.0', 'Номер не зарегистрирован. Создайте аккаунт.')
            ->assertJsonPath('message', 'Номер не зарегистрирован. Создайте аккаунт.');

        User::create(['phone' => '+77012223344', 'first_name' => 'Иван']);
        $club = $this->club();
        $this->postJson('/api/register/send-code', [
            'name' => 'Иван Иванов', 'birth_date' => '1990-01-01', 'email' => 'i@e.com',
            'phone' => '+77012223344', 'club_id' => $club->id,
        ])->assertStatus(422)->assertJsonPath('errors.phone.0', 'Этот номер уже зарегистрирован. Войдите в аккаунт.');

        $this->postJson('/api/auth/verify', ['phone' => '+77012223344', 'password' => '12'])
            ->assertStatus(422);
        $this->assertStringNotContainsString('validation.', $this->postJson('/api/auth/verify', [])->getContent());
    }
}
