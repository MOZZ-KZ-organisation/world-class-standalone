<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Пользователи (клиенты приложения и администраторы Voyager).
     *
     * Все данные профиля, которые раньше приходили из 1С (userProfile:
     * lastName / firstName / secondName / phone / email / photo / uid / birthdate),
     * теперь хранятся здесь. Колонки role_id и settings добавляет сам Voyager
     * своими миграциями (они запускаются после этой).
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('club_id')->nullable()->constrained('clubs')->nullOnDelete();
            // Телефон — логин клиента. NULL допустим для админов Voyager без телефона.
            $table->string('phone', 20)->nullable()->unique();
            $table->string('name')->nullable();          // полное ФИО, собирается из частей ниже
            $table->string('last_name')->nullable();
            $table->string('first_name')->nullable();
            $table->string('second_name')->nullable();
            $table->date('birthdate')->nullable();
            $table->string('email')->nullable()->index();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('avatar')->nullable()->default('users/profile.png');
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
    }
};
