<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Hall extends Model
{
    protected $fillable = ['club_id', 'name'];

    public function club()
    {
        return $this->belongsTo(Club::class);
    }

    public function schedules()
    {
        return $this->hasMany(Schedule::class);
    }
}
