<?php

namespace App\Console\Commands;

use App\Models\Schedule;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Все занятия в расписании по умолчанию повторяются каждую неделю —
 * отдельного флага "повторять" нет. Эта команда досоздаёт реальные
 * записи в schedules на пару недель вперёд для каждого уникального
 * "слота" (клуб + зал + время начала + название + день недели), беря
 * за основу самую свежую уже существующую запись этого слота.
 */
class RollForwardSchedules extends Command
{
    protected $signature = 'schedules:roll-forward';

    protected $description = 'Досоздаёт занятия на предстоящие недели (все занятия повторяются каждую неделю по умолчанию)';

    public function handle(): int
    {
        $horizon = Carbon::today()->addWeeks(self::horizonWeeks());
        $created = self::rollForward($horizon);

        $this->info("Создано занятий: {$created}");

        return self::SUCCESS;
    }

    public static function horizonWeeks(): int
    {
        return (int) env('SCHEDULE_RECURRING_HORIZON_WEEKS', 2);
    }

    /**
     * Досоздаёт занятия для ВСЕХ существующих слотов вплоть до $horizon.
     * Безопасно вызывать повторно — дублей не создаёт (сверка по
     * клуб+зал+время+название+дата).
     */
    public static function rollForward(Carbon $horizon): int
    {
        $created = 0;

        $groups = Schedule::all()->groupBy(function (Schedule $s) {
            return implode('|', [
                $s->club_id, $s->hall_id, $s->start_time, $s->title, Carbon::parse($s->date)->dayOfWeek,
            ]);
        });

        foreach ($groups as $group) {
            $latest = $group->sortByDesc('date')->first();
            $created += self::rollForwardOne($latest, $horizon);
        }

        return $created;
    }

    /**
     * Досоздаёт занятия конкретно для слота записи $from, начиная со
     * следующей недели после её даты, вплоть до $horizon.
     */
    public static function rollForwardOne(Schedule $from, Carbon $horizon): int
    {
        $created = 0;
        $next = Carbon::parse($from->date)->addDays(7);

        while ($next->lte($horizon)) {
            $exists = Schedule::query()
                ->where('club_id', $from->club_id)
                ->where('hall_id', $from->hall_id)
                ->where('start_time', $from->start_time)
                ->where('title', $from->title)
                ->whereDate('date', $next->toDateString())
                ->exists();

            if (!$exists) {
                Schedule::create([
                    'club_id'       => $from->club_id,
                    'title'         => $from->title,
                    'description'   => $from->description,
                    'instructor_id' => $from->instructor_id,
                    'hall_id'       => $from->hall_id,
                    'date'          => $next->toDateString(),
                    'start_time'    => $from->start_time,
                    'duration'      => $from->duration,
                    'capacity'      => $from->capacity,
                    'booked_count'  => 0,
                ]);
                $created++;
            }

            $next->addDays(7);
        }

        return $created;
    }
}
