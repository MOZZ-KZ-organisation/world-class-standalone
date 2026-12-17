<?php

namespace App\Services;

use App\Models\MembershipFreeze;
use App\Models\UserMembership;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Заморозка клубной карты. Раньше правила держала 1С (membershipFreezing);
 * теперь они у нас:
 *  - карта должна быть действующей;
 *  - заморозка не может начинаться в прошлом;
 *  - период не более 30 дней и не пересекается с уже оформленной заморозкой;
 *  - хватает остатка дней заморозки (freeze_days).
 * После оформления остаток уменьшается, а срок действия карты продлевается на
 * количество замороженных дней.
 */
class MembershipFreezeService
{
    public const MAX_DAYS = 30;

    public function freeze(UserMembership $card, Carbon $start, Carbon $end): MembershipFreeze
    {
        $start = $start->copy()->startOfDay();
        $end   = $end->copy()->startOfDay();

        return DB::transaction(function () use ($card, $start, $end) {
            // Блокируем строку карты, чтобы параллельные запросы не списали дни дважды.
            /** @var UserMembership $card */
            $card = UserMembership::whereKey($card->getKey())->lockForUpdate()->firstOrFail();
            $card->load('freezes');

            if (!in_array($card->status, [UserMembership::STATUS_ACTIVE, UserMembership::STATUS_FROZEN], true)
                || $card->end_date->lt(Carbon::today())) {
                $this->fail('Абонемент неактивен, заморозка невозможна');
            }

            if ($start->lt(Carbon::today())) {
                $this->fail('Дата начала заморозки не может быть в прошлом');
            }

            $days = $start->diffInDays($end) + 1;
            if ($end->lt($start) || $days > self::MAX_DAYS) {
                $this->fail('Некорректный период заморозки (максимум 30 дней)');
            }

            $overlaps = $card->freezes->contains(
                fn (MembershipFreeze $f) => $f->start_date->lte($end) && $f->end_date->gte($start)
            );
            if ($overlaps) {
                $this->fail('Абонемент уже заморожен');
            }

            if (!$card->can_freeze || $card->freeze_days < $days) {
                $this->fail('Недостаточно дней заморозки');
            }

            $freeze = $card->freezes()->create([
                'start_date' => $start,
                'end_date'   => $end,
                'days'       => $days,
            ]);

            $card->update([
                'freeze_days' => $card->freeze_days - $days,
                'end_date'    => $card->end_date->copy()->addDays($days),
            ]);

            return $freeze;
        });
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['freeze' => $message]);
    }
}
