<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use TCG\Voyager\Models\DataRow;
use TCG\Voyager\Models\DataType;
use TCG\Voyager\Models\Menu;
use TCG\Voyager\Models\MenuItem;
use TCG\Voyager\Models\Permission;
use TCG\Voyager\Models\Role;

/**
 * Настройки админки Voyager (BREAD, меню, права) для всех сущностей проекта.
 * Идемпотентен: можно запускать повторно (php artisan db:seed --class=ProjectAdminSeeder).
 *
 * Внешние ключи редактируются полем foreign_select (см. App\FormFields), а в списках
 * показываются строками-relationship (только browse/read).
 */
class ProjectAdminSeeder extends Seeder
{
    private const CLUB = ['model' => 'App\\Models\\Club', 'label' => 'name'];

    public function run(): void
    {
        foreach ($this->definitions() as $def) {
            $this->bread($def);
        }
        $this->menu();

        $admin = Role::where('name', 'admin')->first();
        if ($admin) {
            $admin->permissions()->sync(Permission::pluck('id')->all());
        }
    }

    // ------------------------------------------------------------------ BREAD

    private function bread(array $d): void
    {
        $dt = DataType::updateOrCreate(['slug' => $d['slug']], [
            'name'                  => $d['table'],
            'display_name_singular' => $d['singular'],
            'display_name_plural'   => $d['plural'],
            'icon'                  => $d['icon'],
            'model_name'            => $d['model'],
            'controller'            => $d['controller'] ?? null,
            'policy_name'           => $d['policy'] ?? null,
            'generate_permissions'  => 1,
            'server_side'           => 0,
            // Модель сама кодирует details в JSON — передаём массив.
            'details'               => [
                'order_column' => $d['order_column'] ?? null,
                'order_display_column' => null,
                'order_direction' => $d['order_direction'] ?? 'asc',
                'default_search_key' => null,
                'scope' => null,
            ],
        ]);

        $order = 0;
        $fields = [];
        foreach ($d['rows'] as [$field, $type, $name, $flags, $details, $required]) {
            $order++;
            $fields[] = $field;
            DataRow::updateOrCreate(['data_type_id' => $dt->id, 'field' => $field], [
                'type'         => $type,
                'display_name' => $name,
                'required'     => $required ? 1 : 0,
                'browse'       => str_contains($flags, 'B') ? 1 : 0,
                'read'         => str_contains($flags, 'R') ? 1 : 0,
                'edit'         => str_contains($flags, 'E') ? 1 : 0,
                'add'          => str_contains($flags, 'A') ? 1 : 0,
                'delete'       => $type === 'relationship' ? 0 : 1,
                'details'      => $details ?: new \stdClass(),
                'order'        => $order,
            ]);
        }
        DataRow::where('data_type_id', $dt->id)->whereNotIn('field', $fields)->delete();

        Permission::generateFor($d['table']);
    }

    /** Строка-связь для списков: показывает подпись вместо id. */
    private function rel(string $field, string $title, string $column, string $model, string $table, string $label = 'name'): array
    {
        return [$field, 'relationship', $title, 'BR', [
            'model' => $model, 'table' => $table, 'type' => 'belongsTo',
            'column' => $column, 'key' => 'id', 'label' => $label,
            'pivot_table' => $table, 'pivot' => '0', 'taggable' => '0',
        ], false];
    }

    /** Поле-выпадашка внешнего ключа (редактирование). */
    private function fk(string $field, string $title, string $model, string $label = 'name', bool $required = false): array
    {
        return [$field, 'foreign_select', $title, 'EA', ['model' => $model, 'label' => $label], $required];
    }

    private function id(): array
    {
        return ['id', 'number', 'ID', '', [], true];
    }

    private function ts(): array
    {
        return ['created_at', 'timestamp', 'Создано', 'BR', [], false];
    }

    private function definitions(): array
    {
        $club = 'App\\Models\\Club';
        $user = 'App\\Models\\User';

        $roleRel = ['user_belongsto_role_relationship', 'relationship', 'Роль', 'BREA', [
            'model' => 'TCG\\Voyager\\Models\\Role', 'table' => 'roles', 'type' => 'belongsTo',
            'column' => 'role_id', 'key' => 'id', 'label' => 'display_name',
            'pivot_table' => 'roles', 'pivot' => '0', 'taggable' => '0',
        ], false];
        $rolesMany = ['user_belongstomany_role_relationship', 'relationship', 'Дополнительные роли', 'BREA', [
            'model' => 'TCG\\Voyager\\Models\\Role', 'table' => 'roles', 'type' => 'belongsToMany',
            'column' => 'id', 'key' => 'id', 'label' => 'display_name',
            'pivot_table' => 'user_roles', 'pivot' => '1', 'taggable' => '0',
        ], false];

        return [
            [
                'table' => 'users', 'slug' => 'users', 'singular' => 'Пользователь', 'plural' => 'Пользователи',
                'icon' => 'voyager-person', 'model' => $user,
                'controller' => 'App\\Http\\Controllers\\VoyagerUserController',
                'policy' => 'TCG\\Voyager\\Policies\\UserPolicy', 'order_column' => 'id', 'order_direction' => 'desc',
                'rows' => [
                    $this->id(),
                    ['uid', 'text', 'UID', 'R', [], false],
                    ['name', 'text', 'ФИО', 'BR', [], false],
                    ['last_name', 'text', 'Фамилия', 'REA', [], false],
                    ['first_name', 'text', 'Имя', 'REA', [], false],
                    ['second_name', 'text', 'Отчество', 'REA', [], false],
                    ['birthdate', 'date', 'Дата рождения', 'REA', [], false],
                    ['phone', 'text', 'Телефон', 'BREA', ['validation' => ['rule' => 'nullable|string|max:20']], false],
                    ['email', 'text', 'Email', 'BREA', ['validation' => ['rule' => 'nullable|email']], false],
                    $this->fk('club_id', 'Клуб', $club),
                    $this->rel('user_belongsTo_club_relationship', 'Клуб', 'club_id', $club, 'clubs'),
                    ['avatar', 'image', 'Фото', 'REA', [], false],
                    ['password', 'password', 'Пароль', 'EA', [], false],
                    $roleRel, $rolesMany,
                    ['remember_token', 'text', 'Токен', '', [], false],
                    ['email_verified_at', 'timestamp', 'Email подтверждён', '', [], false],
                    $this->ts(),
                    ['updated_at', 'timestamp', 'Обновлено', '', [], false],
                    ['settings', 'hidden', 'Settings', '', [], false],
                ],
            ],
            [
                'table' => 'clubs', 'slug' => 'clubs', 'singular' => 'Клуб', 'plural' => 'Клубы',
                'icon' => 'voyager-barbell', 'model' => $club,
                'rows' => [
                    $this->id(),
                    ['uid', 'text', 'UID (для API)', 'BR', [], false],
                    ['name', 'text', 'Название', 'BREAD', [], true],
                    ['address', 'text', 'Адрес', 'BREAD', [], false],
                    ['phone', 'text', 'Телефон', 'BREAD', [], false],
                    ['weekdays_time', 'text', 'Время работы в будни', 'BREAD', [], false],
                    ['holidays_time', 'text', 'Время работы в праздники', 'BREAD', [], false],
                    ['latitude', 'number', 'Широта', 'READ', ['step' => 'any'], false],
                    ['longitude', 'number', 'Долгота', 'READ', ['step' => 'any'], false],
                    ['icon', 'image', 'Фото', 'BREAD', [], false],
                    ['is_active', 'checkbox', 'Показывать в приложении', 'BREAD', ['on' => 'Да', 'off' => 'Нет', 'checked' => true], false],
                    ['created_at', 'timestamp', 'Создано', '', [], false],
                    ['updated_at', 'timestamp', 'Обновлено', '', [], false],
                ],
            ],
            [
                'table' => 'memberships', 'slug' => 'memberships', 'singular' => 'Абонемент (тариф)', 'plural' => 'Абонементы (тарифы)',
                'icon' => 'voyager-dollar', 'model' => 'App\\Models\\Membership',
                'rows' => [
                    $this->id(),
                    ['membership_uid', 'text', 'UID (для API)', 'R', [], false],
                    $this->fk('club_id', 'Клуб', $club, 'name', true),
                    $this->rel('membership_belongsTo_club_relationship', 'Клуб', 'club_id', $club, 'clubs'),
                    ['name', 'text', 'Название', 'BREAD', [], true],
                    ['short_description', 'text', 'Краткое описание', 'BREAD', [], false],
                    ['description', 'text_area', 'Полное описание', 'READ', [], false],
                    ['payment_type', 'select_dropdown', 'Тип оплаты', 'BREAD', ['default' => 'prepayment', 'options' => [
                        'prepayment' => 'Предоплата', 'installment' => 'Рассрочка']], false],
                    ['service_quantity', 'number', 'Количество услуг', 'REA', [], false],
                    ['freezing', 'number', 'Заморозка (дней)', 'READ', [], false],
                    ['price', 'number', 'Цена', 'BREAD', [], true],
                    ['duration', 'number', 'Длительность (дней)', 'BREAD', [], false],
                    ['amount', 'number', 'Итоговая сумма (пусто = цена)', 'BREAD', [], false],
                    ['available', 'checkbox', 'Доступен', 'BREAD', ['on' => 'Да', 'off' => 'Нет', 'checked' => true], false],
                    ['tag_list', 'text_area', 'Теги (JSON)', 'REA', [], false],
                    ['payment_schedule', 'text_area', 'График платежей (JSON)', 'REA', [], false],
                    ['created_at', 'timestamp', 'Создано', '', [], false],
                    ['updated_at', 'timestamp', 'Обновлено', '', [], false],
                ],
            ],
            [
                'table' => 'user_memberships', 'slug' => 'user-memberships', 'singular' => 'Клубная карта клиента', 'plural' => 'Клубные карты клиентов',
                'icon' => 'voyager-credit-cards', 'model' => 'App\\Models\\UserMembership', 'order_column' => 'id', 'order_direction' => 'desc',
                'rows' => [
                    $this->id(),
                    ['uid', 'text', 'UID (для API)', 'R', [], false],
                    $this->fk('user_id', 'Клиент', $user, 'name,phone', true),
                    $this->rel('user_membership_belongsTo_user_relationship', 'Клиент', 'user_id', $user, 'users'),
                    $this->fk('membership_id', 'Тариф (подставит данные при создании)', 'App\\Models\\Membership', 'name'),
                    $this->fk('club_id', 'Клуб', $club),
                    $this->rel('user_membership_belongsTo_club_relationship', 'Клуб', 'club_id', $club, 'clubs'),
                    ['name', 'text', 'Название карты', 'BREAD', [], false],
                    ['status', 'select_dropdown', 'Статус', 'BREAD', ['default' => 'active', 'options' => [
                        'active' => 'Активна', 'frozen' => 'Заморожена', 'expired' => 'Истекла', 'canceled' => 'Отменена']], true],
                    ['payment_status', 'select_dropdown', 'Оплата', 'BREAD', ['default' => 'paid', 'options' => [
                        'paid' => 'Оплачена', 'partial' => 'Оплачена частично', 'unpaid' => 'Не оплачена']], true],
                    ['start_date', 'date', 'Начало', 'BREAD', [], false],
                    ['end_date', 'date', 'Окончание', 'BREAD', [], false],
                    ['visits', 'number', 'Посещения/услуги', 'READ', [], false],
                    ['freeze_days', 'number', 'Остаток дней заморозки', 'BREAD', [], false],
                    ['can_freeze', 'checkbox', 'Можно замораживать', 'READ', ['on' => 'Да', 'off' => 'Нет', 'checked' => true], false],
                    ['owner_name', 'text', 'Владелец карты', 'READ', [], false],
                    ['created_at', 'timestamp', 'Создано', '', [], false],
                    ['updated_at', 'timestamp', 'Обновлено', '', [], false],
                ],
            ],
            [
                'table' => 'membership_freezes', 'slug' => 'membership-freezes', 'singular' => 'Заморозка карты', 'plural' => 'Заморозки карт',
                'icon' => 'voyager-pause', 'model' => 'App\\Models\\MembershipFreeze', 'order_column' => 'id', 'order_direction' => 'desc',
                'rows' => [
                    $this->id(),
                    $this->fk('user_membership_id', 'Карта', 'App\\Models\\UserMembership', 'name,uid', true),
                    $this->rel('membership_freeze_belongsTo_user_membership_relationship', 'Карта', 'user_membership_id', 'App\\Models\\UserMembership', 'user_memberships'),
                    ['start_date', 'date', 'С', 'BREAD', [], true],
                    ['end_date', 'date', 'По', 'BREAD', [], true],
                    ['days', 'number', 'Дней', 'BR', [], false],
                    ['created_at', 'timestamp', 'Создано', 'BR', [], false],
                    ['updated_at', 'timestamp', 'Обновлено', '', [], false],
                ],
            ],
            [
                'table' => 'locker_price_documents', 'slug' => 'locker-price-documents', 'singular' => 'Документ цен на шкафчики и полотенца', 'plural' => 'Документы цен на шкафчики и полотенца',
                'icon' => 'voyager-documentation', 'model' => 'App\\Models\\LockerPriceDocument',
                'rows' => [
                    $this->id(),
                    $this->fk('club_id', 'Клуб', $club, 'name', true),
                    $this->rel('locker_price_document_belongsTo_club_relationship', 'Клуб', 'club_id', $club, 'clubs'),
                    ['file_path', 'file', 'Документ с ценами', 'BREAD', [], true],
                    ['created_at', 'timestamp', 'Создано', '', [], false],
                    ['updated_at', 'timestamp', 'Обновлено', '', [], false],
                ],
            ],
            [
                'table' => 'club_user', 'slug' => 'club-user', 'singular' => 'Заявка на клуб', 'plural' => 'Заявки на клубы',
                'icon' => 'voyager-plus', 'model' => 'App\\Models\\ClubUser',
                'rows' => [
                    $this->id(),
                    $this->fk('user_id', 'Пользователь', $user, 'name,phone', true),
                    $this->rel('club_user_belongsTo_user_relationship', 'Пользователь', 'user_id', $user, 'users'),
                    $this->fk('club_id', 'Клуб', $club, 'name', true),
                    $this->rel('club_user_belongsTo_club_relationship', 'Клуб', 'club_id', $club, 'clubs'),
                    ['full_name', 'text', 'Имя', 'BREAD', [], false],
                    ['phone', 'text', 'Телефон', 'BREAD', [], false],
                    ['created_at', 'timestamp', 'Дата заявки', 'BR', [], false],
                    ['updated_at', 'timestamp', 'Обновлено', '', [], false],
                ],
            ],
            [
                'table' => 'halls', 'slug' => 'halls', 'singular' => 'Зал', 'plural' => 'Залы',
                'icon' => 'voyager-lifebuoy', 'model' => 'App\\Models\\Hall',
                'rows' => [
                    $this->id(),
                    $this->fk('club_id', 'Клуб', $club),
                    $this->rel('halls_belongsTo_club_relationship', 'Клуб', 'club_id', $club, 'clubs'),
                    ['name', 'text', 'Название', 'BREAD', [], true],
                    ['created_at', 'timestamp', 'Создано', '', [], false],
                    ['updated_at', 'timestamp', 'Обновлено', '', [], false],
                ],
            ],
            [
                'table' => 'instructors', 'slug' => 'instructors', 'singular' => 'Тренер', 'plural' => 'Тренеры',
                'icon' => 'voyager-people', 'model' => 'App\\Models\\Instructor',
                'rows' => [
                    $this->id(),
                    $this->fk('club_id', 'Клуб', $club),
                    $this->rel('instructor_belongsTo_club_relationship', 'Клуб', 'club_id', $club, 'clubs'),
                    ['name', 'text', 'Имя', 'BREAD', [], true],
                    ['position', 'text', 'Должность', 'BREAD', [], false],
                    ['photo', 'image', 'Фото', 'BREAD', [], false],
                    ['description', 'text_area', 'Описание', 'BREAD', [], false],
                    ['created_at', 'timestamp', 'Создано', '', [], false],
                    ['updated_at', 'timestamp', 'Обновлено', '', [], false],
                ],
            ],
            [
                'table' => 'notifications', 'slug' => 'notifications', 'singular' => 'Уведомление', 'plural' => 'Уведомления',
                'icon' => 'voyager-bell', 'model' => 'App\\Models\\Notification',
                'controller' => 'App\\Http\\Controllers\\VoyagerNotificationController',
                'rows' => [
                    $this->id(),
                    ['title', 'text', 'Заголовок', 'BREAD', [], true],
                    ['body', 'text_area', 'Текст', 'BREAD', [], true],
                    $this->fk('club_id', 'Клуб', $club),
                    $this->rel('notifications_belongsTo_club_relationship', 'Клуб', 'club_id', $club, 'clubs'),
                    ['created_at', 'timestamp', 'Создано', 'BR', [], false],
                    ['updated_at', 'timestamp', 'Обновлено', '', [], false],
                ],
            ],
            [
                'table' => 'news', 'slug' => 'news', 'singular' => 'Новость', 'plural' => 'Новости',
                'icon' => 'voyager-news', 'model' => 'App\\Models\\News',
                'controller' => 'App\\Http\\Controllers\\VoyagerNewsController',
                'rows' => [
                    $this->id(),
                    $this->fk('club_id', 'Клуб', $club),
                    $this->rel('news_belongsTo_club_relationship', 'Клуб', 'club_id', $club, 'clubs'),
                    ['title', 'text', 'Заголовок', 'BREAD', [], true],
                    ['body', 'text_area', 'Текст', 'BREAD', [], true],
                    ['video', 'file', 'Видео', 'BREAD', [], false],
                    ['has_video', 'checkbox', 'Есть видео', 'BR', ['on' => 'Да', 'off' => 'Нет', 'checked' => false], false],
                    ['tags', 'text', 'Теги', 'BREAD', [], false],
                    ['views', 'text', 'Просмотры', 'BR', [], false],
                    ['created_at', 'timestamp', 'Создано', 'BR', [], false],
                    ['updated_at', 'timestamp', 'Обновлено', '', [], false],
                    ['images', 'relationship', 'Изображения', 'BREA', [
                        'model' => 'App\\Models\\NewsImage', 'table' => 'news_images', 'type' => 'hasMany',
                        'column' => 'news_id', 'key' => 'id', 'label' => 'image', 'pivot_table' => '', 'pivot' => 0,
                        'view_read' => 'voyager::formfields.news_images_read',
                        'view_browse' => 'voyager::partials.news-images-browse',
                    ], false],
                ],
            ],
            [
                'table' => 'schedules', 'slug' => 'schedules', 'singular' => 'Расписание', 'plural' => 'Расписания',
                'icon' => 'voyager-calendar', 'model' => 'App\\Models\\Schedule',
                'rows' => [
                    $this->id(),
                    $this->fk('club_id', 'Клуб', $club),
                    $this->rel('schedule_belongsTo_club_relationship', 'Клуб', 'club_id', $club, 'clubs'),
                    ['title', 'text', 'Заголовок', 'BREAD', [], true],
                    ['description', 'text_area', 'Описание', 'BREAD', [], false],
                    $this->fk('instructor_id', 'Тренер', 'App\\Models\\Instructor', 'name', true),
                    $this->rel('schedule_belongsTo_instructor_relationship', 'Тренер', 'instructor_id', 'App\\Models\\Instructor', 'instructors'),
                    $this->fk('hall_id', 'Зал', 'App\\Models\\Hall', 'name', true),
                    $this->rel('schedule_belongsTo_hall_relationship', 'Зал', 'hall_id', 'App\\Models\\Hall', 'halls'),
                    ['date', 'date', 'Дата', 'BREAD', [], true],
                    ['start_time', 'time', 'Время начала', 'BREAD', [], true],
                    ['duration', 'number', 'Длительность (мин)', 'BREAD', [], true],
                    ['capacity', 'number', 'Кол-во мест', 'BREAD', [], true],
                    ['booked_count', 'number', 'Забронировано', 'BREAD', [], true],
                    ['created_at', 'timestamp', 'Создано', '', [], false],
                    ['updated_at', 'timestamp', 'Обновлено', '', [], false],
                ],
            ],
            [
                'table' => 'schedule_templates', 'slug' => 'schedule-templates', 'singular' => 'Шаблон занятия', 'plural' => 'Шаблоны занятий',
                'icon' => 'voyager-list', 'model' => 'App\\Models\\ScheduleTemplate', 'order_column' => 'id', 'order_direction' => 'desc',
                'rows' => [
                    $this->id(),
                    ['title', 'text', 'Название', 'BREAD', [], true],
                    ['description', 'text_area', 'Описание', 'BREAD', [], false],
                    ['duration', 'number', 'Длительность (мин)', 'BREAD', [], false],
                    ['created_at', 'timestamp', 'Создано', '', [], false],
                    ['updated_at', 'timestamp', 'Обновлено', '', [], false],
                ],
            ],
        ];
    }

    // ------------------------------------------------------------------- Меню

    private function menu(): void
    {
        $menu = Menu::where('name', 'admin')->first();
        if (!$menu) {
            return;
        }

        $item = function (string $title, ?string $route, string $icon, ?int $parent, int $order) use ($menu) {
            return MenuItem::updateOrCreate(
                ['menu_id' => $menu->id, 'title' => $title, 'parent_id' => $parent],
                ['url' => '', 'route' => $route, 'target' => '_self', 'icon_class' => $icon, 'order' => $order]
            );
        };

        MenuItem::where('menu_id', $menu->id)->where('route', 'voyager.media.index')->update(['order' => 2]);

        // Стандартный пункт «Users» превращаем в «Клиенты».
        MenuItem::where('menu_id', $menu->id)->where('route', 'voyager.users.index')
            ->update(['title' => 'Клиенты', 'icon_class' => 'voyager-person', 'order' => 3]);

        $item('Клубы', 'voyager.clubs.index', 'voyager-barbell', null, 4);

        $mem = $item('Абонементы', null, 'voyager-dollar', null, 5);
        $item('Тарифы', 'voyager.memberships.index', 'voyager-tag', $mem->id, 1);
        $item('Карты клиентов', 'voyager.user-memberships.index', 'voyager-credit-cards', $mem->id, 2);
        $item('Заморозки', 'voyager.membership-freezes.index', 'voyager-pause', $mem->id, 3);

        $sch = $item('Расписание', null, 'voyager-calendar', null, 6);
        $item('Календарь', 'voyager.schedule-calendar', 'voyager-calendar', $sch->id, 1);
        $item('Занятия', 'voyager.schedules.index', 'voyager-list', $sch->id, 2);
        $item('Шаблоны занятий', 'voyager.schedule-templates.index', 'voyager-documentation', $sch->id, 3);
        $item('Залы', 'voyager.halls.index', 'voyager-lifebuoy', $sch->id, 4);
        $item('Тренеры', 'voyager.instructors.index', 'voyager-people', $sch->id, 5);

        $content = $item('Контент', null, 'voyager-news', null, 7);
        $item('Новости', 'voyager.news.index', 'voyager-news', $content->id, 1);
        $item('Уведомления', 'voyager.notifications.index', 'voyager-bell', $content->id, 2);

        $item('Документы шкафчиков', 'voyager.locker-price-documents.index', 'voyager-documentation', null, 8);
        $item('Заявки на клубы', 'voyager.club-user.index', 'voyager-plus', null, 9);

        // Стандартные «Roles», «Tools», «Settings» уходят вниз.
        foreach (['voyager.roles.index' => 10, 'voyager.settings.index' => 12] as $route => $order) {
            MenuItem::where('menu_id', $menu->id)->where('route', $route)->update(['order' => $order]);
        }
        MenuItem::where('menu_id', $menu->id)->where('title', 'like', 'Tools')->update(['order' => 11]);
    }
}
