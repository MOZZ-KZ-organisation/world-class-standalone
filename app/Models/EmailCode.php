<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmailCode extends Model
{
    protected $fillable = ['email', 'code', 'is_register',
            'name', 'birth_date', 'expires_at'];
    public $timestamps = true;
    protected $casts = [
        'is_register' => 'boolean',
        'birth_date' => 'date',
        'expires_at' => 'datetime',
    ];
}