<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Миграция Voyager делает users.role_id NOT NULL; клиент без роли не должен ломать создание записи. */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Намеренно пусто: возвращать NOT NULL небезопасно для существующих данных.
    }
};
