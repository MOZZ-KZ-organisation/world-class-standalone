<?php

namespace App\Http\Controllers;

use App\Console\Commands\RollForwardSchedules;
use App\Http\Controllers\Controller;
use App\Models\Club;
use App\Models\Hall;
use App\Models\Instructor;
use App\Models\Schedule;
use App\Models\ScheduleTemplate;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class ScheduleCalendarController extends Controller
{
    /**
     * Главная страница календаря расписаний (По неделям / По дням).
     */
    public function index(Request $request)
    {
        $clubs = Club::orderBy('name')->get(['id', 'name']);
        $templates = ScheduleTemplate::orderBy('title')->get(['id', 'title', 'description', 'duration']);

        return view('admin.schedule-calendar.index', [
            'clubs' => $clubs,
            'templates' => $templates,
        ]);
    }

    /**
     * AJAX: список залов и инструкторов клуба (для фильтра и формы).
     */
    public function meta(Request $request)
    {
        $clubId = $request->query('club_id');

        $halls = Hall::when($clubId, fn ($q) => $q->where('club_id', $clubId))
            ->orderBy('name')->get(['id', 'name', 'club_id']);

        $instructors = Instructor::when($clubId, fn ($q) => $q->where('club_id', $clubId))
            ->orderBy('name')->get(['id', 'name', 'club_id']);

        return response()->json([
            'halls' => $halls,
            'instructors' => $instructors,
        ]);
    }

    /**
     * AJAX: занятия за период (для сетки недели или одного дня).
     * Все занятия — реальные строки в БД. Все занятия по умолчанию
     * повторяются каждую неделю (см. store()/update() и команду
     * schedules:roll-forward) — отдельного флага "повторять" нет.
     */
    public function events(Request $request)
    {
        $request->validate([
            'start_date' => 'required|date',
            'end_date'   => 'required|date|after_or_equal:start_date',
            'club_id'    => 'nullable|exists:clubs,id',
        ]);

        $schedules = Schedule::query()
            ->with(['hall', 'instructor', 'club'])
            ->when($request->filled('club_id'), fn ($q) => $q->where('club_id', $request->query('club_id')))
            ->whereBetween('date', [$request->query('start_date'), $request->query('end_date')])
            ->orderBy('start_time')
            ->get()
            ->map(fn (Schedule $s) => $this->presentSchedule($s));

        return response()->json(['data' => $schedules]);
    }

    private function presentSchedule(Schedule $s): array
    {
        return [
            'id'             => $s->id,
            'club_id'        => $s->club_id,
            'title'          => $s->title,
            'description'    => $s->description,
            'instructor_id'  => $s->instructor_id,
            'instructor'     => optional($s->instructor)->name,
            'hall_id'        => $s->hall_id,
            'hall'           => optional($s->hall)->name,
            'date'           => $s->date->toDateString(),
            'start_time'     => substr($s->start_time, 0, 5),
            'duration'       => (int) $s->duration,
            'capacity'       => (int) $s->capacity,
            'booked_count'   => (int) $s->booked_count,
        ];
    }

    /**
     * AJAX: создать занятие (клик по пустой ячейке сетки).
     * Сразу же материализует те же занятия на пару недель вперёд —
     * повторение по умолчанию, без отдельной галочки.
     */
    public function store(Request $request)
    {
        $data = $this->validateSchedule($request);
        $schedule = Schedule::create($data);

        RollForwardSchedules::rollForwardOne($schedule, Carbon::today()->addWeeks(RollForwardSchedules::horizonWeeks()));

        return response()->json(['message' => 'Занятие добавлено', 'id' => $schedule->id]);
    }

    /**
     * AJAX: обновить занятие. Правка затрагивает только эту конкретную
     * дату/неделю — остальные недели того же слота не меняются (их можно
     * поправить точно так же отдельным кликом).
     */
    public function update(Request $request, Schedule $schedule)
    {
        $data = $this->validateSchedule($request);
        $schedule->update($data);

        return response()->json(['message' => 'Занятие обновлено']);
    }

    /**
     * AJAX: удалить занятие. Удаляется только эта конкретная дата —
     * остальные недели того же слота остаются как есть.
     */
    public function destroy(Schedule $schedule)
    {
        $schedule->delete();

        return response()->json(['message' => 'Занятие удалено']);
    }

    /**
     * AJAX: скопировать все занятия текущей недели на следующую неделю
     * (та же дата+7 дней, тот же зал/тренер/время). Уже существующие в
     * следующей неделе занятия (совпадение клуб+зал+дата+время+название)
     * не дублируются — повторный клик безопасен.
     */
    public function copyWeek(Request $request)
    {
        $request->validate([
            'week_start' => 'required|date',
            'club_id'    => 'nullable|exists:clubs,id',
        ]);

        $sourceStart = Carbon::parse($request->week_start)->startOfDay();
        $sourceEnd = $sourceStart->copy()->addDays(6)->endOfDay();

        $schedules = Schedule::query()
            ->when($request->filled('club_id'), fn ($q) => $q->where('club_id', $request->club_id))
            ->whereBetween('date', [$sourceStart->toDateString(), $sourceEnd->toDateString()])
            ->get();

        $copied = 0;
        foreach ($schedules as $schedule) {
            $targetDate = Carbon::parse($schedule->date)->addDays(7)->toDateString();

            $exists = Schedule::query()
                ->where('club_id', $schedule->club_id)
                ->where('hall_id', $schedule->hall_id)
                ->where('date', $targetDate)
                ->where('start_time', $schedule->start_time)
                ->where('title', $schedule->title)
                ->exists();
            if ($exists) {
                continue;
            }

            Schedule::create([
                'club_id'       => $schedule->club_id,
                'title'         => $schedule->title,
                'description'   => $schedule->description,
                'instructor_id' => $schedule->instructor_id,
                'hall_id'       => $schedule->hall_id,
                'date'          => $targetDate,
                'start_time'    => $schedule->start_time,
                'duration'      => $schedule->duration,
                'capacity'      => $schedule->capacity,
                'booked_count'  => 0,
            ]);
            $copied++;
        }

        return response()->json([
            'message' => "Скопировано занятий: {$copied}",
            'copied'  => $copied,
            'skipped' => $schedules->count() - $copied,
        ]);
    }

    private function validateSchedule(Request $request): array
    {
        return $request->validate([
            'club_id'       => 'nullable|exists:clubs,id',
            'title'         => 'required|string|max:255',
            'description'   => 'nullable|string',
            'instructor_id' => 'required|exists:instructors,id',
            'hall_id'       => 'required|exists:halls,id',
            'date'          => 'required|date',
            'start_time'    => 'required',
            'duration'      => 'required|integer|min:1',
            'capacity'      => 'required|integer|min:0',
            'booked_count'  => 'nullable|integer|min:0',
        ]);
    }
}
