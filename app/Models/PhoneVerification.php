<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PhoneVerification extends Model
{
    public const PURPOSE_LOGIN    = 'login';
    public const PURPOSE_REGISTER = 'register';

    protected $fillable = [
        'phone',
        'purpose',
        'code_hash',
        'payload',
        'attempts',
        'expires_at',
        'consumed_at',
    ];

    protected $hidden = ['code_hash'];

    protected $casts = [
        'payload'     => 'array',
        'attempts'    => 'integer',
        'expires_at'  => 'datetime',
        'consumed_at' => 'datetime',
    ];
}
