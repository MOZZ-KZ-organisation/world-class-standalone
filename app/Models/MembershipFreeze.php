<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MembershipFreeze extends Model
{
    protected $fillable = [
        'user_membership_id',
        'start_date',
        'end_date',
        'days',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date'   => 'date',
        'days'       => 'integer',
    ];

    protected static function booted(): void
    {
        static::saving(function (MembershipFreeze $f) {
            if ($f->start_date && $f->end_date) {
                $f->days = $f->start_date->diffInDays($f->end_date) + 1;
            }
        });
    }

    public function userMembership()
    {
        return $this->belongsTo(UserMembership::class);
    }
}
