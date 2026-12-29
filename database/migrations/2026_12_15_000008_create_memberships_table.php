<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Тарифы / прайс-лист абонементов клуба (раньше membershipPriceList + membershipPriceInfo из 1С).
     * Теперь полностью управляются из админки.
     */
    public function up(): void
    {
        Schema::create('memberships', function (Blueprint $table) {
            $table->id();
            $table->uuid('membership_uid')->unique();
            $table->foreignId('club_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('short_description')->nullable();
            $table->text('description')->nullable();
            $table->string('payment_type')->nullable();          // prepayment | installment
            $table->unsignedInteger('service_quantity')->nullable();
            $table->unsignedInteger('freezing')->nullable();     // дней заморозки в тарифе
            $table->unsignedInteger('price')->default(0);
            $table->unsignedInteger('duration')->nullable();     // срок действия, дней
            $table->unsignedInteger('amount')->default(0);       // итоговая сумма
            $table->json('tag_list')->nullable();
            $table->boolean('available')->default(true);
            $table->json('payment_schedule')->nullable();
            $table->timestamps();

            $table->index('club_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('memberships');
    }
};
