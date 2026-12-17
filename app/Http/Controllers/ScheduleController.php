<?php

namespace App\Http\Controllers;

use App\Http\Resources\ScheduleResource;
use App\Models\Schedule;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class ScheduleController extends Controller
{
    public function index(Request $request)
    {
        $query = Schedule::query()->with(['hall', 'instructor', 'favoritedBy', 'bookedBy']);
        $user = Auth::guard('sanctum')->user();

        // В приложении расписание видно только до конца ТЕКУЩЕЙ недели —
        // будущие недели (которые уже есть в БД для админки/повторов)
        // клиенту не отдаём, независимо от того, что он запросил.
        $currentWeekEnd = Carbon::today()->startOfWeek(Carbon::MONDAY)->addDays(6)->toDateString();

        if ($request->filled('club_id')) {
            $query->where('club_id', $request->query('club_id'));
        } elseif ($user && $user->club_id) {
            // Явного club_id не передали — показываем расписание клуба пользователя.
            $query->where('club_id', $user->club_id);
        }
        if ($request->filled('date')) {
            $requestedDate = $request->query('date');
            if ($requestedDate > $currentWeekEnd) {
                return response()->json(['data' => []]);
            }
            $query->whereDate('date', $requestedDate);
        } else {
            $startDate = $request->query('start_date', Carbon::today()->toDateString());
            $endDate   = $request->query('end_date', Carbon::today()->addDays(6)->toDateString());
            $endDate   = min($endDate, $currentWeekEnd);
            if ($startDate > $endDate) {
                return response()->json(['data' => []]);
            }
            $query->whereBetween('date', [$startDate, $endDate]);
        }
        if ($request->filled('instructor_id')) {
            $query->where('instructor_id', $request->query('instructor_id'));
        }
        if ($request->filled('hall_id')) {
            $query->where('hall_id', $request->query('hall_id'));
        }
        if ($request->filled('query')) {
            $query->where('title', 'like', '%' . $request->query('query') . '%');
        }
        if ($request->boolean('has_places')) {
            $query->whereColumn('booked_count', '<', 'capacity');
        }
        if ($request->boolean('favorite_instructors') && $user) {
            $query->whereHas('instructor.favoritedBy', function ($q) use ($user) {
                $q->where('users.id', $user->id);
            });
        }
        if ($request->boolean('favorite_schedules') && $user) {
            $query->whereHas('favoritedBy', function ($q) use ($user) {
                $q->where('users.id', $user->id);
            });
        }
        $schedules = $query->orderBy('date')->orderBy('start_time')->get();
        return response()->json([
            'data' => $this->groupByDate($schedules, $request),
        ]);
    }

    public function show(Request $request, Schedule $schedule)
    {
        $schedule->load(['hall', 'instructor', 'favoritedBy', 'bookedBy']);
        return new ScheduleResource($schedule);
    }

    public function book(Request $request, Schedule $schedule)
    {
        $user = $request->user();
        if ($schedule->bookedBy()->where('users.id', $user->id)->exists()) {
            return response()->json(['message' => 'Вы уже записаны на это занятие'], 422);
        }
        if ($schedule->available_places <= 0) {
            return response()->json(['message' => 'Время кто-то занял'], 409);
        }
        $schedule->bookedBy()->attach($user->id);
        $schedule->increment('booked_count');
        return response()->json(['message' => 'Вы успешно записаны']);
    }

    public function cancelBooking(Request $request, Schedule $schedule)
    {
        $user = $request->user();
        $exists = $schedule->bookedBy()->where('users.id', $user->id)->exists();
        if (!$exists) {
            return response()->json(['message' => 'Вы не записаны на это занятие'], 422);
        }
        $schedule->bookedBy()->detach($user->id);
        $schedule->decrement('booked_count');
        return response()->json(['message' => 'Ваша запись удалена']);
    }

    public function toggleFavorite(Request $request, Schedule $schedule)
    {
        $user = $request->user();
        $exists = $schedule->favoritedBy()->where('users.id', $user->id)->exists();
        if ($exists) {
            $schedule->favoritedBy()->detach($user->id);
            $isFavorite = false;
        } else {
            $schedule->favoritedBy()->attach($user->id);
            $isFavorite = true;
        }
        return response()->json(['is_favorite' => $isFavorite]);
    }

    private function groupByDate($schedules, Request $request): array
    {
        $grouped = [];
        foreach ($schedules as $schedule) {
            $dateKey = $schedule->date->toDateString();
            if (!isset($grouped[$dateKey])) {
                $grouped[$dateKey] = [
                    'date'       => $dateKey,
                    'date_label' => $schedule->date_label,
                    'weekday'    => $schedule->weekday,
                    'lessons'    => [],
                ];
            }
            $grouped[$dateKey]['lessons'][] = (new ScheduleResource($schedule))->toArray($request);
        }
        ksort($grouped);
        return array_values($grouped);
    }
}