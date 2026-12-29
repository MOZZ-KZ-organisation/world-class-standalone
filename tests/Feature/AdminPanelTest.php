<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Membership;
use App\Models\User;
use App\Models\UserMembership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use TCG\Voyager\Models\Role;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        // Voyager строит BREAD-маршруты при старте приложения по данным БД; в тесте БД
        // наполняется позже, поэтому регистрируем маршруты повторно.
        \Illuminate\Support\Facades\Route::middleware('web')->prefix('admin')->group(function () {
            \TCG\Voyager\Facades\Voyager::routes();
        });
        foreach (\TCG\Voyager\Models\DataType::all() as $dt) {
            \Illuminate\Support\Facades\Gate::policy($dt->model_name, $dt->policy_name ?: \TCG\Voyager\Policies\BasePolicy::class);
        }
        app('router')->getRoutes()->refreshNameLookups();
        app('router')->getRoutes()->refreshActionLookups();
        $this->admin = User::where('role_id', Role::where('name', 'admin')->value('id'))->firstOrFail();
        $this->actingAs($this->admin);
    }

    public static function slugs(): array
    {
        return array_map(fn ($s) => [$s], [
            'users', 'clubs', 'memberships', 'user-memberships', 'membership-freezes',
            'locker-price-documents', 'club-user', 'halls', 'instructors', 'notifications',
            'news', 'schedules', 'schedule-templates',
        ]);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('slugs')]
    public function test_browse_and_create_pages_render(string $slug): void
    {
        $this->get("/admin/{$slug}")->assertOk();
        $this->get("/admin/{$slug}/create")->assertOk();
    }

    public function test_dashboard_and_menu_render(): void
    {
        $this->get('/admin')->assertOk();
        $titles = \TCG\Voyager\Models\MenuItem::pluck('title');
        foreach (['Клиенты', 'Клубы', 'Тарифы', 'Карты клиентов', 'Заморозки'] as $t) {
            $this->assertTrue($titles->contains($t), "Нет пункта меню: $t");
        }
    }

    public function test_admin_manages_club_membership_card_and_client(): void
    {
        // Клуб
        $this->post('/admin/clubs', [
            'name' => 'Новый клуб', 'address' => 'ул. 1', 'phone' => '+7 727', 'is_active' => 'on',
            'weekdays_time' => '7-23', 'holidays_time' => '9-21',
        ])->assertRedirect();
        $club = Club::where('name', 'Новый клуб')->firstOrFail();
        $this->assertNotEmpty($club->uid);
        $this->get("/admin/clubs/{$club->id}/edit")->assertOk();
        $this->get("/admin/clubs/{$club->id}")->assertOk();

        // Тариф
        $this->post('/admin/memberships', [
            'club_id' => $club->id, 'name' => 'Тариф', 'price' => 1000, 'duration' => 30,
            'payment_type' => 'prepayment', 'available' => 'on',
            'tag_list' => '[{"tag":"Хит"}]',
        ])->assertRedirect();
        $plan = Membership::where('name', 'Тариф')->firstOrFail();
        $this->assertSame(1000, (int) $plan->amount);
        $this->assertSame('Хит', $plan->tag_list_data[0]['tag']);
        $this->get("/admin/memberships/{$plan->id}/edit")->assertOk()->assertSee('Хит');
        $this->get("/admin/memberships/{$plan->id}")->assertOk();
        $this->get('/admin/memberships?admin_club=' . $club->id)->assertOk();

        // Клиент: редактирование всех полей профиля, нормализация телефона
        $client = User::create(['phone' => '+77010000010', 'first_name' => 'Иван']);
        $this->get("/admin/users/{$client->id}/edit")->assertOk();
        $this->put("/admin/users/{$client->id}", [
            'last_name' => 'Петров', 'first_name' => 'Иван', 'second_name' => 'Ильич',
            'birthdate' => '1991-02-03', 'phone' => '8 701 000 00 11', 'email' => 'i@e.com',
            'club_id' => $club->id, 'role_id' => Role::where('name', 'user')->value('id'),
        ])->assertRedirect();
        $client->refresh();
        $this->assertSame('+77010000011', $client->phone);
        $this->assertSame('Петров Иван Ильич', $client->name);
        $this->assertSame('1991-02-03', $client->birthdate->toDateString());
        $this->assertSame($club->id, $client->club_id);

        // Дубликат телефона отклоняется валидацией, а не ошибкой БД
        $other = User::create(['phone' => '+77010000012', 'first_name' => 'Другой']);
        $this->put("/admin/users/{$other->id}", ['phone' => '87010000011', 'first_name' => 'Другой', 'role_id' => $other->role_id])
            ->assertSessionHasErrors('phone');

        // Выдача карты по тарифу
        $this->post('/admin/user-memberships', [
            'user_id' => $client->id, 'membership_id' => $plan->id,
            'status' => 'active', 'payment_status' => 'paid',
        ])->assertRedirect();
        $card = UserMembership::where('user_id', $client->id)->firstOrFail();
        $this->assertSame('Тариф', $card->name);
        $this->assertSame($club->id, $card->club_id);
        $this->assertNotNull($card->end_date);
        $this->get("/admin/user-memberships/{$card->id}/edit")->assertOk();
        $this->get("/admin/user-memberships/{$card->id}")->assertOk();

        // Заморозка вручную
        $this->post('/admin/membership-freezes', [
            'user_membership_id' => $card->id, 'start_date' => now()->toDateString(), 'end_date' => now()->addDays(4)->toDateString(),
        ])->assertRedirect();
        $this->assertSame(5, $card->freezes()->first()->days);
        $this->get('/admin/membership-freezes')->assertOk();
        $this->get('/admin/user-memberships')->assertOk();
    }
}
