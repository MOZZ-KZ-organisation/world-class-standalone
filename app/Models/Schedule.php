<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class Schedule extends Model
{
    protected $fillable = [
        'club_id', 'title', 'description', 'instructor_id', 'hall_id',
        'date', 'start_time', 'duration', 'capacity', 'booked_count',
    ];

    protected $casts = [
        'date' => 'date',
    ];

    protected static function booted()
    {
        // Каждое занятие с заполненным названием автоматически становится
        // (или обновляет) шаблон — чтобы админ мог выбрать его в следующий
        // раз вместо повторного набора названия/описания вручную.
        static::saved(function (Schedule $schedule) {
            if (!$schedule->title) {
                return;
            }
            ScheduleTemplate::updateOrCreate(
                ['title' => $schedule->title],
                [
                    'description' => $schedule->description,
                    'duration'    => $schedule->duration,
                ]
            );
        });
    }

    public function club()
    {
        return $this->belongsTo(Club::class);
    }

    public function instructor()
    {
        return $this->belongsTo(Instructor::class);
    }

    public function hall()
    {
        return $this->belongsTo(Hall::class);
    }

    public function favoritedBy()
    {
        return $this->belongsToMany(User::class, 'schedule_favorites')->withTimestamps();
    }

    public function bookedBy()
    {
        return $this->belongsToMany(User::class, 'schedule_bookings')->withTimestamps();
    }

    public function getWeekdayAttribute()
    {
        return Carbon::parse($this->date)->locale('ru')->isoFormat('dd'); // "Пт"
    }

    public function getDateLabelAttribute()
    {
        return Carbon::parse($this->date)->locale('ru')->isoFormat('dddd, DD MMMM'); // "пятница, 04 апреля"
    }

    public function getEndTimeAttribute()
    {
        return Carbon::parse($this->start_time)->addMinutes($this->duration)->format('H:i');
    }

    public function getAvailablePlacesAttribute()
    {
        return max(0, $this->capacity - $this->booked_count);
    }
}
