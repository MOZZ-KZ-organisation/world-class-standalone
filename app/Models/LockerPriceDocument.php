<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LockerPriceDocument extends Model
{
    protected $fillable = [
        'club_id',
        'file_path',
    ];

    public function club()
    {
        return $this->belongsTo(Club::class);
    }
}
