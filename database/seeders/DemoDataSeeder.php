<?php

namespace Database\Seeders;

use App\Models\Club;
use App\Models\Membership;
use App\Models\User;
use App\Models\UserMembership;
use Illuminate\Database\Seeder;
use TCG\Voyager\Models\Role;

/** Демо-данные для разработки фронта и ручной проверки. Не для продакшена. */
class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        $club = Club::firstOrCreate(['name' => 'World Class Demo'], [
            'address' => 'г. Алматы, ул. Примерная, 1',
            'phone' => '+7 727 000 00 00',
            'weekdays_time' => '07:00–23:00',
            'holidays_time' => '09:00–21:00',
            'latitude' => 43.2389,
            'longitude' => 76.8897,
        ]);

        $plan = Membership::firstOrCreate(['club_id' => $club->id, 'name' => 'Годовой Premium'], [
            'short_description' => '12 месяцев безлимита',
            'payment_type' => 'prepayment',
            'service_quantity' => 0,
            'freezing' => 30,
            'price' => 450000,
            'duration' => 365,
            'tag_list' => [['tag' => 'Хит', 'weight' => 1, 'level' => 1]],
            'payment_schedule' => [['paymentNumber' => 1, 'amount' => 450000, 'amountDiscount' => 0]],
        ]);

        $client = User::firstOrCreate(['phone' => '+77010000000'], [
            'first_name' => 'Тест', 'last_name' => 'Клиентов',
            'email' => 'client@example.com', 'club_id' => $club->id,
            'role_id' => Role::where('name', 'user')->value('id'),
        ]);

        UserMembership::firstOrCreate(['user_id' => $client->id, 'membership_id' => $plan->id], [
            'payment_status' => 'paid',
        ]);
    }
}
