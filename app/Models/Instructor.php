<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Instructor extends Model
{
    protected $fillable = [
        'club_id',
        'name',
        'position',
        'photo',
        'description',
    ];

    public function club()
    {
        return $this->belongsTo(Club::class);
    }

    public function schedules()
    {
        return $this->hasMany(Schedule::class);
    }

    public function favoritedBy()
    {
        return $this->belongsToMany(User::class, 'instructor_favorites')->withTimestamps();
    }
}
