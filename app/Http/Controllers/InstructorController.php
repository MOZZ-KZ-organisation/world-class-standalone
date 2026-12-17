<?php

namespace App\Http\Controllers;

use App\Http\Resources\InstructorResource;
use App\Http\Resources\ScheduleResource;
use App\Models\Instructor;
use App\Models\Schedule;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class InstructorController extends Controller
{
    public function index(Request $request)
    {
        $query = Instructor::query()->with('favoritedBy');
        if ($request->filled('club_id')) {
            $query->where('club_id', $request->query('club_id'));
        }
        $user = Auth::guard('sanctum')->user();
        if ($request->boolean('favorites') && $user) {
            $query->whereHas('favoritedBy', function ($q) use ($user) {
                $q->where('users.id', $user->id);
            });
        }
        $instructors = $query->get();
        return InstructorResource::collection($instructors);
    }

    public function show(Request $request, Instructor $instructor)
    {
        $instructor->load('favoritedBy');
        return new InstructorResource($instructor);
    }

    public function schedule(Request $request, Instructor $instructor)
    {
        $startDate = $request->query('start_date', Carbon::today()->toDateString());
        $endDate   = $request->query('end_date', Carbon::today()->addDays(6)->toDateString());
        $schedules = Schedule::with(['hall', 'instructor', 'favoritedBy', 'bookedBy'])
            ->where('instructor_id', $instructor->id)
            ->whereBetween('date', [$startDate, $endDate])
            ->orderBy('date')
            ->orderBy('start_time')->get();
        return ScheduleResource::collection($schedules);
    }

    public function toggleFavorite(Request $request, Instructor $instructor)
    {
        $user = $request->user();
        $exists = $instructor->favoritedBy()->where('users.id', $user->id)->exists();
        if ($exists) {
            $instructor->favoritedBy()->detach($user->id);
            $isFavorite = false;
        } else {
            $instructor->favoritedBy()->attach($user->id);
            $isFavorite = true;
        }
        return response()->json(['is_favorite' => $isFavorite]);
    }
}