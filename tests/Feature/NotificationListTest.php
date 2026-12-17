<?php

namespace Tests\Feature;

use App\Http\Controllers\VoyagerNotificationController;
use App\Models\Club;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Gate;
use TCG\Voyager\Policies\BasePolicy;
use Tests\TestCase;
use TCG\Voyager\Models\DataRow;
use TCG\Voyager\Models\DataType;
use TCG\Voyager\Models\Permission;
use TCG\Voyager\Models\Role;

class NotificationListTest extends TestCase
{
    use RefreshDatabase;

    private function render(string $partial, Notification $n, array $counts = []): string
    {
        return trim(preg_replace('/\s+/', ' ', strip_tags(
            view("voyager::notifications.partials.$partial", ['notification' => $n, 'recipientCounts' => collect($counts)])->render()
        )));
    }

    public function test_audience_cell(): void
    {
        $club = Club::create(['name' => 'WorldClass Астана']);

        $this->assertSame('Все', $this->render('audience-cell', new Notification(['audience' => 'all'])));

        $n = Notification::create(['title' => 't', 'body' => 'b', 'audience' => 'club', 'club_id' => $club->id]);
        $this->assertSame('Клуб: WorldClass Астана', $this->render('audience-cell', $n));

        $n = Notification::create(['title' => 't', 'body' => 'b', 'audience' => 'users']);
        $this->assertSame('Выбранные: 5 чел.', $this->render('audience-cell', $n, [$n->id => 5]));
        $this->assertSame('Выбранные: 0 чел.', $this->render('audience-cell', $n));

        // Запись из старой схемы без audience, но с клубом — считается клубной.
        $legacy = new Notification(['club_id' => $club->id]);
        $legacy->setRelation('club', $club);
        $this->assertSame('Клуб: WorldClass Астана', $this->render('audience-cell', $legacy));
    }

    public function test_delivery_cell(): void
    {
        $cell = fn (array $attrs) => $this->render('delivery-cell', new Notification($attrs));

        $this->assertSame('В очереди', $cell(['status' => 'pending']));
        $this->assertSame('Отправляется…', $cell(['status' => 'sending']));
        $this->assertSame('Ошибка', $cell(['status' => 'failed']));
        $this->assertSame('Ошибка 0 из 4', $cell(['status' => 'failed', 'devices_count' => 4, 'success_count' => 0]));
        // Старая запись: статус sent, но sent_at пуст — пуш не отправлялся.
        $this->assertSame('—', $cell(['status' => 'sent']));
        $this->assertSame('Нет устройств', $cell(['status' => 'sent', 'sent_at' => now(), 'devices_count' => 0]));
        $this->assertStringContainsString('3 из 4', $cell(['status' => 'sent', 'sent_at' => now(), 'devices_count' => 4, 'success_count' => 3]));
    }

    /** Полный рендер списка с BREAD-настройками как на проде: Клуб, Заголовок, Текст, Создано. */
    public function test_browse_page_has_new_columns(): void
    {
        $dataType = DataType::create([
            'name' => 'notifications', 'slug' => 'notifications',
            'display_name_singular' => 'Уведомление', 'display_name_plural' => 'Уведомления',
            'icon' => 'voyager-bell', 'model_name' => Notification::class,
            'controller' => VoyagerNotificationController::class,
            'generate_permissions' => 1, 'server_side' => 0,
        ]);
        $rows = [
            ['notification_belongsto_club_relationship', 'relationship', 'Клуб', ['model' => Club::class, 'table' => 'clubs', 'type' => 'belongsTo', 'column' => 'club_id', 'key' => 'id', 'label' => 'name', 'pivot_table' => 'clubs', 'pivot' => 0]],
            ['title', 'text', 'Заголовок', []],
            ['body', 'text_area', 'Текст', []],
            ['created_at', 'timestamp', 'Создано', []],
        ];
        foreach ($rows as $i => [$field, $type, $name, $details]) {
            DataRow::create([
                'data_type_id' => $dataType->id, 'field' => $field, 'type' => $type, 'display_name' => $name,
                'required' => 0, 'browse' => 1, 'read' => 1, 'edit' => 1, 'add' => 1, 'delete' => 1,
                'details' => (object) $details, 'order' => $i + 1,
            ]);
        }

        $club = Club::create(['name' => 'WorldClass Астана']);
        $role = Role::create(['name' => 'admin', 'display_name' => 'Admin']);
        $role->permissions()->attach(Permission::create(['key' => 'browse_notifications', 'table_name' => 'notifications'])->id);
        $admin = User::forceCreate(['name' => 'A', 'email' => 'a@a.kz', 'phone' => '+77010000000', 'password' => bcrypt('x'), 'role_id' => $role->id]);

        Notification::create(['title' => 'ALLTITLE', 'body' => 'b', 'audience' => 'all', 'status' => 'sent', 'sent_at' => now(), 'devices_count' => 4, 'success_count' => 3]);
        Notification::create(['title' => 'CLUBTITLE', 'body' => 'b', 'audience' => 'club', 'club_id' => $club->id, 'status' => 'pending']);
        $picked = Notification::create(['title' => 'PICKTITLE', 'body' => 'b', 'audience' => 'users', 'status' => 'sent', 'sent_at' => now(), 'devices_count' => 0]);
        $u1 = User::forceCreate(['name' => 'U1', 'email' => 'u1@a.kz', 'phone' => '+77010000001', 'password' => bcrypt('x'), 'role_id' => $role->id]);
        $u2 = User::forceCreate(['name' => 'U2', 'email' => 'u2@a.kz', 'phone' => '+77010000002', 'password' => bcrypt('x'), 'role_id' => $role->id]);
        $picked->recipients()->sync([$u1->id, $u2->id]);
        Notification::create(['title' => 'OLDTITLE', 'body' => 'b', 'audience' => 'club', 'club_id' => $club->id, 'status' => 'sent']);

        // BREAD-маршруты на проде строятся при старте по data_types; в тесте задаём имена вручную.
        foreach (['index' => 'notifications', 'create' => 'notifications/create', 'store' => 'notifications',
                  'show' => 'notifications/{id}', 'edit' => 'notifications/{id}/edit',
                  'update' => 'notifications/{id}', 'destroy' => 'notifications/{id}'] as $name => $uri) {
            \Illuminate\Support\Facades\Route::any("/admin/$uri", fn () => '')->name("voyager.notifications.$name");
        }
        $this->app['router']->getRoutes()->refreshNameLookups();

        // На проде Voyager регистрирует политику при старте по data_types; в тесте строки появились позже.
        Gate::policy(Notification::class, BasePolicy::class);
        $this->actingAs($admin);
        $request = Request::create('/admin/notifications');
        $request->setRouteResolver(fn () => (new Route('GET', 'admin/notifications', []))->name('voyager.notifications.index'));

        $html = app(VoyagerNotificationController::class)->index($request)->render();
        $text = preg_replace('/\s+/', ' ', strip_tags($html));

        $this->assertStringNotContainsString('<th>Клуб</th>', $html);
        $this->assertMatchesRegularExpression('#<th>\s*Кому\s*</th>\s*<th>\s*Заголовок#', $html);   // «Кому» стоит на месте «Клуб»
        $this->assertMatchesRegularExpression('#Создано.*<th>Доставлено</th>#s', $html);
        $this->assertSame(1, substr_count($html, '<th>Кому</th>'));

        foreach (explode('</tr>', substr($html, strpos($html, '<tbody>'))) as $tr) {
            if (! str_contains($tr, '<td')) {
                continue;
            }
            // в каждой строке столько же <td>, сколько <th> в шапке: 4 колонки + «Кому» заменяет «Клуб» + Доставлено + действия
            $this->assertSame(6, substr_count($tr, '<td'), 'Число ячеек не совпало с шапкой');
        }

        // Порядок ячеек в строке: Кому → Заголовок → Текст → Создано → Доставлено.
        $row = fn (string $title) => preg_replace('/\s+/', ' ', strip_tags(collect(explode('</tr>', $html))->first(fn ($tr) => str_contains($tr, $title))));
        $this->assertMatchesRegularExpression('/Все ALLTITLE b .* 3 из 4/', $row('ALLTITLE'));
        $this->assertMatchesRegularExpression('/Клуб: WorldClass Астана CLUBTITLE b .* В очереди/', $row('CLUBTITLE'));
        $this->assertMatchesRegularExpression('/Выбранные: 2 чел\. PICKTITLE b .* Нет устройств/', $row('PICKTITLE'));
        $this->assertMatchesRegularExpression('/Клуб: WorldClass Астана OLDTITLE b .* —/', $row('OLDTITLE'));
        $this->assertStringContainsString('Клуб: WorldClass Астана', $text);
        $this->assertStringContainsString('Выбранные: 2 чел.', $text);
        $this->assertStringContainsString('3 из 4', $text);
        $this->assertStringContainsString('В очереди', $text);
        $this->assertStringContainsString('Нет устройств', $text);
    }
}
