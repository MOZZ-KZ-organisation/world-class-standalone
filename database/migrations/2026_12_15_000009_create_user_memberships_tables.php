<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Клубные карты клиентов (раньше membershipList из 1С) и история заморозок
     * (раньше membershipFreezing из 1С).
     */
    public function up(): void
    {
        Schema::create('user_memberships', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->foreignId('club_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('status', 32)->default('active');          // active | frozen | expired | canceled
            $table->string('payment_status', 32)->default('paid');    // paid | partial | unpaid
            $table->date('start_date');
            $table->date('end_date');
            $table->unsignedInteger('visits')->nullable();            // количество услуг/посещений
            $table->unsignedInteger('freeze_days')->default(0);       // остаток дней заморозки
            $table->boolean('can_freeze')->default(true);
            $table->string('owner_name')->nullable();                 // владелец карты (для семейных)
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });

        Schema::create('membership_freezes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_membership_id')->constrained('user_memberships')->cascadeOnDelete();
            $table->date('start_date');
            $table->date('end_date');
            $table->unsignedSmallInteger('days');
            $table->timestamps();

            $table->index(['user_membership_id', 'start_date', 'end_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('membership_freezes');
        Schema::dropIfExists('user_memberships');
    }
};
