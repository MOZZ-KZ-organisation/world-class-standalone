<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use TCG\Voyager\Models\Role;

class DatabaseSeeder extends Seeder
{
    /**
     * Базовое наполнение свежей БД: роли/права/меню Voyager, настройки админки
     * проекта и первый администратор.
     *
     * Администратор берётся из ADMIN_EMAIL / ADMIN_PASSWORD (.env).
     * Демо-данные (клубы, тарифы, тестовый клиент): php artisan db:seed --class=DemoDataSeeder
     */
    public function run(): void
    {
        $this->call(VoyagerDatabaseSeeder::class);
        $this->call(ProjectAdminSeeder::class);

        $email = env('ADMIN_EMAIL', 'admin@admin.com');
        $password = env('ADMIN_PASSWORD');
        if (!$password) {
            $password = \Illuminate\Support\Str::random(16);
            $this->command?->warn("ADMIN_PASSWORD не задан, сгенерирован пароль: {$password}");
        }

        User::firstOrCreate(['email' => $email], [
            'name'     => 'Admin',
            'password' => $password,
            'role_id'  => Role::where('name', 'admin')->value('id'),
        ]);
    }
}
