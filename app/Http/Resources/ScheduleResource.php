<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;

class ScheduleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = Auth::guard('sanctum')->user();
        return [
            'id'               => $this->id,
            'club_id'          => $this->club_id,
            'title'            => $this->title,           // "CORE", "Aqua HIIT", "RPM", "YOGA"
            'description'      => $this->description,      // "О тренировке" на детальном экране
            'date'             => $this->date->toDateString(),     // 2025-04-04
            'date_label'       => $this->date_label,               // "пятница, 04 апреля"
            'weekday'          => $this->weekday,                  // "Пт"
            'start_time'       => substr($this->start_time, 0, 5), // "09:00"
            'end_time'         => $this->end_time,                 // "09:45"
            'duration'         => $this->duration,                 // 45
            'duration_label'   => $this->duration . ' м.',
            'hall' => $this->whenLoaded('hall', fn () => [
                'id'   => $this->hall->id,
                'name' => $this->hall->name,
            ]),
            'instructor' => $this->whenLoaded('instructor', fn () => [
                'id'       => $this->instructor->id,
                'name'     => $this->instructor->name,
                'position' => $this->instructor->position,
                'photo'    => $this->instructor->photo,
            ]),
            'capacity'         => $this->capacity,           // "Кол-во мест: 12"
            'booked_count'     => $this->booked_count,
            'available_places' => $this->available_places,   // "Доступно: 0"
            'is_favorite'      => $user ? $this->favoritedBy->contains($user->id) : false,
            'is_booked'        => $user ? $this->bookedBy->contains($user->id) : false,
        ];
    }
}